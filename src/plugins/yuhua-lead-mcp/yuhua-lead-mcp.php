<?php
/**
 * Plugin Name: YUHUA AI 工作台 MCP
 * Description: 向已授权的工作台账号提供获客、上传图片、产品与博客草稿接口。
 * Version: 0.2.0
 */
defined('ABSPATH') || exit;
require_once __DIR__ . '/credentials.php';
require_once __DIR__ . '/content.php';

register_activation_hook(__FILE__, static function () {
    add_role('yh_mcp_lead_reader', 'YUHUA 获客 MCP 只读', [
        'read' => true, 'yh_mcp_read_leads' => true,
    ]);
    add_role('yh_mcp_lead_operator', 'YUHUA 获客 MCP 操作员', [
        'read' => true, 'yh_mcp_read_leads' => true, 'yh_mcp_run_leads' => true,
    ]);
});

function yh_mcp_can_run_leads($user) {
    return user_can($user, 'manage_options') || user_can($user, 'yh_mcp_run_leads');
}

function yh_mcp_can_read_leads($user) {
    return yh_mcp_can_run_leads($user) || user_can($user, 'yh_mcp_read_leads');
}

function yh_mcp_register_route($route, $definition, $allowed) {
    $callback = $definition['callback'];
    $definition['permission_callback'] = static function ($request) use ($allowed) {
        $user = yh_mcp_request_user($request);
        if (is_wp_error($user)) return $user;
        return $allowed($user) ? true : new WP_Error('yh_mcp_permission', '账号没有执行这项操作的权限。', ['status' => 403]);
    };
    $definition['callback'] = static function ($request) use ($callback) {
        $user = yh_mcp_request_user($request);
        if (is_wp_error($user)) return $user;
        $previous = get_current_user_id();
        wp_set_current_user($user->ID);
        try {
            return $callback($request);
        } finally {
            wp_set_current_user($previous);
        }
    };
    register_rest_route('yuhua-leads/v1', $route, $definition);
}

add_action('rest_api_init', static function () {
    yh_mcp_register_content_routes();
    if (!function_exists('yh_lead_run_row')) return;
    $page = ['type' => 'integer', 'minimum' => 1, 'maximum' => 10000, 'default' => 1];
    $size = ['type' => 'integer', 'minimum' => 1, 'maximum' => 20, 'default' => 10];

    if (function_exists('yh_acq_search_start')) {
        yh_mcp_register_route('/acquisition/search', [
            'methods'=>'POST',
            'args'=>[
                'request_id'=>['type'=>'string','format'=>'uuid','required'=>true],
                'market'=>['type'=>'string','required'=>true,'maxLength'=>150],
                'product'=>['type'=>'string','required'=>true,'maxLength'=>300],
                'name'=>['type'=>'string','default'=>'','maxLength'=>150],
                'goal'=>['type'=>'string','default'=>'','maxLength'=>450],
            ],
            'callback'=>static function ($request) {
                $batch=yh_acq_search_start(['token'=>$request['request_id'],'search_market'=>$request['market'],
                    'search_product'=>$request['product'],'goal'=>$request['goal'],'name'=>$request['name']]);
                if (is_wp_error($batch)) return $batch;
                return new WP_REST_Response(['batch_id'=>$batch,'job_id'=>$batch,'url'=>yh_acq_url('review',['batch'=>$batch])],202);
            },
        ],'yh_mcp_can_run_leads');
        yh_mcp_register_route('/acquisition/jobs/(?P<id>[1-9][0-9]*)',[
            'methods'=>'GET','callback'=>static function ($request) {
                $data=yh_lead_batch((int)$request['id']);
                if (is_wp_error($data)) return $data;
                if (empty($data['run_summary']) || ($data['owner_id']!==get_current_user_id() && !current_user_can('manage_options'))) {
                    return new WP_Error('job_access','任务不可访问。',['status'=>403]);
                }
                return ['batch_id'=>(int)$request['id'],'name'=>get_the_title((int)$request['id']),
                    'progress'=>array_intersect_key($data['run_summary'],array_flip(['state','round','ready','started'])),
                    'candidates'=>count(yh_lead_sorted_rows($data['rows']))];
            },
        ],'yh_mcp_can_read_leads');
        yh_mcp_register_route('/acquisition/queues/(?P<id>[1-9][0-9]*)',[
            'methods'=>'GET','callback'=>static function ($request) {
                global $wpdb;
                $id=(int)$request['id'];
                $prefix=$wpdb->prefix.'yh_acq_';
                if (!get_option('yh_acq_v2_schema')) return new WP_Error('queue_missing','暂无队列。');
                $queue=$wpdb->get_row($wpdb->prepare("SELECT id,name,batch_id,state FROM {$prefix}queues WHERE id=%d",$id));
                if (!$queue) return new WP_Error('queue_missing','请核实队列。');
                $queue->items=$wpdb->get_results($wpdb->prepare("SELECT company_id,channel,state FROM {$prefix}items WHERE queue_id=%d",$id));
                return $queue;
            },
        ],static fn($user)=>user_can($user,'yh_acq_read_queue'));
        yh_mcp_register_route('/acquisition/drafts',[
            'methods'=>'POST','callback'=>static function ($request) {
                $id=absint($request['queue_id']);
                $result=yh_acq_create_drafts($id,['templates'=>sanitize_text_field($request['template']),
                    'signature'=>sanitize_text_field($request['signature']),'emails'=>sanitize_email($request['sender']),
                    'wa'=>sanitize_text_field($request['wa'] ?? ''),'personalize'=>!empty($request['personalize'])]);
                return is_wp_error($result) ? $result : ['queue_id'=>$id,'url'=>yh_acq_url('confirm',['queue'=>$id])];
            },
        ],static fn($user)=>user_can($user,'yh_acq_generate_drafts') && yh_mcp_can_run_leads($user));
        yh_mcp_register_route('/acquisition/metrics',[
            'methods'=>'GET','callback'=>static function () {
                $week=(new DateTimeImmutable('today',wp_timezone()))->modify('monday this week');
                $start=$week->getTimestamp();
                $end=$week->modify('+1 week')->getTimestamp();
                $counts=[];
                foreach (yh_acq_weekly_companies($start,$end) as $company) {
                    $source=$company['source'];
                    $counts[$source]['verified']=($counts[$source]['verified'] ?? 0)+1;
                }
                yh_acq_weekly_events($start,$end,$counts);
                return ['week'=>$week->format('Y-m-d'),'sources'=>$counts];
            },
        ],'yh_mcp_can_read_leads');
    }
    yh_mcp_register_route('/settings', [
        'methods' => 'GET',
        'callback' => static function () {
            $rules = yh_lead_rules();
            return [
                'rule_version' => yh_lead_rule_version($rules),
                'rules' => array_intersect_key($rules, yh_lead_rule_fields()),
                'sources' => array_map(static fn($source) => $source[0], yh_lead_discovery_sources()),
                'can_run' => yh_mcp_can_run_leads(wp_get_current_user()),
            ];
        },
    ], 'yh_mcp_can_read_leads');
    yh_mcp_register_route('/batches', [
        'methods' => 'GET',
        'args' => ['page' => $page, 'page_size' => $size],
        'callback' => 'yh_mcp_list_batches',
    ], 'yh_mcp_can_read_leads');
    yh_mcp_register_route('/batches/(?P<batch>[1-9][0-9]*)', [
        'methods' => 'GET',
        'args' => ['page' => $page, 'page_size' => $size],
        'callback' => 'yh_mcp_get_batch',
    ], 'yh_mcp_can_read_leads');
    yh_mcp_register_route('/batches/search', [
        'methods' => 'POST',
        'args' => [
            'market' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 150, 'required' => true],
            'product' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 300, 'required' => true],
            'source' => ['type' => 'string', 'required' => true],
            'fields' => ['type' => 'array', 'maxItems' => 6, 'items' => ['type' => 'string', 'maxLength' => 100], 'default' => []],
            'request_id' => ['type' => 'string', 'format' => 'uuid', 'required' => true],
        ],
        'callback' => 'yh_mcp_search_batch',
    ], 'yh_mcp_can_run_leads');
    yh_mcp_register_route('/batches/(?P<batch>[1-9][0-9]*)/rows/(?P<row>[1-9][0-9]*)/screen', [
        'methods' => 'POST',
        'callback' => 'yh_mcp_screen_row',
    ], 'yh_mcp_can_run_leads');
});

add_filter('rest_post_dispatch', static function ($response, $server, $request) {
    if (str_starts_with($request->get_route(), '/yuhua-leads/v1/')) {
        $response->header('Cache-Control', 'private, no-store');
    }
    return $response;
}, 10, 3);

function yh_mcp_list_batches($request) {
    $page = (int)$request['page'];
    $query = new WP_Query([
        'post_type' => 'yh_lead_batch', 'post_status' => 'private',
        'posts_per_page' => (int)$request['page_size'], 'paged' => $page,
    ]);
    return [
        'page' => $page,
        'pages' => (int)$query->max_num_pages,
        'batches' => array_map(static fn($post) => [
            'id' => $post->ID, 'title' => $post->post_title, 'created_gmt' => $post->post_date_gmt,
            'admin_url' => yh_lead_page_url(['batch' => $post->ID]),
        ], $query->posts),
    ];
}

function yh_mcp_evidence($evidence) {
    return $evidence ? [
        'url' => $evidence['url'],
        'quote' => wp_html_excerpt($evidence['quote'], 600, '…'),
    ] : null;
}

function yh_mcp_get_batch($request) {
    $id = (int)$request->get_url_params()['batch'];
    $data = yh_lead_batch($id);
    if (is_wp_error($data)) {
        return new WP_Error($data->get_error_code(), $data->get_error_message(), ['status' => 404]);
    }
    $page = (int)$request['page'];
    $size = (int)$request['page_size'];
    $rows = [];
    foreach (array_slice($data['rows'], ($page - 1) * $size, $size, true) as $index => $row) {
        $result = $row['result'] ?? [];
        $checks = [];
        foreach ($result['checks'] ?? [] as $key => $check) {
            $checks[$key] = [
                'verdict' => $check['verdict'],
                'evidence' => yh_mcp_evidence($check['evidence'] ?? []),
            ];
        }
        $rows[] = [
            'row' => $index + 1, 'name' => $row['name'], 'website' => $row['website'],
            'status' => yh_lead_effective_state($row), 'duplicate_of' => $row['duplicate_of'] ?? null,
            'sources' => array_column($row['sources'], 'url'),
            'checks' => $checks, 'public_business_email' => $result['email'] ?? '',
            'email_evidence' => yh_mcp_evidence($result['email_evidence'] ?? []),
            'public_contact_form' => $result['form'] ?? '',
            'error' => $row['error'] ?? '',
        ];
    }
    $states = array_count_values(array_map('yh_lead_effective_state', array_filter($data['rows'], static fn($row) => empty($row['duplicate_of']))));
    return [
        'id' => $id, 'page' => $page, 'pages' => (int)ceil(count($data['rows']) / $size),
        'rule_version' => $data['version'], 'search' => $data['search'] ?? null,
        'states' => $states, 'rows' => $rows, 'admin_url' => yh_lead_page_url(['batch' => $id]),
    ];
}

function yh_mcp_search_batch($request) {
    $id = yh_lead_create_batch([
        'token' => $request['request_id'],
        'search_market' => $request['market'],
        'search_product' => $request['product'],
        'search_source' => $request['source'],
        'search_fields' => implode('，', $request['fields']),
    ]);
    if (is_wp_error($id)) {
        $status = $id->get_error_code() === 'batch_busy' ? 409 : 422;
        return new WP_Error($id->get_error_code(), $id->get_error_message(), ['status' => $status]);
    }
    return ['id' => (int)$id, 'admin_url' => yh_lead_page_url(['batch' => $id])];
}

function yh_mcp_screen_row($request) {
    $params = $request->get_url_params();
    $result = yh_lead_run_row((int)$params['batch'], (int)$params['row']);
    if (is_wp_error($result)) {
        $status = $result->get_error_code() === 'batch_busy' ? 409 : 422;
        return new WP_Error($result->get_error_code(), $result->get_error_message(), ['status' => $status]);
    }
    return $result;
}

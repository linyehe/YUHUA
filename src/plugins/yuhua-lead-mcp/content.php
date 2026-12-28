<?php
defined('ABSPATH') || exit;

function yh_mcp_can_create($user, $type) {
    $object = get_post_type_object($type);
    return $object && user_can($user, $object->cap->create_posts);
}

function yh_mcp_register_content_routes() {
    yh_mcp_register_route('/capabilities', [
        'methods' => 'GET',
        'callback' => static function () {
            $user = wp_get_current_user();
            $groups = [];
            if (function_exists('yh_fields') && yh_mcp_can_create($user, 'yh_product')) {
                foreach (yh_fields() as $group => [$title, $fields]) {
                    if ($group !== 'internal') {
                        $groups[$title] = array_map(static fn($labels) => $labels[0], $fields);
                    }
                }
                unset($groups['基本信息']['review']);
            }
            return [
                'read_leads' => function_exists('yh_lead_run_row') && yh_mcp_can_read_leads($user),
                'acquisition_search' => function_exists('yh_acq_search_start') && yh_mcp_can_run_leads($user),
                'acquisition_queue' => user_can($user,'yh_acq_read_queue'),
                'acquisition_drafts' => user_can($user,'yh_acq_generate_drafts') && yh_mcp_can_run_leads($user),
                'run_leads' => function_exists('yh_lead_run_row') && yh_mcp_can_run_leads($user),
                'upload_images' => user_can($user, 'upload_files'),
                'product_drafts' => yh_mcp_can_create($user, 'yh_product'),
                'blog_drafts' => yh_mcp_can_create($user, 'post'),
                'blog_publish' => user_can($user, 'publish_posts'),
                'blog_categories' => yh_mcp_can_create($user, 'post') ? array_map(
                    static fn($term) => ['id'=>$term->term_id, 'name'=>$term->name],
                    get_categories(['hide_empty'=>false])
                ) : [],
                'product_families' => $groups ? yh_families() : [],
                'product_fields' => $groups,
            ];
        },
    ], 'yh_mcp_can_get_key');
    yh_mcp_register_route('/images', [
        'methods' => 'POST',
        'args' => [
            'filename' => ['type'=>'string', 'required'=>true, 'minLength'=>1, 'maxLength'=>180],
            'image_base64' => ['type'=>'string', 'required'=>true, 'minLength'=>1, 'maxLength'=>6990508],
            'alt_text' => ['type'=>'string', 'default'=>'', 'maxLength'=>240],
        ],
        'callback' => 'yh_mcp_upload_image',
    ], static fn($user) => user_can($user, 'upload_files'));
    $fields = [
        'title' => ['type'=>'string', 'required'=>true, 'minLength'=>1, 'maxLength'=>240],
        'body_html' => ['type'=>'string', 'required'=>true, 'minLength'=>1, 'maxLength'=>80000],
        'image_id' => ['type'=>'integer', 'minimum'=>1],
    ];
    yh_mcp_register_route('/products/drafts', [
        'methods' => 'POST',
        'args' => $fields + [
            'sku' => ['type'=>'string', 'required'=>true, 'pattern'=>'^[A-Za-z0-9_-]{1,80}$'],
            'family' => ['type'=>'string', 'required'=>true],
            'specifications' => [
                'type'=>'object', 'default'=>[], 'maxProperties'=>40,
                'additionalProperties'=>['type'=>'string', 'maxLength'=>2000],
            ],
        ],
        'callback' => 'yh_mcp_create_product_draft',
    ], static fn($user) => function_exists('yh_fields') && yh_mcp_can_create($user, 'yh_product'));
    yh_mcp_register_route('/blog/drafts', [
        'methods' => 'POST',
        'args' => $fields + [
            'excerpt' => ['type'=>'string', 'default'=>'', 'maxLength'=>750],
            'draft_id' => ['type'=>'integer', 'minimum'=>1],
            'category_ids' => ['type'=>'array', 'minItems'=>1, 'maxItems'=>50, 'items'=>['type'=>'integer','minimum'=>1]],
        ],
        'callback' => 'yh_mcp_create_blog_draft',
    ], static fn($user) => yh_mcp_can_create($user, 'post'));
    yh_mcp_register_route('/blog/publish', [
        'methods'=>'POST',
        'args'=>[
            'draft_id'=>['type'=>'integer','minimum'=>1,'required'=>true],
            'revision'=>['type'=>'string','required'=>true,'pattern'=>'^[a-f0-9]{64}$'],
            'confirm_publish'=>['type'=>'boolean','required'=>true],
        ],
        'callback'=>'yh_mcp_publish_blog_post',
    ], static fn($user) => user_can($user, 'publish_posts'));
}

function yh_mcp_upload_image($request) {
    $name = sanitize_file_name($request['filename']);
    $mimes = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $bytes = base64_decode($request['image_base64'], true);
    if (!isset($mimes[$ext]) || $bytes === false || strlen($bytes) > 5 * MB_IN_BYTES) {
        return new WP_Error('yh_mcp_image_input', '请上传 5 MB 以内的 JPG、PNG 或 WebP 图片。', ['status'=>422]);
    }
    $dimensions = @getimagesizefromstring($bytes);
    if (!$dimensions || $dimensions['mime'] !== $mimes[$ext] || $dimensions[0] * $dimensions[1] > 25000000) {
        return new WP_Error('yh_mcp_image_invalid', '图片格式与扩展名不符，或像素尺寸超过 2500 万。', ['status'=>422]);
    }
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $tmp = wp_tempnam($name);
    if (!$tmp) return new WP_Error('yh_mcp_image_tmp', '无法准备临时上传文件。', ['status'=>500]);
    try {
        if (file_put_contents($tmp, $bytes) !== strlen($bytes)) {
            return new WP_Error('yh_mcp_image_tmp', '无法写入临时上传文件。', ['status'=>500]);
        }
        $id = media_handle_sideload(['name'=>$name, 'tmp_name'=>$tmp], 0);
    } finally {
        if (is_file($tmp)) wp_delete_file($tmp);
    }
    if (is_wp_error($id)) return new WP_Error('yh_mcp_image_store', $id->get_error_message(), ['status'=>422]);
    update_post_meta($id, '_wp_attachment_image_alt', sanitize_text_field($request['alt_text']));
    return ['image_id'=>$id, 'url'=>wp_get_attachment_url($id), 'media_url'=>get_edit_post_link($id, 'raw')];
}

function yh_mcp_insert_draft($request, $type, $meta = [], $fields = []) {
    $title = sanitize_text_field($request['title']);
    $body = wp_kses_post($request['body_html']);
    if (!trim($title) || !trim($body)) {
        return new WP_Error('yh_mcp_draft_content', '请填写有效的标题和正文。', ['status'=>422]);
    }
    if (!empty($request['image_id'])) {
        $image = (int)$request['image_id'];
        if (!wp_attachment_is_image($image) || !current_user_can('edit_post', $image)) {
            return new WP_Error('yh_mcp_featured_image', '请选择有权使用的图片。', ['status'=>422]);
        }
        $meta['_thumbnail_id'] = $image;
    }
    $id = wp_insert_post(wp_slash($fields + [
        'post_type' => $type, 'post_status' => 'draft', 'post_title' => $title, 'post_content' => $body,
        'post_excerpt' => sanitize_textarea_field($request['excerpt'] ?? ''), 'meta_input' => $meta,
    ]), true);
    if (is_wp_error($id)) return new WP_Error($id->get_error_code(), $id->get_error_message(), ['status'=>422]);
    return ['id'=>$id, 'status'=>'draft', 'edit_url'=>get_edit_post_link($id, 'raw')];
}

function yh_mcp_create_blog_draft($request) {
    $fields = [];
    if (isset($request['category_ids'])) {
        if (!current_user_can(get_taxonomy('category')->cap->assign_terms)) return new WP_Error('category_denied','无分类权限。',['status'=>403]);
        $fields['post_category'] = array_map('intval', $request['category_ids']);
        foreach ($fields['post_category'] as $category) {
            if (!term_exists($category, 'category')) return new WP_Error('invalid_category','文章分类不存在。',['status'=>422]);
        }
    }
    return yh_mcp_blog_operation($request, false, $fields);
}

function yh_mcp_publish_blog_post($request) {
    if ($request['confirm_publish'] !== true || !current_user_can('publish_posts')) {
        return new WP_Error('confirmation_required','请确认发布并检查发布权限。',['status'=>403]);
    }
    return yh_mcp_blog_operation($request, true, []);
}

function yh_mcp_blog_revision($post) {
    return hash('sha256', serialize([$post->ID, $post->post_title, $post->post_content, $post->post_excerpt,
        $post->post_name, get_post_thumbnail_id($post), wp_get_post_categories($post->ID)]));
}

function yh_mcp_blog_operation($request, $publish, $fields) {
    global $wpdb;
    $id = (int)($request['draft_id'] ?? 0);
    $lock = 'yh-blog-' . get_current_blog_id() . '-' . $id;
    if (!$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 3)', $lock))) {
        return new WP_Error('busy','文章正在保存，请稍后重试。',['status'=>409]);
    }
    try {
        if ($id) {
            clean_post_cache($id);
            $post = get_post($id);
            if (!$post || $post->post_type !== 'post' || !current_user_can('edit_post', $id)) {
                return new WP_Error('invalid_post','无法编辑该文章。',['status'=>403]);
            }
            if ($publish && !hash_equals(yh_mcp_blog_revision($post), $request['revision'])) {
                return new WP_Error('changed','文章已修改，请重新预览并确认。',['status'=>409]);
            }
            if ($publish && $post->post_status === 'publish') return ['id'=>$id,'status'=>'publish','url'=>get_permalink($id)];
            if ($post->post_status !== 'draft') return new WP_Error('invalid_status','仅可操作草稿。',['status'=>409]);
            $fields['ID'] = $id;
        }
        if ($publish) {
            if (!$id || !trim($post->post_title) || !trim($post->post_content)) {
                return new WP_Error('invalid_draft','请选择有标题和正文的草稿。',['status'=>422]);
            }
            $saved = wp_update_post(['ID'=>$id,'post_status'=>'publish'], true);
            if (is_wp_error($saved)) return $saved;
            if (get_post_status($id) !== 'publish') return new WP_Error('unpublished','文章尚未公开，请检查后台。',['status'=>409]);
            return ['id'=>$id,'status'=>'publish','url'=>get_permalink($id)];
        }
        $result = yh_mcp_insert_draft($request, 'post', [], $fields);
        if (is_wp_error($result)) return $result;
        $post = get_post($result['id']);
        $result['preview_url'] = get_preview_post_link($post);
        $result['revision'] = yh_mcp_blog_revision($post);
        return $result;
    } finally {
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
    }
}

function yh_mcp_create_product_draft($request) {
    $sku = strtoupper($request['sku']);
    $family = $request['family'];
    if (!isset(yh_families()[$family])) {
        return new WP_Error('yh_mcp_product_family', '请选择工作台现有的产品系列。', ['status'=>422]);
    }
    $allowed = [];
    foreach (yh_fields() as $group => [, $fields]) {
        if ($group !== 'internal' && $group !== 'identity') $allowed += $fields;
    }
    $allowed['image_kind'] = true;
    $data = ['sku'=>$sku, 'family'=>$family, 'review'=>'pending', 'image_kind'=>'pending'];
    foreach ($request['specifications'] as $name => $value) {
        if (!isset($allowed[$name]) || ($name === 'image_kind' && !in_array($value, ['illustration','photo','pending'], true))) {
            return new WP_Error('yh_mcp_product_field', '产品字段或取值无效，请核对当前工作台字段。', ['status'=>422]);
        }
        $data[$name] = sanitize_textarea_field($value);
    }
    $result = yh_lead_with_lock('mcp-product:' . $sku, static function () use ($request, $sku, $data) {
        $existing = get_posts(['post_type'=>'yh_product', 'post_status'=>'any', 'numberposts'=>-1, 'fields'=>'ids']);
        foreach ($existing as $id) {
            if (strcasecmp($sku, yh_data($id)['sku'] ?? '') === 0) {
                return new WP_Error('yh_mcp_product_exists', '该 SKU 已有产品记录。', ['status'=>409]);
            }
        }
        return yh_mcp_insert_draft($request, 'yh_product', ['_yh_data'=>$data]);
    });
    if (is_wp_error($result) && $result->get_error_code() === 'batch_busy') {
        $result->add_data(['status'=>409]);
    }
    return $result;
}

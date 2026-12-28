<?php
defined('ABSPATH') || exit;

function yh_catalog_filters($args) {
    $filters=[];
    foreach (['family','capacity','material','view','sku'] as $key) {
        $value=$args['yh_'.$key] ?? '';
        if (is_string($value) && trim($value)!=='') $filters[$key]=sanitize_text_field(wp_unslash($value));
    }
    return $filters;
}

function yh_catalog_views() {
    return ['pending'=>'待核实','photo'=>'缺主图','seo'=>'SEO 待补','long'=>'SEO 建议精简','live'=>'已发布'];
}

function yh_catalog_matches($product,$filters) {
    $d=yh_data($product->ID);
    if (isset($filters['family']) && $filters['family']!==($d['family'] ?? '')) return false;
    foreach (['capacity','material','sku'] as $key) {
        if (isset($filters[$key]) && mb_stripos($d[$key] ?? '',$filters[$key])===false) return false;
    }
    return match ($filters['view'] ?? '') {
        'pending'=>($d['review'] ?? '')!=='confirmed',
        'photo'=>!has_post_thumbnail($product->ID),
        'seo'=>yh_product_seo_status($d)==='待补',
        'long'=>yh_product_seo_status($d)==='建议精简',
        'live'=>$product->post_status==='publish',
        default=>true
    };
}

function yh_catalog_link($filters) {
    $args=['post_type'=>'yh_product'];
    foreach ($filters as $key=>$value) $args['yh_'.$key]=$value;
    return add_query_arg($args,admin_url('edit.php'));
}

// Keep the native WP list responsible for paging, ordering and post visibility.
add_action('pre_get_posts',static function($query){
    if (!is_admin() || !$query->is_main_query() || $query->get('post_type')!=='yh_product' || ($GLOBALS['pagenow'] ?? '')!=='edit.php') return;
    $filters=yh_catalog_filters($_GET);
    if (!$filters) return;
    $ids=[];
    $page=1;
    do {
        $catalog=new WP_Query(['post_type'=>'yh_product','post_status'=>$query->get('post_status') ?: 'any',
            'posts_per_page'=>150,'orderby'=>'ID','order'=>'ASC','paged'=>$page++,'perm'=>'readable']);
        foreach ($catalog->posts as $product) {
            if (current_user_can('edit_post',$product->ID) && yh_catalog_matches($product,$filters)) $ids[]=$product->ID;
        }
    } while ($page<=$catalog->max_num_pages);
    if ($query->get('post__in')) $ids=array_intersect($ids,$query->get('post__in'));
    $query->set('post__in',array_values($ids) ?: [0]);
});

add_filter('views_edit-yh_product',static function($links){
    $views=yh_catalog_views();
    $counts=array_fill_keys(array_keys($views),0);
    $filters=yh_catalog_filters($_GET);
    $selected=$filters['view'] ?? '';
    unset($filters['view']);
    foreach (get_posts(['post_type'=>'yh_product','post_status'=>'any','numberposts'=>-1,'perm'=>'readable']) as $product) {
        if (!current_user_can('edit_post',$product->ID) || !yh_catalog_matches($product,$filters)) continue;
        foreach ($views as $view=>$name) if (yh_catalog_matches($product,['view'=>$view])) $counts[$view]++;
    }
    foreach ($views as $view=>$name) {
        $links['yh_'.$view]=sprintf('<a href="%s" %s>%s (%d)</a>',esc_url(yh_catalog_link($filters+['view'=>$view])),
            $view===$selected?'class="current" aria-current="page"':'',esc_html($name),$counts[$view]);
    }
    return $links;
});

add_action('restrict_manage_posts',static function($type,$where){
    if ($type!=='yh_product' || $where!=='top') return;
    $filters=yh_catalog_filters($_GET);
    if (isset($filters['view'])) echo '<input type="hidden" name="yh_view" value="'.esc_attr($filters['view']).'">';
    echo '<select name="yh_family" aria-label="产品系列"><option value="">所有系列</option>';
    foreach (yh_families() as $code=>$label) printf('<option value="%s" %s>%s</option>',esc_attr($code),selected($filters['family'] ?? '',$code,false),esc_html($label));
    echo '</select>';
    foreach (['sku'=>'型号','capacity'=>'容量','material'=>'材质'] as $key=>$label) {
        printf('<input type="text" name="yh_%s" placeholder="%s" aria-label="%s" value="%s" style="width:100px">',$key,$label,$label,esc_attr($filters[$key] ?? ''));
    }
    echo '<a class="button" href="'.esc_url(yh_catalog_link([])).'">重置</a>';
    if ($filters) echo ' <a class="button" href="'.esc_url(wp_nonce_url(add_query_arg('action','yh_save_catalog',str_replace('edit.php','admin-post.php',yh_catalog_link($filters))),'yh_save_catalog')).'">保存视图</a>';
    $saved=get_user_meta(get_current_user_id(),'_yh_catalog_views',true) ?: [];
    foreach ($saved as $view) {
        $tags=$view;
        if (isset($tags['view'])) $tags['view']=yh_catalog_views()[$tags['view']] ?? '';
        if (isset($tags['family'])) $tags['family']=yh_families()[$tags['family']] ?? '';
        echo ' <a class="button" href="'.esc_url(yh_catalog_link($view)).'">'.esc_html(implode(' · ',$tags)).'</a>';
    }
},10,2);

add_action('admin_post_yh_save_catalog',static function(){
    check_admin_referer('yh_save_catalog');
    if (!current_user_can('edit_yh_products')) wp_die('无权限。','',['response'=>403]);
    $filters=yh_catalog_filters($_GET);
    $uid=get_current_user_id();
    $saved=get_user_meta($uid,'_yh_catalog_views',true) ?: [];
    if ($filters) {
        $saved[md5(wp_json_encode($filters))]=$filters;
        update_user_meta($uid,'_yh_catalog_views',array_slice($saved,-5,null,true));
    }
    wp_safe_redirect(yh_catalog_link($filters));
    exit;
});

function yh_catalog_columns() {
    return ['family'=>'系列','uses'=>'具体用途','material'=>'材质','seo_title'=>'英文搜索标题','seo_description'=>'英文搜索描述'];
}

function yh_catalog_version($id) {
    return hash('sha256',serialize(get_post_meta($id,'_yh_data',true)));
}

function yh_catalog_snapshot($id) {
    if (get_post_type($id)!=='yh_product' || !current_user_can('edit_post',$id) || !in_array(get_post_status($id),['draft','pending','private','publish','future'],true)) return false;
    $data=get_post_meta($id,'_yh_data',true);
    return is_array($data) ? $data : [];
}

function yh_catalog_delta($old,$fields) {
    $changes=[];
    foreach (yh_catalog_columns() as $key=>$label) {
        if (!isset($fields[$key]) || !is_string($fields[$key])) continue;
        $value=sanitize_textarea_field($fields[$key]);
        if ($value==='' || $value===($old[$key] ?? '')) continue;
        if ($key==='family' && !isset(yh_families()[$value])) return new WP_Error('family','系列无效。');
        $changes[$key]=$value;
    }
    return $changes;
}

function yh_catalog_apply($id,$old,$changes) {
    $current=yh_catalog_snapshot($id);
    if ($current===false || $current!==$old || !$old || (function_exists('wp_check_post_lock') && wp_check_post_lock($id))) return false;
    $diff=yh_catalog_delta($current,$changes);
    if (!$diff || is_wp_error($diff)) return false;
    $next=array_replace($current,$diff);
    if (array_intersect_key($diff,array_flip(['family','material','uses']))) $next['review']='pending';
    $ok=update_post_meta($id,'_yh_data',wp_slash($next),$current);
    if ($ok) {
        clean_post_cache($id);
        $page=(int)get_post_meta($id,'_yh_page',true);
        if ($page) clean_post_cache($page);
    }
    return (bool)$ok;
}

add_filter('bulk_actions-edit-yh_product',static function($actions){
    $actions['yh_batch_products']='批量编辑产品资料';
    return $actions;
});
add_filter('handle_bulk_actions-edit-yh_product',static function($url,$action,$ids){
    if ($action!=='yh_batch_products') return $url;
    if (count($ids)>50) wp_die('每次最多选择 50 个产品。');
    $rows=[];
    foreach ($ids as $id) {
        $old=yh_catalog_snapshot($id);
        if ($old) $rows[$id]=$old;
    }
    if (!$rows) wp_die('请选择有资料且可编辑的产品。');
    return yh_catalog_ticket($rows);
},10,3);

function yh_catalog_ticket($rows,$diff=[]) {
    $ticket=wp_generate_uuid4();
    $key='yh_sheet_'.get_current_user_id().'_'.$ticket;
    if (!set_transient($key,[$rows,$diff],15*MINUTE_IN_SECONDS)) wp_die('请重新打开名单。');
    return add_query_arg(['page'=>'yh-product-sheet','ticket'=>$ticket],admin_url('admin.php'));
}

add_action('admin_menu',static function(){
    add_submenu_page('admin.php','批量编辑产品','批量编辑产品','edit_yh_products','yh-product-sheet','yh_catalog_sheet');
});

function yh_catalog_ticket_data() {
    $raw=$_POST['ticket'] ?? $_GET['ticket'] ?? '';
    $token=is_string($raw)?sanitize_key($raw):'';
    if (!wp_is_uuid($token)) wp_die('Invalid ticket.');
    $key='yh_sheet_'.get_current_user_id().'_'.$token;
    $saved=get_transient($key);
    if (!$saved) wp_die('页面已过期，请重新勾选产品。');
    return [$key,...$saved];
}

function yh_catalog_sheet() {
    [, $rows,$diff]=yh_catalog_ticket_data();

    echo '<div class="wrap"><h1>批量编辑产品</h1><form class="yh-batch-card" method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
    wp_nonce_field('yh_sheet_'.get_current_user_id().'_'.sanitize_key($_GET['ticket']));
    echo '<input type="hidden" name="action" value="yh_product_sheet"><input type="hidden" name="ticket" value="'.esc_attr($_GET['ticket']).'">';
    echo '<p>留空保留原值。修改系列、用途或材质会标记为待核实，原网址继续有效。确认后直接更新公开产品。</p>';
    echo '<table class="widefat striped"><thead><tr><th>产品 / 型号</th>';
    foreach (yh_catalog_columns() as $label) echo '<th>'.esc_html($label).'</th>';
    echo '</tr></thead><tbody>';
    foreach ($rows as $id=>$old) {
        if (yh_catalog_snapshot($id)===false || ($diff && empty($diff[$id]))) continue;
        echo '<tr><td>'.esc_html(get_the_title($id)).'<br>'.esc_html($old['sku'] ?? '').'</td>';
        foreach (yh_catalog_columns() as $key=>$label) {
            $value=$old[$key] ?? '';
            echo '<td>';
            if ($diff) {
                if (isset($diff[$id][$key])) {
                    if ($key==='family') {
                        $value=yh_families()[$value] ?? $value;
                        $diff[$id][$key]=yh_families()[$diff[$id][$key]];
                    }
                    echo '<del>'.esc_html($value).'</del><ins>'.esc_html($diff[$id][$key]).'</ins>';
                } else echo '—';
            } elseif ($key==='family') {
                echo '<select aria-label="系列" name="rows['.$id.'][family]"><option value="">保留</option>';
                foreach (yh_families() as $code=>$title) echo '<option value="'.esc_attr($code).'" '.selected($value,$code,false).'>'.esc_html($title).'</option>';
                echo '</select>';
            } else {
                printf('<textarea aria-label="%s" name="rows[%d][%s]" rows="3">%s</textarea>',esc_attr($label),$id,esc_attr($key),esc_textarea($value));
            }
            echo '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table><button class="button button-primary" name="step" value="'.($diff?'apply':'preview').'">'.($diff?'确认更新 '.count($diff).' 个产品':'预览修改').'</button>';
    if ($diff) echo '<button type="button" onclick="history.back()" class="button">返回修改</button>';
    echo '<a href="'.esc_url(yh_catalog_link([])).'">返回产品列表</a></form></div>';
}

add_action('admin_post_yh_product_sheet',static function(){
    if (!current_user_can('edit_yh_products')) wp_die('无权限。','',['response'=>403]);
    [$key,$rows,$diff]=yh_catalog_ticket_data();
    check_admin_referer($key);
    if (!$diff && ($_POST['step'] ?? '')==='preview') {
        $input=wp_unslash($_POST['rows'] ?? []);
        foreach ($rows as $id=>$old) {
            if (!yh_catalog_snapshot($id) || empty($input[$id]) || !is_array($input[$id])) continue;
            $changes=yh_catalog_delta($old,$input[$id]);
            if (is_wp_error($changes)) wp_die(esc_html($changes->get_error_message()));
            if ($changes) $diff[$id]=$changes;
        }
        if (!$diff) wp_die('未发现可保存的修改。请返回编辑。');
        wp_safe_redirect(yh_catalog_ticket($rows,$diff));
        exit;
    }
    if (!$diff || ($_POST['step'] ?? '')!=='apply') wp_die('请先预览。');
    delete_transient($key);
    $failed=[];
    foreach ($diff as $id=>$values) if (!yh_catalog_apply($id,$rows[$id],$values)) $failed[]=$id;
    $msg='已更新 '.(count($diff)-count($failed)).' 个产品。';
    if ($failed) $msg.='以下记录已变更、无权限或保存失败，请重新核对：'.implode('、',$failed);
    set_transient('yh_notice_'.get_current_user_id(),$msg,60);
    wp_safe_redirect(yh_catalog_link([]));
    exit;
});

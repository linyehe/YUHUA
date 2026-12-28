<?php
defined('ABSPATH') || exit;

require_once __DIR__.'/product-editor.php';

function yh_families() {
    return ['trigger-spray-bottles'=>'Trigger spray bottles', 'hand-sprayers'=>'Hand sprayers', 'travel-bottle-sets'=>'Travel bottle sets'];
}
function yh_fields() {
    return [
        'identity'=>['基本信息', ['sku'=>['稳定型号 / SKU',''], 'family'=>['产品系列',''], 'review'=>['资料核实状态',''], 'image_kind'=>['图片类型','']]],
        'usage'=>['使用场景（与包装方式分别管理）', ['scenario'=>['场景大类','Product range'], 'uses'=>['具体用途（英文，按型号确认）','Applications']]],
        'specs'=>['规格与套装（英文，未知可留空）', [
            'capacity'=>['容量及单位','Capacity'], 'material'=>['瓶身材质','Bottle material'], 'head_material'=>['喷头 / 泵头材质','Closure material'],
            'neck'=>['口部规格 / 螺纹','Neck specification'], 'dimensions'=>['产品尺寸及单位','Product dimensions'], 'colors'=>['可供颜色','Colors'],
            'pack_options'=>['套装选择','Pack options'], 'contents'=>['每套组件与数量','Pack contents'], 'packaging'=>['包装形式','Packaging']]],
        'supply'=>['包装与供货（英文）', ['unit'=>['销售单位：瓶 / 套 / 箱','Sales unit'], 'carton'=>['每箱数量及单位','Units per carton'],
            'moq'=>['起订数量及单位','Minimum order'], 'mixed'=>['混色规则','Mixed colors'], 'availability'=>['供货说明','Availability'],
            'custom'=>['改色 / 丝印条件','Customization'], 'samples'=>['样品说明','Samples'], 'lead'=>['交期说明（按数量与目的地确认）','Lead time']]],
        'internal'=>['内部资料（不会公开）', ['carton_size'=>['外箱尺寸及单位',''], 'gross'=>['毛重及单位',''], 'net'=>['净重及单位',''],
            'dispatch'=>['出货地点',''], 'pending'=>['待确认事项',''], 'notes'=>['内部备注','']]],
        'seo'=>['搜索信息', ['seo_title'=>['英文搜索标题（可留空）',''], 'seo_description'=>['英文搜索描述（可留空）','']]],
    ];
}
add_action('init', function () {
    register_post_type('yh_product', [
        'labels'=>['name'=>'产品管理','singular_name'=>'产品','add_new'=>'新增产品','add_new_item'=>'新增产品','edit_item'=>'编辑产品','all_items'=>'全部产品','not_found'=>'暂无产品'],
        'public'=>false,'show_ui'=>true,'show_in_menu'=>'yh-workbench','supports'=>['title','editor','thumbnail','revisions'],
        'capability_type'=>['yh_product','yh_products'],'map_meta_cap'=>true,
    ]);
});
register_activation_hook(__DIR__ . '/yuhua-manager.php', function () {
    $role = get_role('administrator');
    foreach (['edit','edit_others','publish','read_private','delete','delete_private','delete_published','delete_others','edit_private','edit_published'] as $cap) {
        $role->add_cap($cap . '_yh_products');
    }
});
function yh_data($id) {
    $d=(array)get_post_meta($id,'_yh_data',true);
    $defaults=[
        'travel-bottle-sets'=>['Portable & travel','Travel and portable personal-care containers'],
        'trigger-spray-bottles'=>['Everyday spray bottles','Hair styling, personal cleansing and plant watering; confirm the selected model for your intended use'],
        'hand-sprayers'=>['Hand-pressure sprayers','']
    ];
    $fallback=$defaults[$d['family']??'']??['',''];
    return array_merge(['scenario'=>$fallback[0],'uses'=>$fallback[1]],$d);
}
function yh_missing($id) {
    $d = yh_data($id); $missing=[];
    foreach (['material'=>'材质','neck'=>'口部规格（如适用）','carton'=>'装箱数量','contents'=>'套装组成'] as $key=>$label) if (empty($d[$key])) $missing[]=$label;
    if (!has_post_thumbnail($id)) $missing[]='对应产品图片';
    if (($d['review']??'') !== 'confirmed') $missing[]='资料核实';
    return $missing;
}
add_action('add_meta_boxes_yh_product', function () {
    add_meta_box('yh-product-fields','YUHUA 产品资料','yh_product_fields','yh_product','normal','high');
});
function yh_product_fields($post) {
    wp_nonce_field('yh_product_save','yh_product_nonce'); $d=yh_data($post->ID);
    echo '<p>上方标题填写英文产品名，正文填写英文简介。右侧“特色图片”是产品主图；资料为空时前台不显示该参数。</p>';
    echo '<input type="hidden" name="yh_saved_version" value="'.esc_attr(yh_catalog_version($post->ID)).'">';
    $missing=yh_missing($post->ID);
    if ($missing) echo '<p class="yh-warning">待补 / 待核实：'.esc_html(implode('、',$missing)).'</p>';
    $page=(int)get_post_meta($post->ID,'_yh_page',true);
    if ($page) echo '<p>固定网址：<a target="_blank" href="'.esc_url(get_permalink($page)).'">'.esc_html(get_permalink($page)).'</a> · <a class="button" target="_blank" href="'.esc_url(yh_preview_url($post->ID)).'">预览已保存内容</a></p>';
    yh_seo_box($post,$d,$page);
    foreach (yh_fields() as $group=>[$heading,$fields]) {
        if ($group==='seo') continue;
        echo '<details class="yh-field-group" '.(in_array($group,['identity','specs'])?'open':'').'><summary>'.esc_html($heading).'</summary><div class="yh-fields">';
        foreach ($fields as $key=>[$label,$public]) {
            echo '<label for="yh-'.esc_attr($key).'">'.esc_html($label);
            $value=$d[$key]??''; $choices=[];
            if ($key==='family') $choices=yh_families();
            if ($key==='scenario') $choices=[''=>'待确认','Portable & travel'=>'便携 / 旅行小喷瓶','Everyday spray bottles'=>'日常用途喷壶（理发 / 个人清洁 / 浇花）','Hand-pressure sprayers'=>'手压喷壶（用途另行确认）'];
            if ($key==='review') $choices=['pending'=>'待核实','confirmed'=>'已核实'];
            if ($key==='image_kind') $choices=['illustration'=>'画册 / 效果图','photo'=>'实拍图','pending'=>'待确认'];
            if ($choices) {
                echo '<select id="yh-'.esc_attr($key).'" name="yh['.esc_attr($key).']">';
                foreach ($choices as $v=>$text) echo '<option value="'.esc_attr($v).'" '.selected($value,$v,false).'>'.esc_html($text).'</option>';
                echo '</select>';
            } else {
                echo '<textarea id="yh-'.esc_attr($key).'" name="yh['.esc_attr($key).']" rows="2" '.($key==='sku'&&!empty($value)?'readonly':'').' placeholder="待补充">'.esc_textarea($value).'</textarea>';
            }
            echo '</label>';
        }
        echo '</div></details>';
    }
    echo '<p>型号建立后固定，避免历史询盘和链接失配。新产品需唯一型号和英文名称才可发布。发布前请预览；本地原型不等于资料已核实。</p>';
}
add_action('save_post_yh_product', function ($id) {
    static $busy=false;
    if($busy) return;
    if (wp_is_post_revision($id)||wp_is_post_autosave($id)||!current_user_can('edit_post',$id)) return;
    if (!isset($_POST['yh_product_nonce'])||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['yh_product_nonce'])),'yh_product_save')) return;
    if (isset($_POST['yh_saved_version']) && (!is_string($_POST['yh_saved_version']) || !hash_equals(yh_catalog_version($id),$_POST['yh_saved_version']))) {
        set_transient('yh_notice_'.get_current_user_id(),'其他人已更新产品资料。已保留最新规格和 SEO，请重新核对。',60);
        return;
    }
    $input=isset($_POST['yh'])&&is_array($_POST['yh'])?wp_unslash($_POST['yh']):[]; $old=yh_data($id); $data=[];
    foreach (yh_fields() as [$heading,$fields]) foreach ($fields as $key=>$field) {
        $value=$input[$key] ?? $old[$key] ?? '';
        $data[$key]=sanitize_textarea_field(is_scalar($value)?(string)$value:'');
    }
    $data['sku']=!empty($old['sku'])?$old['sku']:strtoupper(preg_replace('/[^A-Za-z0-9_-]/','',$data['sku']));
    if (!isset(yh_families()[$data['family']])) $data['family']='trigger-spray-bottles';
    if (!in_array($data['review'],['confirmed','pending'],true)) $data['review']='pending';
    if (!in_array($data['image_kind'],['illustration','photo','pending'],true)) $data['image_kind']='pending';
    $data['image_alt']=sanitize_text_field($input['image_alt'] ?? $old['image_alt'] ?? '');
    update_post_meta($id,'_yh_data',wp_slash($data));
    $others=get_posts(['post_type'=>'yh_product','post_status'=>'any','numberposts'=>-1,'exclude'=>[$id]]);
    $duplicate=false; foreach($others as $p) if ((yh_data($p->ID)['sku']??'')===$data['sku']) $duplicate=true;
    if (!$data['sku']||$duplicate||!trim(get_the_title($id))) {
        if($duplicate) { $data['sku']=''; update_post_meta($id,'_yh_data',$data); }
        $busy=true;
        wp_update_post(['ID'=>$id,'post_status'=>'draft']);
        $busy=false;
        set_transient('yh_notice_'.get_current_user_id(),'已保存草稿：请填写唯一型号与英文名称。',60); return;
    }
    yh_ensure_page($id);
},10);
function yh_ensure_page($id) {
    if (get_post_meta($id,'_yh_page',true)) return;
    $d=yh_data($id); if(empty($d['sku'])||empty($d['family'])) return;
    $parent=get_page_by_path('catalogue/'.$d['family']); if(!$parent) return;
    $path='catalogue/'.$d['family'].'/model-'.strtolower($d['sku']);
    $page=get_page_by_path($path);
    if ($page && get_page_template_slug($page->ID)!=='catalogue-page.php') return;
    if (!$page) {
        $pid=wp_insert_post(['post_type'=>'page','post_status'=>'publish','post_parent'=>$parent->ID,'post_name'=>'model-'.strtolower($d['sku']),
            'post_title'=>get_the_title($id),'page_template'=>'catalogue-page.php'],true);
        if(is_wp_error($pid)) return;
    } else $pid=$page->ID;
    update_post_meta($id,'_yh_page',$pid); update_post_meta($pid,'_yh_product',$id);
}
function yh_preview_url($id) {
    return wp_nonce_url(add_query_arg('yh_preview',$id,get_permalink((int)get_post_meta($id,'_yh_page',true))),'yh_preview_'.$id);
}
add_filter('preview_post_link',function($url,$post){return $post->post_type==='yh_product'&&get_post_meta($post->ID,'_yh_page',true)?yh_preview_url($post->ID):$url;},10,2);
function yh_preview_id() {
    $id=absint($_GET['yh_preview']??0);
    return $id&&current_user_can('edit_post',$id)&&wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce']??'')),'yh_preview_'.$id)?$id:0;
}
function yh_catalogue_data() {
    $posts=get_posts(['post_type'=>'yh_product','post_status'=>'publish','numberposts'=>-1,'orderby'=>'menu_order ID','order'=>'ASC']);
    if ($id=yh_preview_id()) { $posts=array_filter($posts,fn($p)=>$p->ID!==$id); $posts[]=get_post($id); }
    $items=[];
    foreach ($posts as $p) {
        if (!$p||$p->post_type!=='yh_product') continue;
        $d=yh_data($p->ID); if(empty($d['sku'])) continue; $specs=[];
        foreach (yh_fields() as [$heading,$fields]) foreach ($fields as $key=>[$label,$public]) if ($public&&!empty($d[$key])) $specs[$public]=$d[$key];
        $items[$d['sku']]=['id'=>$p->ID,'family'=>$d['family'],'name'=>$p->post_title,'description'=>wp_strip_all_tags($p->post_content),
            'specs'=>$specs,'image'=>has_post_thumbnail($p->ID),'image_kind'=>$d['image_kind']??'pending','data'=>$d];
    }
    return $items;
}
add_action('template_redirect',function(){
    $id=(int)get_post_meta(get_queried_object_id(),'_yh_product',true);
    if(!$id) return;
    if (yh_preview_id()===$id) { nocache_headers(); header('X-Robots-Tag: noindex, nofollow',true); return; }
    if(get_post_status($id)!=='publish') { global $wp_query; $wp_query->set_404(); status_header(404); nocache_headers(); include get_404_template(); exit; }
});
add_filter('pre_get_document_title',function($title){
    $id=(int)get_post_meta(get_queried_object_id(),'_yh_product',true);
    if(!$id || !is_page() || get_post_type($id)!=='yh_product') return $title;
    return esc_html(yh_product_search_text(get_post($id))['title']);
},20);
add_action('wp_head',function(){
    $id=(int)get_post_meta(get_queried_object_id(),'_yh_product',true); $d=$id && is_page()?yh_product_search_text(get_post($id)):[];
    if(!empty($d['description'])) echo '<meta name="description" content="'.esc_attr($d['description']).'">';
});
add_filter('manage_yh_product_posts_columns',function($c){return ['cb'=>$c['cb'],'yh_photo'=>'主图','title'=>'英文名称','yh_sku'=>'型号','yh_family'=>'系列','yh_review'=>'资料核实','yh_seo'=>'SEO','yh_missing'=>'待补资料','date'=>'日期'];});
add_action('manage_yh_product_posts_custom_column',function($col,$id){
    $d=yh_data($id);
    if($col==='yh_photo') echo get_the_post_thumbnail($id,[48,48]) ?: '缺图';
    if($col==='yh_review') echo ($d['review']??'')==='confirmed'?'已核实':'待核实';
    if($col==='yh_seo') {
        $label=yh_product_seo_status($d);
        printf('<a href="%s">%s</a>',esc_url(get_edit_post_link($id,'raw').'#yh-seo'),esc_html($label));
    }
    if($col==='yh_sku') echo esc_html($d['sku']??'待定');
    if($col==='yh_family') echo esc_html(yh_families()[$d['family']??'']??'待定');
    if($col==='yh_missing') echo esc_html(implode('、',yh_missing($id))?:'基础资料已填写');
},10,2);
add_filter('enter_title_here',fn($text,$post)=>$post->post_type==='yh_product'?'英文产品名称':$text,10,2);
add_filter('post_row_actions',function($actions,$post){
    if($post->post_type==='yh_product'&&current_user_can('edit_post',$post->ID)) {
        $actions['yh_copy']='<a href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=yh_copy_product&id='.$post->ID),'yh_copy_'.$post->ID)).'">复制为草稿</a>';
    }
    return $actions;
},10,2);
add_action('admin_post_yh_copy_product',function(){
    $id=absint($_GET['id']??0);
    if(get_post_type($id)!=='yh_product'||!current_user_can('edit_post',$id)||!current_user_can('edit_yh_products'))wp_die('无权限',403);
    check_admin_referer('yh_copy_'.$id); $post=get_post($id);
    $new=wp_insert_post(['post_type'=>'yh_product','post_status'=>'draft','post_title'=>$post->post_title.' (copy)','post_content'=>$post->post_content],true);
    if(is_wp_error($new))wp_die('无法创建草稿，请重试。');
    update_post_meta($new,'_yh_data',wp_slash(yh_product_copy_data($id)));
    if($image=get_post_thumbnail_id($id))set_post_thumbnail($new,$image);
    wp_safe_redirect(get_edit_post_link($new,'raw'));exit;
});
function yh_unavailable_pages() {
    $ids=[];
    foreach(get_posts(['post_type'=>'yh_product','post_status'=>['draft','pending','private','future','trash'],'numberposts'=>-1]) as $p) {
        if($page=(int)get_post_meta($p->ID,'_yh_page',true))$ids[]=$page;
    }
    return $ids;
}
add_filter('wp_sitemaps_posts_query_args',function($args,$type){if($type==='page')$args['post__not_in']=array_merge($args['post__not_in']??[],yh_unavailable_pages());return $args;},10,2);
add_action('pre_get_posts',function($query){if(!is_admin()&&$query->is_main_query()&&$query->is_search())$query->set('post__not_in',array_merge((array)$query->get('post__not_in'),yh_unavailable_pages()));});

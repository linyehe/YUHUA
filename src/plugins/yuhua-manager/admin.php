<?php
defined('ABSPATH') || exit;
function yh_defaults() {
    $slots = ['factory_1_alt'=>'Production equipment on the factory floor',
              'factory_2_alt'=>'Actual sorting and packing activity','factory_3_alt'=>'A closer view of the equipment'];
    foreach (range(1,8) as $i) {
        $slots["stat_{$i}_order"]=$i*10;
        if ($i>4) {
            $slots["stat_{$i}_label"]='';
            $slots["stat_{$i}_value"]='';
        }
    }
    return $slots + ['widget_enabled'=>'1','widget_name'=>'YUHUA Sales Team','widget_welcome'=>'Hi! How can we help with your order?','whatsapp'=>'8615730146343','email'=>'','notify_email'=>'','support'=>'English support · 09:00–18:00 Saudi time',
        'message'=>'Hello YUHUA, I am interested in your spray bottle sets for wholesale.',
        'hero_eyebrow'=>'YUHUA / SPRAY BOTTLE FACTORY','hero_line1'=>'Bottle sets for','hero_line2'=>'your next','hero_em'=>'order.',
        'hero_copy'=>'Spray bottle sets for packaging importers and wholesalers. Stock orders from one carton.',
        'hero_cta'=>'Get in touch','hero_image'=>0,'logo_image'=>0,'decoration_image'=>0,'featured'=>[],
        'factory_visible'=>'1','factory_title'=>'A Manufacturing Partner for Your Next Order',
        'factory_intro'=>'See bottle production, printing and packing in our workshop.',
        'factory_link'=>'/factory/', 'factory_1_image'=>0,'factory_2_image'=>0,'factory_3_image'=>0,
        'stat_1_value'=>'{families}', 'stat_1_label'=>'product families',
        'stat_2_value'=>'{models}', 'stat_2_label'=>'catalogue models',
        'stat_3_value'=>'1', 'stat_3_label'=>'carton for stock orders',
        'stat_4_value'=>'Middle East', 'stat_4_label'=>'export experience',
        'home_description'=>'Explore YUHUA spray bottle sets for packaging importers and wholesalers. Stock supply from one carton, fixed-spec color options and screen printing. Contact us for a quotation.'];
}
function yh_setting($key) { $o=(array)get_option('yh_settings',[]); return $o[$key]??(yh_defaults()[$key]??''); }
function yh_contact_url($message='') { return 'https://wa.me/'.yh_setting('whatsapp').'?text='.rawurlencode($message?:yh_setting('message')); }
function yh_public_contact() {
    $html='<div class="yh-contact-block"><p><a href="'.esc_url(yh_contact_url()).'" target="_blank" rel="noopener noreferrer">Chat on WhatsApp · +'.esc_html(yh_setting('whatsapp')).' ↗</a></p><p>'.esc_html(yh_setting('support')).'</p>';
    if (yh_setting('email')) $html.='<p>Email: <a href="mailto:'.esc_attr(yh_setting('email')).'">'.esc_html(yh_setting('email')).'</a></p>';
    return $html.'</div>';
}
add_shortcode('yuhua_contact','yh_public_contact');
add_action('admin_init',function(){
    register_setting('yh_settings_group','yh_settings',['sanitize_callback'=>function($input){
        $old=array_merge(yh_defaults(),(array)get_option('yh_settings',[]));
        if(!is_array($input)) return $old;
        foreach($input as $key=>$value) {
            if(!array_key_exists($key,$old)) continue;
            if($key==='featured') { $old[$key]=array_values(array_filter(array_map('absint',is_array($value)?$value:[]),fn($id)=>get_post_type($id)==='yh_product')); continue; }
            if(!is_scalar($value)) continue;
            if ($key==='factory_link') {
                $old[$key]=esc_url_raw(trim($value), ['https','http']);
                continue;
            }
            if(str_ends_with($key,'_image')) { $id=absint($value); if(!$id||wp_attachment_is_image($id)) $old[$key]=$id; continue; }
            if(in_array($key,['email','notify_email'])) { $value=trim($value); if($value===''||is_email($value)) $old[$key]=$value; else add_settings_error('yh_settings',$key,'邮箱格式不正确，已保留原值。'); continue; }
            if($key==='whatsapp') { $value=preg_replace('/\D/','',$value); if(preg_match('/^[1-9][0-9]{7,14}$/',$value)) $old[$key]=$value; else add_settings_error('yh_settings',$key,'WhatsApp 请填写包含国家区号的号码，已保留原值。'); continue; }
            $old[$key]=sanitize_textarea_field($value);
        }
        return $old;
    }]);
});
add_action('admin_menu',function(){
    add_menu_page('YUHUA 管理工作台','YUHUA 工作台','edit_yh_products','yh-workbench','yh_workbench','dashicons-store',2);
    add_submenu_page('yh-workbench','概览','概览','edit_yh_products','yh-workbench','yh_workbench');
    add_menu_page('AI 工作台', 'AI 工作台', yh_content_workbench_capability(), 'yh-content', 'yh_content_workbench', 'dashicons-lightbulb', 2.1);
    add_submenu_page('yh-workbench','页面管理','页面管理','manage_options','yh-pages','yh_pages');
    add_submenu_page('yh-workbench','首页设置','首页设置','manage_options','yh-home','yh_home_settings');
    add_submenu_page('yh-workbench','联系设置','联系设置','manage_options','yh-contact','yh_contact_settings');
    add_submenu_page('yh-workbench','系统维护','系统维护','manage_options','yh-system','yh_system');
    global $menu;
    foreach($menu as &$item) {
        if($item[2]==='edit.php') $item[0]='博客文章';
        if($item[2]==='upload.php') $item[0]='素材库';
        if($item[2]==='edit.php?post_type=page') $item[0]='全部 WP 页面';
    }
    // Daily view is per-user. Administrators can switch back to the complete WP menus.
    if(!get_user_meta(get_current_user_id(),'yh_full_menu',true)) foreach(['edit-comments.php','themes.php','plugins.php','tools.php','options-general.php','users.php'] as $slug) remove_menu_page($slug);
},99);
add_action('load-index.php',function(){if(current_user_can('edit_yh_products')&&!isset($_GET['yh_native'])) {wp_safe_redirect(admin_url('admin.php?page=yh-workbench'));exit;}});
add_action('admin_post_yh_toggle_menu',function(){
    if(!current_user_can('manage_options')) wp_die('无权限',403);
    check_admin_referer('yh_toggle_menu');
    update_user_meta(get_current_user_id(),'yh_full_menu',!get_user_meta(get_current_user_id(),'yh_full_menu',true));
    wp_safe_redirect(admin_url('admin.php?page=yh-system'));exit;
});
add_action('admin_enqueue_scripts',function(){
    wp_enqueue_style('yh-admin',plugins_url('admin.css',__FILE__),[],filemtime(__DIR__.'/admin.css'));
    if(str_starts_with(sanitize_key($_GET['page']??''),'yh-')) {wp_enqueue_media(); wp_enqueue_script('yh-admin',plugins_url('admin.js',__FILE__),['jquery'],filemtime(__DIR__.'/admin.js'),true);}
});
add_action('admin_notices',function(){
    if($message=get_transient('yh_notice_'.get_current_user_id())) {echo '<div class="notice notice-warning"><p>'.esc_html($message).'</p></div>'; delete_transient('yh_notice_'.get_current_user_id());}
});
function yh_admin_start($title, $entry = '') { echo '<div class="wrap yh-admin"><div class="yh-heading"><div class="yh-heading-main"><div><span>YUHUA · ENGLISH FIRST</span><h1>'.esc_html($title).'</h1></div>'.($entry ? '<a class="button button-primary" href="'.esc_url($entry).'">AI 获客工作流 →</a>' : '').'</div><a class="button" href="'.esc_url(home_url('/')).'" target="_blank" rel="noopener">查看英文网站 ↗</a></div>'; }
function yh_content_workbench_capability() {
    if (current_user_can('edit_yh_products')) return 'edit_yh_products';
    if (current_user_can('edit_posts')) return 'edit_posts';
    return 'yh_mcp_read_leads';
}
function yh_content_workbench() {
    if (!current_user_can(yh_content_workbench_capability())) {
        wp_die('你没有权限访问 AI 工作台。', '', ['response' => 403]);
    }

    yh_admin_start('AI 工作台');
    if (yh_acq_allow('read')) {
        echo '<section class="yh-card yh-flow"><a class="button button-primary" style="float:right" href="'.esc_url(yh_lead_page_url()).'">开始获客 →</a><h2>AI 获客工作流</h2>';
        yh_acq_navigation('');
        echo '</section>';
    }
    $sections = [
        'yh_product' => ['产品管理', '选择现有产品系列，填写型号和英文说明，在特色图片处上传产品主图。', '全部产品', '新增产品'],
        'post' => ['博客与新闻', '编写采购指南或工厂动态，上传文章封面，保存草稿后预览。', '全部文章', '撰写文章'],
    ];
    ?>
    <div class="yh-product-grid">
        <?php if (current_user_can('manage_options')) {
            echo '<section class="yh-card"><h2>AI 筛查设置</h2><a class="button" href="'.esc_url(yh_lead_page_url(['tab'=>'settings'])).'">管理搜索规则与模型</a></section>';
        }
        do_action('yh_content_workbench_cards'); ?>
        <?php foreach ($sections as $type => [$title, $description, $list_label, $new_label]) :
            $post_type = get_post_type_object($type);
            if (!$post_type || !current_user_can($post_type->cap->edit_posts)) continue;
            $query = $type === 'post' ? '' : '?post_type=' . $type;
            ?>
            <section class="yh-card">
                <h2><?php echo esc_html($title); ?></h2>
                <p><?php echo esc_html($description); ?></p>
                <p>
                    <?php if (current_user_can($post_type->cap->create_posts)) : ?>
                        <a class="button button-primary" href="<?php echo esc_url(admin_url('post-new.php' . $query)); ?>"><?php echo esc_html($new_label); ?></a>
                    <?php endif; ?>
                    <a class="button" href="<?php echo esc_url(admin_url('edit.php' . $query)); ?>"><?php echo esc_html($list_label); ?></a>
                </p>
            </section>
        <?php endforeach; ?>
    </div>
    </div>
    <?php
}
function yh_workbench() {
    yh_admin_start('管理工作台'); $counts=wp_count_posts('yh_product');
    $leads=get_posts(['post_type'=>'yh_inquiry','post_status'=>'private','numberposts'=>-1]); $pending=0;
    foreach($leads as $p) if(in_array(get_post_meta($p->ID,'_yh_status',true),['new','contacted','quoted','sample'],true)) $pending++;
    echo '<p>中文管理，英文发布。未知资料先留空；保存后预览，确认后发布。</p><div class="yh-cards">';
    foreach([['已发布产品',(int)$counts->publish],['产品草稿',(int)$counts->draft],['待跟进询盘',$pending]] as [$label,$n]) echo '<div class="yh-card"><span>'.esc_html($label).'</span><strong>'.(int)$n.'</strong></div>';
    echo '</div><div class="yh-actions">';
    foreach(['post-new.php?post_type=yh_product'=>'新增产品','edit.php?post_type=yh_product'=>'管理产品','admin.php?page=yh-home'=>'修改首页','admin.php?page=yh-pages'=>'编辑页面','post-new.php'=>'写博客','upload.php'=>'素材库','edit.php?post_type=yh_inquiry'=>'查看询盘','admin.php?page=yh-contact'=>'联系方式'] as $path=>$label) echo '<a class="button button-large" href="'.esc_url(admin_url($path)).'">'.esc_html($label).'</a>';
    echo '</div><h2>产品待补资料</h2><p>点击产品即可补充资料。未确认的信息保持留空。</p><div class="yh-product-grid">';
    foreach(get_posts(['post_type'=>'yh_product','post_status'=>['publish','draft','pending','private'],'numberposts'=>-1]) as $p) {
        $missing=yh_missing($p->ID); if(!$missing) continue;
        echo '<article class="yh-product-tile"><div class="yh-product-photo">'.(has_post_thumbnail($p->ID)?get_the_post_thumbnail($p->ID,'medium'):'<span>对应产品图待补</span>').'</div><div class="yh-product-info"><small>'.esc_html(yh_data($p->ID)['sku']??'待定型号').' · '.esc_html(['Portable & travel'=>'便携 / 旅行','Everyday spray bottles'=>'日常用途喷壶','Hand-pressure sprayers'=>'手压喷壶'][yh_data($p->ID)['scenario']]??'场景待确认').'</small><h3>'.esc_html($p->post_title).'</h3><p class="yh-pending">待补：'.esc_html(implode('、',$missing)).'</p><a class="button button-primary" href="'.esc_url(get_edit_post_link($p->ID)).'">编辑产品资料</a></div></article>';
    }
    echo '</div><h2>当前环境</h2><p>'.(wp_get_environment_type()==='local'?'本地开发：禁止搜索收录，邮件不会实际发送。真实邮件投递在上线前验证。':'请在系统维护检查备份、通知及索引设置。').'</p><p>WhatsApp 点击不等于询盘。普通账号聊天不会自动同步，请在询盘管理中按需补录。</p></div>';
}
function yh_pages() {
    yh_admin_start('页面管理');
    echo '<p>修改正文、图片后可使用 WordPress 的预览与更新。首页的动画布局保留，在“首页设置”修改首屏文案与主图。产品请从“产品管理”修改。</p><div class="yh-cards">';
    foreach(['about-us'=>'供应 / 关于我们','customization'=>'定制服务','factory'=>'工厂介绍','sustainability'=>'材料与环保','blog'=>'博客介绍','contact'=>'联系我们'] as $slug=>$label) {
        $p=get_page_by_path($slug); if(!$p)continue;
        echo '<div class="yh-card"><h2>'.esc_html($label).'</h2><a class="button" href="'.esc_url(get_edit_post_link($p->ID)).'">编辑正文</a> <a href="'.esc_url(get_permalink($p)).'" target="_blank">查看</a></div>';
    }
    echo '</div><p>博客文章选择 Buying Guides 分类后会出现在网站博客列表。联系页面里的 [yuhua_contact] 会读取统一联系方式，请保留该短代码。</p></div>';
}
function yh_settings_open($title) { yh_admin_start($title); settings_errors('yh_settings'); echo '<form method="post" action="options.php">'; settings_fields('yh_settings_group'); }
function yh_setting_field($key,$label,$rows=2) { echo '<label class="yh-setting">'.esc_html($label).'<textarea rows="'.(int)$rows.'" name="yh_settings['.esc_attr($key).']">'.esc_textarea(yh_setting($key)).'</textarea></label>'; }
function yh_image_field($key,$label) {
    $id=absint(yh_setting($key));
    echo '<div class="yh-setting yh-image-setting"><strong>'.esc_html($label).'</strong><input type="hidden" name="yh_settings['.esc_attr($key).']" value="'.$id.'"><div class="yh-image-preview">'.($id?wp_get_attachment_image($id,'medium'):'使用现有默认图片').'</div><button type="button" class="button yh-pick-image">从素材库选择</button> <button type="button" class="button yh-clear-image">恢复默认图片</button></div>';
}
function yh_home_settings() {
    yh_settings_open('首页与品牌设置');
    echo '<p>这些字段只替换内容，不修改现有动画、结构或样式。保存后查看英文首页。标题建议保持短句，避免挤压首屏。</p>';
    foreach(['hero_eyebrow'=>'首屏上方小标题','hero_line1'=>'主标题第 1 行','hero_line2'=>'主标题第 2 行','hero_em'=>'主标题第 2 行强调词','hero_copy'=>'首屏简介','hero_cta'=>'联系按钮文字','home_description'=>'首页搜索描述'] as $key=>$label) yh_setting_field($key,$label);
    yh_image_field('hero_image','首页主图'); yh_image_field('logo_image','品牌 Logo'); yh_image_field('decoration_image','产品宣传图（目录与动画）');
    echo '<h2>首页动画产品</h2><p>勾选希望出现在流动卡片中的产品。不选则使用全部已发布且有图片的产品。下架产品自动排除。</p><input type="hidden" name="yh_settings[featured][]" value="0">';
    foreach(get_posts(['post_type'=>'yh_product','numberposts'=>-1,'post_status'=>'publish']) as $p) echo '<label class="yh-check"><input type="checkbox" name="yh_settings[featured][]" value="'.$p->ID.'" '.checked(in_array($p->ID,(array)yh_setting('featured')),true,false).'>'.esc_html((yh_data($p->ID)['sku']??'').' · '.$p->post_title).'</label>';
    echo '<h2 id="factory-slots">工厂实力展示区</h2><input type="hidden" name="yh_settings[factory_visible]" value="0">';
    echo '<label><input type="checkbox" name="yh_settings[factory_visible]" value="1" '.checked(yh_setting('factory_visible'),'1',false).'>显示整个区块</label>';
    yh_setting_field('factory_title','区块标题',1);
    yh_setting_field('factory_intro','区块说明');
    echo '<p>按排序数字从小到大展示。留空数值或说明可隐藏卡片。{families} 自动统计产品系列，{models} 自动统计目录型号，也可直接填文字或数字。</p>';
    foreach (range(1,8) as $i) {
        $prefix="stat_{$i}_";
        echo '<fieldset style="margin:12px 0"><legend>卡片 '.(int)$i.'</legend>';
        foreach (['value'=>'展示值','label'=>'说明','order'=>'排序'] as $field=>$label) {
            $value=yh_setting($prefix.$field);
            if ($field==='order' && $value==='') $value=$i*10;
            echo '<label>'.esc_html($label).' <input type="'.($field==='order'?'number':'text').'" name="yh_settings['.$prefix.$field.']" value="'.esc_attr($value).'"></label> ';
        }
        echo '</fieldset>';
    }
    yh_setting_field('factory_link','图片跳转地址（留空取消跳转）',1);
    foreach (range(1,3) as $i) {
        yh_image_field("factory_{$i}_image","工厂展示图 {$i}");
        yh_setting_field("factory_{$i}_alt","图片 {$i} 说明（替代文本）",1);
    }
    submit_button('保存首页设置'); echo '</form></div>';
}
function yh_contact_settings() {
    yh_settings_open('联系设置');
    echo '<p>全站 WhatsApp 按钮和联系页面共同读取这里的设置。通知邮箱仅供内部使用，不公开；未设置时询盘仍保存到后台。</p>';
    foreach(['whatsapp'=>'WhatsApp 号码（国家区号 + 号码，仅数字）','email'=>'公开业务邮箱（未绑定可留空）','notify_email'=>'询盘通知邮箱（内部）','support'=>'英文接待时间说明','message'=>'WhatsApp 默认英文预填消息'] as $key=>$label) yh_setting_field($key,$label);
    yh_setting_field('widget_enabled','悬浮窗口：1 开启 / 0 关闭'); yh_setting_field('widget_name','悬浮窗口接待名称'); yh_setting_field('widget_welcome','悬浮窗口英文欢迎语'); submit_button('保存联系方式'); echo '</form></div>';
}
function yh_system() {
    yh_admin_start('系统维护');
    echo '<p>本区域由管理员使用。简洁菜单只改变显示，访问权限仍由 WordPress 校验。</p><div class="yh-actions">';
    foreach(['update-core.php'=>'系统更新','plugins.php'=>'插件','themes.php'=>'外观主题','users.php'=>'账号权限','site-health.php'=>'站点健康','options-general.php'=>'常规设置','index.php?yh_native=1'=>'原生仪表盘','export.php'=>'WordPress 内容导出'] as $path=>$label) echo '<a class="button" href="'.esc_url(admin_url($path)).'">'.esc_html($label).'</a>';
    echo '</div><p><a class="button" href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=yh_toggle_menu'),'yh_toggle_menu')).'">切换完整 / 简洁菜单</a></p></div>';
}

add_action('admin_menu',function(){
    global $submenu;
    if(empty($submenu['yh-workbench']))return;
    $order=array_flip(['yh-workbench','yh-content','edit.php?post_type=yh_product','yh-pages','yh-home','yh-contact','edit.php?post_type=yh_inquiry','yh-system']);
    usort($submenu['yh-workbench'],fn($a,$b)=>($order[$a[2]]??99)<=>($order[$b[2]]??99));
},110);

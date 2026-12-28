<?php
defined('ABSPATH') || exit;
function yh_lead_fields() {
    return ['contact'=>'联系方式（邮箱或 WhatsApp）','company'=>'公司','person'=>'联系人','buyer'=>'客户类型（人工确认）','country'=>'国家 / 地区',
        'destination'=>'收货目的地','sku'=>'产品型号','quantity'=>'数量及单位','request'=>'原始需求','source'=>'来源页面 / 渠道',
        'language'=>'沟通语言','owner'=>'跟进负责人','next'=>'下次跟进时间（请注明时区）','currency'=>'报价币种','price_unit'=>'报价计价单位',
        'validity'=>'报价有效期','quote'=>'报价编号 / 版本 / 内部备注'];
}
function yh_lead_statuses() {return ['new'=>'待回复','contacted'=>'已联系','quoted'=>'已报价','sample'=>'样品沟通','won'=>'已成交','closed'=>'已关闭'];}
add_action('init',function(){
    register_post_type('yh_inquiry',['labels'=>['name'=>'询盘与客户','singular_name'=>'询盘','add_new'=>'补录询盘','add_new_item'=>'补录 WhatsApp / 其他询盘','edit_item'=>'跟进询盘'],
        'public'=>false,'show_ui'=>true,'show_in_menu'=>'yh-workbench','supports'=>['title'],
        'capabilities'=>['edit_post'=>'manage_options','read_post'=>'manage_options','delete_post'=>'manage_options','edit_posts'=>'manage_options','edit_others_posts'=>'manage_options','publish_posts'=>'manage_options','read_private_posts'=>'manage_options','delete_posts'=>'manage_options','delete_private_posts'=>'manage_options','delete_published_posts'=>'manage_options','delete_others_posts'=>'manage_options','edit_private_posts'=>'manage_options','edit_published_posts'=>'manage_options','create_posts'=>'manage_options'],'map_meta_cap'=>false]);
});
add_filter('wp_insert_post_data',function($data){if($data['post_type']==='yh_inquiry'&&!in_array($data['post_status'],['trash','auto-draft'],true)) $data['post_status']='private';return $data;});
add_action('add_meta_boxes_yh_inquiry',function(){add_meta_box('yh-inquiry','询盘资料与跟进','yh_inquiry_editor','yh_inquiry','normal','high');});
function yh_inquiry_editor($post) {
    wp_nonce_field('yh_lead_save','yh_lead_nonce'); $d=(array)get_post_meta($post->ID,'_yh_lead',true);
    echo '<p>询盘仅管理员可见。WhatsApp 对话需人工补录；这里不会发送聊天消息。金额与成交结果由人工记录。</p><p>邮件通知状态：'.esc_html(get_post_meta($post->ID,'_yh_mail',true)?:'未通知').'</p><div class="yh-fields">';
    foreach(yh_lead_fields() as $key=>$label) echo '<label>'.esc_html($label).'<textarea name="yh_lead['.esc_attr($key).']" rows="'.($key==='request'?5:2).'">'.esc_textarea($d[$key]??'').'</textarea></label>';
    echo '<label>跟进状态<select name="yh_lead_status">';
    foreach(yh_lead_statuses() as $key=>$label) echo '<option value="'.esc_attr($key).'" '.selected(get_post_meta($post->ID,'_yh_status',true),$key,false).'>'.esc_html($label).'</option>';
    echo '</select></label><label>新增跟进记录<textarea name="yh_lead_note" rows="4" placeholder="记录本次沟通、下一步或未成交原因"></textarea></label></div><h3>跟进记录</h3><div class="yh-history">';
    foreach((array)get_post_meta($post->ID,'_yh_history',true) as $row) if(is_array($row)) echo esc_html(($row['time']??'').' UTC · '.($row['by']??'').' · '.($row['text']??''))."\n";
    echo '</div>';
    $key=get_post_meta($post->ID,'_yh_contact_key',true);
    if($key) {
        $others=get_posts(['post_type'=>'yh_inquiry','post_status'=>'private','numberposts'=>10,'exclude'=>[$post->ID],'meta_key'=>'_yh_contact_key','meta_value'=>$key]);
        if($others){ echo '<h3>相同联系方式的历史询盘</h3>'; foreach($others as $other) echo '<p><a href="'.esc_url(get_edit_post_link($other->ID)).'">'.esc_html($other->post_title).'</a></p>'; }
    }
    if($post->post_status!=='auto-draft') echo '<p><a class="button" href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=yh_retry_mail&id='.$post->ID),'yh_retry_'.$post->ID)).'">重试邮件通知</a>（本地仍拦截）</p>';
}
function yh_contact_key($contact) {return hash('sha256',is_email($contact)?strtolower(trim($contact)):preg_replace('/[^0-9a-z]/','',strtolower($contact)));}
function yh_history($id,$text) {
    $rows=(array)get_post_meta($id,'_yh_history',true); $rows[]=['time'=>gmdate('Y-m-d H:i:s'),'by'=>get_current_user_id()?:'website','text'=>$text];
    update_post_meta($id,'_yh_history',$rows);
}
add_action('save_post_yh_inquiry',function($id){
    if(wp_is_post_revision($id)||wp_is_post_autosave($id)||!current_user_can('manage_options'))return;
    if(!isset($_POST['yh_lead_nonce'])||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['yh_lead_nonce'])),'yh_lead_save'))return;
    $in=isset($_POST['yh_lead'])&&is_array($_POST['yh_lead'])?wp_unslash($_POST['yh_lead']):[]; $d=[];
    foreach(yh_lead_fields() as $key=>$label) $d[$key]=sanitize_textarea_field(is_scalar($in[$key]??'')?($in[$key]??''):'');
    if($d['contact'])update_post_meta($id,'_yh_contact_key',yh_contact_key($d['contact'])); else delete_post_meta($id,'_yh_contact_key');
    if(!get_post_meta($id,'_yh_original',true))update_post_meta($id,'_yh_original',$d);
    update_post_meta($id,'_yh_lead',$d);
    $status=sanitize_key($_POST['yh_lead_status']??'new'); if(!isset(yh_lead_statuses()[$status]))$status='new';
    if($status!==get_post_meta($id,'_yh_status',true)) yh_history($id,'状态：'.yh_lead_statuses()[$status]);
    update_post_meta($id,'_yh_status',$status);
    $note=sanitize_textarea_field(wp_unslash($_POST['yh_lead_note']??'')); if($note)yh_history($id,$note);
});
function yh_notify_inquiry($id) {
    if(wp_get_environment_type()==='local') {update_post_meta($id,'_yh_mail','本地已拦截，询盘已保存');return;}
    $to=yh_setting('notify_email');
    if(!$to){update_post_meta($id,'_yh_mail','未设置通知邮箱，询盘已保存');return;}
    $ok=wp_mail($to,'YUHUA inquiry #'.$id,"A new inquiry is saved. Sign in to view:\n".admin_url('post.php?post='.$id.'&action=edit'));
    update_post_meta($id,'_yh_mail',$ok?'已交给邮件服务（不代表已送达）':'通知失败，可重试；询盘已保存');
}
add_action('admin_post_yh_retry_mail',function(){
    if(!current_user_can('manage_options'))wp_die('无权限',403);$id=absint($_GET['id']??0);check_admin_referer('yh_retry_'.$id);
    if(get_post_type($id)!=='yh_inquiry')wp_die('无效询盘');yh_notify_inquiry($id);yh_history($id,'人工重试通知');wp_safe_redirect(get_edit_post_link($id,'raw'));exit;
});
function yh_inquiry_form() {
    $state=sanitize_key($_GET['inquiry']??'');
    if($state==='saved')return '<section class="yh-form"><h2>Thank you</h2><p>Your inquiry has been saved. Our team will review your request. You can also contact us on WhatsApp.</p></section>';
    ob_start(); ?>
    <section class="yh-form"><h2>Send a wholesale inquiry</h2><p>You can also chat directly on WhatsApp. Fields marked * are required.</p>
    <?php if($state==='error'): ?><p role="alert">We could not save your inquiry. Check your contact details and request, then try again or contact us on WhatsApp.</p><?php endif; ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="yh_lang" value="<?php echo esc_attr(yh_page_language()); ?>">
        <input type="hidden" name="action" value="yh_submit_inquiry"><?php wp_nonce_field('yh_inquiry','yh_nonce',false); ?>
        <input type="hidden" name="yh_token" value="<?php echo esc_attr(wp_generate_uuid4()); ?>">
        <input type="hidden" name="source" value="<?php echo esc_attr(home_url('/contact/')); ?>">
        <div class="yh-trap" aria-hidden="true"><label>Leave blank<input name="website" tabindex="-1" autocomplete="off"></label></div>
        <label>Email or WhatsApp *<input name="contact" required maxlength="150" autocomplete="email"></label>
        <label>Company (optional)<input name="company" maxlength="150" autocomplete="organization"></label>
        <label>Product model (optional)<input name="sku" maxlength="100" value="<?php echo esc_attr(sanitize_text_field(wp_unslash($_GET['model']??''))); ?>"></label>
        <label>Quantity and unit (optional)<input name="quantity" maxlength="100" placeholder="For example: 10 cartons"></label>
        <label>Destination (optional)<input name="destination" maxlength="200"></label>
        <label>Your request *<textarea name="request" required rows="5" maxlength="5000"></textarea></label>
        <p>Your contact details and request will be used to respond to this inquiry.</p>
        <button type="submit" class="pill">Send inquiry</button>
    </form></section>
    <?php return ob_get_clean();
}
add_shortcode('yuhua_inquiry','yh_inquiry_form');
add_action('wp_enqueue_scripts',function(){if(is_page('contact'))wp_enqueue_style('yh-form',plugins_url('form.css',__FILE__),[],filemtime(__DIR__.'/form.css'));});
add_action('template_redirect',function(){if(is_page('contact'))nocache_headers();});
function yh_submit_inquiry() {
    $redirect=function($state,$fresh=false){
        if(($_POST['action']??'')==='yh_widget_submit') {
            if($state!=='saved')wp_send_json_error(['message'=>'Please check your details or try again.'],400);
            $claim=get_option('yh_form_'.hash('sha256',sanitize_text_field(wp_unslash($_POST['yh_token']??''))));
            $d=(array)get_post_meta((int)($claim['id']??0),'_yh_lead',true);
            $message="Hello YUHUA, I have submitted a wholesale inquiry.\n";
            foreach(['sku'=>'Model','quantity'=>'Quantity','destination'=>'Destination','request'=>'Request','source'=>'Page'] as $key=>$label)if(!empty($d[$key]))$message.=$label.': '.$d[$key]."\n";
            wp_send_json_success(['url'=>yh_contact_url($message),'fresh'=>$fresh]);
        }
        $query = ['inquiry' => $state];
        if (in_array($_POST['yh_lang'] ?? '', ['ar', 'zh'], true)) $query['yh_lang'] = $_POST['yh_lang'];
        wp_safe_redirect(add_query_arg($query,home_url('/contact/')));exit;};
    if($_SERVER['REQUEST_METHOD']!=='POST'||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['yh_nonce']??'')),'yh_inquiry')||!empty($_POST['website']))$redirect('error');
    $token=sanitize_text_field(wp_unslash($_POST['yh_token']??''));if(!preg_match('/^[0-9a-f-]{36}$/',$token))$redirect('error');
    // Atomic token claim prevents concurrent duplicate submissions. Release on validation/storage failure.
    $token_key='yh_form_'.hash('sha256',$token);
    if(!add_option($token_key,['time'=>time(),'id'=>0],'','no')) {
        $claim=get_option($token_key);
        $redirect(!empty($claim['id'])&&get_post_type($claim['id'])==='yh_inquiry'?'saved':'error');
    }
    $fail=function()use($token_key,$redirect){delete_option($token_key);$redirect('error');};
    $data=[];foreach(['contact','person','company','sku','quantity','destination','request','source'] as $key){
        $v=$_POST[$key]??'';if(!is_scalar($v))$fail();$v=sanitize_textarea_field(wp_unslash($v));if(strlen($v)>15000)$fail();$data[$key]=$v;
    }
    $digits=preg_replace('/\D/','',$data['contact']);
    if((!is_email($data['contact'])&&!preg_match('/^\+?[0-9 ()-]+$/',$data['contact']))||(!is_email($data['contact'])&&(strlen($digits)<8||strlen($digits)>15))||!trim($data['request']))$fail();
    $rate='yh_rate_'.hash_hmac('sha256',$_SERVER['REMOTE_ADDR']??'',wp_salt());$count=(int)get_transient($rate);if($count>=10)$fail();
    if(($_POST['action']??'')==='yh_widget_submit') {
        $url=esc_url_raw($data['source']);
        $data['source']='Floating WhatsApp / '.(wp_parse_url($url,PHP_URL_HOST)===wp_parse_url(home_url(),PHP_URL_HOST)?(wp_parse_url($url,PHP_URL_PATH)?:'/'):'/');
    } else $data['source']='Website form /contact/';
    $data['language']='en';
    $id=wp_insert_post(['post_type'=>'yh_inquiry','post_status'=>'private','post_title'=>'Website inquiry · '.gmdate('Y-m-d H:i:s')],true);
    if(is_wp_error($id)||!$id)$fail();
    update_post_meta($id,'_yh_lead',$data);update_post_meta($id,'_yh_original',$data);update_post_meta($id,'_yh_status','new');
    update_post_meta($id,'_yh_contact_key',yh_contact_key($data['contact']));yh_history($id,'网站表单已保存');
    update_option($token_key,['time'=>time(),'id'=>$id],false);
    if (($_POST['action']??'')!=='yh_widget_submit') do_action('yh_inquiry_created');
    set_transient($rate,$count+1,HOUR_IN_SECONDS);yh_notify_inquiry($id);$redirect('saved',true);
}
add_action('admin_post_nopriv_yh_submit_inquiry','yh_submit_inquiry');add_action('admin_post_yh_submit_inquiry','yh_submit_inquiry');
add_action('init',function(){if(!wp_next_scheduled('yh_cleanup_tokens'))wp_schedule_event(time()+DAY_IN_SECONDS,'daily','yh_cleanup_tokens');});
add_action('yh_cleanup_tokens',function(){
    global $wpdb;
    foreach($wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",$wpdb->esc_like('yh_form_').'%')) as $name){
        $v=get_option($name);if(is_array($v)&&($v['time']??0)<time()-7*DAY_IN_SECONDS)delete_option($name);
    }
});
register_deactivation_hook(__DIR__.'/yuhua-manager.php',function(){wp_clear_scheduled_hook('yh_cleanup_tokens');});
add_filter('manage_yh_inquiry_posts_columns',fn($c)=>['cb'=>$c['cb'],'title'=>'询盘','yh_contact'=>'联系 / 公司','yh_state'=>'跟进状态','yh_next'=>'下次跟进','date'=>'收到时间']);
add_action('manage_yh_inquiry_posts_custom_column',function($col,$id){$d=(array)get_post_meta($id,'_yh_lead',true);
    if($col==='yh_contact')echo esc_html(($d['contact']??'').' / '.($d['company']??''));
    if($col==='yh_state')echo esc_html(yh_lead_statuses()[get_post_meta($id,'_yh_status',true)]??'待回复');
    if($col==='yh_next')echo esc_html($d['next']??'待安排');
},10,2);
add_action('restrict_manage_posts',function($type){if($type==='yh_inquiry'&&current_user_can('manage_options'))echo '<a class="button" href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=yh_export_inquiries'),'yh_export')).'">导出全部询盘 CSV</a>';});
add_action('admin_post_yh_export_inquiries',function(){
    if(!current_user_can('manage_options'))wp_die('无权限',403);check_admin_referer('yh_export');nocache_headers();
    header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="yuhua-inquiries.csv"');
    $fp=fopen('php://output','w');fwrite($fp,"\xEF\xBB\xBF");fputcsv($fp,array_merge(['ID','状态','创建时间'],array_values(yh_lead_fields())));
    foreach(get_posts(['post_type'=>'yh_inquiry','post_status'=>'private','numberposts'=>-1]) as $p){
        $d=(array)get_post_meta($p->ID,'_yh_lead',true);$row=[$p->ID,get_post_meta($p->ID,'_yh_status',true),$p->post_date_gmt];
        foreach(yh_lead_fields() as $key=>$label)$row[]=$d[$key]??'';
        $row=array_map(fn($v)=>preg_match('/^[\s]*[=+@-]/u',(string)$v)?"'".$v:$v,$row);fputcsv($fp,$row);
    }fclose($fp);exit;
});

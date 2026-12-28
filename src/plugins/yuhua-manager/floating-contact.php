<?php
defined('ABSPATH') || exit;
function yh_widget_enabled(){return yh_setting('widget_enabled')!=='0';}
add_action('wp_enqueue_scripts',function(){
    if(!yh_widget_enabled())return;
    wp_enqueue_style('yh-widget',plugins_url('floating-contact.css',__FILE__),[],filemtime(__DIR__.'/floating-contact.css'));
    wp_enqueue_script('yh-widget',plugins_url('floating-contact.js',__FILE__),[],filemtime(__DIR__.'/floating-contact.js'),true);
});
add_action('wp_footer',function(){
    if(!yh_widget_enabled())return;
    $id=(int)get_post_meta(get_queried_object_id(),'_yh_product',true);$d=$id?yh_data($id):[];
    $source=is_singular()?get_permalink():home_url('/');$sku=$d['sku']??'';
    $message='Hello YUHUA, I would like to discuss '.($sku?'model '.$sku:'a wholesale order').'. '.$source;
    ?>
    <aside id="yh-wa" data-endpoint="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-source="<?php echo esc_url($source); ?>" data-sku="<?php echo esc_attr($sku); ?>">
      <button class="yh-wa-launch" aria-expanded="false" aria-controls="yh-wa-panel" aria-label="Contact YUHUA on WhatsApp">WhatsApp ↗</button>
      <section id="yh-wa-panel" hidden role="dialog" aria-modal="false" aria-labelledby="yh-wa-title" data-lenis-prevent>
        <header><div><strong id="yh-wa-title"><?php echo esc_html(yh_setting('widget_name')?:'YUHUA Sales Team'); ?></strong><p><?php echo esc_html(yh_setting('widget_welcome')?:'Hi! How can we help with your order?'); ?></p></div><button type="button" class="yh-wa-close" aria-label="Close contact window">×</button></header>
        <div class="yh-wa-body"><p class="yh-wa-hours"><?php echo esc_html(yh_setting('support')); ?></p>
        <a class="yh-wa-direct" href="<?php echo esc_url(yh_contact_url($message)); ?>" target="_blank" rel="noopener noreferrer">Chat directly on WhatsApp ↗</a>
        <p>Or save your inquiry before opening WhatsApp.</p>
        <form>
          <label>Email or WhatsApp *<input name="contact" required maxlength="150" autocomplete="email"></label>
          <label>Name<input name="person" maxlength="100" autocomplete="name"></label>
          <label>Company<input name="company" maxlength="150" autocomplete="organization"></label>
          <label>Product model<input name="sku" maxlength="100" value="<?php echo esc_attr($sku); ?>"></label>
          <label>Quantity and unit<input name="quantity" maxlength="100" placeholder="For example: 10 cartons"></label>
          <label>Destination<input name="destination" maxlength="200"></label>
          <label>Your request *<textarea name="request" required maxlength="2000" rows="3"></textarea></label>
          <div class="yh-wa-trap" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off" aria-label="Leave blank"></div>
          <p class="yh-wa-privacy">Your details will be saved so our team can respond. WhatsApp opens with a draft message for you to send.</p>
          <button type="submit" class="yh-wa-submit">Save inquiry & open WhatsApp</button>
          <p class="yh-wa-status" role="status" aria-live="polite"></p>
          <a class="yh-wa-continue" hidden target="_blank" rel="noopener noreferrer">Continue to WhatsApp ↗</a>
        </form></div>
      </section>
    </aside>
    <?php
});
function yh_widget_init(){nocache_headers();wp_send_json_success(['nonce'=>wp_create_nonce('yh_inquiry'),'token'=>wp_generate_uuid4()]);}
add_action('wp_ajax_yh_widget_init','yh_widget_init');add_action('wp_ajax_nopriv_yh_widget_init','yh_widget_init');
add_action('wp_ajax_yh_widget_submit','yh_submit_inquiry');add_action('wp_ajax_nopriv_yh_widget_submit','yh_submit_inquiry');

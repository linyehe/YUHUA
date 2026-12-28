<footer class="site-footer" id="contact">
    <div class="footer-main"><p>Let’s talk about<br>your <em>next order.</em></p><a class="pill" href="<?php echo esc_url(yuhua_whatsapp()); ?>" target="_blank" rel="noopener noreferrer">Chat on WhatsApp <span aria-hidden="true">↗</span></a></div>
    <div class="footer-bottom"><a class="wordmark" href="<?php echo esc_url(home_url('/')); ?>"><?php echo yuhua_mark(); ?></a><span>© <?php echo esc_html(wp_date('Y')); ?> YUHUA. Spray bottle factory.</span><span><?php echo esc_html(yuhua_home_text('support','English support · 09:00–18:00 Saudi time')); ?></span><a href="<?php echo esc_url(home_url('/#top')); ?>">Back to top ↑</a></div>
</footer>
<script type="application/json" id="yuhua-assets"><?php echo wp_json_encode(array_merge(yuhua_reference_assets(), ['products' => yuhua_animation_images()]), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php wp_footer(); ?>
</body>
</html>

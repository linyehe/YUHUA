jQuery(function ($) {
  $('.yh-pick-image').on('click', function () {
    const root = $(this).closest('.yh-image-setting');
    const picker = wp.media({ title: '选择图片', button: { text: '使用这张图片' }, library: { type: 'image' }, multiple: false });
    picker.on('select', function () {
      const item = picker.state().get('selection').first().toJSON();
      root.find('input[type=hidden]').val(item.id);
      root.find('.yh-image-preview').empty().append($('<img>', { src: item.sizes?.medium?.url || item.url, alt: item.alt || '' }));
    });
    picker.open();
  });
  $('.yh-clear-image').on('click', function () {
    const root = $(this).closest('.yh-image-setting');
    root.find('input[type=hidden]').val(0);
    root.find('.yh-image-preview').text('使用现有默认图片');
  });
});

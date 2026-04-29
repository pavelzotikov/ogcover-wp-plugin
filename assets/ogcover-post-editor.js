/* global jQuery, ajaxurl, ogcoverEditor */
jQuery(document).ready(function ($) {
    var cfg = window.ogcoverEditor;

    $(document).on('click', '#ogcover_generate_btn', function (e) {
        e.preventDefault();
        var btn = $(this);
        var postId = $('#post_ID').val();

        btn.prop('disabled', true).text(cfg.i18n.generating);

        $.ajax({
            url: ajaxurl,
            method: 'POST',
            data: {
                action: 'ogcover_generate_single',
                post_id: postId,
                _ajax_nonce: cfg.nonce
            },
            success: function (response) {
                btn.prop('disabled', false).text(cfg.i18n.updateCover);
                if (response.success) {
                    $('#ogcover_preview_container').html('<img src="' + response.data.url + '" style="width: 100%; border: 1px solid #ddd; border-radius: 4px;" />');
                    $('#ogcover_status_text').html('<span style="color: #22c55e;">&#10003; ' + cfg.i18n.updatedNow + '</span>');
                } else {
                    $('#ogcover_status_text').html('<span style="color: #ef4444;">&#10005; ' + response.data + '</span>');
                }
            }
        });
    });
});

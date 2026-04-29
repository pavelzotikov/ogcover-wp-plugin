/* global jQuery, ajaxurl, ogcoverBulkSync */
jQuery(document).ready(function ($) {
    var totalPosts = 0;
    var processedCount = 0;
    var postIds = [];
    var isSyncing = false;
    var cfg = window.ogcoverBulkSync;

    $('#ogcover_start_sync').on('click', function () {
        if (isSyncing) return;
        $(this).hide();
        $('#ogcover_confirm_area').fadeIn();
    });

    $('#ogcover_confirm_no').on('click', function () {
        $('#ogcover_confirm_area').hide();
        $('#ogcover_start_sync').fadeIn();
    });

    $('#ogcover_confirm_yes').on('click', function () {
        $('#ogcover_confirm_area').hide();
        $('#ogcover_start_sync').show().prop('disabled', true).text(cfg.i18n.fetchingPosts);

        isSyncing = true;

        $.ajax({
            url: ajaxurl,
            data: {
                action: 'ogcover_bulk_sync',
                phase: 'init',
                _ajax_nonce: cfg.nonce
            },
            success: function (response) {
                if (response.success) {
                    postIds = response.data.ids;
                    totalPosts = postIds.length;
                    $('#og_progress_container').fadeIn();
                    $('#ogcover_start_sync').text(cfg.i18n.processing);
                    processNext();
                }
            }
        });
    });

    function processNext() {
        if (postIds.length === 0) {
            $('#og_sync_status').text(cfg.i18n.done);
            $('#ogcover_start_sync').text(cfg.i18n.syncComplete);
            return;
        }

        var postId = postIds.shift();
        processedCount++;
        var progress = (processedCount / totalPosts) * 100;

        $('#og_progress_bar').css('width', progress + '%');
        $('#og_sync_status').text(cfg.i18n.processingPost + ' ' + processedCount + ' ' + cfg.i18n.of + ' ' + totalPosts);

        $.ajax({
            url: ajaxurl,
            method: 'POST',
            data: {
                action: 'ogcover_bulk_sync',
                phase: 'process',
                post_id: postId,
                _ajax_nonce: cfg.nonce
            },
            success: function () {
                setTimeout(processNext, 200);
            },
            error: function () {
                setTimeout(processNext, 500);
            }
        });
    }
});

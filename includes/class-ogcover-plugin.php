<?php

if (!defined('ABSPATH')) {
    exit;
}

class OgCoverPlugin
{
    private const VERSION = '1.0.1';

    /** Post types that receive OG generation (same template as blog posts). */
    private const SUPPORTED_TYPES = ['post', 'page'];
    private $api_url = 'https://ogcover.io/api/generate';
    private $update_url = 'https://ogcover.io/api/plugin/check';
    private $plugin_slug = 'ogcover-wp-plugin/ogcover.php';

    public function __construct()
    {
        add_action('admin_menu', [$this, 'add_settings_page']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_notices', [$this, 'maybe_show_quota_notice']);

        add_action('save_post', [$this, 'generate_og_image_on_save'], 10, 3);
        add_action('wp_head', [$this, 'inject_og_tags'], 1);
        add_action('add_meta_boxes', [$this, 'add_status_meta_box']);
        add_action('wp_ajax_ogcover_bulk_sync', [$this, 'ajax_bulk_sync']);
        add_action('wp_ajax_ogcover_generate_single', [$this, 'ajax_generate_single']);

        add_filter('site_transient_update_plugins', [$this, 'push_update']);
        add_filter('plugins_api', [$this, 'plugin_info'], 20, 3);
    }

    public function add_settings_page()
    {
        add_options_page(
            'ogCover Settings',
            'ogCover',
            'manage_options',
            'ogcover-settings',
            [$this, 'render_settings_page']
        );
    }

    public function register_settings()
    {
        register_setting('ogcover_options', 'ogcover_api_key');
        register_setting('ogcover_options', 'ogcover_template_id');
        register_setting('ogcover_options', 'ogcover_page_template_id');
        register_setting('ogcover_options', 'ogcover_homepage_template_id');
        register_setting('ogcover_options', 'ogcover_homepage_image_url');
        register_setting('ogcover_options', 'ogcover_auto_update', ['default' => '1']);

        add_action('update_option_ogcover_homepage_template_id', [$this, 'trigger_homepage_regen'], 10, 2);
    }

    public function maybe_show_quota_notice()
    {
        if (!get_transient('ogcover_quota_exceeded')) {
            return;
        }
        $msg = $this->__('ogCover: Quota exceeded. Please upgrade your plan in the dashboard.', 'ogCover: Лимит генераций исчерпан. Пожалуйста, обновите тариф в личном кабинете.');
        echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html($msg) . ' <a href="https://ogcover.io/dashboard/billing" target="_blank">' . esc_html($this->__('Upgrade', 'Обновить')) . '</a></p></div>';
        delete_transient('ogcover_quota_exceeded');
    }

    private function __($text_en, $text_ru = null)
    {
        $locale = get_user_locale();
        $is_ru = (strpos($locale, 'ru') !== false);
        return ($is_ru && $text_ru) ? $text_ru : $text_en;
    }

    public function render_settings_page()
    {
        $placeholders = [
            'title' => $this->__('Post Title', 'Заголовок поста'),
            'author' => $this->__('Author Name', 'Имя автора'),
            'excerpt' => $this->__('Post Excerpt / Description', 'Краткое описание (Excerpt)'),
            'date' => $this->__('Publication Date (d.m.Y)', 'Дата публикации (дд.мм.гггг)'),
            'category' => $this->__('Primary Category', 'Основная категория'),
            'tag' => $this->__('First Tag', 'Первый тег'),
            'reading_time' => $this->__('Reading Time (e.g. 5 min read)', 'Время чтения (напр. 5 мин чтения)'),
            'source' => $this->__('Site Name', 'Название сайта'),
            'tagline' => $this->__('Site Tagline', 'Слоган сайта'),
            'bg_image' => $this->__('Featured Image URL', 'Ссылка на изображение поста'),
        ];
?>
<div class="wrap ogcover-settings">
    <style>
        .ogcover-settings h1 {
            font-weight: 800;
            letter-spacing: -0.02em;
            color: #111;
        }

        .ogcover-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 2rem;
            margin-top: 2rem;
            max-width: 800px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }

        .og_input_text {
            width: 100%;
            max-width: 400px;
            padding: 8px;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            box-sizing: border-box;
        }

        .og_badge {
            background: #eff6ff;
            color: #2563eb;
            padding: 2px 8px;
            border-radius: 4px;
            font-size: 0.75rem;
            font-family: monospace;
        }

        .og_table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1rem;
        }

        .og_table th {
            text-align: left;
            padding: 12px;
            border-bottom: 2px solid #f1f5f9;
            color: #64748b;
            font-size: 0.85rem;
        }

        .og_table td {
            padding: 12px;
            border-bottom: 1px solid #f1f5f9;
            font-size: 0.9rem;
        }

        .og_preview_img {
            max-width: 100%;
            border-radius: 4px;
            border: 1px solid #e2e8f0;
            margin-top: 10px;
        }

        .og_progress_container {
            display: none;
            margin-top: 20px;
            background: #f1f5f9;
            border-radius: 8px;
            overflow: hidden;
            height: 12px;
        }

        .og_progress_bar {
            background: #2563eb;
            width: 0%;
            height: 100%;
            transition: width 0.3s ease;
        }

        .og_sync_status {
            margin-top: 10px;
            font-size: 0.85rem;
            color: #64748b;
        }

        .og_btn_sync {
            background: #fff !important;
            border-color: #cbd5e1 !important;
            color: #334155 !important;
        }

        .og_btn_sync:hover {
            background: #f8fafc !important;
        }
    </style>

    <h1>ogCover <span style="color: #2563eb;">Engine</span>
        <?php echo $this->__('Integration', 'Интеграция'); ?>
    </h1>
    <p>
        <?php echo $this->__('Configure your connection to the dynamic image engine.', 'Настройте подключение к системе генерации динамических изображений.'); ?>
    </p>

    <form method="post" action="options.php">
        <?php settings_fields('ogcover_options'); ?>

        <div class="ogcover-card">
            <h2>
                <?php echo $this->__('Connection Settings', 'Настройки подключения'); ?>
            </h2>
            <table class="form-table">
                <tr valign="top">
                    <th scope="row">
                        <?php echo $this->__('API Key', 'API Ключ'); ?>
                    </th>
                    <td>
                        <input type="password" name="ogcover_api_key" placeholder="og_xxxx..." class="og_input_text"
                            value="<?php echo esc_attr(get_option('ogcover_api_key')); ?>" />
                        <p class="description">
                            <?php echo $this->__('Found in', 'Можно найти в'); ?> <a
                                href="https://ogcover.io/dashboard/keys" target="_blank">ogCover Dashboard &rarr;</a>
                        </p>
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row">
                        <?php echo $this->__('Template ID', 'ID Шаблона'); ?>
                    </th>
                    <td>
                        <input type="text" name="ogcover_template_id" placeholder="cmm16g6kh..." class="og_input_text"
                            value="<?php echo esc_attr(get_option('ogcover_template_id')); ?>" />
                        <p class="description">
                            <?php echo $this->__('Default template for blog posts. Also used for static pages if “Page Template ID” below is empty.', 'Шаблон по умолчанию для записей блога. Для страниц используется, если ниже не задан отдельный ID шаблона для страниц.'); ?>
                        </p>
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row">
                        <?php echo $this->__('Page Template ID', 'ID шаблона для страниц'); ?>
                    </th>
                    <td>
                        <input type="text" name="ogcover_page_template_id" placeholder="cmm16g6kh..." class="og_input_text"
                            value="<?php echo esc_attr(get_option('ogcover_page_template_id')); ?>" />
                        <p class="description">
                            <?php echo $this->__('Optional. If set, used only for WordPress static pages (`page`). If empty, pages use the same template as posts.', 'Необязательно. Если указано — только для статических страниц WordPress (тип «Страница»). Если пусто — для страниц берётся тот же шаблон, что и для записей.'); ?>
                        </p>
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row">
                        <?php echo $this->__('Auto Update', 'Автообновление'); ?>
                    </th>
                    <td>
                        <label>
                            <input type="checkbox" name="ogcover_auto_update" value="1" <?php checked('1',
                                get_option('ogcover_auto_update', '1')); ?> />
                            <?php echo $this->__('Update cover automatically on post save if data changed.', 'Автоматически обновлять обложку при сохранении поста, если данные изменились.'); ?>
                        </label>
                    </td>
                </tr>
            </table>
        </div>

        <div class="ogcover-card">
            <h2>
                <?php echo $this->__('Homepage Cover', 'Обложка главной страницы'); ?>
            </h2>
            <table class="form-table">
                <tr valign="top">
                    <th scope="row">
                        <?php echo $this->__('Home Template ID', 'ID Шаблона Главной'); ?>
                    </th>
                    <td>
                        <input type="text" name="ogcover_homepage_template_id" placeholder="cmm16g6kh..."
                            class="og_input_text"
                            value="<?php echo esc_attr(get_option('ogcover_homepage_template_id')); ?>" />
                        <p class="description">
                            <?php echo $this->__('Leave empty to use a site-wide default.', 'Оставьте пустым, если не хотите отдельную обложку для главной.'); ?>
                        </p>
                    </td>
                </tr>
                <?php if ($home_img = get_option('ogcover_homepage_image_url')): ?>
                <tr>
                    <th scope="row">
                        <?php echo $this->__('Current Home Preview', 'Текущий предпросмотр'); ?>
                    </th>
                    <td><img src="<?php echo esc_url($home_img); ?>" class="og_preview_img" style="max-width: 300px;" />
                    </td>
                </tr>
                <?php endif; ?>
            </table>
        </div>

        <div class="ogcover-card" style="margin-top: 1.5rem;">
            <h2>
                <?php echo $this->__('Available Variables', 'Доступные переменные'); ?>
            </h2>
            <p class="description">
                <?php echo $this->__('Use these names in your ogCover templates to automatically pull WordPress data.', 'Используйте эти имена в шаблонах ogCover, чтобы автоматически подставлять данные из WordPress.'); ?>
            </p>

            <table class="og_table">
                <thead>
                    <tr>
                        <th style="width: 30%;">
                            <?php echo $this->__('Variable', 'Переменная'); ?>
                        </th>
                        <th>
                            <?php echo $this->__('Source Description', 'Описание источника'); ?>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($placeholders as $key => $desc): ?>
                    <tr>
                        <td><span class="og_badge">
                                <?php echo '{{' . esc_html($key) . '}}'; ?>
                            </span></td>
                        <td>
                            <?php echo $desc; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php submit_button($this->__('Save Settings', 'Сохранить настройки')); ?>
    </form>

    <div class="ogcover-card" style="margin-top: 3rem; border-style: dashed; opacity: 0.8;">
        <h2>
            <?php echo $this->__('Advanced: Bulk Synchronization', 'Продвинутое: Массовая синхронизация'); ?>
        </h2>
        <p class="description">
            <?php echo $this->__('Generate covers for all existing posts at once. This may take a while.', 'Создать обложки для всех существующих постов разом. Это может занять некоторое время.'); ?>
        </p>

        <div id="og_sync_controls">
            <button type="button" id="ogcover_start_sync" class="button og_btn_sync">
                <?php echo $this->__('Start Bulk Migration', 'Запустить массовую миграцию'); ?>
            </button>
            <div id="ogcover_confirm_area"
                style="display:none; margin-top: 15px; padding: 15px; background: #f0f7ff; border: 1px solid #d1e7ff; border-radius: 6px;">
                <p style="margin: 0 0 12px 0; font-weight: 600; color: #1e293b;">
                    <?php echo $this->__('Proceed with generation for all posts?', 'Запустить генерацию для всех постов?'); ?>
                </p>
                <button type="button" id="ogcover_confirm_yes" class="button button-primary"
                    style="background: #2563eb; border-color: #2563eb;">
                    <?php echo $this->__('Yes, Start Migration', 'Да, запустить миграцию'); ?>
                </button>
                <button type="button" id="ogcover_confirm_no" class="button" style="margin-left: 8px;">
                    <?php echo $this->__('Cancel', 'Отмена'); ?>
                </button>
            </div>
        </div>

        <div class="og_progress_container" id="og_progress_container">
            <div class="og_progress_bar" id="og_progress_bar"></div>
        </div>
        <div class="og_sync_status" id="og_sync_status"></div>

        <script>
            jQuery(document).ready(function ($) {
                var totalPosts = 0;
                var processedCount = 0;
                var postIds = [];
                var isSyncing = false;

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
                    $('#ogcover_start_sync').show().prop('disabled', true).text('<?php echo $this->__('Fetching post list...', 'Получение списка постов...'); ?>');

                    isSyncing = true;

                    $.ajax({
                        url: ajaxurl,
                        data: {
                            action: 'ogcover_bulk_sync',
                            phase: 'init',
                            _ajax_nonce: '<?php echo wp_create_nonce('ogcover_sync'); ?>'
                        },
                        success: function (response) {
                            if (response.success) {
                                postIds = response.data.ids;
                                totalPosts = postIds.length;
                                $('#og_progress_container').fadeIn();
                                $('#ogcover_start_sync').text('<?php echo $this->__('Processing...', 'В процессе...'); ?>');
                                processNext();
                            }
                        }
                    });
                });

                function processNext() {
                    if (postIds.length === 0) {
                        $('#og_sync_status').text('<?php echo $this->__('Done! All covers generated.', 'Готово! Все обложки созданы.'); ?>');
                        $('#ogcover_start_sync').text('<?php echo $this->__('Sync Complete', 'Синхронизация завершена'); ?>');
                        return;
                    }

                    var postId = postIds.shift();
                    processedCount++;
                    var progress = (processedCount / totalPosts) * 100;

                    $('#og_progress_bar').css('width', progress + '%');
                    $('#og_sync_status').text('<?php echo $this->__('Processing post', 'Обработка поста'); ?> ' + processedCount + ' <?php echo $this->__('of', 'из'); ?> ' + totalPosts);

                    $.ajax({
                        url: ajaxurl,
                        method: 'POST',
                        data: {
                            action: 'ogcover_bulk_sync',
                            phase: 'process',
                            post_id: postId,
                            _ajax_nonce: '<?php echo wp_create_nonce('ogcover_sync'); ?>'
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
        </script>
    </div>
</div>
<?php
    }

    /**
     * @param WP_Post $post
     */
    private function is_supported_post_type($post)
    {
        return $post && in_array($post->post_type, self::SUPPORTED_TYPES, true);
    }

    public function generate_og_image_on_save($post_id, $post, $update)
    {
        if (!$this->is_supported_post_type($post)) {
            return;
        }
        $is_ajax = defined('DOING_AJAX') && DOING_AJAX;
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if ($post->post_status === 'auto-draft') {
            if ($is_ajax) {
                return 'Error: ' . $this->__('Please save as draft first, then generate the cover.', 'Сначала сохраните как черновик, затем сгенерируйте обложку.');
            }
            return;
        }

        $auto_update = get_option('ogcover_auto_update', '1') === '1';

        if (!$auto_update && !$is_ajax) {
            return;
        }

        $api_key = get_option('ogcover_api_key');
        if (empty($api_key)) {
            return;
        }

        $default_template = get_option('ogcover_template_id');
        $page_template = get_option('ogcover_page_template_id');
        if ($post->post_type === 'page') {
            $template_id = !empty($page_template) ? $page_template : $default_template;
        } else {
            $template_id = $default_template;
        }
        if (empty($template_id)) {
            return;
        }

        $cats = get_the_category($post_id);
        $tags = get_the_tags($post_id);

        $word_count = str_word_count(wp_strip_all_tags($post->post_content));
        $minutes = ceil($word_count / 200);
        if ($minutes < 1) {
            $minutes = 1;
        }

        $content_image = '';
        if (preg_match('/<img[^>]+src=["\']([^"\']+)["\']/', $post->post_content, $matches)) {
            $content_image = $matches[1];
        }

        $final_variables = [
            'title' => substr($post->post_title, 0, 80),
            'excerpt' => substr($post->post_excerpt ?: wp_strip_all_tags($post->post_content), 0, 160),
            'author' => get_the_author_meta('display_name', $post->post_author),
            'date' => get_the_date('d.m.Y', $post_id),
            'category' => !empty($cats) ? $cats[0]->name : $this->__('N/A', 'Нет'),
            'tag' => !empty($tags) ? $tags[0]->name : '',
            'reading_time' => sprintf($this->__('%d min read', '%d мин чтения'), $minutes),
            'source' => get_bloginfo('name'),
            'tagline' => get_bloginfo('description'),
            'bg_image' => $content_image ?: (get_the_post_thumbnail_url($post_id, 'full') ?: (site_icon_url(512) ?: '')),
        ];

        $current_hash = md5(wp_json_encode($final_variables) . $template_id);
        $last_hash = get_post_meta($post_id, '_ogcover_hash', true);

        if ($current_hash === $last_hash && !$is_ajax) {
            return;
        }

        $payload = [
            'template_id' => $template_id,
            'variables' => $final_variables
        ];

        $response = wp_remote_post($this->api_url, [
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type' => 'application/json'
            ],
            'body' => wp_json_encode($payload),
            'timeout' => 15
        ]);

        if (is_wp_error($response)) {
            return 'Error: ' . $response->get_error_message();
        }

        $code = wp_remote_retrieve_response_code($response);
        $type = wp_remote_retrieve_header($response, 'content-type');

        if ($code !== 200) {
            $err_body = wp_remote_retrieve_body($response);
            $err_json = json_decode($err_body);
            $msg = isset($err_json->error) ? $err_json->error : 'HTTP ' . $code;
            if ($code === 402 && isset($err_json->error) && $err_json->error === 'Quota exceeded') {
                $msg = $this->__('Quota exceeded. Please upgrade your plan in the ogCover dashboard.', 'Лимит генераций в ogCover исчерпан. Пожалуйста, обновите тариф в личном кабинете.');
                set_transient('ogcover_quota_exceeded', 1, 3600);
            }
            return 'Error: ' . $msg;
        }

        if (strpos($type, 'image/') === false) {
            return 'Error: Invalid response format (' . $type . ')';
        }

        $image_raw = wp_remote_retrieve_body($response);
        if (empty($image_raw)) {
            return 'Error: Empty response from API';
        }

        $old_attach_id = get_post_meta($post_id, '_ogcover_attach_id', true);
        if ($old_attach_id) {
            wp_delete_attachment($old_attach_id, true);
        }

        $filename = 'ogcover-' . $post_id . '-' . time() . '.jpg';
        $upload_dir = wp_upload_dir();
        $file = $upload_dir['path'] . '/' . $filename;

        if (false === file_put_contents($file, $image_raw)) {
            return 'Error: Failed to save file to disk';
        }

        $wp_filetype = wp_check_filetype($filename, null);
        $attachment = [
            'post_mime_type' => $wp_filetype['type'],
            'post_title' => sanitize_file_name($filename),
            'post_content' => '',
            'post_status' => 'inherit'
        ];

        $attach_id = wp_insert_attachment($attachment, $file, $post_id);
        require_once(ABSPATH . 'wp-admin/includes/image.php');
        $attach_data = wp_generate_attachment_metadata($attach_id, $file);
        wp_update_attachment_metadata($attach_id, $attach_data);

        $final_url = wp_get_attachment_url($attach_id);
        update_post_meta($post_id, '_ogcover_image_url', $final_url);
        update_post_meta($post_id, '_ogcover_hash', $current_hash);
        update_post_meta($post_id, '_ogcover_generated', true);
        update_post_meta($post_id, '_ogcover_attach_id', $attach_id);
        update_post_meta($post_id, '_ogcover_updated', current_time('mysql'));

        return $final_url;
    }

    public function add_status_meta_box()
    {
        add_meta_box('ogcover_status', 'ogCover Engine', [$this, 'render_status_meta_box'], ['post', 'page'], 'side', 'high');

        add_action('admin_footer', function () {
            if (get_current_screen()->base !== 'post') {
                return;
            }
?>
<script>
    jQuery(document).ready(function ($) {
        $(document).on('click', '#ogcover_generate_btn', function (e) {
            e.preventDefault();
            var btn = $(this);
            var postId = $('#post_ID').val();

            btn.prop('disabled', true).text('<?php echo $this->__('Generating...', 'Генерация...'); ?>');

            $.ajax({
                url: ajaxurl,
                method: 'POST',
                data: {
                    action: 'ogcover_generate_single',
                    post_id: postId,
                    _ajax_nonce: '<?php echo wp_create_nonce('ogcover_single'); ?>'
                },
                success: function (response) {
                    btn.prop('disabled', false).text('<?php echo $this->__('Update Cover', 'Обновить обложку'); ?>');
                    if (response.success) {
                        $('#ogcover_preview_container').html('<img src="' + response.data.url + '" style="width: 100%; border: 1px solid #ddd; border-radius: 4px;" />');
                        $('#ogcover_status_text').html('<span style="color: #22c55e;">✓ ' + '<?php echo $this->__('Updated just now', 'Только что обновлено'); ?>' + '</span>');
                    } else {
                        $('#ogcover_status_text').html('<span style="color: #ef4444;">✕ ' + response.data + '</span>');
                    }
                }
            });
        });
    });
</script>
<?php
        });
    }

    public function render_status_meta_box($post)
    {
        $og_image = get_post_meta($post->ID, '_ogcover_image_url', true);
        $generated = get_post_meta($post->ID, '_ogcover_generated', true);
        $updated = get_post_meta($post->ID, '_ogcover_updated', true);
?>
<div id="ogcover_preview_container" style="margin-bottom: 10px;">
    <?php if ($generated && $og_image): ?>
    <img src="<?php echo esc_url($og_image); ?>" style="width: 100%; border: 1px solid #ddd; border-radius: 4px;" />
    <?php else: ?>
    <div
        style="background: #f8fafc; border: 1px dashed #cbd5e1; height: 100px; display: flex; align-items: center; justify-content: center; color: #64748b;">
        <?php echo $this->__('No cover yet', 'Обложка не создана'); ?>
    </div>
    <?php endif; ?>
</div>

<div id="ogcover_status_text" style="font-size: 0.85rem; margin-bottom: 12px; color: #64748b;">
    <?php if ($updated): ?>
    <?php echo $this->__('Status: Generated at', 'Статус: Создана в'); ?>
    <?php echo $updated; ?>
    <?php else: ?>
    <?php echo $this->__('Status: Pending', 'Статус: Ожидание'); ?>
    <?php endif; ?>
</div>

<button type="button" id="ogcover_generate_btn" class="button button-large" style="width: 100%; text-align: center;">
    <?php echo $this->__('Update Cover', 'Обновить обложку'); ?>
</button>
<p class="description" style="font-size: 0.75rem; margin-top: 8px;">
    <?php echo $this->__('Manual regeneration from the cloud API.', 'Принудительное обновление через облачный API.'); ?>
</p>
<?php
    }

    public function inject_og_tags()
    {
        $og_image = null;
        if (is_front_page() || is_home()) {
            $og_image = get_option('ogcover_homepage_image_url');
        }
        if (empty($og_image) && (is_singular('post') || is_singular('page'))) {
            $og_image = get_post_meta(get_queried_object_id(), '_ogcover_image_url', true);
        }

        if ($og_image) {
            echo "\n<!-- ogCover Generator -->\n";
            echo '<meta property="og:image" content="' . esc_url($og_image) . '" />' . "\n";
            echo '<meta property="og:image:width" content="1200" />' . "\n";
            echo '<meta property="og:image:height" content="630" />' . "\n";
            echo '<meta property="og:image:type" content="image/jpeg" />' . "\n";
            echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
            echo '<meta name="twitter:image" content="' . esc_url($og_image) . '" />' . "\n";
            echo "<!-- /ogCover Generator -->\n\n";
        }
    }

    public function trigger_homepage_regen($old_val, $new_val)
    {
        if (empty($new_val)) {
            return;
        }
        $api_key = get_option('ogcover_api_key');
        if (empty($api_key)) {
            return;
        }

        $payload = [
            'template_id' => $new_val,
            'variables' => [
                'title' => get_bloginfo('name'),
                'tagline' => get_bloginfo('description'),
                'source' => get_bloginfo('name'),
                'bg_image' => site_icon_url(512) ?: '',
            ]
        ];

        $response = wp_remote_post($this->api_url, [
            'headers' => ['Authorization' => 'Bearer ' . $api_key, 'Content-Type' => 'application/json'],
            'body' => wp_json_encode($payload),
            'timeout' => 20
        ]);

        if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
            $filename = 'ogcover-homepage-' . time() . '.jpg';
            $upload_dir = wp_upload_dir();
            file_put_contents($upload_dir['path'] . '/' . $filename, wp_remote_retrieve_body($response));
            update_option('ogcover_homepage_image_url', $upload_dir['url'] . '/' . $filename);
        }
    }

    public function ajax_generate_single()
    {
        check_ajax_referer('ogcover_single');
        $post_id = intval($_POST['post_id']);
        $post = get_post($post_id);
        if (!$post || !$this->is_supported_post_type($post) || !current_user_can('edit_post', $post_id)) {
            wp_send_json_error('Unauthorized');
        }

        $url = $this->generate_og_image_on_save($post_id, $post, true);

        if ($url && strpos($url, 'Error:') !== 0) {
            wp_send_json_success(['url' => $url]);
        } else {
            $error_msg = (strpos($url ?? '', 'Error:') === 0)
                ? str_replace('Error: ', '', $url)
                : $this->__('Generation failed', 'Не удалось сгенерировать обложку');
            wp_send_json_error($error_msg);
        }
    }

    public function ajax_bulk_sync()
    {
        check_ajax_referer('ogcover_sync');
        if (!current_user_can('manage_options')) {
            wp_send_json_error();
        }

        if (($_REQUEST['phase'] ?? 'init') === 'init') {
            $ids = array_merge(
                get_posts(['post_type' => 'post', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids']),
                get_posts(['post_type' => 'page', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids'])
            );
            wp_send_json_success(['ids' => array_values(array_unique(array_map('intval', $ids)))]);
        } else {
            $post_id = intval($_REQUEST['post_id']);
            $post = get_post($post_id);
            if (!$post || !$this->is_supported_post_type($post)) {
                wp_send_json_error('Invalid post');
            }
            $res = $this->generate_og_image_on_save($post_id, $post, true);
            if ($res && strpos($res, 'Error:') === 0) {
                wp_send_json_error(str_replace('Error: ', '', $res));
            }
            wp_send_json_success();
        }
    }

    public function push_update($transient)
    {
        if (empty($transient->checked)) {
            return $transient;
        }

        $remote = wp_remote_get($this->update_url, [
            'timeout' => 10,
            'headers' => ['Accept' => 'application/json']
        ]);

        if (!is_wp_error($remote) && wp_remote_retrieve_response_code($remote) === 200) {
            $data = json_decode(wp_remote_retrieve_body($remote));
            $current_version = self::VERSION;

            if ($data && version_compare($current_version, $data->version, '<')) {
                $res = new stdClass();
                $res->slug = 'ogcover-wp-plugin';
                $res->plugin = $this->plugin_slug;
                $res->new_version = $data->version;
                $res->tested = $data->tested;
                $res->package = $data->download_url;
                $transient->response[$this->plugin_slug] = $res;
            }
        }
        return $transient;
    }

    public function plugin_info($res, $action, $args)
    {
        if ($action !== 'plugin_information') {
            return $res;
        }

        if ($this->plugin_slug !== ($args->slug ?? '')) {
            if ('ogcover-wp-plugin' !== ($args->slug ?? '')) {
                return $res;
            }
        }

        $remote = wp_remote_get($this->update_url, [
            'timeout' => 15,
            'headers' => ['Accept' => 'application/json']
        ]);

        if (!is_wp_error($remote) && wp_remote_retrieve_response_code($remote) === 200) {
            $data = json_decode(wp_remote_retrieve_body($remote));
            $res = new stdClass();
            $res->name = $data->name;
            $res->slug = 'ogcover-wp-plugin';
            $res->version = $data->version;
            $res->tested = $data->tested;
            $res->requires = $data->requires;
            $res->author = 'ogCover Team';
            $res->download_link = $data->download_url;
            $res->trunk = $data->download_url;
            $res->last_updated = $data->last_updated;
            $res->sections = [
                'description' => $data->sections->description,
                'changelog' => $data->sections->changelog
            ];
            return $res;
        }

        return $res;
    }
}

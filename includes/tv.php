<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Free educational TV archive: hosted video files played on-site (not embed).
 */
function nasim_register_tv_post_type(): void
{
    register_post_type('ultralearn_tv', [
        'labels' => [
            'name'          => __('تلویزیون آموزشی', 'niloo-web'),
            'singular_name' => __('ویدیو آموزشی', 'niloo-web'),
            'add_new'       => __('افزودن ویدیو', 'niloo-web'),
            'add_new_item'  => __('افزودن ویدیوی جدید', 'niloo-web'),
            'edit_item'     => __('ویرایش ویدیو', 'niloo-web'),
            'all_items'     => __('همه ویدیوها', 'niloo-web'),
            'view_item'     => __('مشاهده ویدیو', 'niloo-web'),
            'search_items'  => __('جستجوی ویدیو', 'niloo-web'),
        ],
        'public'             => true,
        'has_archive'        => true,
        'rewrite'            => ['slug' => 'tv', 'with_front' => false],
        'menu_icon'          => 'dashicons-video-alt3',
        'show_in_rest'       => true,
        'supports'           => ['title', 'editor', 'thumbnail', 'excerpt'],
        'menu_position'      => 6,
    ]);
}
add_action('init', 'nasim_register_tv_post_type');

function nasim_tv_maybe_flush_rewrites(): void
{
    if (get_option('nasim_tv_rewrite_v1')) {
        return;
    }
    flush_rewrite_rules(false);
    update_option('nasim_tv_rewrite_v1', 1, false);
}
add_action('init', 'nasim_tv_maybe_flush_rewrites', 99);

function nasim_tv_add_meta_box(): void
{
    add_meta_box('nasim_tv_media', __('فایل ویدیو', 'niloo-web'), 'nasim_tv_render_meta_box', 'ultralearn_tv', 'side');
}
add_action('add_meta_boxes', 'nasim_tv_add_meta_box');

function nasim_tv_render_meta_box($post): void
{
    $file     = (string) get_post_meta($post->ID, '_nasim_tv_file', true);
    $duration = (string) get_post_meta($post->ID, '_nasim_tv_duration', true);
    wp_nonce_field('nasim_tv_save', 'nasim_tv_nonce');
    ?>
    <p>
        <label for="nasim_tv_file"><strong><?php esc_html_e('آدرس فایل ویدیو (mp4/webm)', 'niloo-web'); ?></strong></label>
        <input type="url" class="widefat ltr" id="nasim_tv_file" name="nasim_tv_file" value="<?php echo esc_attr($file); ?>" placeholder="https://…/lesson.mp4" />
    </p>
    <p>
        <button type="button" class="button" id="nasim_tv_pick"><?php esc_html_e('انتخاب از کتابخانه رسانه', 'niloo-web'); ?></button>
    </p>
    <p>
        <label for="nasim_tv_duration"><?php esc_html_e('مدت (مثلاً ۱۲:۳۰)', 'niloo-web'); ?></label>
        <input type="text" class="widefat" id="nasim_tv_duration" name="nasim_tv_duration" value="<?php echo esc_attr($duration); ?>" />
    </p>
    <script>
    (function () {
      var btn = document.getElementById('nasim_tv_pick');
      var input = document.getElementById('nasim_tv_file');
      if (!btn || !input || typeof wp === 'undefined' || !wp.media) return;
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        var frame = wp.media({ title: 'انتخاب ویدیو', button: { text: 'انتخاب' }, library: { type: 'video' }, multiple: false });
        frame.on('select', function () {
          var file = frame.state().get('selection').first().toJSON();
          if (file && file.url) input.value = file.url;
        });
        frame.open();
      });
    })();
    </script>
    <?php
}

function nasim_tv_save_meta($post_id): void
{
    if (!isset($_POST['nasim_tv_nonce']) || !wp_verify_nonce(sanitize_key($_POST['nasim_tv_nonce']), 'nasim_tv_save')) {
        return;
    }
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    if (!current_user_can('edit_post', $post_id)) {
        return;
    }
    if (isset($_POST['nasim_tv_file'])) {
        update_post_meta($post_id, '_nasim_tv_file', esc_url_raw(wp_unslash((string) $_POST['nasim_tv_file'])));
    }
    if (isset($_POST['nasim_tv_duration'])) {
        update_post_meta($post_id, '_nasim_tv_duration', sanitize_text_field(wp_unslash((string) $_POST['nasim_tv_duration'])));
    }
}
add_action('save_post_ultralearn_tv', 'nasim_tv_save_meta');

function nasim_tv_admin_scripts($hook): void
{
    if (!in_array($hook, ['post.php', 'post-new.php'], true)) {
        return;
    }
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || 'ultralearn_tv' !== $screen->post_type) {
        return;
    }
    wp_enqueue_media();
}
add_action('admin_enqueue_scripts', 'nasim_tv_admin_scripts');

/**
 * @return array{file:string,duration:string}
 */
function nasim_tv_meta($post_id = 0): array
{
    $post_id = $post_id ?: get_the_ID();

    return [
        'file'     => (string) get_post_meta($post_id, '_nasim_tv_file', true),
        'duration' => (string) get_post_meta($post_id, '_nasim_tv_duration', true),
    ];
}

function nasim_tv_url(): string
{
    $link = get_post_type_archive_link('ultralearn_tv');

    return $link ?: home_url('/tv/');
}

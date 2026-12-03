<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Student project gallery for academy social proof.
 */
function nasim_register_student_work_post_type(): void
{
    register_post_type('ultralearn_student_work', [
        'labels' => [
            'name'          => __('نمونه‌کار دانشجویان', 'niloo-web'),
            'singular_name' => __('نمونه‌کار دانشجو', 'niloo-web'),
            'add_new'       => __('افزودن نمونه‌کار', 'niloo-web'),
            'add_new_item'  => __('افزودن نمونه‌کار جدید', 'niloo-web'),
            'edit_item'     => __('ویرایش نمونه‌کار', 'niloo-web'),
            'all_items'     => __('همه نمونه‌کارها', 'niloo-web'),
        ],
        'public'       => true,
        'has_archive'  => true,
        'rewrite'      => ['slug' => 'student-works', 'with_front' => false],
        'menu_icon'    => 'dashicons-portfolio',
        'show_in_rest' => true,
        'supports'     => ['title', 'editor', 'thumbnail', 'excerpt'],
        'menu_position'=> 7,
    ]);
}
add_action('init', 'nasim_register_student_work_post_type');

function nasim_student_work_maybe_flush(): void
{
    if (get_option('nasim_student_work_rewrite_v1')) {
        return;
    }
    flush_rewrite_rules(false);
    update_option('nasim_student_work_rewrite_v1', 1, false);
}
add_action('init', 'nasim_student_work_maybe_flush', 99);

function nasim_student_work_add_meta_box(): void
{
    add_meta_box('nasim_student_work_details', __('جزئیات نمونه‌کار', 'niloo-web'), 'nasim_student_work_render_meta_box', 'ultralearn_student_work', 'side');
}
add_action('add_meta_boxes', 'nasim_student_work_add_meta_box');

function nasim_student_work_render_meta_box($post): void
{
    $student   = (string) get_post_meta($post->ID, '_nasim_work_student', true);
    $result    = (string) get_post_meta($post->ID, '_nasim_work_result', true);
    $course_id = (int) get_post_meta($post->ID, '_nasim_work_course_id', true);
    $site_url  = (string) get_post_meta($post->ID, '_nasim_work_url', true);
    $courses   = get_posts([
        'post_type'      => 'ultralearn_course',
        'post_status'    => 'publish',
        'posts_per_page' => 100,
        'orderby'        => 'title',
        'order'          => 'ASC',
        'no_found_rows'  => true,
    ]);
    wp_nonce_field('nasim_student_work_save', 'nasim_student_work_nonce');
    ?>
    <p>
        <label for="nasim_work_student"><?php esc_html_e('نام دانشجو', 'niloo-web'); ?></label>
        <input type="text" class="widefat" id="nasim_work_student" name="nasim_work_student" value="<?php echo esc_attr($student); ?>" />
    </p>
    <p>
        <label for="nasim_work_result"><?php esc_html_e('نتیجه کوتاه', 'niloo-web'); ?></label>
        <input type="text" class="widefat" id="nasim_work_result" name="nasim_work_result" value="<?php echo esc_attr($result); ?>" placeholder="<?php esc_attr_e('مثلاً: سایت فروشگاهی آماده پروژه', 'niloo-web'); ?>" />
    </p>
    <p>
        <label for="nasim_work_course_id"><?php esc_html_e('دوره مرتبط', 'niloo-web'); ?></label>
        <select class="widefat" id="nasim_work_course_id" name="nasim_work_course_id">
            <option value="0"><?php esc_html_e('— بدون دوره —', 'niloo-web'); ?></option>
            <?php foreach ($courses as $course) : ?>
                <option value="<?php echo esc_attr((string) $course->ID); ?>" <?php selected($course_id, (int) $course->ID); ?>><?php echo esc_html($course->post_title); ?></option>
            <?php endforeach; ?>
        </select>
    </p>
    <p>
        <label for="nasim_work_url"><?php esc_html_e('لینک پروژه', 'niloo-web'); ?></label>
        <input type="url" class="widefat ltr" id="nasim_work_url" name="nasim_work_url" value="<?php echo esc_attr($site_url); ?>" />
    </p>
    <?php
}

function nasim_student_work_save_meta($post_id): void
{
    if (!isset($_POST['nasim_student_work_nonce']) || !wp_verify_nonce(sanitize_key($_POST['nasim_student_work_nonce']), 'nasim_student_work_save')) {
        return;
    }
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    if (!current_user_can('edit_post', $post_id)) {
        return;
    }
    update_post_meta($post_id, '_nasim_work_student', sanitize_text_field(wp_unslash((string) ($_POST['nasim_work_student'] ?? ''))));
    update_post_meta($post_id, '_nasim_work_result', sanitize_text_field(wp_unslash((string) ($_POST['nasim_work_result'] ?? ''))));
    update_post_meta($post_id, '_nasim_work_course_id', absint($_POST['nasim_work_course_id'] ?? 0));
    update_post_meta($post_id, '_nasim_work_url', esc_url_raw(wp_unslash((string) ($_POST['nasim_work_url'] ?? ''))));
}
add_action('save_post_ultralearn_student_work', 'nasim_student_work_save_meta');

function nasim_student_works_url(): string
{
    $link = get_post_type_archive_link('ultralearn_student_work');

    return $link ?: home_url('/student-works/');
}

/**
 * @return WP_Post[]
 */
function nasim_get_student_works(int $limit = 9): array
{
    return get_posts([
        'post_type'      => 'ultralearn_student_work',
        'post_status'    => 'publish',
        'posts_per_page' => $limit,
        'orderby'        => ['menu_order' => 'ASC', 'date' => 'DESC'],
        'no_found_rows'  => true,
    ]);
}

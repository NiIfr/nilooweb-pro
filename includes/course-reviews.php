<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Extend testimonials for course-page multimedia reviews + ratings.
 */
function nasim_course_review_media_types(): array
{
    return [
        'text'  => __('متنی', 'niloo-web'),
        'image' => __('تصویری', 'niloo-web'),
        'audio' => __('صوتی', 'niloo-web'),
        'video' => __('ویدیویی', 'niloo-web'),
    ];
}

function nasim_course_review_meta_fields($post): void
{
    $course_id = (int) get_post_meta($post->ID, '_nasim_testimonial_course_id', true);
    $media     = (string) get_post_meta($post->ID, '_nasim_testimonial_media_type', true) ?: 'text';
    $media_url = (string) get_post_meta($post->ID, '_nasim_testimonial_media_url', true);
    $ig        = (string) get_post_meta($post->ID, '_nasim_testimonial_instagram', true);

    $courses = get_posts([
        'post_type'      => 'ultralearn_course',
        'post_status'    => 'publish',
        'posts_per_page' => 100,
        'orderby'        => 'title',
        'order'          => 'ASC',
        'no_found_rows'  => true,
    ]);
    ?>
    <p>
        <label for="nasim_testimonial_course_id"><strong><?php esc_html_e('مرتبط با دوره', 'niloo-web'); ?></strong></label>
        <select class="widefat" id="nasim_testimonial_course_id" name="nasim_testimonial_course_id">
            <option value="0"><?php esc_html_e('— عمومی / صفحه اصلی —', 'niloo-web'); ?></option>
            <?php foreach ($courses as $course) : ?>
                <option value="<?php echo esc_attr((string) $course->ID); ?>" <?php selected($course_id, (int) $course->ID); ?>>
                    <?php echo esc_html($course->post_title); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </p>
    <p>
        <label for="nasim_testimonial_media_type"><strong><?php esc_html_e('نوع نظر', 'niloo-web'); ?></strong></label>
        <select class="widefat" id="nasim_testimonial_media_type" name="nasim_testimonial_media_type">
            <?php foreach (nasim_course_review_media_types() as $key => $label) : ?>
                <option value="<?php echo esc_attr($key); ?>" <?php selected($media, $key); ?>><?php echo esc_html($label); ?></option>
            <?php endforeach; ?>
        </select>
    </p>
    <p>
        <label for="nasim_testimonial_media_url"><?php esc_html_e('لینک مدیا (تصویر/صوت/ویدیو)', 'niloo-web'); ?></label>
        <input type="url" class="widefat ltr" id="nasim_testimonial_media_url" name="nasim_testimonial_media_url" value="<?php echo esc_attr($media_url); ?>" />
    </p>
    <p>
        <label for="nasim_testimonial_instagram"><?php esc_html_e('اینستاگرام', 'niloo-web'); ?></label>
        <input type="text" class="widefat ltr" id="nasim_testimonial_instagram" name="nasim_testimonial_instagram" value="<?php echo esc_attr($ig); ?>" placeholder="@username" />
    </p>
    <?php
}
add_action('nasim_testimonial_meta_box_after_rating', 'nasim_course_review_meta_fields');

/**
 * Hook extra fields into the existing testimonial meta box by filtering its render.
 */
function nasim_course_review_extend_meta_box(): void
{
    // Re-register with richer callback that wraps the original fields.
    remove_meta_box('nasim_testimonial_details', 'ultralearn_testimonial', 'side');
    add_meta_box('nasim_testimonial_details', __('جزئیات نظر', 'niloo-web'), 'nasim_course_review_render_meta_box', 'ultralearn_testimonial', 'side');
}
add_action('add_meta_boxes', 'nasim_course_review_extend_meta_box', 20);

function nasim_course_review_render_meta_box($post): void
{
    if (function_exists('nasim_render_testimonial_meta_box')) {
        // Render base fields without nested nonce conflict: call original then append.
        $role   = get_post_meta($post->ID, '_nasim_testimonial_role', true);
        $rating = (int) get_post_meta($post->ID, '_nasim_testimonial_rating', true) ?: 5;
        wp_nonce_field('nasim_save_testimonial', 'nasim_testimonial_nonce');
        ?>
        <p>
            <label for="nasim_testimonial_role"><?php esc_html_e('عنوان (مثلاً: دانشجوی اولترا وب)', 'niloo-web'); ?></label>
            <input type="text" class="widefat" id="nasim_testimonial_role" name="nasim_testimonial_role" value="<?php echo esc_attr((string) $role); ?>">
        </p>
        <p>
            <label for="nasim_testimonial_rating"><?php esc_html_e('امتیاز', 'niloo-web'); ?></label>
            <select class="widefat" id="nasim_testimonial_rating" name="nasim_testimonial_rating">
                <?php for ($i = 5; $i >= 1; $i--) : ?>
                    <option value="<?php echo esc_attr((string) $i); ?>" <?php selected($rating, $i); ?>><?php echo esc_html(str_repeat('★', $i)); ?></option>
                <?php endfor; ?>
            </select>
        </p>
        <?php
        nasim_course_review_meta_fields($post);
    }
}

function nasim_course_review_save_extra($post_id): void
{
    if (!isset($_POST['nasim_testimonial_nonce']) || !wp_verify_nonce(sanitize_key($_POST['nasim_testimonial_nonce']), 'nasim_save_testimonial')) {
        return;
    }
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    if (!current_user_can('edit_post', $post_id)) {
        return;
    }

    $course_id = isset($_POST['nasim_testimonial_course_id']) ? absint($_POST['nasim_testimonial_course_id']) : 0;
    update_post_meta($post_id, '_nasim_testimonial_course_id', $course_id);

    $types = array_keys(nasim_course_review_media_types());
    $media = isset($_POST['nasim_testimonial_media_type']) ? sanitize_key(wp_unslash((string) $_POST['nasim_testimonial_media_type'])) : 'text';
    if (!in_array($media, $types, true)) {
        $media = 'text';
    }
    update_post_meta($post_id, '_nasim_testimonial_media_type', $media);

    if (isset($_POST['nasim_testimonial_media_url'])) {
        update_post_meta($post_id, '_nasim_testimonial_media_url', esc_url_raw(wp_unslash((string) $_POST['nasim_testimonial_media_url'])));
    }
    if (isset($_POST['nasim_testimonial_instagram'])) {
        update_post_meta($post_id, '_nasim_testimonial_instagram', sanitize_text_field(wp_unslash((string) $_POST['nasim_testimonial_instagram'])));
    }
}
add_action('save_post_ultralearn_testimonial', 'nasim_course_review_save_extra', 20);

/**
 * @return array<int, array<string,mixed>>
 */
function nasim_get_course_reviews(int $course_id, int $limit = 12): array
{
    if ($course_id <= 0) {
        return [];
    }

    $posts = get_posts([
        'post_type'      => 'ultralearn_testimonial',
        'post_status'    => 'publish',
        'posts_per_page' => $limit,
        'orderby'        => ['menu_order' => 'ASC', 'date' => 'DESC'],
        'meta_query'     => [
            [
                'key'   => '_nasim_testimonial_course_id',
                'value' => $course_id,
            ],
        ],
        'no_found_rows'  => true,
    ]);

    $items = [];
    foreach ($posts as $post) {
        $items[] = nasim_normalize_course_review($post);
    }

    return $items;
}

/**
 * @return array<string,mixed>
 */
function nasim_normalize_course_review(WP_Post $post): array
{
    $media_type = (string) get_post_meta($post->ID, '_nasim_testimonial_media_type', true) ?: 'text';
    $media_url  = (string) get_post_meta($post->ID, '_nasim_testimonial_media_url', true);
    $video      = null;
    if ('video' === $media_type && $media_url && function_exists('nasim_review_video')) {
        $video = nasim_review_video($media_url, '');
    }

    return [
        'id'         => (int) $post->ID,
        'name'       => trim((string) $post->post_title) ?: __('دانشجوی آکادمی', 'niloo-web'),
        'role'       => (string) get_post_meta($post->ID, '_nasim_testimonial_role', true),
        'quote'      => trim(wp_strip_all_tags((string) $post->post_content)),
        'rating'     => max(1, min(5, (int) get_post_meta($post->ID, '_nasim_testimonial_rating', true) ?: 5)),
        'media_type' => $media_type,
        'media_url'  => $media_url,
        'video'      => $video,
        'instagram'  => function_exists('nasim_instagram_url')
            ? nasim_instagram_url(get_post_meta($post->ID, '_nasim_testimonial_instagram', true))
            : '',
    ];
}

/**
 * @return array{count:int,average:float}
 */
function nasim_course_rating_summary(int $course_id): array
{
    $reviews = nasim_get_course_reviews($course_id, 100);
    if (!$reviews) {
        return ['count' => 0, 'average' => 0.0];
    }
    $sum = 0;
    foreach ($reviews as $review) {
        $sum += (int) $review['rating'];
    }
    $count = count($reviews);

    return [
        'count'   => $count,
        'average' => round($sum / max(1, $count), 1),
    ];
}

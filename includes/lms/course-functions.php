<?php

if(!defined('ABSPATH')) exit;



/**
 * Course curriculum: list of sections, each with its lessons
 *
 * Lesson keys: id, title, type, duration, description, overview, embed, is_free, resource_title, resource_url
 */
function nasim_get_curriculum($course_id) {

    $curriculum = get_post_meta($course_id, '_nasim_curriculum', true);

    return is_array($curriculum) ? $curriculum : [];
}


/**
 * Flat list of lessons with their section title and 1-based number
 */
function nasim_get_course_lessons($course_id) {

    static $cache = [];

    if (isset($cache[$course_id])) {
        return $cache[$course_id];
    }

    $lessons = [];

    foreach (nasim_get_curriculum($course_id) as $section) {
        foreach ($section['lessons'] ?? [] as $lesson) {
            $lesson['section'] = $section['title'] ?? '';
            $lesson['number']  = count($lessons) + 1;
            $lessons[]         = $lesson;
        }
    }

    return $cache[$course_id] = $lessons;
}


function nasim_find_lesson($course_id, $lesson_id) {

    foreach (nasim_get_course_lessons($course_id) as $lesson) {
        if ($lesson['id'] === $lesson_id) {
            return $lesson;
        }
    }

    return null;
}


function nasim_course_total_seconds($course_id) {

    return array_sum(array_map(function ($lesson) {
        return nasim_parse_duration($lesson['duration'] ?? '');
    }, nasim_get_course_lessons($course_id)));
}


/**
 * Player URL of a lesson, with or without pretty permalinks
 */
function nasim_lesson_url($course_id, $lesson_id) {

    $course_url = get_permalink($course_id);

    if (get_option('permalink_structure')) {
        return trailingslashit($course_url) . 'learn/' . rawurlencode($lesson_id) . '/';
    }

    return add_query_arg('learn', rawurlencode($lesson_id), $course_url);
}


/**
 * How a course is sold / unlocked.
 *
 * - free: open for everyone (no paywall)
 * - purchase: must buy this course (Zibal plan / Spot)
 *
 * Legacy "subscription" meta is treated as purchase (no subscription product).
 *
 * @return string free|purchase
 */
function nasim_course_access_mode($course_id) {

    $mode = sanitize_key((string) get_post_meta($course_id, '_nasim_course_access_mode', true));

    if ('free' === $mode) {
        return 'free';
    }

    if (in_array($mode, ['purchase', 'subscription'], true)) {
        return 'purchase';
    }

    // Legacy inference before meta was set — default to paid course.
    return 'purchase';
}


/**
 * Short badge / label for course cards (empty for paid — price already shows).
 */
function nasim_course_access_label($course_id) {

    $mode = nasim_course_access_mode($course_id);

    if ('free' === $mode) {
        return 'رایگان';
    }

    return 'خرید یک‌باره';
}


/**
 * CSS modifier for access badge.
 */
function nasim_course_access_badge_class($course_id) {

    return 'course-access-badge course-access-badge--' . nasim_course_access_mode($course_id);
}


/**
 * Full course access: free courses require login; paid courses require a purchase grant.
 */
function nasim_user_has_course_access($course_id, $user_id = null) {

    $user_id = $user_id ?? get_current_user_id();
    $mode    = nasim_course_access_mode($course_id);

    if (!$user_id) {
        return false;
    }

    if (user_can($user_id, 'edit_post', $course_id)) {
        return true;
    }

    if ('free' === $mode) {
        return true;
    }

    return in_array((int) $course_id, nasim_get_course_grants($user_id), true);
}


/**
 * LMS playback always requires a logged-in account.
 * Free lessons are open to any member; other lessons need full course access.
 */
function nasim_can_watch_lesson($course_id, $lesson, $user_id = null) {

    $user_id = $user_id ?? get_current_user_id();
    if (!$user_id) {
        return false;
    }

    return !empty($lesson['is_free']) || nasim_user_has_course_access($course_id, $user_id);
}


/**
 * First lesson URL for a course (falls back to the sale page).
 */
function nasim_course_first_lesson_url($course_id): string
{
    $lessons = nasim_get_course_lessons($course_id);
    if ($lessons) {
        return nasim_lesson_url($course_id, $lessons[0]['id']);
    }

    return (string) get_permalink($course_id);
}


/**
 * Start / continue URL: LMS for members, auth gate for guests (then back into LMS).
 */
function nasim_course_start_url($course_id): string
{
    $dest = nasim_course_first_lesson_url($course_id);

    if (is_user_logged_in()) {
        $next = nasim_next_lesson_to_watch($course_id);
        return $next ? nasim_lesson_url($course_id, $next['id']) : $dest;
    }

    if (function_exists('nasim_auth_url')) {
        return nasim_auth_url('login', $dest);
    }

    return wp_login_url($dest);
}


/**
 * Checkout / CTA URL for a locked course.
 */
function nasim_course_checkout_url($course_id) {

    $mode    = nasim_course_access_mode($course_id);
    $plan_id = (int) get_post_meta($course_id, '_nasim_linked_plan_id', true);

    if ('purchase' === $mode && $plan_id) {
        return nasim_subscription_url([
            'tab'       => 'plans',
            'highlight' => $plan_id,
            'course'    => (int) $course_id,
            'buy'       => 'course',
        ]);
    }

    return get_permalink($course_id);
}


/**
 * Primary CTA label when the user lacks access.
 */
function nasim_course_cta_label($course_id) {

    if ('free' === nasim_course_access_mode($course_id)) {
        return is_user_logged_in() ? 'شروع دوره' : 'ورود و شروع رایگان';
    }

    return 'خرید این دوره';
}


/**
 * Courses the user owns (purchase grants), newest first.
 *
 * @return WP_Post[]
 */
function nasim_user_owned_courses($user_id = null) {

    $user_id = $user_id ?? get_current_user_id();
    if (!$user_id) {
        return [];
    }

    $ids = array_values(array_filter(array_map('absint', nasim_get_course_grants($user_id))));
    if (!$ids) {
        return [];
    }

    $posts = get_posts([
        'post_type'      => 'ultralearn_course',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'post__in'       => $ids,
        'orderby'        => 'post__in',
        'no_found_rows'  => true,
    ]);

    return is_array($posts) ? $posts : [];
}


/**
 * Lesson ids stored in a per-course user list (progress / bookmarks), limited to lessons that still exist
 */
function nasim_get_user_lesson_list($course_id, $list, $user_id = null) {

    $user_id = $user_id ?? get_current_user_id();

    if (!$user_id) {
        return [];
    }

    $stored     = (array) get_user_meta($user_id, "_nasim_{$list}_{$course_id}", true);
    $lesson_ids = wp_list_pluck(nasim_get_course_lessons($course_id), 'id');

    return array_values(array_intersect($stored, $lesson_ids));
}


/**
 * Add or remove a lesson from a per-course user list; returns whether the lesson is now in the list
 */
function nasim_toggle_user_lesson($course_id, $list, $lesson_id, $user_id = null) {

    $user_id = $user_id ?? get_current_user_id();
    $items   = nasim_get_user_lesson_list($course_id, $list, $user_id);
    $exists  = in_array($lesson_id, $items, true);

    $items = $exists ? array_values(array_diff($items, [$lesson_id])) : array_merge($items, [$lesson_id]);

    update_user_meta($user_id, "_nasim_{$list}_{$course_id}", $items);

    return !$exists;
}


function nasim_course_progress($course_id, $user_id = null) {

    $total     = count(nasim_get_course_lessons($course_id));
    $completed = count(nasim_get_user_lesson_list($course_id, 'progress', $user_id));

    return [
        'completed' => $completed,
        'total'     => $total,
        'percent'   => $total ? (int) round(($completed / $total) * 100) : 0,
    ];
}


/**
 * First lesson the user has not completed yet (or the first lesson)
 */
function nasim_next_lesson_to_watch($course_id, $user_id = null) {

    $lessons   = nasim_get_course_lessons($course_id);
    $completed = nasim_get_user_lesson_list($course_id, 'progress', $user_id);

    foreach ($lessons as $lesson) {
        if (!in_array($lesson['id'], $completed, true)) {
            return $lesson;
        }
    }

    return $lessons[0] ?? null;
}


function nasim_get_lesson_note($course_id, $lesson_id, $user_id = null) {

    $user_id = $user_id ?? get_current_user_id();
    $notes   = (array) get_user_meta($user_id, "_nasim_notes_{$course_id}", true);

    return $notes[$lesson_id] ?? '';
}


function nasim_save_lesson_note($course_id, $lesson_id, $note, $user_id = null) {

    $user_id = $user_id ?? get_current_user_id();
    $notes   = (array) get_user_meta($user_id, "_nasim_notes_{$course_id}", true);

    if ('' === $note) {
        unset($notes[$lesson_id]);
    } else {
        $notes[$lesson_id] = $note;
    }

    update_user_meta($user_id, "_nasim_notes_{$course_id}", $notes);
}


/**
 * Allowed markup for lesson video embeds: iframe or self-hosted video
 */
function nasim_embed_allowed_html() {

    return [
        'iframe' => [
            'src'                   => true,
            'width'                 => true,
            'height'                => true,
            'title'                 => true,
            'allow'                 => true,
            'allowfullscreen'       => true,
            'webkitallowfullscreen' => true,
            'mozallowfullscreen'    => true,
            'frameborder'           => true,
            'referrerpolicy'        => true,
            'loading'               => true,
        ],
        'video'  => [
            'src'         => true,
            'controls'    => true,
            'width'       => true,
            'height'      => true,
            'poster'      => true,
            'preload'     => true,
            'playsinline' => true,
            'style'       => true,
            'class'       => true,
            'id'          => true,
            'crossorigin' => true,
        ],
        'source' => [
            'src'  => true,
            'type' => true,
        ],
    ];
}


/**
 * First free lesson that has playable embed markup.
 *
 * @return array<string,mixed>|null
 */
function nasim_course_first_free_preview_lesson(int $course_id): ?array
{
    foreach (nasim_get_course_lessons($course_id) as $lesson) {
        if (empty($lesson['is_free'])) {
            continue;
        }
        $embed = trim((string) ($lesson['embed'] ?? ''));
        if ('' !== $embed) {
            return $lesson;
        }
    }

    return null;
}


/**
 * Public trailer / preview media for the course sale page (never requires LMS access).
 *
 * Priority: course trailer meta → first free lesson embed.
 *
 * @return array{html:string,use_plyr:bool}|null
 */
function nasim_course_preview_media(int $course_id): ?array
{
    $trailer = trim((string) get_post_meta($course_id, '_nasim_course_preview_embed', true));
    if ('' !== $trailer) {
        $normalized = nasim_normalize_lesson_embed($trailer);
        if ('' === $normalized) {
            return null;
        }

        $fake_lesson = ['embed' => $normalized];
        $html        = nasim_render_lesson_player_html($course_id, $fake_lesson);
        if ('' === $html) {
            $html = wp_kses($normalized, nasim_embed_allowed_html());
        }

        return [
            'html'     => $html,
            'use_plyr' => nasim_lesson_uses_plyr($course_id, $fake_lesson),
        ];
    }

    $lesson = nasim_course_first_free_preview_lesson($course_id);
    if (!$lesson) {
        return null;
    }

    $html = nasim_render_lesson_player_html($course_id, $lesson);
    if ('' === $html) {
        return null;
    }

    return [
        'html'     => $html,
        'use_plyr' => nasim_lesson_uses_plyr($course_id, $lesson),
    ];
}


/**
 * Direct file URL from lesson embed (MP4/WebM/Ogg) — used by Plyr on free courses.
 */
function nasim_lesson_direct_video_url($embed): string
{
    $embed = trim((string) $embed);
    if ('' === $embed) {
        return '';
    }

    if (preg_match('/^https?:\/\/[^\s<>"\']+\.(mp4|webm|ogg)(\?[^\s<>"\']*)?$/i', $embed)) {
        return esc_url_raw($embed);
    }

    if (preg_match('/<(?:source|video)\b[^>]*\ssrc=["\'](https?:\/\/[^"\']+\.(?:mp4|webm|ogg)(?:\?[^"\']*)?)["\']/i', $embed, $m)) {
        return esc_url_raw($m[1]);
    }

    return '';
}


/**
 * MIME type for a direct video URL.
 */
function nasim_lesson_video_mime($url): string
{
    if (preg_match('/\.webm(\?|$)/i', (string) $url)) {
        return 'video/webm';
    }
    if (preg_match('/\.ogg(\?|$)/i', (string) $url)) {
        return 'video/ogg';
    }

    return 'video/mp4';
}


/**
 * Whether this lesson should play via Plyr (direct file) instead of CDN/iframe.
 */
function nasim_lesson_uses_plyr($course_id, $lesson): bool
{
    $url = nasim_lesson_direct_video_url(is_array($lesson) ? ($lesson['embed'] ?? '') : '');
    if ('' === $url) {
        return false;
    }

    // Free courses always use direct-link Plyr; other modes also use Plyr when embed is a file URL.
    return true;
}


/**
 * Markup for the lesson player: Plyr for direct video, iframe/embed otherwise.
 */
function nasim_render_lesson_player_html($course_id, $lesson): string
{
    $embed = is_array($lesson) ? (string) ($lesson['embed'] ?? '') : '';
    if ('' === $embed) {
        return '';
    }

    $direct = nasim_lesson_direct_video_url($embed);
    if ($direct && nasim_lesson_uses_plyr($course_id, $lesson)) {
        $poster = get_the_post_thumbnail_url((int) $course_id, 'large');
        $mime   = nasim_lesson_video_mime($direct);
        $html   = '<video id="nasimPlyr" class="nasim-plyr" controls playsinline preload="metadata"';
        if ($poster) {
            $html .= ' poster="' . esc_url($poster) . '"';
        }
        $html .= '>';
        $html .= '<source src="' . esc_url($direct) . '" type="' . esc_attr($mime) . '">';
        $html .= '</video>';

        return $html;
    }

    return wp_kses($embed, nasim_embed_allowed_html());
}


/**
 * Convert a bare Aparat / YouTube / direct MP4 URL into player markup.
 */
function nasim_normalize_lesson_embed($code) {

    $code = trim((string) $code);

    if ('' === $code) {
        return '';
    }

    if (preg_match('/^https?:\/\//i', $code) && !preg_match('/<[^>]+>/', $code)) {
        $url = esc_url_raw($code);
        if (preg_match('/aparat\.com\/(?:v\/|video\/video\/embed\/videohash\/)([A-Za-z0-9]+)/i', $url, $m)
            || preg_match('/aparat\.com\/v\/([A-Za-z0-9]+)/i', $url, $m)) {
            $code = '<iframe src="https://www.aparat.com/video/video/embed/videohash/' . rawurlencode($m[1]) . '/vt/frame" allowfullscreen="true"></iframe>';
        } elseif (preg_match('/(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/embed\/)([A-Za-z0-9_-]+)/i', $url, $m)) {
            $code = '<iframe src="https://www.youtube.com/embed/' . rawurlencode($m[1]) . '" allowfullscreen="true" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"></iframe>';
        } elseif (preg_match('/\.(mp4|webm|ogg)(\?|$)/i', $url)) {
            $type = nasim_lesson_video_mime($url);
            // Keep a simple <video> so Plyr can pick up the direct source on free courses.
            $code = '<video controls playsinline preload="metadata"><source src="' . esc_url($url) . '" type="' . esc_attr($type) . '"></video>';
        } else {
            return '';
        }
    }

    return nasim_sanitize_embed($code);
}


/**
 * Keep the first HTTPS iframe or self-hosted video (drops scripts and wrappers)
 */
function nasim_sanitize_embed($code) {

    $clean = wp_kses((string) $code, nasim_embed_allowed_html());

    if (preg_match('/<iframe\b[^>]*>.*?<\/iframe>/is', $clean, $iframe)
        && preg_match('/\ssrc=["\']https:\/\//i', $iframe[0])) {
        return $iframe[0];
    }

    if (preg_match('/<video\b[^>]*>.*?<\/video>/is', $clean, $video)
        && preg_match('/\ssrc=["\']https:\/\//i', $video[0])) {
        return $video[0];
    }

    return '';
}

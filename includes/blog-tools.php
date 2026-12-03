<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Blog enhancements from the education brief: attachments, PDF, code copy, share, related course.
 */
function nasim_blog_tools_add_meta_box(): void
{
    add_meta_box('nasim_blog_tools', __('ابزارهای مقاله', 'niloo-web'), 'nasim_blog_tools_render_meta_box', 'post', 'side');
}
add_action('add_meta_boxes', 'nasim_blog_tools_add_meta_box');

function nasim_blog_tools_render_meta_box($post): void
{
    $pdf     = (string) get_post_meta($post->ID, '_nasim_article_pdf', true);
    $file    = (string) get_post_meta($post->ID, '_nasim_article_file', true);
    $file_lb = (string) get_post_meta($post->ID, '_nasim_article_file_label', true);
    $course  = (int) get_post_meta($post->ID, '_nasim_article_course_id', true);
    $courses = get_posts([
        'post_type'      => 'ultralearn_course',
        'post_status'    => 'publish',
        'posts_per_page' => 100,
        'orderby'        => 'title',
        'order'          => 'ASC',
        'no_found_rows'  => true,
    ]);
    wp_nonce_field('nasim_blog_tools_save', 'nasim_blog_tools_nonce');
    ?>
    <p>
        <label for="nasim_article_pdf"><strong><?php esc_html_e('نسخه PDF مقاله', 'niloo-web'); ?></strong></label>
        <input type="url" class="widefat ltr" id="nasim_article_pdf" name="nasim_article_pdf" value="<?php echo esc_attr($pdf); ?>" />
    </p>
    <p>
        <label for="nasim_article_file"><strong><?php esc_html_e('فایل ضمیمه', 'niloo-web'); ?></strong></label>
        <input type="url" class="widefat ltr" id="nasim_article_file" name="nasim_article_file" value="<?php echo esc_attr($file); ?>" />
    </p>
    <p>
        <label for="nasim_article_file_label"><?php esc_html_e('عنوان فایل ضمیمه', 'niloo-web'); ?></label>
        <input type="text" class="widefat" id="nasim_article_file_label" name="nasim_article_file_label" value="<?php echo esc_attr($file_lb ?: 'دانلود فایل ضمیمه'); ?>" />
    </p>
    <p>
        <label for="nasim_article_course_id"><strong><?php esc_html_e('دوره مرتبط', 'niloo-web'); ?></strong></label>
        <select class="widefat" id="nasim_article_course_id" name="nasim_article_course_id">
            <option value="0"><?php esc_html_e('— بدون دوره —', 'niloo-web'); ?></option>
            <?php foreach ($courses as $c) : ?>
                <option value="<?php echo esc_attr((string) $c->ID); ?>" <?php selected($course, (int) $c->ID); ?>><?php echo esc_html($c->post_title); ?></option>
            <?php endforeach; ?>
        </select>
    </p>
    <?php
}

function nasim_blog_tools_save_meta($post_id): void
{
    if (!isset($_POST['nasim_blog_tools_nonce']) || !wp_verify_nonce(sanitize_key($_POST['nasim_blog_tools_nonce']), 'nasim_blog_tools_save')) {
        return;
    }
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    if (!current_user_can('edit_post', $post_id)) {
        return;
    }
    update_post_meta($post_id, '_nasim_article_pdf', esc_url_raw(wp_unslash((string) ($_POST['nasim_article_pdf'] ?? ''))));
    update_post_meta($post_id, '_nasim_article_file', esc_url_raw(wp_unslash((string) ($_POST['nasim_article_file'] ?? ''))));
    update_post_meta($post_id, '_nasim_article_file_label', sanitize_text_field(wp_unslash((string) ($_POST['nasim_article_file_label'] ?? ''))));
    update_post_meta($post_id, '_nasim_article_course_id', absint($_POST['nasim_article_course_id'] ?? 0));
}
add_action('save_post_post', 'nasim_blog_tools_save_meta');

/**
 * @return array{pdf:string,file:string,file_label:string,course_id:int}
 */
function nasim_article_tools_meta($post_id = 0): array
{
    $post_id = $post_id ?: get_the_ID();

    return [
        'pdf'         => (string) get_post_meta($post_id, '_nasim_article_pdf', true),
        'file'        => (string) get_post_meta($post_id, '_nasim_article_file', true),
        'file_label'  => (string) get_post_meta($post_id, '_nasim_article_file_label', true) ?: __('دانلود فایل ضمیمه', 'niloo-web'),
        'course_id'   => (int) get_post_meta($post_id, '_nasim_article_course_id', true),
    ];
}

/**
 * Wrap code blocks with copy UI + optional language label.
 */
function nasim_enhance_article_code_blocks($content)
{
    if (!is_singular('post') || is_admin() || '' === trim((string) $content)) {
        return $content;
    }

    $content = preg_replace_callback(
        '/<pre([^>]*)>(?:\s*<code([^>]*)>)?([\s\S]*?)(?:<\/code>)?\s*<\/pre>/i',
        static function ($m) {
            $pre_attrs  = $m[1] ?? '';
            $code_attrs = $m[2] ?? '';
            $code_html  = $m[3] ?? '';
            $lang       = '';
            if (preg_match('/language-([a-z0-9_+-]+)/i', $pre_attrs . ' ' . $code_attrs, $lm)) {
                $lang = strtoupper($lm[1]);
            } elseif (preg_match('/\b(php|css|js|html|sql|bash|json|xml)\b/i', $pre_attrs . ' ' . $code_attrs, $lm)) {
                $lang = strtoupper($lm[1]);
            }

            $label = $lang
                ? '<span class="code-block__lang">' . esc_html($lang) . '</span>'
                : '<span class="code-block__lang">' . esc_html__('کد', 'niloo-web') . '</span>';

            return '<div class="code-block" data-code-block>'
                . '<div class="code-block__bar">' . $label
                . '<button type="button" class="code-block__copy" data-copy-code>' . esc_html__('کپی', 'niloo-web') . '</button></div>'
                . '<pre' . $pre_attrs . '><code' . $code_attrs . '>' . $code_html . '</code></pre>'
                . '</div>';
        },
        (string) $content
    );

    // Tables already wrapped in nasim_article_content for some paths; wrap remaining ones.
    if (false === strpos($content, 'table-wrap')) {
        $content = preg_replace('/<table(\b[^>]*)>/i', '<div class="table-wrap"><table$1>', $content);
        $content = preg_replace('/<\/table>/i', '</table></div>', $content);
    }

    return $content;
}
add_filter('the_content', 'nasim_enhance_article_code_blocks', 12);

/**
 * Share URLs for the current post.
 *
 * @return array<string,string>
 */
function nasim_article_share_links($post_id = 0): array
{
    $post_id = $post_id ?: get_the_ID();
    $url     = rawurlencode(get_permalink($post_id));
    $title   = rawurlencode(wp_strip_all_tags(get_the_title($post_id)));

    return [
        'telegram'  => 'https://t.me/share/url?url=' . $url . '&text=' . $title,
        'whatsapp'  => 'https://wa.me/?text=' . $title . '%20' . $url,
        'twitter'   => 'https://twitter.com/intent/tweet?url=' . $url . '&text=' . $title,
        'linkedin'  => 'https://www.linkedin.com/sharing/share-offsite/?url=' . $url,
    ];
}

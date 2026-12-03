<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Site engagement: scoped search, floating chat, campaign popup, dismissible announcement.
 */

/**
 * Restrict main query search to blog posts, courses, or both.
 */
function nasim_scoped_search_pre_get_posts($query): void
{
    if (is_admin() || !$query->is_main_query() || !$query->is_search()) {
        return;
    }

    $scope = isset($_GET['nasim_scope']) ? sanitize_key(wp_unslash((string) $_GET['nasim_scope'])) : 'all';
    if ('blog' === $scope) {
        $query->set('post_type', ['post']);
    } elseif ('courses' === $scope) {
        $query->set('post_type', ['ultralearn_course', 'ultralearn_bundle']);
    } elseif ('tv' === $scope) {
        $query->set('post_type', ['ultralearn_tv']);
    } else {
        $query->set('post_type', ['post', 'ultralearn_course', 'ultralearn_bundle', 'ultralearn_tv', 'page']);
    }
}
add_action('pre_get_posts', 'nasim_scoped_search_pre_get_posts');

function nasim_search_scope_options(): array
{
    return [
        'all'     => __('همه', 'niloo-web'),
        'blog'    => __('فقط مقالات', 'niloo-web'),
        'courses' => __('فقط دوره‌ها', 'niloo-web'),
        'tv'      => __('فقط تلویزیون', 'niloo-web'),
    ];
}

/**
 * Floating WhatsApp / Telegram buttons + campaign popup markup.
 */
function nasim_render_site_engagement(): void
{
    if (is_admin() || (function_exists('nasim_is_course_player') && nasim_is_course_player())) {
        return;
    }

    $whatsapp = trim((string) (function_exists('nasim_opt') ? nasim_opt('fab_whatsapp', '') : ''));
    $telegram = trim((string) (function_exists('nasim_opt') ? nasim_opt('fab_telegram', '') : nasim_mod('social_telegram')));
    if ('' === $telegram) {
        $telegram = (string) nasim_mod('social_telegram');
    }

    if ($whatsapp || $telegram) {
        echo '<div class="chat-fab" data-chat-fab aria-label="' . esc_attr__('ارتباط سریع', 'niloo-web') . '">';
        if ($whatsapp) {
            $wa = preg_replace('/\D+/', '', $whatsapp);
            if (0 === strpos($wa, '0')) {
                $wa = '98' . substr($wa, 1);
            }
            echo '<a class="chat-fab__btn chat-fab__btn--wa" href="' . esc_url('https://wa.me/' . $wa) . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr__('واتساپ', 'niloo-web') . '">';
            echo '<svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor" aria-hidden="true"><path d="M20.5 3.5A11 11 0 0 0 3.1 17.7L2 22l4.4-1.1A11 11 0 1 0 20.5 3.5zm-8.5 17a9 9 0 0 1-4.6-1.3l-.3-.2-2.6.7.7-2.5-.2-.3A9 9 0 1 1 12 20.5zm5-6.7c-.3-.1-1.6-.8-1.8-.9s-.4-.1-.6.1-.7.9-.8 1-.3.2-.6.1a7.3 7.3 0 0 1-2.1-1.3 8 8 0 0 1-1.5-1.8c-.2-.3 0-.4.1-.6l.4-.5.3-.4c.1-.2 0-.3 0-.5l-.8-1.9c-.2-.5-.4-.4-.6-.4h-.5c-.2 0-.5.1-.7.3s-1 1-1 2.4 1 2.8 1.2 3a10.7 10.7 0 0 0 4.1 3.5c.6.3 1 .4 1.4.5.6.2 1.1.2 1.5.1.5-.1 1.6-.7 1.8-1.3s.2-1.2.2-1.3-.2-.2-.5-.3z"/></svg>';
            echo '</a>';
        }
        if ($telegram) {
            echo '<a class="chat-fab__btn chat-fab__btn--tg" href="' . esc_url($telegram) . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr__('تلگرام', 'niloo-web') . '">';
            echo '<svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor" aria-hidden="true"><path d="M21.5 4.4 2.9 11.5c-1.27.5-1.25 1.2-.23 1.52l4.77 1.49 1.84 5.64c.23.65.12.9.83.9.54 0 .78-.25 1.08-.54l2.6-2.52 5.4 4c1 .55 1.7.26 1.95-.92L22.9 5.7c.3-1.2-.46-1.75-1.4-1.3zM9.7 14.7l-.3 3.5 2.7-2.6 5.8-5.2c.26-.2.5-.3.3 0L9.7 14.7z"/></svg>';
            echo '</a>';
        }
        echo '</div>';
    }

    $enabled = function_exists('nasim_opt') ? (bool) nasim_opt('popup_enabled', false) : false;
    $title   = function_exists('nasim_opt') ? (string) nasim_opt('popup_title', '') : '';
    $body    = function_exists('nasim_opt') ? (string) nasim_opt('popup_body', '') : '';
    $cta_t   = function_exists('nasim_opt') ? (string) nasim_opt('popup_cta_text', '') : '';
    $cta_u   = function_exists('nasim_opt') ? (string) nasim_opt('popup_cta_url', '') : '';
    $key     = function_exists('nasim_opt') ? (string) nasim_opt('popup_key', 'default') : 'default';
    $pages   = function_exists('nasim_opt') ? trim((string) nasim_opt('popup_pages', '')) : '';

    if (!$enabled || ('' === $title && '' === $body)) {
        return;
    }

    if ('' !== $pages) {
        $slugs = array_filter(array_map('trim', explode(',', $pages)));
        $ok    = false;
        foreach ($slugs as $slug) {
            if (is_page($slug) || is_single($slug) || (is_front_page() && in_array($slug, ['home', 'front', '/'], true))) {
                $ok = true;
                break;
            }
        }
        if (!$ok && !(is_front_page() && in_array('home', $slugs, true))) {
            // Also allow "*" for all pages.
            if (!in_array('*', $slugs, true)) {
                return;
            }
        }
    }

    ?>
    <div class="campaign-popup" data-campaign-popup hidden data-popup-key="<?php echo esc_attr($key ?: 'default'); ?>">
      <div class="campaign-popup__backdrop" data-popup-close tabindex="-1"></div>
      <div class="campaign-popup__dialog" role="dialog" aria-modal="true" aria-labelledby="campaign-popup-title">
        <button type="button" class="campaign-popup__x" data-popup-close aria-label="<?php esc_attr_e('بستن', 'niloo-web'); ?>">×</button>
        <?php if ($title) : ?>
        <h2 id="campaign-popup-title" class="campaign-popup__title"><?php echo esc_html($title); ?></h2>
        <?php endif; ?>
        <?php if ($body) : ?>
        <p class="campaign-popup__body"><?php echo esc_html($body); ?></p>
        <?php endif; ?>
        <?php if ($cta_t && $cta_u) : ?>
        <a class="btn btn-violet rounded-full campaign-popup__cta" href="<?php echo esc_url(function_exists('nasim_url') ? nasim_url($cta_u) : $cta_u); ?>"><?php echo esc_html($cta_t); ?></a>
        <?php endif; ?>
      </div>
    </div>
    <?php
}
add_action('wp_footer', 'nasim_render_site_engagement', 40);

/**
 * Register engagement settings on the general / social tabs.
 */
function nasim_register_engagement_settings(): void
{
    if (!class_exists('\\MinoOption\\Settings') && !class_exists('MinoOption\\Settings')) {
        // Fallback: settings registered via theme-settings helpers below.
    }
}
add_action('after_setup_theme', 'nasim_register_engagement_settings', 40);

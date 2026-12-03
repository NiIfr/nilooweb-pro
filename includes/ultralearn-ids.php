<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Public CPT / taxonomy / admin-page IDs use the ultralearn_* prefix.
 * One-time remap keeps any leftover nasim_* rows from older theme installs.
 */

define('ULTRALEARN_IDS_VERSION', '1');

/**
 * @return array<string,string> old => new post_type / taxonomy
 */
function ultralearn_legacy_type_map(): array
{
    return [
        'nasim_course'        => 'ultralearn_course',
        'nasim_bundle'        => 'ultralearn_bundle',
        'nasim_plan'          => 'ultralearn_plan',
        'nasim_tv'            => 'ultralearn_tv',
        'nasim_student_work'  => 'ultralearn_student_work',
        'nasim_testimonial'   => 'ultralearn_testimonial',
        'nasim_product'       => 'ultralearn_product',
        'nasim_course_cat'    => 'ultralearn_course_cat',
        'nasim_product_cat'   => 'ultralearn_product_cat',
    ];
}

function ultralearn_maybe_remap_legacy_ids(): void
{
    if (get_option('ultralearn_ids_version') === ULTRALEARN_IDS_VERSION) {
        return;
    }

    global $wpdb;

    foreach (ultralearn_legacy_type_map() as $old => $new) {
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->posts} SET post_type = %s WHERE post_type = %s",
            $new,
            $old
        ));
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->term_taxonomy} SET taxonomy = %s WHERE taxonomy = %s",
            $new,
            $old
        ));
    }

    update_option('ultralearn_ids_version', ULTRALEARN_IDS_VERSION, false);
    delete_option('nasim_rewrite_version');
    flush_rewrite_rules(false);
}
add_action('init', 'ultralearn_maybe_remap_legacy_ids', 3);

/**
 * Old admin page slugs → ultralearn_*.
 */
function ultralearn_redirect_legacy_admin_pages(): void
{
    if (!is_admin() || empty($_GET['page'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        return;
    }

    $page = sanitize_key(wp_unslash((string) $_GET['page'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $map  = [
        'nasim-payments'         => 'ultralearn-payments',
        'nasim-payment-settings' => 'ultralearn-payment-settings',
        'nasim-migration'        => 'ultralearn-migration',
        'nasim-wallet'           => 'ultralearn-wallet',
        'nasim-woo-import'       => 'ultralearn-woo-import',
        'nasim-newsletter'       => 'ultralearn-newsletter',
        'nasim-access'           => 'ultralearn-access',
        'nasim-tickets'          => 'ultralearn-tickets',
        'nasim-licenses'         => 'ultralearn-licenses',
        'nasim-contact-messages' => 'ultralearn-contact-messages',
    ];

    if (!isset($map[$page])) {
        return;
    }

    $args = wp_unslash($_GET); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $args['page'] = $map[$page];
    if (!empty($args['post_type'])) {
        $pt = sanitize_key((string) $args['post_type']);
        $types = ultralearn_legacy_type_map();
        if (isset($types[$pt])) {
            $args['post_type'] = $types[$pt];
        }
    }

    $base = !empty($args['post_type']) ? 'edit.php' : 'admin.php';
    wp_safe_redirect(add_query_arg(array_map('sanitize_text_field', $args), admin_url($base)));
    exit;
}
add_action('admin_init', 'ultralearn_redirect_legacy_admin_pages', 1);

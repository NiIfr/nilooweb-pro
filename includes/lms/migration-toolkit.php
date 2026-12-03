<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Staging-safe migration toolkit: Amoozeshyar / WooCommerce → Ultra Learn LMS.
 * Every step is idempotent and can be re-run without duplicating rows.
 */

define('NASIM_MIGRATION_BATCH', 500);
define('NASIM_MIGRATION_TIME_BUDGET', 20);

/**
 * Known free Woo course product IDs from production audit.
 *
 * @return int[]
 */
function nasim_migration_free_product_ids(): array
{
    return apply_filters('nasim_migration_free_product_ids', [1234, 2179, 2733, 6141, 9334]);
}

/**
 * Map Woo product ID → Dorna LMS course post ID when content lives outside product meta.
 *
 * @return array<int,int>
 */
function nasim_migration_dorna_course_map(): array
{
    return apply_filters('nasim_migration_dorna_course_map', [
        6141 => 6784,
    ]);
}

/**
 * Product title keywords that are plugins/files, not LMS courses.
 *
 * @return string[]
 */
function nasim_migration_non_course_title_needles(): array
{
    return ['پلاگین', 'افزونه', 'اولترا پنل', 'اولترا استوری', 'Ultra Limiter', 'Limiter', 'قرارداد', 'قالب آماده'];
}

function nasim_migration_admin_menu(): void
{
    add_submenu_page(
        'edit.php?post_type=ultralearn_course',
        'مهاجرت از آموزشیار',
        'مهاجرت آموزشیار',
        'manage_options',
        'ultralearn-migration',
        'nasim_render_migration_page'
    );
}
add_action('admin_menu', 'nasim_migration_admin_menu');

function nasim_migration_table_exists(string $table): bool
{
    global $wpdb;

    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    return (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
}

function nasim_migration_is_course_product(int $product_id): bool
{
    if (!function_exists('wc_get_product')) {
        return false;
    }

    $product = wc_get_product($product_id);
    if (!$product) {
        return false;
    }

    $title = $product->get_name();
    foreach (nasim_migration_non_course_title_needles() as $needle) {
        if (false !== mb_stripos($title, $needle)) {
            return false;
        }
    }

    // Explicit free courses always count.
    if (in_array($product_id, nasim_migration_free_product_ids(), true)) {
        return true;
    }

    $cats = wp_get_post_terms($product_id, 'product_cat', ['fields' => 'names']);
    if (is_array($cats)) {
        foreach ($cats as $cat) {
            if (false !== mb_stripos((string) $cat, 'افزونه') || false !== mb_stripos((string) $cat, 'قالب')) {
                return false;
            }
        }
    }

    // Educational signals.
    if (false !== mb_stripos($title, 'آموزش')
        || false !== mb_stripos($title, 'اولترا')
        || false !== mb_stripos($title, 'کپسول')
        || false !== mb_stripos($title, 'چالش')
        || $product->is_downloadable()
        || (string) $product->get_meta('_spotplayer_course') !== ''
    ) {
        return true;
    }

    return (float) $product->get_price() >= 0 && $product->is_virtual();
}

function nasim_migration_course_id_for_product(int $product_id): int
{
    $found = get_posts([
        'post_type'      => 'ultralearn_course',
        'post_status'    => 'any',
        'posts_per_page' => 1,
        'fields'         => 'ids',
        'meta_key'       => '_nasim_wc_product_id',
        'meta_value'     => $product_id,
    ]);

    return $found ? (int) $found[0] : 0;
}

/**
 * @return array{ok:bool,message:string,stats?:array<string,int>}
 */
function nasim_migration_run_step(string $step, bool $dry_run = false): array
{
    if (!current_user_can('manage_options')) {
        return ['ok' => false, 'message' => 'دسترسی غیرمجاز.'];
    }

    switch ($step) {
        case 'courses_free':
            return nasim_migration_import_courses(true, $dry_run);
        case 'courses_paid':
            return nasim_migration_import_courses(false, $dry_run);
        case 'user_phones':
            return nasim_migration_user_phones($dry_run);
        case 'orders_access':
            return nasim_migration_orders_and_payments($dry_run, false);
        case 'orders_access_all':
            return nasim_migration_orders_and_payments($dry_run, true);
        case 'tickets':
            return nasim_migration_tickets($dry_run);
        case 'newsletter':
            return nasim_migration_newsletter($dry_run);
        case 'wallet':
            return nasim_migration_wallet($dry_run);
        case 'archive_products':
            return nasim_migration_archive_non_courses($dry_run);
        default:
            return ['ok' => false, 'message' => 'گام نامعتبر.'];
    }
}

/**
 * @return array{ok:bool,empty?:bool,dry_run?:bool,message:string,stats:array<string,int>}
 */
function nasim_migration_import_courses(bool $free_only, bool $dry_run): array
{
    if (!class_exists('WooCommerce') || !function_exists('nasim_woo_import_product')) {
        return ['ok' => false, 'message' => 'ووکامرس یا ایمپورتر دوره فعال نیست.', 'stats' => []];
    }

    $products = wc_get_products([
        'limit'   => -1,
        'status'  => ['publish', 'draft', 'private'],
        'orderby' => 'ID',
        'order'   => 'ASC',
        'return'  => 'ids',
    ]);

    if (!$products) {
        return [
            'ok'      => false,
            'empty'   => true,
            'message' => 'هیچ محصول ووکامرسی پیدا نشد. روی ساب‌دامین باید همان دیتابیس اصلی (با محصولات) کپی شده باشد.',
            'stats'   => ['imported' => 0, 'updated' => 0, 'skipped' => 0],
        ];
    }

    // Free step always forces known free IDs even if detection heuristics fail.
    $candidate_ids = $free_only
        ? array_values(array_unique(array_merge(nasim_migration_free_product_ids(), array_map('intval', $products))))
        : array_map('intval', $products);

    $imported = 0;
    $skipped  = 0;
    $updated  = 0;
    $missing  = 0;
    $ids      = [];
    $errors   = [];

    foreach ($candidate_ids as $product_id) {
        $product_id = (int) $product_id;
        $product    = wc_get_product($product_id);
        if (!$product) {
            if ($free_only && in_array($product_id, nasim_migration_free_product_ids(), true)) {
                $missing++;
            }
            continue;
        }

        $forced_free = in_array($product_id, nasim_migration_free_product_ids(), true);
        if (!$forced_free && !nasim_migration_is_course_product($product_id)) {
            $skipped++;
            continue;
        }

        $price   = (float) $product->get_price();
        $is_free = $forced_free
            || $price <= 0
            || false !== mb_stripos($product->get_name(), 'رایگان');

        if ($free_only && !$is_free) {
            continue;
        }
        if (!$free_only && $is_free) {
            continue;
        }

        $ids[]    = $product_id;
        $existing = nasim_migration_course_id_for_product($product_id);

        if ($dry_run) {
            $existing ? $updated++ : $imported++;
            continue;
        }

        $course_id = nasim_woo_import_product($product_id, !$is_free);
        if (is_wp_error($course_id)) {
            $skipped++;
            $errors[] = $product_id . ': ' . $course_id->get_error_message();
            continue;
        }

        if ($is_free) {
            update_post_meta($course_id, '_nasim_course_access_mode', 'free');
        }

        $dorna = nasim_migration_dorna_curriculum_for_product($product_id);
        if ($dorna) {
            update_post_meta($course_id, '_nasim_curriculum', $dorna);
        } else {
            $curriculum = function_exists('nasim_woo_build_curriculum_from_product')
                ? nasim_woo_build_curriculum_from_product($product)
                : [];
            if ($curriculum) {
                update_post_meta($course_id, '_nasim_curriculum', $curriculum);
            }
        }

        if ($is_free && 'publish' !== get_post_status($course_id) && $forced_free) {
            wp_update_post(['ID' => $course_id, 'post_status' => 'publish']);
        }

        update_post_meta($course_id, '_nasim_migrated_from', 'woocommerce');
        $existing ? $updated++ : $imported++;
    }

    $label = $free_only ? 'دوره‌های رایگان' : 'دوره‌های پولی';
    $total = $imported + $updated;
    $empty = $total <= 0;

    $msg = $dry_run
        ? sprintf('شبیه‌سازی %s (چیزی ذخیره نشد): %d جدید / %d به‌روزرسانی', $label, $imported, $updated)
        : sprintf('%s ذخیره شد: %d جدید، %d به‌روز. ID محصولات: %s', $label, $imported, $updated, implode(', ', $ids) ?: '—');

    if ($missing) {
        $msg .= sprintf(' | %d شناسه رایگان در ووکامرس این سایت نیست.', $missing);
    }
    if ($errors) {
        $msg .= ' | خطا: ' . implode('؛ ', array_slice($errors, 0, 3));
    }
    if ($empty && !$dry_run) {
        $msg = $label . ' منتقل نشد (۰ مورد). اول مطمئن شو محصولات ووکامرس روی همین ساب‌دامین هستند.';
    }

    return [
        'ok'      => !$empty || $dry_run,
        'empty'   => $empty,
        'dry_run' => $dry_run,
        'message' => $msg,
        'stats'   => compact('imported', 'updated', 'skipped', 'missing'),
    ];
}

/**
 * @return array<int, array{title:string,lessons:array<int,array<string,mixed>>}>|null
 */
function nasim_migration_dorna_curriculum_for_product(int $product_id): ?array
{
    global $wpdb;

    $map = nasim_migration_dorna_course_map();
    if (empty($map[$product_id])) {
        return null;
    }

    $dorna_id = (int) $map[$product_id];
    $contents = $wpdb->prefix . 'dorna_course_contents';
    $media    = $wpdb->prefix . 'dorna_media';

    if (!nasim_migration_table_exists($contents)) {
        return null;
    }

    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$contents} WHERE post_id = %d ORDER BY _row ASC, _index ASC, id ASC",
        $dorna_id
    ));

    if (!$rows) {
        return null;
    }

    $has_media = nasim_migration_table_exists($media);
    $lessons   = [];
    $base      = trailingslashit(apply_filters(
        'nasim_migration_dorna_media_base',
        content_url('uploads/dorna/')
    ));

    foreach ($rows as $row) {
        if ('video' !== (string) $row->_type && 'file' !== (string) $row->_type) {
            continue;
        }

        $url = trim((string) ($row->stream_url ?? ''));
        if ('' === $url && $has_media && (int) $row->file_id > 0) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $path = (string) $wpdb->get_var($wpdb->prepare(
                "SELECT _path FROM {$media} WHERE id = %d",
                (int) $row->file_id
            ));
            if ($path) {
                $url = $base . ltrim($path, '/');
            }
        }

        $duration = '';
        $secs     = (int) ($row->_duration ?? 0);
        if ($secs > 0) {
            $duration = sprintf('%d:%02d', intdiv($secs, 60), $secs % 60);
        }

        $id = substr(md5('dorna|' . $dorna_id . '|' . $row->id), 0, 12);
        $embed = ($url && function_exists('nasim_normalize_lesson_embed'))
            ? nasim_normalize_lesson_embed($url)
            : $url;

        $lessons[] = [
            'id'             => $id,
            'title'          => sanitize_text_field((string) $row->_title),
            'type'           => '',
            'duration'       => $duration,
            'description'    => '',
            'overview'       => '',
            'embed'          => $embed,
            'is_free'        => !empty($row->_preview) || !empty($row->preview_user),
            'resource_title' => '',
            'resource_url'   => $embed ? '' : esc_url_raw($url),
        ];
    }

    if (!$lessons) {
        return null;
    }

    return [
        [
            'title'   => 'جلسات چالش',
            'lessons' => $lessons,
        ],
    ];
}

/**
 * Total completed Woo line-items that should become LMS payment rows.
 * Uses wc_order_stats (covers orders missing from HPOS wc_orders).
 */
function nasim_migration_completed_line_total(): int
{
    global $wpdb;

    $stats  = $wpdb->prefix . 'wc_order_stats';
    $lookup = $wpdb->prefix . 'wc_order_product_lookup';

    if (nasim_migration_table_exists($stats) && nasim_migration_table_exists($lookup)) {
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (int) $wpdb->get_var(
            "SELECT COUNT(*)
             FROM {$lookup} l
             INNER JOIN {$stats} s ON s.order_id = l.order_id
             WHERE s.status IN ('wc-completed','completed')"
        );
    }

    $orders = $wpdb->prefix . 'wc_orders';
    if (nasim_migration_table_exists($orders) && nasim_migration_table_exists($lookup)) {
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (int) $wpdb->get_var(
            "SELECT COUNT(*)
             FROM {$lookup} l
             INNER JOIN {$orders} o ON o.id = l.order_id
             WHERE o.status IN ('wc-completed','completed')"
        );
    }

    return 0;
}

/**
 * @return object[]
 */
function nasim_migration_fetch_order_lines(int $offset, int $batch): array
{
    global $wpdb;

    $stats  = $wpdb->prefix . 'wc_order_stats';
    $lookup = $wpdb->prefix . 'wc_order_product_lookup';
    $orders = $wpdb->prefix . 'wc_orders';

    // Preferred: stats + lookup catches ~5.5k completed lines (including pre-HPOS orders).
    if (nasim_migration_table_exists($stats) && nasim_migration_table_exists($lookup)) {
        $tx_select = nasim_migration_table_exists($orders)
            ? 'o.transaction_id, o.billing_email'
            : "'' AS transaction_id, '' AS billing_email";
        $tx_join = nasim_migration_table_exists($orders)
            ? "LEFT JOIN {$orders} o ON o.id = s.order_id"
            : '';

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT s.order_id,
                    COALESCE(NULLIF(l.customer_id, 0), s.customer_id) AS customer_id,
                    s.total_sales AS total_amount,
                    s.payment_method,
                    s.date_created_gmt,
                    l.order_item_id,
                    l.product_id,
                    l.product_gross_revenue,
                    {$tx_select}
             FROM {$stats} s
             INNER JOIN {$lookup} l ON l.order_id = s.order_id
             {$tx_join}
             WHERE s.status IN ('wc-completed','completed')
             ORDER BY s.order_id ASC, l.order_item_id ASC
             LIMIT %d OFFSET %d",
            $batch,
            $offset
        ));

        return is_array($rows) ? $rows : [];
    }

    if (nasim_migration_table_exists($orders) && nasim_migration_table_exists($lookup)) {
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT o.id AS order_id, o.customer_id, o.total_amount, o.payment_method, o.transaction_id,
                    o.date_created_gmt, o.billing_email, l.order_item_id, l.product_id, l.product_gross_revenue
             FROM {$orders} o
             INNER JOIN {$lookup} l ON l.order_id = o.id
             WHERE o.status IN ('wc-completed','completed')
             ORDER BY o.id ASC, l.order_item_id ASC
             LIMIT %d OFFSET %d",
            $batch,
            $offset
        ));

        return is_array($rows) ? $rows : [];
    }

    return [];
}

/**
 * Grant LMS access from completed WC orders and copy ALL line payments into nasim_payments.
 *
 * @return array{ok:bool,message:string,stats:array<string,int>,continue?:bool}
 */
function nasim_migration_orders_and_payments(bool $dry_run, bool $run_all = false): array
{
    global $wpdb;

    if (!class_exists('WooCommerce')) {
        return ['ok' => false, 'message' => 'ووکامرس فعال نیست.', 'stats' => []];
    }

    if (function_exists('nasim_install_payments_table')) {
        nasim_install_payments_table();
    }

    $state_key = 'nasim_migration_orders_offset';
    $offset    = absint(get_option($state_key, 0));
    $batch     = NASIM_MIGRATION_BATCH;
    $total     = nasim_migration_completed_line_total();
    $payments_table = nasim_payments_table();

    $granted = 0;
    $payments = 0;
    $skipped = 0;
    $dupes = 0;
    $processed = 0;
    $started = time();
    $done = false;

    do {
        $rows = nasim_migration_fetch_order_lines($offset, $batch);
        if (!$rows) {
            $done = true;
            break;
        }

        foreach ($rows as $row) {
            $processed++;
            $product_id = (int) $row->product_id;
            $order_id   = (int) $row->order_id;
            $item_id    = isset($row->order_item_id) ? (int) $row->order_item_id : 0;
            $course_id  = $product_id ? nasim_migration_course_id_for_product($product_id) : 0;

            $user_id = (int) ($row->customer_id ?? 0);
            if ($user_id <= 0 && !empty($row->billing_email) && is_email($row->billing_email)) {
                $u = get_user_by('email', $row->billing_email);
                $user_id = $u ? (int) $u->ID : 0;
            }

            $note_marker = $item_id
                ? 'wc_item:' . $item_id
                : 'wc_order:' . $order_id . '|product:' . $product_id;

            $title = '';
            if ($course_id) {
                $title = get_the_title($course_id);
            }
            if (!$title && function_exists('wc_get_product')) {
                $product = wc_get_product($product_id);
                $title = $product ? $product->get_name() : '';
            }
            if (!$title) {
                $title = $product_id ? ('محصول #' . $product_id) : ('سفارش #' . $order_id);
            }

            $toman = (int) round((float) ($row->product_gross_revenue ?? 0));
            // Keep free lines at 0; only fall back to order total when this is the sole unknown amount.
            if ($toman < 0) {
                $toman = 0;
            }
            $rial = $toman * 10;

            if ($dry_run) {
                $payments++;
                if ($course_id && $user_id > 0) {
                    $granted++;
                }
                continue;
            }

            if ($course_id && $user_id > 0 && function_exists('nasim_grant_course_access')) {
                if (nasim_grant_course_access($user_id, $course_id)) {
                    $granted++;
                }
            }

            $legacy_marker = 'wc_order:' . $order_id . '|product:' . $product_id;
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $exists = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$payments_table} WHERE note LIKE %s OR note LIKE %s LIMIT 1",
                '%' . $wpdb->esc_like($note_marker) . '%',
                '%' . $wpdb->esc_like($legacy_marker) . '%'
            ));
            if ($exists) {
                $dupes++;
                continue;
            }

            $track        = $item_id ? 'wc-item-' . $item_id : 'wc-' . $order_id . '-' . $product_id;
            $legacy_track = 'wc-' . $order_id . '-' . $product_id;

            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            if ($wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$payments_table} WHERE track_id IN (%s,%s) LIMIT 1",
                $track,
                $legacy_track
            ))) {
                $dupes++;
                continue;
            }

            $plan_id = $course_id ? (int) get_post_meta($course_id, '_nasim_linked_plan_id', true) : 0;
            $created = !empty($row->date_created_gmt) ? (string) $row->date_created_gmt : current_time('mysql', true);
            $gateway = sanitize_key((string) ($row->payment_method ?? '')) ?: 'woocommerce';
            $ref     = sanitize_text_field((string) ($row->transaction_id ?? ''));

            $wpdb->insert($payments_table, [
                'user_id'       => max(0, $user_id),
                'plan_id'       => $plan_id,
                'plan_title'    => mb_substr($title, 0, 191),
                'duration_days' => 0,
                'amount'        => max(0, $rial),
                'status'        => $rial > 0 ? 'paid' : 'manual',
                'gateway'       => mb_substr($gateway, 0, 32),
                'track_id'      => $track,
                'ref_number'    => mb_substr($ref, 0, 64),
                'card_number'   => '',
                'note'          => mb_substr('مهاجرت ووکامرس ' . $note_marker . ' order:' . $order_id, 0, 255),
                'created_at'    => $created,
                'paid_at'       => $created,
            ], ['%d', '%d', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s']);

            if ($wpdb->insert_id) {
                $payments++;
            } else {
                $skipped++;
            }
        }

        $offset += $batch;
        if (!$dry_run) {
            update_option($state_key, $offset, false);
        }

        if (!$run_all || $dry_run) {
            break;
        }
    } while ((time() - $started) < NASIM_MIGRATION_TIME_BUDGET);

    if ($done && !$dry_run) {
        update_option($state_key, 0, false);
    }

    $migrated_now = function_exists('nasim_payments_table') && nasim_migration_table_exists(nasim_payments_table())
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        ? (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . nasim_payments_table() . " WHERE note LIKE '%مهاجرت ووکامرس%'")
        : 0;

    $progress = $total > 0 ? min(100, (int) round(100 * min($offset, $total) / $total)) : 0;
    $continue = !$done && !$dry_run && $offset < $total;

    if ($done) {
        $msg = sprintf(
            'تمام شد. هدف حدود %s خط سفارش completed بود. الان %s تراکنش مهاجرت‌شده در جدول قالب است. این دور: +%s تراکنش، %s دسترسی، %s تکراری.',
            number_format_i18n($total),
            number_format_i18n($migrated_now),
            number_format_i18n($payments),
            number_format_i18n($granted),
            number_format_i18n($dupes)
        );
    } else {
        $msg = sprintf(
            '%s پیشرفت %s٪ — آفست %s از %s. این دور: +%s تراکنش، %s دسترسی، %s تکراری، %s رد. %s',
            $dry_run ? 'شبیه‌سازی (ذخیره نشد)' : 'ذخیره شد',
            number_format_i18n($progress),
            number_format_i18n(min($offset, $total)),
            number_format_i18n($total),
            number_format_i18n($payments),
            number_format_i18n($granted),
            number_format_i18n($dupes),
            number_format_i18n($skipped),
            $continue ? 'دوباره «اجرای واقعی / همه» را بزن تا ادامه پیدا کند.' : ''
        );
    }

    return [
        'ok'       => $payments > 0 || $dupes > 0 || $done || $dry_run,
        'empty'    => ($payments + $dupes + $granted) <= 0 && !$done,
        'dry_run'  => $dry_run,
        'continue' => $continue,
        'message'  => $msg,
        'stats'    => compact('granted', 'payments', 'skipped', 'dupes', 'processed', 'total', 'offset', 'migrated_now'),
    ];
}

/**
 * Copy Digits / Woo / LoginX / Amoozeshyar phones into canonical nasim_mobile.
 *
 * @return array{ok:bool,empty?:bool,dry_run?:bool,message:string,stats:array<string,int>}
 */
function nasim_migration_user_phones(bool $dry_run): array
{
    if (!function_exists('nasim_normalize_mobile') || !function_exists('nasim_set_user_mobile')) {
        return ['ok' => false, 'message' => 'توابع موبایل قالب در دسترس نیست.', 'stats' => []];
    }

    $keys = function_exists('nasim_mobile_legacy_meta_keys')
        ? array_values(array_diff(nasim_mobile_legacy_meta_keys(), ['nasim_mobile']))
        : ['digits_phone', 'billing_phone', 'mobile', 'phone', 'amzshyar_phone', '_niloo_phone_e164'];

    $users = get_users([
        'fields' => ['ID'],
        'number' => -1,
    ]);

    $updated   = 0;
    $already   = 0;
    $missing   = 0;
    $conflicts = 0;
    $claimed   = [];

    // Prefill claimed map from existing canonical mobiles to avoid duplicates.
    foreach ($users as $user) {
        $uid = (int) $user->ID;
        $existing = nasim_normalize_mobile((string) get_user_meta($uid, 'nasim_mobile', true));
        if ($existing) {
            $claimed[$existing] = $uid;
        }
    }

    foreach ($users as $user) {
        $uid = (int) $user->ID;
        $current = nasim_normalize_mobile((string) get_user_meta($uid, 'nasim_mobile', true));
        if ($current) {
            $already++;
            continue;
        }

        $found = '';
        foreach ($keys as $key) {
            $raw = get_user_meta($uid, $key, true);
            if (is_array($raw)) {
                $raw = (string) reset($raw);
            }
            $found = nasim_normalize_mobile((string) $raw);
            if ($found) {
                break;
            }
        }

        if (!$found) {
            $missing++;
            continue;
        }

        if (isset($claimed[$found]) && (int) $claimed[$found] !== $uid) {
            $conflicts++;
            continue;
        }

        if ($dry_run) {
            $claimed[$found] = $uid;
            $updated++;
            continue;
        }

        if (nasim_set_user_mobile($uid, $found)) {
            $claimed[$found] = $uid;
            $updated++;
        } else {
            $missing++;
        }
    }

    $empty = $updated <= 0 && $already <= 0;
    $msg   = sprintf(
        '%s موبایل کاربران: %s پر شد، %s از قبل داشت، %s بدون شماره معتبر، %s تداخل شماره تکراری.',
        $dry_run ? 'شبیه‌سازی (ذخیره نشد)' : 'ذخیره شد',
        number_format_i18n($updated),
        number_format_i18n($already),
        number_format_i18n($missing),
        number_format_i18n($conflicts)
    );

    return [
        'ok'      => !$empty || $dry_run || $already > 0,
        'empty'   => $empty,
        'dry_run' => $dry_run,
        'message' => $msg,
        'stats'   => compact('updated', 'already', 'missing', 'conflicts'),
    ];
}

/**
 * @return array{ok:bool,message:string,stats:array<string,int>}
 */
function nasim_migration_tickets(bool $dry_run): array
{
    global $wpdb;

    if (function_exists('nasim_install_tickets_tables')) {
        nasim_install_tickets_tables();
    }

    $src = $wpdb->prefix . 'amzshyar_tickets';
    if (!nasim_migration_table_exists($src)) {
        return ['ok' => false, 'message' => 'جدول amzshyar_tickets پیدا نشد.', 'stats' => []];
    }

    $tickets = nasim_tickets_table();
    $replies = nasim_ticket_replies_table();
    $map_opt = 'nasim_migration_ticket_id_map';
    $id_map  = get_option($map_opt, []);
    if (!is_array($id_map)) {
        $id_map = [];
    }

    $dept_map = [
        1 => 'technical',
        2 => 'presale',
        3 => 'billing',
    ];

    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $roots = $wpdb->get_results("SELECT * FROM {$src} WHERE parent_id = 0 ORDER BY id ASC");
    $ticket_count = 0;
    $reply_count  = 0;

    foreach ($roots as $root) {
        $old_id = (int) $root->id;
        if (isset($id_map[$old_id])) {
            $ticket_count++;
            continue;
        }

        if ($dry_run) {
            $ticket_count++;
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $reply_count += (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$src} WHERE parent_id = %d",
                $old_id
            ));
            // Root body counts as first reply too.
            $reply_count++;
            continue;
        }

        $created = nasim_migration_ts_to_mysql($root->create_date);
        $updated = nasim_migration_ts_to_mysql($root->update_time) ?: $created;
        $status  = sanitize_key((string) $root->status);
        if (!in_array($status, ['open', 'answered', 'closed'], true)) {
            $status = 'open';
        }

        $product_id = (int) $root->post_id;
        $course_id  = $product_id ? nasim_migration_course_id_for_product($product_id) : 0;

        $wpdb->insert($tickets, [
            'user_id'     => (int) $root->user_id,
            'subject'     => mb_substr((string) ($root->title ?: 'تیکت #' . $old_id), 0, 191),
            'department'  => $dept_map[(int) $root->department_id] ?? 'technical',
            'priority'    => 'normal',
            'status'      => $status,
            'product_id'  => $course_id ?: $product_id,
            'site_url'    => '',
            'created_at'  => $created,
            'updated_at'  => $updated,
        ], ['%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s']);

        $new_id = (int) $wpdb->insert_id;
        if (!$new_id) {
            continue;
        }

        $id_map[$old_id] = $new_id;
        $ticket_count++;

        $attach = nasim_migration_ticket_first_attachment((string) $root->files);
        $wpdb->insert($replies, [
            'ticket_id'       => $new_id,
            'user_id'         => (int) $root->user_id,
            'is_staff'        => 0,
            'message'         => (string) $root->content,
            'attachment'      => $attach['url'],
            'attachment_name' => $attach['name'],
            'created_at'      => $created,
        ], ['%d', '%d', '%d', '%s', '%s', '%s', '%s']);
        $reply_count++;

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $children = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$src} WHERE parent_id = %d ORDER BY id ASC",
            $old_id
        ));

        foreach ($children as $child) {
            $child_attach = nasim_migration_ticket_first_attachment((string) $child->files);
            // Prefer operator_id as staff signal from Amoozeshyar.
            $is_staff = (int) $child->operator_id > 0 ? 1 : 0;

            $wpdb->insert($replies, [
                'ticket_id'       => $new_id,
                'user_id'         => (int) ($is_staff && (int) $child->operator_id ? $child->operator_id : $child->user_id),
                'is_staff'        => $is_staff ? 1 : 0,
                'message'         => (string) $child->content,
                'attachment'      => $child_attach['url'],
                'attachment_name' => $child_attach['name'],
                'created_at'      => nasim_migration_ts_to_mysql($child->create_date),
            ], ['%d', '%d', '%d', '%s', '%s', '%s', '%s']);
            $reply_count++;
        }
    }

    if (!$dry_run) {
        update_option($map_opt, $id_map, false);
    }

    return [
        'ok'      => true,
        'message' => sprintf('%s تیکت: %d ریشه، %d پیام/پاسخ.', $dry_run ? 'Dry-run' : 'مهاجرت', $ticket_count, $reply_count),
        'stats'   => ['tickets' => $ticket_count, 'replies' => $reply_count],
    ];
}

/**
 * @return array{url:string,name:string}
 */
function nasim_migration_ticket_first_attachment(string $files_raw): array
{
    $out = ['url' => '', 'name' => ''];
    if ('' === $files_raw) {
        return $out;
    }

    $files = maybe_unserialize($files_raw);
    if (!is_array($files) || !$files) {
        return $out;
    }

    $first = $files[0] ?? reset($files);
    if (!is_array($first)) {
        return $out;
    }

    $url = (string) ($first['url'] ?? '');
    if ($url) {
        $out['url']  = esc_url_raw($url);
        $out['name'] = sanitize_file_name(basename(parse_url($url, PHP_URL_PATH) ?: 'attachment'));
    }

    return $out;
}

function nasim_migration_ts_to_mysql($value): string
{
    $value = trim((string) $value);
    if ('' === $value || '0' === $value) {
        return current_time('mysql', true);
    }
    if (ctype_digit($value)) {
        return gmdate('Y-m-d H:i:s', (int) $value);
    }
    $ts = strtotime($value);

    return $ts ? gmdate('Y-m-d H:i:s', $ts) : current_time('mysql', true);
}

/**
 * Amoozeshyar newsletter is phone-based (760 numbers).
 *
 * @return array{ok:bool,message:string,stats:array<string,int>}
 */
function nasim_migration_newsletter(bool $dry_run): array
{
    global $wpdb;

    $src = $wpdb->prefix . 'amzshyar_newsletter';
    if (!nasim_migration_table_exists($src)) {
        return ['ok' => false, 'message' => 'جدول amzshyar_newsletter پیدا نشد.', 'stats' => []];
    }

    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $rows = $wpdb->get_results("SELECT type, value FROM {$src}");
    $list = nasim_newsletter_subscribers();
    $added = 0;
    $dupes = 0;

    foreach ($rows as $row) {
        $type  = sanitize_key((string) $row->type);
        $value = trim((string) $row->value);
        if ('' === $value) {
            continue;
        }

        if ('phone' === $type || preg_match('/^09\d{9}$/', $value)) {
            $phone = preg_replace('/\D+/', '', $value);
            if (function_exists('nasim_normalize_mobile')) {
                $normalized = nasim_normalize_mobile($phone);
                if ($normalized) {
                    $phone = $normalized;
                }
            }
            $key = 'phone:' . $phone;
            if (isset($list[$key])) {
                $dupes++;
                continue;
            }
            if (!$dry_run) {
                $list[$key] = [
                    'email'  => '',
                    'phone'  => $phone,
                    'time'   => time(),
                    'source' => 'amzshyar',
                ];
            }
            $added++;
            continue;
        }

        $email = sanitize_email($value);
        if (!is_email($email)) {
            continue;
        }
        $key = strtolower($email);
        if (isset($list[$key])) {
            $dupes++;
            continue;
        }
        if (!$dry_run) {
            $list[$key] = [
                'email'  => $email,
                'phone'  => '',
                'time'   => time(),
                'source' => 'amzshyar',
            ];
        }
        $added++;
    }

    if (!$dry_run && $added) {
        update_option('nasim_newsletter', $list, false);
    }

    return [
        'ok'      => true,
        'message' => sprintf('%s خبرنامه: %d عضو جدید، %d تکراری. (عمدتاً موبایل)', $dry_run ? 'Dry-run' : 'مهاجرت', $added, $dupes),
        'stats'   => ['added' => $added, 'duplicates' => $dupes],
    ];
}

/**
 * @return array{ok:bool,message:string,stats:array<string,int>}
 */
function nasim_migration_wallet(bool $dry_run): array
{
    global $wpdb;

    if (function_exists('nasim_install_wallet_table')) {
        nasim_install_wallet_table();
    }

    $src = $wpdb->prefix . 'woo_wallet_transactions';
    if (!nasim_migration_table_exists($src)) {
        return ['ok' => false, 'message' => 'جدول woo_wallet_transactions پیدا نشد.', 'stats' => []];
    }

    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $rows = $wpdb->get_results("SELECT * FROM {$src} WHERE deleted = 0 ORDER BY transaction_id ASC");
    $wallet = nasim_wallet_table();
    $added = 0;
    $skipped = 0;

    foreach ($rows as $row) {
        $marker = 'woo_wallet:' . (int) $row->transaction_id;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $exists = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wallet} WHERE note LIKE %s LIMIT 1",
            '%' . $wpdb->esc_like($marker) . '%'
        ));
        if ($exists) {
            $skipped++;
            continue;
        }

        $amount = (int) round((float) $row->amount);
        if ('debit' === $row->type) {
            $amount = -abs($amount);
        } else {
            $amount = abs($amount);
        }
        if (0 === $amount) {
            $skipped++;
            continue;
        }

        if ($dry_run) {
            $added++;
            continue;
        }

        $wpdb->insert($wallet, [
            'user_id'    => (int) $row->user_id,
            'amount'     => $amount,
            'type'       => 'admin',
            'status'     => 'posted',
            'ref_id'     => (int) $row->transaction_id,
            'note'       => mb_substr('مهاجرت ' . $marker . ' — ' . (string) $row->details, 0, 255),
            'created_at' => $row->date ?: current_time('mysql', true),
        ], ['%d', '%d', '%s', '%s', '%d', '%s', '%s']);

        if ($wpdb->insert_id) {
            $added++;
        }
    }

    return [
        'ok'      => true,
        'message' => sprintf('%s کیف پول: %d تراکنش منتقل، %d رد/تکراری.', $dry_run ? 'Dry-run' : 'مهاجرت', $added, $skipped),
        'stats'   => ['added' => $added, 'skipped' => $skipped],
    ];
}

/**
 * @return array{ok:bool,message:string,stats:array<string,int>}
 */
function nasim_migration_archive_non_courses(bool $dry_run): array
{
    if (!class_exists('WooCommerce')) {
        return ['ok' => false, 'message' => 'ووکامرس فعال نیست.', 'stats' => []];
    }

    $products = wc_get_products([
        'limit'  => -1,
        'status' => ['publish'],
        'return' => 'ids',
    ]);

    $archived = 0;
    foreach ($products as $product_id) {
        $product_id = (int) $product_id;
        if (nasim_migration_is_course_product($product_id)) {
            continue;
        }
        if ($dry_run) {
            $archived++;
            continue;
        }
        wp_update_post([
            'ID'          => $product_id,
            'post_status' => 'private',
        ]);
        update_post_meta($product_id, '_nasim_archived_non_course', 1);
        $archived++;
    }

    return [
        'ok'      => true,
        'message' => sprintf('%s آرشیو محصولات غیرآموزشی: %d مورد → private (حذف نشده).', $dry_run ? 'Dry-run' : 'انجام شد', $archived),
        'stats'   => ['archived' => $archived],
    ];
}

/**
 * @return array<string,mixed>
 */
function nasim_migration_diagnostics(): array
{
    global $wpdb;

    $prefix = $wpdb->prefix;
    $course_counts = wp_count_posts('ultralearn_course');
    $payments_table = function_exists('nasim_payments_table') ? nasim_payments_table() : $prefix . 'nasim_payments';
    $wallet_table   = function_exists('nasim_wallet_table') ? nasim_wallet_table() : $prefix . 'nasim_wallet';
    $tickets_table  = function_exists('nasim_tickets_table') ? nasim_tickets_table() : $prefix . 'nasim_tickets';

    $woo_products = 0;
    if (function_exists('wc_get_products')) {
        $woo_products = count(wc_get_products([
            'limit'  => -1,
            'status' => ['publish', 'draft', 'private'],
            'return' => 'ids',
        ]));
    }

    $completed_orders = 0;
    $orders_table = $prefix . 'wc_orders';
    $stats_table  = $prefix . 'wc_order_stats';
    if (nasim_migration_table_exists($stats_table)) {
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $completed_orders = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$stats_table} WHERE status IN ('wc-completed','completed')"
        );
    } elseif (nasim_migration_table_exists($orders_table)) {
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $completed_orders = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$orders_table} WHERE status IN ('wc-completed','completed')"
        );
    }

    $line_total = nasim_migration_completed_line_total();

    $pay_count = nasim_migration_table_exists($payments_table)
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        ? (int) $wpdb->get_var("SELECT COUNT(*) FROM {$payments_table}")
        : 0;
    $migrated_pay = nasim_migration_table_exists($payments_table)
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        ? (int) $wpdb->get_var("SELECT COUNT(*) FROM {$payments_table} WHERE note LIKE '%مهاجرت ووکامرس%'")
        : 0;
    $wallet_count = nasim_migration_table_exists($wallet_table)
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        ? (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wallet_table}")
        : 0;
    $ticket_count = nasim_migration_table_exists($tickets_table)
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        ? (int) $wpdb->get_var("SELECT COUNT(*) FROM {$tickets_table}")
        : 0;

    $free_found = 0;
    foreach (nasim_migration_free_product_ids() as $pid) {
        if (function_exists('wc_get_product') && wc_get_product($pid)) {
            $free_found++;
        }
    }

    $user_total = (int) count_users()['total_users'];
    $with_nasim_mobile = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(DISTINCT user_id) FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value <> ''",
        'nasim_mobile'
    ));
    $with_digits = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(DISTINCT user_id) FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value <> ''",
        'digits_phone'
    ));

    return [
        'prefix'            => $prefix,
        'woocommerce'       => class_exists('WooCommerce'),
        'woo_products'      => $woo_products,
        'free_products'     => $free_found,
        'completed_orders'  => $completed_orders,
        'line_total'        => $line_total,
        'courses'           => (int) ($course_counts->publish ?? 0) + (int) ($course_counts->draft ?? 0),
        'payments'          => $pay_count,
        'migrated_payments' => $migrated_pay,
        'wallet_rows'       => $wallet_count,
        'tickets'           => $ticket_count,
        'newsletter'        => count(function_exists('nasim_newsletter_subscribers') ? nasim_newsletter_subscribers() : []),
        'amzshyar_tickets'  => nasim_migration_table_exists($prefix . 'amzshyar_tickets'),
        'amzshyar_news'     => nasim_migration_table_exists($prefix . 'amzshyar_newsletter'),
        'woo_wallet'        => nasim_migration_table_exists($prefix . 'woo_wallet_transactions'),
        'wc_orders'         => nasim_migration_table_exists($orders_table),
        'wc_order_stats'    => nasim_migration_table_exists($stats_table),
        'orders_offset'     => absint(get_option('nasim_migration_orders_offset', 0)),
        'users_total'       => $user_total,
        'users_nasim_mobile'=> $with_nasim_mobile,
        'users_digits'      => $with_digits,
    ];
}

function nasim_render_migration_page(): void
{
    if (!current_user_can('manage_options')) {
        return;
    }

    $result = null;
    if (isset($_POST['nasim_migration_reset_offset']) && check_admin_referer('nasim_migration')) {
        update_option('nasim_migration_orders_offset', 0, false);
        $result = ['ok' => true, 'message' => 'آفست سفارش‌ها ریست شد.'];
    } elseif (isset($_POST['nasim_migration_step']) && check_admin_referer('nasim_migration')) {
        $step    = sanitize_key(wp_unslash($_POST['nasim_migration_step']));
        $dry_run = isset($_POST['nasim_migration_mode']) && 'dry' === sanitize_key(wp_unslash($_POST['nasim_migration_mode']));
        $result  = nasim_migration_run_step($step, $dry_run);
        update_option('nasim_migration_last_result', $result, false);
    }

    $diag  = nasim_migration_diagnostics();
    $line_progress = ((int) $diag['line_total'] > 0)
        ? min(100, (int) round(100 * min((int) $diag['orders_offset'], (int) $diag['line_total']) / (int) $diag['line_total']))
        : 0;
    $steps = [
        'user_phones'       => ['۰) موبایل کاربران', sprintf('Digits/Woo/LoginX → nasim_mobile — الان %s/%s', number_format_i18n((int) $diag['users_nasim_mobile']), number_format_i18n((int) $diag['users_total']))],
        'courses_free'      => ['۱) دوره‌های رایگان → LMS', 'دیسکورد، فتوشاپ، مبتدی، چالش ۱۰روزه، کپسول اولترا'],
        'courses_paid'      => ['۲) دوره‌های پولی → LMS', 'محصولات آموزشی پولی + پلن قیمت'],
        'orders_access'     => ['۳) تراکنش‌ها — یک بسته', sprintf('همه خطوط completed (هدف %s). آفست %s — پیشرفت %s٪', number_format_i18n((int) $diag['line_total']), number_format_i18n((int) $diag['orders_offset']), number_format_i18n($line_progress))],
        'orders_access_all' => ['۳b) تراکنش‌ها — ادامه تا پر شدن زمان', 'چند بسته پشت‌سرهم (~۲۰ثانیه). چندبار بزن تا ۱۰۰٪'],
        'tickets'           => ['۴) تیکت‌ها', 'amzshyar_tickets → تیکت قالب'],
        'newsletter'        => ['۵) خبرنامه', 'موبایل‌های amzshyar_newsletter'],
        'wallet'            => ['۶) کیف پول', 'WooWallet → کیف پول قالب'],
        'archive_products'  => ['۷) آرشیو غیرآموزشی', 'پلاگین/قالب → private'],
    ];

    $notice = 'info';
    if (is_array($result)) {
        if (!empty($result['dry_run'])) {
            $notice = 'info';
        } elseif (!empty($result['empty']) || empty($result['ok'])) {
            $notice = 'error';
        } else {
            $notice = 'success';
        }
    }
    ?>
    <div class="wrap" dir="rtl">
      <h1>مهاجرت آموزشیار / ووکامرس → اولترا لرن</h1>

      <div class="notice notice-warning"><p>
        <strong>مهم:</strong> دکمه «شبیه‌سازی» چیزی ذخیره نمی‌کند.
        برای انتقال واقعی حتماً <strong>اجرای واقعی</strong> را بزن.
        ترتیب: ۰ (موبایل) → ۱ → ۲ → ۳/۳b → ۴ → ۵ → ۶ → ۷.
      </p></div>

      <?php if (is_array($result)) : ?>
        <div class="notice notice-<?php echo esc_attr($notice); ?>"><p><?php echo esc_html($result['message'] ?? ''); ?></p></div>
        <?php if (!empty($result['continue'])) : ?>
          <form id="nasim-migration-auto-continue" method="post">
            <?php wp_nonce_field('nasim_migration'); ?>
            <input type="hidden" name="nasim_migration_step" value="orders_access_all" />
            <input type="hidden" name="nasim_migration_mode" value="run" />
            <p><button class="button button-primary" type="submit">ادامه خودکار تراکنش‌ها</button> <span class="description">۳ ثانیه دیگر خودش ادامه می‌دهد…</span></p>
          </form>
          <script>setTimeout(function(){var f=document.getElementById('nasim-migration-auto-continue'); if(f) f.submit();}, 3000);</script>
        <?php endif; ?>
      <?php endif; ?>

      <h2>وضعیت الان (قبل از اجرا چک کن)</h2>
      <table class="widefat striped" style="max-width:720px;margin-bottom:20px">
        <tbody>
          <tr><th>Table prefix</th><td dir="ltr"><code><?php echo esc_html($diag['prefix']); ?></code></td></tr>
          <tr><th>موبایل کاربران</th><td><strong><?php echo (int) $diag['users_nasim_mobile']; ?></strong> با nasim_mobile از <?php echo (int) $diag['users_total']; ?> کاربر — Digits: <?php echo (int) $diag['users_digits']; ?></td></tr>
          <tr><th>WooCommerce</th><td><?php echo $diag['woocommerce'] ? 'فعال' : 'غیرفعال'; ?> — <?php echo (int) $diag['woo_products']; ?> محصول / <?php echo (int) $diag['free_products']; ?> از ۵ رایگان شناخته‌شده</td></tr>
          <tr><th>سفارش completed</th><td><?php echo (int) $diag['completed_orders']; ?> سفارش — منبع: <?php echo $diag['wc_order_stats'] ? 'wc_order_stats' : ($diag['wc_orders'] ? 'wc_orders' : 'نامشخص'); ?></td></tr>
          <tr><th>خطوط سفارش (هدف تراکنش)</th><td><strong><?php echo (int) $diag['line_total']; ?></strong> خط completed — پیشرفت آفست: <?php echo (int) $diag['orders_offset']; ?> (<?php echo (int) $line_progress; ?>٪)</td></tr>
          <tr><th>دوره‌های LMS</th><td><?php echo (int) $diag['courses']; ?> (ultralearn_course)</td></tr>
          <tr><th>تراکنش‌های قالب</th><td><strong><?php echo (int) $diag['payments']; ?></strong> کل / <strong><?php echo (int) $diag['migrated_payments']; ?></strong> مهاجرت‌شده از ووکامرس</td></tr>
          <tr><th>تیکت قالب</th><td><?php echo (int) $diag['tickets']; ?> — منبع آموزشیار: <?php echo $diag['amzshyar_tickets'] ? 'جدول هست' : 'جدول نیست'; ?></td></tr>
          <tr><th>خبرنامه</th><td><?php echo (int) $diag['newsletter']; ?> — منبع: <?php echo $diag['amzshyar_news'] ? 'جدول هست' : 'جدول نیست'; ?></td></tr>
          <tr><th>کیف پول</th><td><?php echo (int) $diag['wallet_rows']; ?> ردیف — WooWallet: <?php echo $diag['woo_wallet'] ? 'جدول هست' : 'جدول نیست'; ?></td></tr>
        </tbody>
      </table>

      <?php if (!$diag['woocommerce'] || (int) $diag['woo_products'] < 1) : ?>
        <div class="notice notice-error"><p>روی این ساب‌دامین محصول ووکامرس دیده نمی‌شود. مهاجرت به کپی کامل دیتابیس اصلی نیاز دارد؛ فقط نصب قالب کافی نیست.</p></div>
      <?php endif; ?>

      <table class="widefat striped" style="max-width:980px">
        <thead><tr><th>گام</th><th>توضیح</th><th style="width:320px">اجرا</th></tr></thead>
        <tbody>
        <?php foreach ($steps as $key => $meta) : ?>
          <tr>
            <td><strong><?php echo esc_html($meta[0]); ?></strong></td>
            <td><?php echo esc_html($meta[1]); ?></td>
            <td>
              <form method="post" style="display:inline-flex;gap:6px;flex-wrap:wrap;align-items:center">
                <?php wp_nonce_field('nasim_migration'); ?>
                <input type="hidden" name="nasim_migration_step" value="<?php echo esc_attr($key); ?>" />
                <button class="button" type="submit" name="nasim_migration_mode" value="dry">شبیه‌سازی</button>
                <button class="button button-primary" type="submit" name="nasim_migration_mode" value="run" onclick="return confirm('اجرای واقعی این گام انجام شود؟');">اجرای واقعی</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>

      <form method="post" style="margin:16px 0">
        <?php wp_nonce_field('nasim_migration'); ?>
        <button class="button" type="submit" name="nasim_migration_reset_offset" value="1">ریست آفست گام ۳</button>
      </form>

      <h2>بعد از اجرای واقعی کجا ببینی؟</h2>
      <ol style="line-height:1.9;max-width:820px">
        <li>گام ۰: کاربران ← ویرایش یک کاربر قدیمی ← فیلد «شماره موبایل»</li>
        <li>دوره‌ها ← لیست ultralearn_course</li>
        <li>دوره‌ها ← تراکنش‌ها (<code>page=ultralearn-payments</code>)</li>
        <li>پنل کاربر خریدار قدیمی ← دوره‌های من</li>
        <li>منوی پشتیبانی ← تیکت‌ها</li>
        <li>ابزارها ← مشترکان خبرنامه</li>
        <li>کیف پول کاربر ۲۵۲۲</li>
      </ol>
    </div>
    <?php
}

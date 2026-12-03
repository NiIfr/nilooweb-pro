<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Staging-safe migration toolkit: Amoozeshyar / WooCommerce → Ultra Learn LMS.
 * Every step is idempotent and can be re-run without duplicating rows.
 */

define('NASIM_MIGRATION_BATCH', 200);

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
        'edit.php?post_type=nasim_course',
        'مهاجرت از آموزشیار',
        'مهاجرت آموزشیار',
        'manage_options',
        'nasim-migration',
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
        'post_type'      => 'nasim_course',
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
        case 'orders_access':
            return nasim_migration_orders_and_payments($dry_run);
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
 * @return array{ok:bool,message:string,stats:array<string,int>}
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

    $imported = 0;
    $skipped  = 0;
    $updated  = 0;
    $ids      = [];

    foreach ($products as $product_id) {
        $product_id = (int) $product_id;
        if (!nasim_migration_is_course_product($product_id)) {
            $skipped++;
            continue;
        }

        $product = wc_get_product($product_id);
        if (!$product) {
            $skipped++;
            continue;
        }

        $price = (float) $product->get_price();
        $is_free = $price <= 0
            || in_array($product_id, nasim_migration_free_product_ids(), true)
            || false !== mb_stripos($product->get_name(), 'رایگان');

        if ($free_only && !$is_free) {
            continue;
        }
        if (!$free_only && $is_free) {
            continue;
        }

        $ids[] = $product_id;
        $existing = nasim_migration_course_id_for_product($product_id);

        if ($dry_run) {
            $existing ? $updated++ : $imported++;
            continue;
        }

        $course_id = nasim_woo_import_product($product_id, !$is_free);
        if (is_wp_error($course_id)) {
            $skipped++;
            continue;
        }

        if ($is_free) {
            update_post_meta($course_id, '_nasim_course_access_mode', 'free');
        }

        // Prefer Dorna curriculum when mapped (e.g. 10-day challenge).
        $dorna = nasim_migration_dorna_curriculum_for_product($product_id);
        if ($dorna) {
            update_post_meta($course_id, '_nasim_curriculum', $dorna);
        } elseif (!get_post_meta($course_id, '_nasim_curriculum', true)) {
            $curriculum = nasim_woo_build_curriculum_from_product($product);
            if ($curriculum) {
                update_post_meta($course_id, '_nasim_curriculum', $curriculum);
            }
        }

        // Draft free challenge should go live in LMS after import.
        if ($is_free && 'publish' !== get_post_status($course_id) && in_array($product_id, nasim_migration_free_product_ids(), true)) {
            wp_update_post(['ID' => $course_id, 'post_status' => 'publish']);
        }

        update_post_meta($course_id, '_nasim_migrated_from', 'woocommerce');
        $existing ? $updated++ : $imported++;
    }

    $label = $free_only ? 'دوره‌های رایگان' : 'دوره‌های پولی';
    return [
        'ok'      => true,
        'message' => $dry_run
            ? sprintf('Dry-run %s: %d جدید / %d به‌روزرسانی / رد شده غیرمرتبط: %d', $label, $imported, $updated, $skipped)
            : sprintf('%s: %d جدید، %d به‌روز. ID محصولات: %s', $label, $imported, $updated, implode(', ', $ids) ?: '—'),
        'stats'   => compact('imported', 'updated', 'skipped'),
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
 * Grant LMS access from completed WC orders and copy payments into nasim_payments.
 *
 * @return array{ok:bool,message:string,stats:array<string,int>}
 */
function nasim_migration_orders_and_payments(bool $dry_run): array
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

    $orders_table = $wpdb->prefix . 'wc_orders';
    $lookup       = $wpdb->prefix . 'wc_order_product_lookup';
    $use_hpos     = nasim_migration_table_exists($orders_table) && nasim_migration_table_exists($lookup);

    $granted   = 0;
    $payments  = 0;
    $skipped   = 0;
    $processed = 0;

    if ($use_hpos) {
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT o.id AS order_id, o.customer_id, o.total_amount, o.payment_method, o.transaction_id,
                    o.date_created_gmt, o.billing_email, l.product_id, l.product_gross_revenue
             FROM {$orders_table} o
             INNER JOIN {$lookup} l ON l.order_id = o.id
             WHERE o.status IN ('wc-completed','completed') AND o.type = 'shop_order'
             ORDER BY o.id ASC
             LIMIT %d OFFSET %d",
            $batch,
            $offset
        ));
    } else {
        // Legacy shop_order posts fallback.
        $order_ids = get_posts([
            'post_type'      => 'shop_order',
            'post_status'    => ['wc-completed'],
            'posts_per_page' => $batch,
            'offset'         => $offset,
            'orderby'        => 'ID',
            'order'          => 'ASC',
            'fields'         => 'ids',
        ]);
        $rows = [];
        foreach ($order_ids as $oid) {
            $order = wc_get_order($oid);
            if (!$order) {
                continue;
            }
            foreach ($order->get_items() as $item) {
                $pid = (int) $item->get_product_id();
                $rows[] = (object) [
                    'order_id'              => (int) $oid,
                    'customer_id'           => (int) $order->get_customer_id(),
                    'total_amount'          => (float) $order->get_total(),
                    'payment_method'        => (string) $order->get_payment_method(),
                    'transaction_id'        => (string) $order->get_transaction_id(),
                    'date_created_gmt'      => $order->get_date_created() ? $order->get_date_created()->date('Y-m-d H:i:s') : current_time('mysql', true),
                    'billing_email'         => (string) $order->get_billing_email(),
                    'product_id'            => $pid,
                    'product_gross_revenue' => (float) $item->get_total(),
                ];
            }
        }
    }

    if (!$rows) {
        update_option($state_key, 0, false);
        return [
            'ok'      => true,
            'message' => 'همه سفارش‌ها پردازش شدند (آفست ریست شد). دوباره بزن فقط برای موارد جدید کار می‌کند.',
            'stats'   => ['granted' => 0, 'payments' => 0, 'skipped' => 0, 'processed' => 0],
        ];
    }

    $payments_table = nasim_payments_table();

    foreach ($rows as $row) {
        $processed++;
        $product_id = (int) $row->product_id;
        if (!nasim_migration_is_course_product($product_id)) {
            $skipped++;
            continue;
        }

        $course_id = nasim_migration_course_id_for_product($product_id);
        if (!$course_id) {
            $skipped++;
            continue;
        }

        $user_id = (int) $row->customer_id;
        if ($user_id <= 0 && !empty($row->billing_email) && is_email($row->billing_email)) {
            $u = get_user_by('email', $row->billing_email);
            $user_id = $u ? (int) $u->ID : 0;
        }
        if ($user_id <= 0) {
            $skipped++;
            continue;
        }

        $note_marker = 'wc_order:' . (int) $row->order_id . '|product:' . $product_id;

        if ($dry_run) {
            $granted++;
            $payments++;
            continue;
        }

        if (function_exists('nasim_grant_course_access')) {
            nasim_grant_course_access($user_id, $course_id);
            $granted++;
        }

        // Idempotent payment insert.
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $exists = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$payments_table} WHERE note LIKE %s LIMIT 1",
            '%' . $wpdb->esc_like($note_marker) . '%'
        ));

        if ($exists) {
            continue;
        }

        $toman  = (int) round((float) $row->product_gross_revenue);
        if ($toman <= 0) {
            $toman = (int) round((float) $row->total_amount);
        }
        $rial   = max(0, $toman * 10);
        $plan_id = (int) get_post_meta($course_id, '_nasim_linked_plan_id', true);
        $title   = get_the_title($course_id) ?: ('دوره #' . $course_id);
        $created = $row->date_created_gmt ?: current_time('mysql', true);
        $gateway = sanitize_key((string) $row->payment_method) ?: 'woocommerce';
        $track   = 'wc-' . (int) $row->order_id . '-' . $product_id;
        $ref     = sanitize_text_field((string) $row->transaction_id);

        // Avoid unique track_id collisions on re-run variants.
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        if ($wpdb->get_var($wpdb->prepare("SELECT id FROM {$payments_table} WHERE track_id = %s", $track))) {
            continue;
        }

        $wpdb->insert($payments_table, [
            'user_id'       => $user_id,
            'plan_id'       => $plan_id,
            'plan_title'    => mb_substr($title, 0, 191),
            'duration_days' => 0,
            'amount'        => $rial,
            'status'        => $rial > 0 ? 'paid' : 'manual',
            'gateway'       => mb_substr($gateway, 0, 32),
            'track_id'      => $track,
            'ref_number'    => mb_substr($ref, 0, 64),
            'card_number'   => '',
            'note'          => mb_substr('مهاجرت ووکامرس ' . $note_marker, 0, 255),
            'created_at'    => $created,
            'paid_at'       => $created,
        ], ['%d', '%d', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s']);

        if ($wpdb->insert_id) {
            $payments++;
        }
    }

    if (!$dry_run) {
        update_option($state_key, $offset + $batch, false);
    }

    return [
        'ok'      => true,
        'message' => sprintf(
            '%s سفارش‌ها از آفست %d (بسته %d): دسترسی %d، تراکنش %d، رد %d. برای ادامه دوباره همین دکمه را بزن.',
            $dry_run ? 'Dry-run' : 'انجام شد',
            $offset,
            $batch,
            $granted,
            $payments,
            $skipped
        ),
        'stats'   => compact('granted', 'payments', 'skipped', 'processed'),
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

function nasim_render_migration_page(): void
{
    if (!current_user_can('manage_options')) {
        return;
    }

    $result = null;
    if (isset($_POST['nasim_migration_reset_offset']) && check_admin_referer('nasim_migration')) {
        update_option('nasim_migration_orders_offset', 0, false);
        $result = ['ok' => true, 'message' => 'آفست سفارش‌ها ریست شد. گام ۳ از اول شروع می‌شود (تراکنش‌های قبلی تکراری نمی‌شوند).'];
    } elseif (isset($_POST['nasim_migration_step']) && check_admin_referer('nasim_migration')) {
        $step    = sanitize_key(wp_unslash($_POST['nasim_migration_step']));
        $dry_run = !empty($_POST['dry_run']);
        $result  = nasim_migration_run_step($step, $dry_run);
        update_option('nasim_migration_last_result', $result, false);
    }

    $offset = absint(get_option('nasim_migration_orders_offset', 0));
    $steps  = [
        'courses_free'     => ['۱) دوره‌های رایگان → LMS', 'دیسکورد، فتوشاپ، طراحی مبتدی، چالش ۱۰روزه، کپسول اولترا (+ هر محصول رایگان آموزشی)'],
        'courses_paid'     => ['۲) دوره‌های پولی → LMS', 'محصولات آموزشی پولی با پلن خرید'],
        'orders_access'    => ['۳) تراکنش‌ها + دسترسی خریداران', 'سفارش‌های completed → nasim_payments و grant دوره (بسته ۲۰۰تایی؛ آفست فعلی: ' . $offset . ')'],
        'tickets'          => ['۴) تیکت‌ها', 'amzshyar_tickets → nasim_tickets / replies'],
        'newsletter'       => ['۵) خبرنامه', 'شماره‌های amzshyar_newsletter → خبرنامه قالب'],
        'wallet'           => ['۶) کیف پول', 'تراکنش‌های WooWallet → nasim_wallet'],
        'archive_products' => ['۷) آرشیو غیرآموزشی', 'پلاگین/قالب/فایل → private بدون حذف'],
    ];
    ?>
    <div class="wrap" dir="rtl">
      <h1>مهاجرت آموزشیار / ووکامرس → اولترا لرن</h1>
      <p>این صفحه را روی <strong>ساب‌دامین تست</strong> اجرا کن. هر گام را اول با Dry-run بزن، بعد بدون تیک Dry-run. گام‌ها idempotent هستند و با تکرار، داده تکراری نمی‌سازند.</p>

      <div class="notice notice-warning"><p>
        ترتیب پیشنهادی: ۱ → ۲ → ۳ (چندبار تا اتمام سفارش‌ها) → ۴ → ۵ → ۶ → ۷.
        FluentCRM و Ultra Flow را غیرفعال نکن؛ این ابزار به آن‌ها دست نمی‌زند.
      </p></div>

      <?php if (is_array($result)) : ?>
        <div class="notice notice-<?php echo !empty($result['ok']) ? 'success' : 'error'; ?>"><p><?php echo esc_html($result['message'] ?? ''); ?></p></div>
      <?php endif; ?>

      <table class="widefat striped" style="max-width:960px">
        <thead><tr><th>گام</th><th>توضیح</th><th style="width:280px">اجرا</th></tr></thead>
        <tbody>
        <?php foreach ($steps as $key => $meta) : ?>
          <tr>
            <td><strong><?php echo esc_html($meta[0]); ?></strong></td>
            <td><?php echo esc_html($meta[1]); ?></td>
            <td>
              <form method="post" style="display:inline-block;margin:0 0 6px">
                <?php wp_nonce_field('nasim_migration'); ?>
                <input type="hidden" name="nasim_migration_step" value="<?php echo esc_attr($key); ?>" />
                <label style="margin-left:8px"><input type="checkbox" name="dry_run" value="1" checked> Dry-run</label>
                <button class="button button-primary" type="submit">اجرا</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>

      <form method="post" style="margin:16px 0">
        <?php wp_nonce_field('nasim_migration'); ?>
        <button class="button" type="submit" name="nasim_migration_reset_offset" value="1">ریست آفست گام ۳ (سفارش‌ها)</button>
      </form>

      <h2 style="margin-top:28px">چک‌لیست تست روی ساب‌دامین</h2>
      <ol style="line-height:1.9;max-width:820px">
        <li>بعد از گام ۱: در «دوره‌ها» ۵ رایگان را ببین؛ سرفصل دیسکورد/فتوشاپ/مبتدی پر باشد.</li>
        <li>بعد از گام ۲: دوره‌های پولی + پلن قیمت داشته باشند.</li>
        <li>بعد از گام ۳: منوی «تراکنش‌ها» پر شود؛ یک خریدار قدیمی در پنل «دوره‌های من» را ببیند.</li>
        <li>بعد از گام ۴: تیکت‌ها در پیشخوان و پنل کاربر.</li>
        <li>بعد از گام ۵: Tools → مشترکان خبرنامه (شماره موبایل‌ها).</li>
        <li>بعد از گام ۶: کاربر ۲۵۲۲ موجودی ۵۰۰٬۰۰۰ تومان در کیف پول.</li>
        <li>FluentCRM و Ultra Flow را باز کن و فقط سلامت داده را چک کن (مهاجرت جدا لازم نیست).</li>
      </ol>
    </div>
    <?php
}

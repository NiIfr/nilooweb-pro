<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Wallet ledger. Amounts are toman. Positive rows add credit, negative rows spend it.
 * Pending purchase holds reduce the spendable balance until the gateway succeeds or fails.
 */

function nasim_wallet_table()
{
    global $wpdb;

    return $wpdb->prefix . 'nasim_wallet';
}


function nasim_install_wallet_table()
{
    global $wpdb;

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $table   = nasim_wallet_table();
    $charset = $wpdb->get_charset_collate();

    dbDelta("CREATE TABLE {$table} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        user_id bigint(20) unsigned NOT NULL,
        amount bigint(20) NOT NULL DEFAULT 0,
        type varchar(32) NOT NULL DEFAULT '',
        status varchar(20) NOT NULL DEFAULT 'posted',
        ref_id bigint(20) unsigned NOT NULL DEFAULT 0,
        note varchar(255) NOT NULL DEFAULT '',
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY user_status (user_id, status),
        KEY ref_id (ref_id)
    ) {$charset};");
}


/**
 * Spendable balance counts posted rows and pending debits (money reserved for an open checkout).
 */
function nasim_wallet_balance($user_id, $spendable = true)
{
    global $wpdb;

    $table = nasim_wallet_table();
    $user_id = (int) $user_id;

    if ($spendable) {
        $sql = "SELECT COALESCE(SUM(amount), 0) FROM {$table} WHERE user_id = %d AND (status = 'posted' OR (status = 'pending' AND amount < 0))";
    } else {
        $sql = "SELECT COALESCE(SUM(amount), 0) FROM {$table} WHERE user_id = %d AND status = 'posted'";
    }

    return (int) $wpdb->get_var($wpdb->prepare($sql, $user_id)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}


/**
 * @return int Inserted row id
 */
function nasim_wallet_add($user_id, $amount, $type, $note = '', $ref_id = 0, $status = 'posted')
{
    global $wpdb;

    $amount = (int) $amount;

    if ($amount === 0 || $user_id <= 0) {
        return 0;
    }

    $wpdb->insert(nasim_wallet_table(), [
        'user_id'    => (int) $user_id,
        'amount'     => $amount,
        'type'       => sanitize_key($type),
        'status'     => in_array($status, ['posted', 'pending', 'void'], true) ? $status : 'posted',
        'ref_id'     => (int) $ref_id,
        'note'       => mb_substr((string) $note, 0, 255),
        'created_at' => current_time('mysql', true),
    ], ['%d', '%d', '%s', '%s', '%d', '%s', '%s']);

    return (int) $wpdb->insert_id;
}


function nasim_wallet_entries($user_id, $limit = 20)
{
    global $wpdb;

    $table = nasim_wallet_table();

    return $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$table} WHERE user_id = %d AND status <> 'void' ORDER BY id DESC LIMIT %d",
        (int) $user_id,
        (int) $limit
    )); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}


function nasim_wallet_type_label($type)
{
    $labels = [
        'admin'            => 'شارژ توسط مدیر',
        'topup'            => 'شارژ کیف پول',
        'cashback'         => 'هدیه خرید',
        'referral_inviter' => 'پاداش دعوت',
        'referral_new'     => 'هدیه ثبت‌نام با دعوت',
        'purchase'         => 'خرید',
    ];

    return $labels[$type] ?? $type;
}


function nasim_wallet_post_payment($payment_id)
{
    global $wpdb;

    $wpdb->update(
        nasim_wallet_table(),
        ['status' => 'posted'],
        ['ref_id' => (int) $payment_id, 'status' => 'pending'],
        ['%s'],
        ['%d', '%s']
    );
}


function nasim_wallet_void_payment($payment_id)
{
    global $wpdb;

    $wpdb->update(
        nasim_wallet_table(),
        ['status' => 'void'],
        ['ref_id' => (int) $payment_id, 'status' => 'pending'],
        ['%s'],
        ['%d', '%s']
    );
}


function nasim_wallet_is_topup($payment)
{
    return $payment && 0 === (int) $payment->plan_id && 'شارژ کیف پول' === (string) $payment->plan_title;
}


/**
 * Reduce a plan's gateway price by the spendable wallet balance.
 *
 * @param array<string,mixed> $plan
 * @return array<string,mixed>
 */
function nasim_wallet_apply_to_plan($user_id, array $plan, $use)
{
    $plan['wallet_hold'] = 0;

    if (!$use || $user_id <= 0) {
        return $plan;
    }

    $price = (int) ($plan['price'] ?? 0);
    $hold  = min(nasim_wallet_balance($user_id, true), $price);

    if ($hold <= 0) {
        return $plan;
    }

    $plan['wallet_hold'] = $hold;
    $plan['price']       = $price - $hold;

    return $plan;
}


/**
 * Start a purchase, spending wallet first. A zero remainder never opens the gateway.
 *
 * @param array<string,mixed> $plan
 * @return string|WP_Error
 */
function nasim_wallet_begin_checkout($user_id, array $plan, $return_url = '', $gateway = '', $use_wallet = false)
{
    $plan = nasim_wallet_apply_to_plan($user_id, $plan, $use_wallet);

    if ((int) $plan['price'] <= 0 && (int) $plan['wallet_hold'] > 0) {
        $payment_id = nasim_wallet_settle_full($user_id, $plan);

        if (is_wp_error($payment_id)) {
            return $payment_id;
        }

        $payment = nasim_get_payment($payment_id);

        return $payment ? nasim_payment_result_url($payment) : nasim_subscription_url(['tab' => 'courses']);
    }

    return nasim_start_plan_payment($user_id, $plan, $return_url, $gateway);
}


/**
 * Pay a purchase entirely from the wallet and grant access immediately.
 *
 * @param array<string,mixed> $plan
 * @return int|WP_Error
 */
function nasim_wallet_settle_full($user_id, array $plan)
{
    global $wpdb;

    $hold = (int) ($plan['wallet_hold'] ?? 0);

    if ($hold <= 0 || nasim_wallet_balance($user_id, true) < $hold) {
        return new WP_Error('wallet', 'موجودی کیف پول کافی نیست.');
    }

    $now = current_time('mysql', true);

    $wpdb->insert(nasim_payments_table(), [
        'user_id'       => (int) $user_id,
        'plan_id'       => (int) $plan['id'],
        'plan_title'    => (string) $plan['title'],
        'duration_days' => (int) ($plan['days'] ?? 0),
        'amount'        => 0,
        'status'        => 'paid',
        'gateway'       => 'wallet',
        'note'          => 'پرداخت با کیف پول',
        'created_at'    => $now,
        'paid_at'       => $now,
    ], ['%d', '%d', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s']);

    $payment_id = (int) $wpdb->insert_id;

    if (!$payment_id) {
        return new WP_Error('payment', 'ثبت خرید با کیف پول ناموفق بود.');
    }

    nasim_wallet_add($user_id, -$hold, 'purchase', 'خرید با کیف پول', $payment_id, 'posted');

    $payment = nasim_get_payment($payment_id);

    if ($payment) {
        nasim_fulfill_paid_payment($payment);
    }

    return $payment_id;
}


function nasim_wallet_on_payment_paid($payment)
{
    if (!$payment) {
        return false;
    }

    nasim_wallet_post_payment((int) $payment->id);

    if (nasim_wallet_is_topup($payment)) {
        return true;
    }

    nasim_wallet_grant_cashback($payment);

    return false;
}


function nasim_wallet_cashback_percent($payment)
{
    $plan_id = (int) $payment->plan_id;
    $type    = (string) get_post_meta($plan_id, '_nasim_plan_type', true);

    if ('bundle' === $type) {
        $bundle_id = (int) get_post_meta($plan_id, '_nasim_plan_bundle_id', true);

        return $bundle_id ? min(100, (int) get_post_meta($bundle_id, '_nasim_bundle_cashback', true)) : 0;
    }

    $course_id = (int) get_post_meta($plan_id, '_nasim_plan_course_id', true);

    return $course_id ? min(100, (int) get_post_meta($course_id, '_nasim_course_cashback', true)) : 0;
}


function nasim_wallet_grant_cashback($payment)
{
    global $wpdb;

    $user_id = (int) $payment->user_id;
    $percent = nasim_wallet_cashback_percent($payment);
    $paid    = (int) floor(((int) $payment->amount) / 10);

    if ($percent <= 0 || $paid <= 0 || $user_id <= 0) {
        return 0;
    }

    $table  = nasim_wallet_table();
    $exists = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM {$table} WHERE user_id = %d AND type = 'cashback' AND ref_id = %d AND status = 'posted' LIMIT 1",
        $user_id,
        (int) $payment->id
    )); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

    if ($exists) {
        return 0;
    }

    $gift = (int) floor($paid * $percent / 100);

    if ($gift <= 0) {
        return 0;
    }

    $title = (string) $payment->plan_title;
    nasim_wallet_add($user_id, $gift, 'cashback', 'هدیه خرید ' . $title, (int) $payment->id, 'posted');
    nasim_wallet_send_cashback_sms($user_id, $gift, $title);

    return $gift;
}


function nasim_wallet_send_cashback_sms($user_id, $amount, $title)
{
    if (!function_exists('nasim_sms_send_values') || !function_exists('nasim_sms_template') || !nasim_sms_configured()) {
        return;
    }

    $template = nasim_sms_template('cashback');
    $mobile   = function_exists('nasim_get_user_mobile') ? nasim_get_user_mobile($user_id) : '';

    if (!$template || !$mobile) {
        return;
    }

    $user   = get_userdata($user_id);
    $values = [
        'NAME'   => $user ? ($user->first_name ?: $user->display_name) : '',
        'AMOUNT' => function_exists('nasim_fa_digits') ? nasim_fa_digits(number_format((int) $amount)) : (string) $amount,
        'COURSE' => (string) $title,
    ];
    $params = function_exists('nasim_split_list')
        ? nasim_split_list(strtoupper((string) (function_exists('nasim_setting') ? nasim_setting('sms_cashback_params') : 'NAME,AMOUNT,COURSE')))
        : ['NAME', 'AMOUNT', 'COURSE'];
    $ordered = [];

    foreach ($params as $name) {
        if (isset($values[$name])) {
            $ordered[$name] = $values[$name];
        }
    }

    $sent = nasim_sms_send_values($mobile, $template, $ordered ?: $values);

    if (is_wp_error($sent)) {
        error_log(sprintf('[nasim-wallet] cashback sms for user %d: %s', $user_id, $sent->get_error_message())); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
    }
}


function nasim_wallet_checkout_field($user_id)
{
    $balance = nasim_wallet_balance($user_id, true);

    if ($balance <= 0) {
        return;
    }
    ?>
    <label class="flex items-start gap-2 text-sm font-bold">
      <input type="checkbox" name="use_wallet" value="1" class="mt-1" />
      <span>استفاده از کیف پول (موجودی <?php echo esc_html(nasim_format_price($balance)); ?>)</span>
    </label>
    <?php
}


/* -------------------------------------------------------------------------
 * Referral
 * ---------------------------------------------------------------------- */

function nasim_referral_code($user_id)
{
    return strtolower(base_convert((string) ((int) $user_id + 100000), 10, 36));
}


function nasim_referral_user($code)
{
    $code = strtolower(preg_replace('/[^a-z0-9]/', '', (string) $code));

    if ('' === $code) {
        return 0;
    }

    $id = (int) base_convert($code, 36, 10) - 100000;

    return ($id > 0 && get_userdata($id)) ? $id : 0;
}


function nasim_referral_url($user_id)
{
    return add_query_arg('ref', nasim_referral_code($user_id), home_url('/'));
}


function nasim_wallet_capture_referral()
{
    if (!isset($_GET['ref'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        return;
    }

    $code = sanitize_key(wp_unslash($_GET['ref'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

    if (!nasim_referral_user($code)) {
        return;
    }

    $path = defined('COOKIEPATH') ? COOKIEPATH : '/';
    setcookie('nasim_ref', $code, time() + 30 * DAY_IN_SECONDS, $path, COOKIE_DOMAIN, is_ssl(), true);
    $_COOKIE['nasim_ref'] = $code;
}
add_action('init', 'nasim_wallet_capture_referral');


function nasim_wallet_reward_referral($user_id)
{
    $user_id = (int) $user_id;

    if ($user_id <= 0 || get_user_meta($user_id, 'nasim_referred_by', true)) {
        return;
    }

    $inviter = nasim_referral_user($_COOKIE['nasim_ref'] ?? '');

    if (!$inviter || $inviter === $user_id) {
        return;
    }

    $inviter_amount = absint(function_exists('nasim_setting') ? nasim_setting('referral_inviter_amount') : 0);
    $new_amount     = absint(function_exists('nasim_setting') ? nasim_setting('referral_new_amount') : 0);

    update_user_meta($user_id, 'nasim_referred_by', $inviter);

    if ($inviter_amount > 0) {
        nasim_wallet_add($inviter, $inviter_amount, 'referral_inviter', 'ثبت‌نام با کد دعوت', $user_id, 'posted');
    }

    if ($new_amount > 0) {
        nasim_wallet_add($user_id, $new_amount, 'referral_new', 'هدیه ثبت‌نام با کد دعوت', $inviter, 'posted');
    }
}
add_action('nasim_user_registered', 'nasim_wallet_reward_referral');


/* -------------------------------------------------------------------------
 * Panel and top-up
 * ---------------------------------------------------------------------- */

function nasim_render_wallet_panel($user_id)
{
    $balance = nasim_wallet_balance($user_id, true);
    $rows    = nasim_wallet_entries($user_id, 20);
    $link    = nasim_referral_url($user_id);
    $notice  = sanitize_key(wp_unslash($_GET['wallet'] ?? '')); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    ?>
    <h2 class="text-lg font-extrabold">کیف پول</h2>
    <?php if ('invalid' === $notice) : ?>
    <div class="rounded-2xl border border-red-200 bg-red-50 p-4 text-sm font-bold text-red-700" role="alert">مبلغ شارژ معتبر نیست.</div>
    <?php endif; ?>
    <div class="rounded-3xl border border-border bg-card p-6 shadow-soft">
      <p class="text-xs font-bold text-muted-foreground">موجودی قابل استفاده</p>
      <p class="mt-1 text-2xl font-black"><?php echo esc_html(nasim_format_price($balance)); ?></p>
      <p class="mt-2 text-xs font-semibold text-muted-foreground">این موجودی قابل برداشت نقدی نیست و فقط در خرید دوره‌ها و پکیج‌ها استفاده می‌شود.</p>
    </div>

    <form class="rounded-3xl border border-border bg-card p-6 shadow-soft space-y-4" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
      <h3 class="text-base font-extrabold">شارژ کیف پول</h3>
      <input type="hidden" name="action" value="nasim_wallet_topup" />
      <?php wp_nonce_field('nasim_wallet_topup'); ?>
      <div>
        <label for="walletAmount" class="field-label">مبلغ (تومان)</label>
        <input id="walletAmount" class="field" type="number" min="1000" step="1000" name="amount" dir="ltr" required placeholder="100000" />
      </div>
      <?php get_template_part('template-parts/checkout/gateway-selector', null, ['amount' => 0, 'theme' => 'light']); ?>
      <button type="submit" class="btn btn-violet rounded-full font-bold">پرداخت و شارژ</button>
    </form>

    <div class="rounded-3xl border border-border bg-card p-6 shadow-soft space-y-3">
      <h3 class="text-base font-extrabold">لینک دعوت</h3>
      <?php
        $referral_text = function_exists('nasim_setting') ? trim((string) nasim_setting('referral_panel_text')) : '';
        if ('' === $referral_text) {
            $referral_text = 'با این لینک دوستت را دعوت کن. بعد از ثبت‌نام، هدیه طبق تنظیمات بالا به کیف پول هر دوی شما واریز می‌شود.';
        }
      ?>
      <p class="text-xs font-semibold text-muted-foreground"><?php echo esc_html($referral_text); ?></p>
      <input class="field" type="text" readonly dir="ltr" value="<?php echo esc_attr($link); ?>" onclick="this.select()" />
    </div>

    <?php if ($rows) : ?>
    <div class="rounded-3xl border border-border bg-card overflow-hidden shadow-soft">
      <table class="w-full text-sm text-start">
        <thead class="bg-sand text-xs font-extrabold text-muted-foreground border-b border-border">
          <tr>
            <th class="px-5 py-3.5 text-start">شرح</th>
            <th class="px-5 py-3.5 text-start">مبلغ</th>
            <th class="px-5 py-3.5 text-start">وضعیت</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-border">
          <?php foreach ($rows as $row) : ?>
          <tr>
            <td class="px-5 py-4 font-bold"><?php echo esc_html(nasim_wallet_type_label($row->type)); ?></td>
            <td class="px-5 py-4 font-bold" dir="ltr"><?php echo esc_html(($row->amount > 0 ? '+' : '') . nasim_fa_digits(number_format((int) $row->amount))); ?></td>
            <td class="px-5 py-4 text-xs font-bold text-muted-foreground"><?php echo 'pending' === $row->status ? 'در انتظار پرداخت' : 'ثبت شد'; ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
    <?php
}


function nasim_handle_wallet_topup()
{
    if (!is_user_logged_in()) {
        wp_safe_redirect(nasim_auth_url('login', nasim_subscription_url(['tab' => 'wallet'])));
        exit;
    }

    check_admin_referer('nasim_wallet_topup');

    $amount = absint(function_exists('nasim_latin_digits') ? nasim_latin_digits(wp_unslash($_POST['amount'] ?? 0)) : ($_POST['amount'] ?? 0));

    if ($amount < 1000) {
        wp_safe_redirect(nasim_subscription_url(['tab' => 'wallet', 'wallet' => 'invalid']));
        exit;
    }

    $plan = [
        'id'    => 0,
        'title' => 'شارژ کیف پول',
        'days'  => 0,
        'price' => $amount,
        'type'  => 'wallet',
    ];
    $url = nasim_start_plan_payment(get_current_user_id(), $plan, nasim_subscription_url(['tab' => 'wallet']), sanitize_key(wp_unslash($_POST['gateway'] ?? '')));

    if (is_wp_error($url)) {
        wp_safe_redirect(nasim_subscription_url(['tab' => 'wallet', 'nasim_error' => 'gateway']));
        exit;
    }

    wp_redirect($url); // phpcs:ignore WordPress.Security.SafeRedirect
    exit;
}
add_action('admin_post_nasim_wallet_topup', 'nasim_handle_wallet_topup');


/* -------------------------------------------------------------------------
 * Admin credit
 * ---------------------------------------------------------------------- */

function nasim_wallet_admin_menu()
{
    add_submenu_page(
        'edit.php?post_type=ultralearn_course',
        __('کیف پول', 'niloo-web'),
        __('کیف پول', 'niloo-web'),
        'manage_options',
        'ultralearn-wallet',
        'nasim_render_wallet_admin_page'
    );
}
add_action('admin_menu', 'nasim_wallet_admin_menu');


function nasim_render_wallet_admin_page()
{
    if (!current_user_can('manage_options')) {
        return;
    }

    $notice = isset($_GET['credited']) ? absint($_GET['credited']) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $error  = sanitize_key(wp_unslash($_GET['wallet_error'] ?? '')); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    ?>
    <div class="wrap">
      <h1><?php esc_html_e('شارژ کیف پول', 'niloo-web'); ?></h1>
      <?php if ($notice) : ?>
        <div class="notice notice-success"><p><?php echo esc_html(sprintf('کیف پول کاربر #%d شارژ شد. موجودی فعلی: %s', $notice, nasim_format_price(nasim_wallet_balance($notice, true)))); ?></p></div>
      <?php elseif ('user' === $error) : ?>
        <div class="notice notice-error"><p><?php esc_html_e('کاربری با این موبایل، نام کاربری یا ایمیل پیدا نشد.', 'niloo-web'); ?></p></div>
      <?php elseif ('amount' === $error) : ?>
        <div class="notice notice-error"><p><?php esc_html_e('مبلغ باید بیشتر از صفر باشد.', 'niloo-web'); ?></p></div>
      <?php endif; ?>
      <p><?php esc_html_e('فقط افزایش موجودی ممکن است. کیف پول برداشت نقدی ندارد.', 'niloo-web'); ?></p>
      <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="nasim_wallet_admin_credit" />
        <?php wp_nonce_field('nasim_wallet_admin_credit'); ?>
        <table class="form-table" role="presentation">
          <tr>
            <th><label for="nasim_wallet_user"><?php esc_html_e('کاربر', 'niloo-web'); ?></label></th>
            <td><input class="regular-text" id="nasim_wallet_user" name="user" required placeholder="<?php esc_attr_e('موبایل، نام کاربری یا ایمیل', 'niloo-web'); ?>" /></td>
          </tr>
          <tr>
            <th><label for="nasim_wallet_amount"><?php esc_html_e('مبلغ (تومان)', 'niloo-web'); ?></label></th>
            <td><input type="number" min="1" step="1000" class="regular-text" dir="ltr" id="nasim_wallet_amount" name="amount" required /></td>
          </tr>
          <tr>
            <th><label for="nasim_wallet_note"><?php esc_html_e('توضیح', 'niloo-web'); ?></label></th>
            <td><input class="regular-text" id="nasim_wallet_note" name="note" /></td>
          </tr>
        </table>
        <?php submit_button(__('شارژ کیف پول', 'niloo-web')); ?>
      </form>
    </div>
    <?php
}


function nasim_wallet_find_user($query)
{
    $query = trim((string) $query);

    if ('' === $query) {
        return null;
    }

    if (function_exists('nasim_normalize_mobile') && function_exists('nasim_get_user_by_mobile')) {
        $mobile = nasim_normalize_mobile($query);
        if ($mobile) {
            $user = nasim_get_user_by_mobile($mobile);
            if ($user) {
                return $user;
            }
        }
    }

    $by_login = get_user_by('login', $query);

    if ($by_login) {
        return $by_login;
    }

    return is_email($query) ? get_user_by('email', $query) : null;
}


function nasim_handle_wallet_admin_credit()
{
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('دسترسی غیرمجاز.', 'niloo-web'), 403);
    }

    check_admin_referer('nasim_wallet_admin_credit');

    $user   = nasim_wallet_find_user(sanitize_text_field(wp_unslash($_POST['user'] ?? '')));
    $amount = absint(function_exists('nasim_latin_digits') ? nasim_latin_digits(wp_unslash($_POST['amount'] ?? 0)) : ($_POST['amount'] ?? 0));
    $back   = admin_url('edit.php?post_type=ultralearn_course&page=ultralearn-wallet');

    if (!$user) {
        wp_safe_redirect(add_query_arg('wallet_error', 'user', $back));
        exit;
    }

    if ($amount <= 0) {
        wp_safe_redirect(add_query_arg('wallet_error', 'amount', $back));
        exit;
    }

    $note = sanitize_text_field(wp_unslash($_POST['note'] ?? ''));
    nasim_wallet_add($user->ID, $amount, 'admin', $note ?: 'شارژ دستی مدیر', get_current_user_id(), 'posted');

    wp_safe_redirect(add_query_arg('credited', $user->ID, $back));
    exit;
}
add_action('admin_post_nasim_wallet_admin_credit', 'nasim_handle_wallet_admin_credit');

<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * صفحه داخلی یک قسمت رادیو نیل.
 * متغیرها از single.php در همین scope می‌آیند.
 */

$pid         = isset($pid) ? (int) $pid : get_the_ID();
$blog_url    = isset($blog_url) ? $blog_url : (function_exists('nasim_blog_url') ? nasim_blog_url() : home_url('/blog/'));
$radio_url   = function_exists('nasim_radio_url') ? nasim_radio_url() : $blog_url;
$radio_slug  = isset($radio_slug) ? $radio_slug : (nasim_mod('radio_cat') ?: 'radionil');
$audio_url   = function_exists('nasim_radio_audio_url') ? nasim_radio_audio_url($pid) : '';
$courses_url = isset($courses_url) ? $courses_url : (function_exists('nasim_courses_listing_url') ? nasim_courses_listing_url() : home_url('/courses/'));

$lead = has_excerpt($pid) ? get_the_excerpt($pid) : '';
$lead = trim(preg_replace('/\s*\[…\]\s*$|\s*\[&hellip;\]\s*$/u', '', wp_strip_all_tags($lead)));

$capsule_post = get_page_by_path('capsule-ultra', OBJECT, 'ultralearn_course');
$capsule_url  = ($capsule_post instanceof WP_Post && 'publish' === $capsule_post->post_status)
    ? get_permalink($capsule_post->ID)
    : $courses_url;

$others = get_posts([
    'post_type'           => 'post',
    'post_status'         => 'publish',
    'category_name'       => $radio_slug,
    'post__not_in'        => [$pid],
    'posts_per_page'      => 6,
    'orderby'             => 'date',
    'order'               => 'DESC',
    'ignore_sticky_posts' => true,
    'no_found_rows'       => true,
]);
?>

<main id="main-content" class="flex-1">
  <div class="container-site py-10 md:py-14">
    <nav aria-label="مسیر صفحه" class="flex flex-wrap items-center gap-1.5 text-xs font-semibold text-muted-foreground">
      <a href="<?php echo esc_url(home_url('/')); ?>" class="hover:text-foreground py-2">خانه</a>
      <svg class="size-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
      <a href="<?php echo esc_url($radio_url); ?>" class="hover:text-foreground py-2">رادیو نیل</a>
      <svg class="size-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
      <span class="text-foreground/80 truncate max-w-[240px]"><?php the_title(); ?></span>
    </nav>

    <article <?php post_class('mt-6 max-w-3xl'); ?>>
      <header>
        <span class="inline-flex items-center gap-2 rounded-full bg-accent px-3.5 py-1.5 text-[13px] font-bold text-accent-foreground">
          <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 19v3"/><path d="M19 10v2a7 7 0 0 1-14 0v-2"/><rect x="9" y="2" width="6" height="13" rx="3"/></svg>
          قسمت رادیو نیل
        </span>
        <h1 class="mt-4 text-xl md:text-3xl font-black leading-[1.6]"><?php the_title(); ?></h1>
        <p class="mt-3 inline-flex items-center gap-1.5 text-xs font-bold text-muted-foreground">
          <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 2v4"/><path d="M16 2v4"/><rect width="18" height="18" x="3" y="4" rx="2"/><path d="M3 10h18"/></svg>
          <?php echo esc_html(get_the_date()); ?>
        </p>
        <?php if ($lead) : ?>
        <p class="mt-5 fa-line text-[15px] leading-8 text-foreground/85"><?php echo esc_html($lead); ?></p>
        <?php endif; ?>
      </header>

      <?php if ($audio_url) : ?>
      <div class="mt-8 rounded-3xl border border-border bg-card p-6 md:p-8 shadow-soft" data-radio-player>
        <div class="flex items-center gap-4">
          <button type="button" data-radio-toggle aria-label="پخش قسمت" aria-pressed="false" class="grid place-items-center size-16 rounded-3xl shrink-0 transition-colors bg-ink-900 text-violet-300 hover:bg-ink-800">
            <svg data-icon-play class="size-7 me-1" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="6 3 20 12 6 21 6 3"/></svg>
            <svg data-icon-pause class="size-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" hidden><rect x="14" y="4" width="4" height="16" rx="1"/><rect x="6" y="4" width="4" height="16" rx="1"/></svg>
          </button>
          <div class="min-w-0 flex-1">
            <div class="h-2.5 rounded-full bg-sand overflow-hidden cursor-pointer" role="progressbar" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100" aria-label="پیشرفت پخش" data-radio-track>
              <div class="h-full rounded-full bg-gradient-to-l from-violet-400 to-mint-400 transition-[width] duration-300" style="width: 0%;" data-radio-bar></div>
            </div>
            <p class="mt-2 flex items-center justify-between gap-3 text-xs font-bold text-muted-foreground">
              <span>فایل صوتی اصلی همین‌جا پخش می‌شود.</span>
              <span class="shrink-0" data-radio-time>MP3</span>
            </p>
          </div>
        </div>
        <audio src="<?php echo esc_url($audio_url); ?>" preload="none" class="hidden" data-radio-audio></audio>
      </div>
      <?php else : ?>
      <div class="mt-8 rounded-3xl border border-dashed border-border bg-card p-6 text-sm font-semibold text-muted-foreground">
        فایل صوتی این قسمت هنوز اضافه نشده است.
      </div>
      <?php endif; ?>

      <?php
        $raw_content = get_the_content(null, false, $pid);
        $plain_body  = trim(wp_strip_all_tags($raw_content));
      ?>
      <?php if ($plain_body !== '' && $plain_body !== $lead) : ?>
      <div class="article-body article-prose mt-8">
        <?php the_content(); ?>
      </div>
      <?php endif; ?>

      <div class="mt-8 rounded-3xl border border-violet-300 bg-violet-100/50 p-6 md:p-7 flex flex-col md:flex-row items-center gap-5 justify-between">
        <div>
          <p class="text-[13px] font-black text-violet-800">گام بعدی مسیر یادگیری</p>
          <h2 class="mt-1.5 text-[16px] font-extrabold text-ink-950">کپسول اولترا — رایگان و کوتاه</h2>
        </div>
        <a href="<?php echo esc_url($capsule_url); ?>" class="btn btn-violet rounded-full font-bold shrink-0">
          شروع کن
          <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 19-7-7 7-7"/><path d="M19 12H5"/></svg>
        </a>
      </div>

      <?php if ($others) : ?>
      <div class="mt-10">
        <h2 class="text-lg font-extrabold flex items-center gap-2">
          <svg class="size-5 text-violet-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 14h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-7a9 9 0 0 1 18 0v7a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3"/></svg>
          قسمت‌های دیگر
        </h2>
        <ul class="mt-4 space-y-2.5">
          <?php foreach ($others as $other) : ?>
          <li>
            <a href="<?php echo esc_url(get_permalink($other)); ?>" class="block rounded-2xl border border-border bg-card px-4 py-3.5 hover:border-violet-400 transition-colors">
              <span class="block text-[13.5px] font-bold"><?php echo esc_html(get_the_title($other)); ?></span>
              <span class="block mt-1 text-xs font-semibold text-muted-foreground"><?php echo esc_html(get_the_date('', $other)); ?></span>
            </a>
          </li>
          <?php endforeach; ?>
        </ul>
      </div>
      <?php endif; ?>
    </article>
  </div>
</main>

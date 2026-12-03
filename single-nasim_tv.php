<?php

if (!defined('ABSPATH')) {
    exit;
}

get_header();

while (have_posts()) :
    the_post();
    $meta        = function_exists('nasim_tv_meta') ? nasim_tv_meta(get_the_ID()) : ['file' => '', 'duration' => ''];
    $tv_url      = function_exists('nasim_tv_url') ? nasim_tv_url() : home_url('/tv/');
    $courses_url = function_exists('nasim_courses_listing_url') ? nasim_courses_listing_url() : home_url('/courses/');
    $file        = $meta['file'];
?>

<main id="main-content" class="flex-1">
  <div class="container-site py-10 md:py-14">
    <nav aria-label="مسیر صفحه" class="flex flex-wrap items-center gap-1.5 text-[12px] font-semibold text-muted-foreground">
      <a href="<?php echo esc_url(home_url('/')); ?>" class="hover:text-foreground">خانه</a>
      <span aria-hidden="true">／</span>
      <a href="<?php echo esc_url($tv_url); ?>" class="hover:text-foreground">تلویزیون</a>
      <span aria-hidden="true">／</span>
      <span class="text-foreground/80 truncate max-w-[260px]"><?php the_title(); ?></span>
    </nav>

    <article class="mt-8 max-w-4xl">
      <header>
        <div class="flex flex-wrap items-center gap-2">
          <span class="rounded-full bg-violet-100 border border-violet-200 px-2.5 py-1 text-xs font-bold text-violet-800">ویدیو آموزشی</span>
          <?php if (!empty($meta['duration'])) : ?>
          <span class="text-xs font-bold text-muted-foreground"><?php echo esc_html(function_exists('nasim_fa_digits') ? nasim_fa_digits($meta['duration']) : $meta['duration']); ?></span>
          <?php endif; ?>
        </div>
        <h1 class="mt-4 text-xl md:text-3xl font-black leading-[1.6]"><?php the_title(); ?></h1>
      </header>

      <div class="mt-6 rounded-3xl overflow-hidden border border-border bg-ink-950 shadow-soft">
        <?php if ($file) : ?>
        <video class="w-full aspect-video" controls playsinline preload="metadata" poster="<?php echo esc_url(get_the_post_thumbnail_url(get_the_ID(), 'large') ?: ''); ?>" data-tv-player>
          <source src="<?php echo esc_url($file); ?>" type="video/mp4" />
        </video>
        <?php else : ?>
        <div class="aspect-video grid place-items-center text-ink-300 text-sm font-bold">فایل ویدیو هنوز بارگذاری نشده است.</div>
        <?php endif; ?>
      </div>

      <div class="article-body article-prose mt-8">
        <?php the_content(); ?>
      </div>

      <div class="mt-10 rounded-3xl border border-violet-300 bg-violet-100/50 p-6 md:p-7 flex flex-col md:flex-row items-center gap-5 justify-between">
        <div>
          <p class="text-[13px] font-black text-violet-900">می‌خوای عمیق‌تر یاد بگیری؟</p>
          <h3 class="mt-1.5 text-[16px] font-extrabold text-ink-950">مسیر دوره‌های پروژه‌محور آکادمی</h3>
        </div>
        <a href="<?php echo esc_url($courses_url); ?>" class="btn btn-violet rounded-full font-bold shrink-0">مشاهده دوره‌ها</a>
      </div>
    </article>
  </div>
</main>

<?php
endwhile;

get_footer();

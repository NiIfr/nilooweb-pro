<?php

if (!defined('ABSPATH')) {
    exit;
}

get_header();
$courses_url = function_exists('nasim_courses_listing_url') ? nasim_courses_listing_url() : home_url('/courses/');
?>

<main id="main-content" class="flex-1">
  <section class="relative overflow-hidden border-b border-border">
    <div class="absolute inset-0 dot-grid opacity-40" aria-hidden="true"></div>
    <div class="container-site relative pt-12 pb-10 md:pt-16 md:pb-14">
      <span class="inline-flex items-center gap-2 rounded-full bg-accent px-3.5 py-1.5 text-[13px] font-bold text-accent-foreground">تلویزیون آموزشی</span>
      <h1 class="mt-5 text-2xl md:text-4xl font-black">آرشیو ویدیوهای <span class="mark-violet">رایگان</span></h1>
      <p class="mt-4 fa-line text-[15px] text-muted-foreground max-w-2xl">آموزش‌های کوتاه و کاربردی با پخش داخل سایت — بدون وابستگی به آپارات یا یوتیوب.</p>
    </div>
  </section>

  <section class="container-site py-12 md:py-16">
    <?php if (have_posts()) : ?>
    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
      <?php while (have_posts()) : the_post();
          $meta = function_exists('nasim_tv_meta') ? nasim_tv_meta(get_the_ID()) : ['file' => '', 'duration' => ''];
      ?>
      <article <?php post_class('group rounded-3xl border border-border bg-card overflow-hidden shadow-soft hover:border-violet-300 transition-colors'); ?>>
        <a href="<?php the_permalink(); ?>" class="block relative aspect-video bg-ink-900 overflow-hidden">
          <?php if (has_post_thumbnail()) : ?>
            <?php the_post_thumbnail('large', ['class' => 'w-full h-full object-cover opacity-90 group-hover:scale-[1.02] transition-transform duration-300']); ?>
          <?php else : ?>
            <span class="absolute inset-0 grid place-items-center text-violet-300">
              <svg class="size-12" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="6 3 20 12 6 21 6 3"/></svg>
            </span>
          <?php endif; ?>
          <span class="absolute inset-0 grid place-items-center">
            <span class="grid place-items-center size-14 rounded-2xl bg-ink-950/70 text-cream backdrop-blur-sm">
              <svg class="size-6 ms-0.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="6 3 20 12 6 21 6 3"/></svg>
            </span>
          </span>
          <?php if (!empty($meta['duration'])) : ?>
          <span class="absolute bottom-3 start-3 rounded-full bg-ink-950/80 text-cream text-xs font-bold px-2.5 py-1"><?php echo esc_html(function_exists('nasim_fa_digits') ? nasim_fa_digits($meta['duration']) : $meta['duration']); ?></span>
          <?php endif; ?>
        </a>
        <div class="p-5">
          <h2 class="text-[15px] font-extrabold leading-7">
            <a href="<?php the_permalink(); ?>" class="hover:text-violet-700 transition-colors"><?php the_title(); ?></a>
          </h2>
          <?php if (has_excerpt()) : ?>
          <p class="mt-2 fa-line text-[13px] text-muted-foreground line-clamp-2"><?php echo esc_html(get_the_excerpt()); ?></p>
          <?php endif; ?>
        </div>
      </article>
      <?php endwhile; ?>
    </div>
    <div class="mt-10"><?php the_posts_pagination(['mid_size' => 1, 'prev_text' => 'قبلی', 'next_text' => 'بعدی']); ?></div>
    <?php else : ?>
    <div class="rounded-3xl border border-dashed border-border bg-card p-10 text-center">
      <p class="font-bold">هنوز ویدیویی منتشر نشده.</p>
      <a class="btn btn-violet rounded-full mt-5 inline-flex" href="<?php echo esc_url($courses_url); ?>">مشاهده دوره‌ها</a>
    </div>
    <?php endif; ?>
  </section>
</main>

<?php
get_footer();

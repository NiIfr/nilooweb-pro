<?php

if (!defined('ABSPATH')) {
    exit;
}

get_header();

while (have_posts()) :
    the_post();

    $pid         = get_the_ID();
    $cats        = get_the_category($pid);
    $cat         = !empty($cats) ? $cats[0]->name : 'آموزش';
    $mins        = function_exists('nasim_reading_time') ? nasim_reading_time($pid) : 3;
    $blog_url    = function_exists('nasim_blog_url') ? nasim_blog_url() : home_url('/blog/');
    $courses_url = function_exists('nasim_courses_listing_url') ? nasim_courses_listing_url() : home_url('/courses/');
    $contact_url = function_exists('nasim_default_page_url') ? nasim_default_page_url('contact', home_url('/contact/')) : home_url('/contact/');
    $radio_slug  = nasim_mod('radio_cat') ?: 'radionil';
    $is_radio    = has_category($radio_slug, $pid);
    $related     = function_exists('nasim_related_posts') ? nasim_related_posts($pid, 3) : [];
    $tools       = function_exists('nasim_article_tools_meta') ? nasim_article_tools_meta($pid) : ['pdf' => '', 'file' => '', 'file_label' => '', 'course_id' => 0];
    $share       = function_exists('nasim_article_share_links') ? nasim_article_share_links($pid) : [];
    $rel_course  = !empty($tools['course_id']) ? get_post((int) $tools['course_id']) : null;
?>

  <?php if ($is_radio) : ?>
    <?php include locate_template('template-parts/radio/episode.php'); ?>
  <?php else : ?>

  <div class="reading-progress" id="readingProgress" aria-hidden="true"><span></span></div>

  <main id="main-content" class="flex-1">
    <div class="container-site py-10 md:py-14">

      <!-- بردکرامب -->
      <nav aria-label="مسیر صفحه" class="flex flex-wrap items-center gap-1.5 text-[12px] font-semibold text-muted-foreground">
        <a href="<?php echo esc_url(home_url('/')); ?>" class="hover:text-foreground">خانه</a>
        <svg class="size-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
        <a href="<?php echo esc_url($is_radio && function_exists('nasim_radio_url') ? nasim_radio_url() : $blog_url); ?>" class="hover:text-foreground"><?php echo $is_radio ? 'رادیو نیل' : 'مقالات'; ?></a>
        <svg class="size-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
        <span class="text-foreground/80 truncate max-w-[260px]"><?php the_title(); ?></span>
      </nav>

      <article <?php post_class('mt-8 grid lg:grid-cols-12 gap-10'); ?>>
        <!-- بدنه مقاله -->
        <div class="lg:col-span-8 min-w-0">
          <header>
            <div class="flex flex-wrap items-center gap-2">
              <span class="rounded-full bg-violet-100 border border-violet-200 px-2.5 py-1 text-xs font-bold text-violet-800"><?php echo esc_html($cat); ?></span>
              <span class="text-xs font-bold text-muted-foreground"><?php echo esc_html(get_the_date()); ?></span>
              <span class="text-xs font-bold text-muted-foreground">· زمان مطالعه: <?php echo esc_html(nasim_fa_digits($mins)); ?> دقیقه</span>
            </div>
            <h1 class="mt-4 text-xl md:text-3xl font-black leading-[1.6]"><?php the_title(); ?></h1>
          </header>

          <?php if (has_post_thumbnail()) : ?>
          <figure class="mt-6 rounded-3xl overflow-hidden border border-border shadow-soft">
            <?php the_post_thumbnail('large', ['class' => 'w-full h-auto object-cover', 'alt' => the_title_attribute(['echo' => false])]); ?>
          </figure>
          <?php endif; ?>

          <?php $radio_audio = $is_radio && function_exists('nasim_radio_audio_url') ? nasim_radio_audio_url($pid) : ''; ?>
          <?php if ($radio_audio) : ?>
          <div class="mt-6 rounded-3xl border border-border bg-card p-5 md:p-6 shadow-soft" data-radio-player>
            <div class="flex items-center gap-4">
              <button type="button" data-radio-toggle aria-label="پخش قسمت" aria-pressed="false" class="grid place-items-center size-14 rounded-2xl shrink-0 transition-colors bg-ink-900 text-violet-300 hover:bg-ink-800">
                <svg data-icon-play xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="size-6 me-0.5" aria-hidden="true"><polygon points="6 3 20 12 6 21 6 3"/></svg>
                <svg data-icon-pause xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="size-6" aria-hidden="true" hidden><rect x="14" y="4" width="4" height="16" rx="1"/><rect x="6" y="4" width="4" height="16" rx="1"/></svg>
              </button>
              <audio src="<?php echo esc_url($radio_audio); ?>" preload="none" class="hidden" data-radio-audio></audio>
              <div class="flex items-center gap-3 flex-1 min-w-0">
                <div class="h-2 flex-1 rounded-full bg-sand overflow-hidden cursor-pointer" role="progressbar" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100" aria-label="پیشرفت پخش" data-radio-track>
                  <div class="h-full rounded-full bg-gradient-to-l from-violet-400 to-mint-400 transition-[width] duration-300" style="width: 0%;" data-radio-bar></div>
                </div>
                <span class="text-xs font-bold text-muted-foreground shrink-0" data-radio-time>MP3</span>
              </div>
            </div>
          </div>
          <?php endif; ?>

          <?php if (!empty($tools['pdf']) || !empty($tools['file']) || $share) : ?>
          <div class="mt-6 flex flex-wrap gap-2.5">
            <?php if (!empty($tools['pdf'])) : ?>
            <a class="btn btn-outline rounded-full btn-sm font-bold" href="<?php echo esc_url($tools['pdf']); ?>" target="_blank" rel="noopener noreferrer">دانلود PDF مقاله</a>
            <?php endif; ?>
            <?php if (!empty($tools['file'])) : ?>
            <a class="btn btn-outline rounded-full btn-sm font-bold" href="<?php echo esc_url($tools['file']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($tools['file_label'] ?: 'دانلود فایل ضمیمه'); ?></a>
            <?php endif; ?>
            <?php if (!empty($share['telegram'])) : ?>
            <a class="btn btn-ghost rounded-full btn-sm font-bold" href="<?php echo esc_url($share['telegram']); ?>" target="_blank" rel="noopener noreferrer">تلگرام</a>
            <?php endif; ?>
            <?php if (!empty($share['whatsapp'])) : ?>
            <a class="btn btn-ghost rounded-full btn-sm font-bold" href="<?php echo esc_url($share['whatsapp']); ?>" target="_blank" rel="noopener noreferrer">واتساپ</a>
            <?php endif; ?>
            <?php if (!empty($share['twitter'])) : ?>
            <a class="btn btn-ghost rounded-full btn-sm font-bold" href="<?php echo esc_url($share['twitter']); ?>" target="_blank" rel="noopener noreferrer">X</a>
            <?php endif; ?>
            <?php if (!empty($share['linkedin'])) : ?>
            <a class="btn btn-ghost rounded-full btn-sm font-bold" href="<?php echo esc_url($share['linkedin']); ?>" target="_blank" rel="noopener noreferrer">لینکدین</a>
            <?php endif; ?>
          </div>
          <?php endif; ?>

          <div class="article-body article-prose mt-8">
            <?php the_content(); ?>
            <?php wp_link_pages(['before' => '<nav class="mt-6 flex gap-2">', 'after' => '</nav>']); ?>
          </div>

          <!-- CTA دوره مرتبط یا عمومی -->
          <?php if ($rel_course instanceof WP_Post && 'publish' === $rel_course->post_status) : ?>
          <div class="reveal mt-10 rounded-3xl border border-violet-300 bg-violet-100/50 p-6 md:p-7 flex flex-col md:flex-row items-center gap-5 justify-between">
            <div class="min-w-0">
              <p class="text-[13px] font-black text-violet-900">دوره مرتبط با این مقاله</p>
              <h3 class="mt-1.5 text-[16px] font-extrabold text-ink-950 truncate"><?php echo esc_html($rel_course->post_title); ?></h3>
              <?php if ($rel_course->post_excerpt) : ?>
              <p class="mt-1.5 fa-line text-[13px] text-ink-800/80 line-clamp-2"><?php echo esc_html(wp_strip_all_tags($rel_course->post_excerpt)); ?></p>
              <?php endif; ?>
            </div>
            <a href="<?php echo esc_url(get_permalink($rel_course)); ?>" class="btn btn-violet rounded-full font-bold shrink-0">
              مشاهده دوره
              <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 19-7-7 7-7"/><path d="M19 12H5"/></svg>
            </a>
          </div>
          <?php else : ?>
          <div class="reveal mt-10 rounded-3xl border border-violet-300 bg-violet-100/50 p-6 md:p-7 flex flex-col md:flex-row items-center gap-5 justify-between">
            <div>
              <p class="text-[13px] font-black text-violet-900">گام بعدی مسیر یادگیری</p>
              <h3 class="mt-1.5 text-[16px] font-extrabold text-ink-950">مسیر پروژه‌محور طراحی سایت در آکادمی نیلوفر وفایی</h3>
            </div>
            <a href="<?php echo esc_url($courses_url); ?>" class="btn btn-violet rounded-full font-bold shrink-0">
              مشاهده دوره‌ها
              <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 19-7-7 7-7"/><path d="M19 12H5"/></svg>
            </a>
          </div>
          <?php endif; ?>

          <!-- دیدگاه‌های واقعی وردپرس -->
          <?php if (comments_open() || get_comments_number()) : ?>
          <div class="mt-12">
            <?php comments_template(); ?>
          </div>
          <?php endif; ?>

          <!-- مقالات مرتبط -->
          <?php if ($related) : ?>
          <div class="reveal mt-12">
            <h2 class="text-lg font-extrabold mb-4">مطالب مرتبط</h2>
            <ul class="space-y-2.5">
              <?php foreach ($related as $rel) : ?>
              <li>
                <a href="<?php echo esc_url(get_permalink($rel->ID)); ?>" class="block rounded-2xl border border-border bg-card px-4 py-3.5 hover:border-violet-400 transition-colors">
                  <span class="block text-[14px] font-bold"><?php echo esc_html($rel->post_title); ?></span>
                  <span class="block mt-1 text-xs font-semibold text-muted-foreground"><?php echo esc_html(get_the_date('', $rel->ID)); ?></span>
                </a>
              </li>
              <?php endforeach; ?>
            </ul>
            <div class="mt-6">
              <a href="<?php echo esc_url($blog_url); ?>" class="btn btn-outline rounded-full font-bold">بازگشت به همه مقالات</a>
            </div>
          </div>
          <?php endif; ?>
        </div>

        <!-- سایدبار مقاله -->
        <aside class="lg:col-span-4 space-y-5 min-w-0">
          <?php if ($related) : ?>
          <div class="rounded-3xl border border-border bg-card p-6 shadow-soft">
            <h3 class="font-extrabold text-[14.5px] mb-4">مطالب پیشنهادی</h3>
            <ul class="space-y-4">
              <?php foreach ($related as $rel) : ?>
              <li>
                <a href="<?php echo esc_url(get_permalink($rel->ID)); ?>" class="group block">
                  <span class="block text-[13.5px] font-bold leading-6 group-hover:text-violet-700 transition-colors"><?php echo esc_html($rel->post_title); ?></span>
                  <span class="mt-1 block text-xs font-semibold text-muted-foreground"><?php echo esc_html(get_the_date('', $rel->ID)); ?></span>
                </a>
              </li>
              <?php endforeach; ?>
            </ul>
          </div>
          <?php endif; ?>

          <div class="rounded-3xl bg-ink-900 text-cream p-6">
            <p class="text-[14px] font-extrabold">مشاوره رایگان قبل از ثبت‌نام</p>
            <p class="mt-2 fa-line text-xs text-ink-200 leading-6">
              اگر سوالی درباره این آموزش یا انتخاب دوره مناسب خودت داری، همین الان بپرس.
            </p>
            <a href="<?php echo esc_url($contact_url); ?>" class="btn btn-violet btn-sm w-full mt-4 rounded-full font-bold">ارتباط و مشاوره</a>
          </div>
        </aside>
      </article>

    </div>
  </main>
  <?php endif; ?>

<?php
endwhile;

get_footer();

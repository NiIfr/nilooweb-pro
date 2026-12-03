<?php

if (!defined('ABSPATH')) {
    exit;
}

$args           = isset($args) && is_array($args) ? $args : [];
$show_radio     = $args['show_radio'] ?? true;
$show_articles  = $args['show_articles'] ?? true;
$show_course    = $args['show_course'] ?? true;
$blog_url       = !empty($args['articles_more_url']) ? $args['articles_more_url'] : (function_exists('nasim_blog_url') ? nasim_blog_url() : home_url('/blog/'));
$radio_cat_slug = nasim_mod('radio_cat') ?: 'radionil';
$eyebrow        = $args['eyebrow'] ?? 'محتوای رایگان';
$heading        = $args['title'] ?? 'قبل از خرید، با سبک ما آشنا شو';
$lead           = $args['lead'] ?? 'رادیو نیل، مقالات و آموزش‌های رایگان؛ ارتباط بلندمدت با برند، بدون هیچ هزینه‌ای.';
$articles_title = $args['articles_title'] ?? 'مجله آموزشی';
$articles_more  = $args['articles_more_label'] ?? 'همه مقالات';
$article_count  = max(1, min(6, (int) ($args['articles_count'] ?? 3)));
$course_cta     = $args['course_cta'] ?? 'شروع کن';
$course_badge   = $args['course_badge'] ?? 'رایگان';

/* ── رادیو نیل: همان کارت تیره‌ای که ویجت رادیو هم استفاده می‌کند ── */
$has_radio = (bool) get_posts([
    'post_type'      => 'post',
    'post_status'    => 'publish',
    'posts_per_page' => 1,
    'category_name'  => $radio_cat_slug,
    'no_found_rows'  => true,
    'fields'         => 'ids',
]);

/* ── مجله آموزشی: ۳ مقاله آخر (به‌جز دسته رادیو) ── */
$radio_cat = get_category_by_slug($radio_cat_slug);
$blog_args = [
    'post_type'      => 'post',
    'post_status'    => 'publish',
    'posts_per_page' => $article_count,
    'no_found_rows'  => true,
];
if ($radio_cat && !is_wp_error($radio_cat)) {
    $blog_args['category__not_in'] = [(int) $radio_cat->term_id];
}
$articles = get_posts($blog_args);

/* ── کپسول اولترا: دوره رایگان ── */
$picked_course = absint($args['course_id'] ?? 0);
$capsule_post  = $picked_course ? get_post($picked_course) : get_page_by_path('capsule-ultra', OBJECT, 'ultralearn_course');
if (!$capsule_post instanceof WP_Post) {
    $course_pool = get_posts([
        'post_type'      => 'ultralearn_course',
        'post_status'    => 'publish',
        'posts_per_page' => 12,
        'orderby'        => ['menu_order' => 'ASC', 'date' => 'ASC'],
        'no_found_rows'  => true,
    ]);
    foreach ($course_pool as $candidate) {
        $mode = function_exists('nasim_course_access_mode') ? nasim_course_access_mode($candidate->ID) : '';
        if ('free' === $mode) {
            $capsule_post = $candidate;
            break;
        }
    }
    if (!$capsule_post instanceof WP_Post && $course_pool) {
        $capsule_post = $course_pool[0];
    }
}
$capsule      = null;
if ($capsule_post instanceof WP_Post && 'ultralearn_course' === $capsule_post->post_type && 'publish' === $capsule_post->post_status) {
    $cid   = (int) $capsule_post->ID;
    $thumb = get_the_post_thumbnail_url($cid, 'large');
    $capsule = [
        'url'     => get_permalink($cid),
        'title'   => get_the_title($cid),
        'excerpt' => wp_strip_all_tags(get_the_excerpt($cid)),
        'thumb'   => $thumb ?: (THEME_URL . '/assets/images/brand/niloo-banner.webp'),
        'is_free' => function_exists('nasim_course_access_mode') && 'free' === nasim_course_access_mode($cid),
    ];
}

$preview = function_exists('nasim_elementor_editing') && nasim_elementor_editing();
$radio_column = $show_radio && ($has_radio || $preview);
$articles_column = $show_articles && ($articles || $preview);
$course_column = $show_course && ($capsule || $preview);
if (!$radio_column && !$articles_column && !$course_column) {
    return;
}
?>

<section id="free-content" class="bg-sand/70 border-y border-border" aria-label="محتوای رایگان">
<div class="container-site py-16 md:py-24">
  <div class="flex flex-col gap-6 mb-10 md:mb-14">
    <div class="max-w-2xl">
      <span class="inline-flex items-center gap-2 rounded-full px-3.5 py-1.5 text-[13px] font-semibold mb-4 bg-accent text-accent-foreground">
        <span class="size-1.5 rounded-full bg-violet-400 inline-block"></span>
        <?php echo esc_html($eyebrow); ?>
      </span>
      <h2 class="text-2xl md:text-[2rem] leading-[1.4] font-extrabold text-balance text-foreground">
        <?php echo esc_html($heading); ?>
      </h2>
      <p class="mt-3 fa-line text-[15px] md:text-base text-muted-foreground">
        <?php echo esc_html($lead); ?>
      </p>
    </div>
  </div>

  <div class="free-trio">

    <?php if ($radio_column) : ?>
    <div>
      <?php if ($has_radio) : ?>
      <?php get_template_part('template-parts/front-page/radio-nil', null, [
          'count'      => (int) ($args['radio_count'] ?? 3),
          'title'      => $args['radio_title'] ?? 'رادیو نیل',
          'lead'       => $args['radio_lead'] ?? 'پادکست تخصصی تکنولوژی و وب با صدای نیلوفر وفایی.',
          'more_label' => $args['radio_more_label'] ?? 'همه قسمت‌ها',
          'more_url'   => $args['radio_more_url'] ?? '',
      ]); ?>
      <?php else : ?>
      <?php echo nasim_elementor_placeholder('رادیو: هنوز قسمتی منتشر نشده.'); // phpcs:ignore WordPress.Security.EscapeOutput ?>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- مجله آموزشی (کارت سفید) -->
    <?php if ($articles_column) : ?>
    <div>
      <div class="niloo-el-card h-full rounded-3xl border border-border bg-card p-6 md:p-7 flex flex-col">
        <div class="flex items-center justify-between gap-3">
          <h3 class="text-xl font-extrabold flex items-center gap-2.5">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="size-5.5 text-ink-600" aria-hidden="true"><path d="M15 18h-5"/><path d="M18 14h-8"/><path d="M4 22h16a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2H8a2 2 0 0 0-2 2v16a2 2 0 0 1-4 0v-9a2 2 0 0 1 2-2h2"/><rect width="8" height="4" x="10" y="6" rx="1"/></svg>
            <?php echo esc_html($articles_title); ?>
          </h3>
          <a href="<?php echo esc_url($blog_url); ?>" class="niloo-el-link inline-flex items-center gap-1.5 px-2.5 py-2.5 -my-2.5 rounded-xl text-[13px] font-bold text-ink-600 hover:text-ink-900 hover:bg-sand transition-colors shrink-0">
            <?php echo esc_html($articles_more); ?>
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="size-4" aria-hidden="true"><path d="m12 19-7-7 7-7"/><path d="M19 12H5"/></svg>
          </a>
        </div>

        <ul class="mt-5 space-y-4 flex-1">
          <?php if (!$articles) : ?>
          <li><?php echo nasim_elementor_placeholder('مقاله‌ای برای این ستون نیست.'); // phpcs:ignore WordPress.Security.EscapeOutput ?></li>
          <?php endif; ?>
          <?php foreach ($articles as $art) :
              $cats = get_the_category($art->ID);
              $cat  = !empty($cats) ? $cats[0]->name : 'آموزش';
              $raw  = get_post_field('post_content', $art->ID) . ' ' . $art->post_title;
              $has_video = (bool) preg_match('/ویدیو|video|youtube|aparat|iframe/iu', (string) $raw);
          ?>
          <li>
            <a href="<?php echo esc_url(get_permalink($art->ID)); ?>" class="group block">
              <span class="flex items-center gap-2 text-xs font-bold text-violet-700">
                <span class="rounded-full bg-violet-100 px-2.5 py-1"><?php echo esc_html($cat); ?></span>
                <?php if ($has_video) : ?>
                <span class="inline-flex items-center gap-1 rounded-full bg-violet-100 px-2.5 py-1">
                  <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="size-3" aria-hidden="true"><path d="M3 14h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-7a9 9 0 0 1 18 0v7a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3"/></svg>
                  ویدیو
                </span>
                <?php endif; ?>
              </span>
              <span class="block mt-2 text-[14.5px] font-bold leading-6 group-hover:text-ink-600 transition-colors"><?php echo esc_html($art->post_title); ?></span>
            </a>
          </li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>
    <?php endif; ?>

    <!-- کپسول اولترا (رایگان) -->
    <?php if ($course_column) : ?>
    <div>
      <?php if (!$capsule) : ?>
      <?php echo nasim_elementor_placeholder('دوره‌ای برای این ستون انتخاب نشده.'); // phpcs:ignore WordPress.Security.EscapeOutput ?>
      <?php else : ?>
      <a href="<?php echo esc_url($capsule['url']); ?>" class="niloo-el-card group h-full rounded-3xl overflow-hidden border border-violet-300 bg-violet-100/60 flex flex-col hover:shadow-lift transition-all">
        <div class="relative aspect-[16/10] overflow-hidden">
          <img src="<?php echo esc_url($capsule['thumb']); ?>" alt="<?php echo esc_attr($capsule['title']); ?>" loading="lazy" decoding="async" class="size-full object-cover object-top transition-transform duration-500 group-hover:scale-105" />
        </div>
        <div class="p-5 flex flex-col flex-1">
          <?php if ($capsule['is_free']) : ?>
          <span class="self-start rounded-full bg-mint-600 text-white text-xs font-black px-2.5 py-1"><?php echo esc_html($course_badge); ?></span>
          <?php endif; ?>
          <h3 class="mt-3 text-lg font-extrabold leading-7"><?php echo esc_html($capsule['title']); ?></h3>
          <p class="mt-2 fa-line text-[13px] leading-6 text-muted-foreground flex-1"><?php echo esc_html(wp_trim_words($capsule['excerpt'], 28, '…')); ?></p>
          <span class="free-course-cta text-violet-800 group-hover:gap-2.5 transition-all">
            <?php echo esc_html($course_cta); ?>
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="size-4" aria-hidden="true"><path d="m12 19-7-7 7-7"/><path d="M19 12H5"/></svg>
          </span>
        </div>
      </a>
      <?php endif; ?>
    </div>
    <?php endif; ?>

  </div>
</div>
</section>

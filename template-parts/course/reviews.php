<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Multimedia course reviews + rating summary.
 *
 * @var int $course_id
 */
$course_id = isset($args['course_id']) ? (int) $args['course_id'] : get_the_ID();
$reviews   = function_exists('nasim_get_course_reviews') ? nasim_get_course_reviews($course_id, 12) : [];
$summary   = function_exists('nasim_course_rating_summary') ? nasim_course_rating_summary($course_id) : ['count' => 0, 'average' => 0];

if (!$reviews) {
    return;
}
?>

<section aria-label="نظرات دانشجویان دوره" class="reveal" id="course-reviews" data-reviews>
  <div class="flex flex-wrap items-end justify-between gap-4 mb-5">
    <div>
      <h2 class="text-xl md:text-2xl font-extrabold">نظرات دانشجویان این دوره</h2>
      <p class="text-[13px] text-muted-foreground mt-1">تجربه‌های متنی، تصویری، صوتی و ویدیویی</p>
    </div>
    <?php if ($summary['count'] > 0) : ?>
    <div class="rounded-2xl border border-border bg-card px-4 py-3 text-center min-w-[7.5rem]">
      <div class="text-2xl font-black text-violet-700"><?php echo esc_html(function_exists('nasim_fa_digits') ? nasim_fa_digits((string) $summary['average']) : (string) $summary['average']); ?></div>
      <div class="text-[11px] font-bold text-amber-500 tracking-widest" aria-hidden="true"><?php echo esc_html(str_repeat('★', (int) round($summary['average']))); ?></div>
      <div class="text-[11px] font-semibold text-muted-foreground mt-1"><?php echo esc_html(function_exists('nasim_fa_digits') ? nasim_fa_digits((string) $summary['count']) : (string) $summary['count']); ?> نظر</div>
    </div>
    <?php endif; ?>
  </div>

  <div class="grid md:grid-cols-2 gap-4">
    <?php foreach ($reviews as $r) :
        $type = $r['media_type'] ?? 'text';
        $ig   = $r['instagram'] ?? '';
        $video = $r['video'] ?? null;
        ?>
    <figure class="flex h-full flex-col rounded-3xl border border-border bg-card p-5 md:p-6 shadow-soft">
      <div class="flex items-center justify-between gap-3 mb-3">
        <span class="rounded-full bg-sand px-2.5 py-1 text-[11px] font-bold text-muted-foreground">
          <?php
            $labels = ['text' => 'متنی', 'image' => 'تصویری', 'audio' => 'صوتی', 'video' => 'ویدیویی'];
            echo esc_html($labels[$type] ?? 'متنی');
          ?>
        </span>
        <span class="text-amber-500 text-xs" aria-label="<?php echo esc_attr(($r['rating'] ?? 5) . ' از ۵'); ?>"><?php echo esc_html(str_repeat('★', (int) ($r['rating'] ?? 5))); ?></span>
      </div>

      <?php if ('image' === $type && !empty($r['media_url'])) : ?>
      <img src="<?php echo esc_url($r['media_url']); ?>" alt="" class="rounded-2xl w-full max-h-52 object-cover mb-4" loading="lazy" decoding="async" />
      <?php elseif ('audio' === $type && !empty($r['media_url'])) : ?>
      <audio class="w-full mb-4" controls preload="none" src="<?php echo esc_url($r['media_url']); ?>"></audio>
      <?php elseif ('video' === $type && is_array($video) && !empty($video['src'])) : ?>
      <button type="button" class="review-card__play mb-4" data-review-open data-video-src="<?php echo esc_url($video['src']); ?>" data-video-kind="<?php echo esc_attr($video['kind'] ?? 'file'); ?>" aria-label="پخش نظر ویدیویی">
        <span class="grid place-items-center size-12 rounded-2xl bg-ink-900 text-violet-300">
          <svg class="size-5 ms-0.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="6 3 20 12 6 21 6 3"/></svg>
        </span>
        <span class="text-xs font-bold">پخش ویدیو نظر</span>
      </button>
      <?php endif; ?>

      <?php if (!empty($r['quote'])) : ?>
      <blockquote class="flex-1 fa-line text-[14px] leading-7 text-foreground/90"><?php echo esc_html($r['quote']); ?></blockquote>
      <?php endif; ?>

      <figcaption class="mt-5 border-t border-dashed border-border pt-4">
        <div class="flex items-center gap-3">
          <span class="grid place-items-center size-10 rounded-2xl bg-ink-900 text-cream font-black text-sm shrink-0"><?php echo esc_html(mb_substr($r['name'], 0, 1)); ?></span>
          <span class="flex flex-col min-w-0">
            <span class="font-bold text-sm truncate"><?php echo esc_html($r['name']); ?></span>
            <?php if (!empty($r['role'])) : ?>
            <span class="text-xs text-muted-foreground mt-0.5 truncate"><?php echo esc_html($r['role']); ?></span>
            <?php endif; ?>
            <?php if ($ig) : ?>
            <a class="review-card__ig mt-1 text-xs font-bold text-violet-300 hover:text-violet-200" href="<?php echo esc_url($ig); ?>" target="_blank" rel="noopener noreferrer">
              <svg class="review-card__ig-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="20" height="20" x="2" y="2" rx="5" ry="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><line x1="17.5" x2="17.51" y1="6.5" y2="6.5"/></svg>
              <span class="review-card__ig-handle"><?php echo esc_html('@' . basename(wp_parse_url($ig, PHP_URL_PATH) ?: '')); ?></span>
            </a>
            <?php endif; ?>
          </span>
        </div>
      </figcaption>
    </figure>
    <?php endforeach; ?>
  </div>

  <dialog class="review-lightbox" data-review-lightbox>
    <button type="button" class="review-lightbox__close" data-review-close aria-label="بستن">×</button>
    <div class="review-lightbox__stage" data-review-stage></div>
  </dialog>
</section>

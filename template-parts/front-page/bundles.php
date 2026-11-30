<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('nasim_get_bundles')) {
    return;
}

$limit = isset($args['limit']) ? max(1, (int) $args['limit']) : 2;
$bundles = nasim_get_bundles($limit);
if (!$bundles) {
    return;
}

$eyebrow = trim((string) nasim_mod('bundles_home_eyebrow'));
if (in_array($eyebrow, ['', 'پکیج‌های آموزشی', 'پکیج‌های اقتصادی'], true)) {
    $eyebrow = 'منتورینگ مود';
}

$title = trim((string) nasim_mod('bundles_home_title'));
if (in_array($title, ['', 'مسیر کامل،'], true)) {
    $title = 'چند دوره مکمل،';
}

$highlight = trim((string) nasim_mod('bundles_home_title_highlight'));
$description = trim((string) nasim_mod('bundles_home_description'));
if ('' === $description) {
    $description = 'یک‌بار ثبت‌نام کن و به تمام دوره‌های این مسیر دسترسی دائمی بگیر.';
}
?>

<section id="bundles" class="container-site py-16 md:py-20" aria-label="منتورینگ مود">
  <div class="reveal mb-10 max-w-2xl">
    <span class="inline-flex items-center gap-2 rounded-full border border-violet-300 bg-violet-100 px-3.5 py-1.5 text-[13px] font-bold text-violet-800">
      <?php echo esc_html($eyebrow); ?>
    </span>
    <h2 class="mt-4 text-2xl md:text-3xl font-black">
      <?php echo esc_html($title); ?>
      <?php if ($highlight) : ?> <span class="mark-violet"><?php echo esc_html($highlight); ?></span><?php endif; ?>
    </h2>
    <p class="mt-2.5 fa-line text-sm md:text-[15px] text-muted-foreground max-w-xl">
      <?php echo esc_html($description); ?>
    </p>
  </div>

  <div class="grid md:grid-cols-2 gap-6">
    <?php foreach ($bundles as $index => $bundle) : ?>
      <?php
        get_template_part('template-parts/bundle/card', null, [
            'bundle' => $bundle,
            'tone'   => 0 === ($index % 2) ? 'lilac' : 'paper',
        ]);
      ?>
    <?php endforeach; ?>
  </div>
</section>

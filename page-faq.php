<?php
/**
 * Template Name: سوالات متداول
 * FAQ page template: turns H2/H3 + following paragraphs into accordion items.
 */

if (!defined('ABSPATH')) {
    exit;
}

get_header();

while (have_posts()) :
    the_post();
    $raw = apply_filters('the_content', get_the_content());
    $raw = str_replace(']]>', ']]&gt;', $raw);

    $items = [];
    if (preg_match_all('/<h([23])[^>]*>(.*?)<\/h\1>\s*(.*?)(?=<h[23][^>]*>|$)/is', $raw, $matches, PREG_SET_ORDER)) {
        foreach ($matches as $m) {
            $q = trim(wp_strip_all_tags($m[2]));
            $a = trim($m[3]);
            if ('' !== $q && '' !== $a) {
                $items[] = ['q' => $q, 'a' => $a];
            }
        }
    }
?>

<main id="main-content" class="flex-1">
  <section class="relative overflow-hidden border-b border-border">
    <div class="absolute inset-0 dot-grid opacity-40" aria-hidden="true"></div>
    <div class="container-site relative pt-12 pb-10 md:pt-16 md:pb-14">
      <span class="inline-flex items-center gap-2 rounded-full bg-accent px-3.5 py-1.5 text-[13px] font-bold text-accent-foreground">پشتیبانی</span>
      <h1 class="mt-5 text-2xl md:text-4xl font-black"><?php the_title(); ?></h1>
      <?php if (has_excerpt()) : ?>
      <p class="mt-4 fa-line text-[15px] text-muted-foreground max-w-2xl"><?php echo esc_html(get_the_excerpt()); ?></p>
      <?php else : ?>
      <p class="mt-4 fa-line text-[15px] text-muted-foreground max-w-2xl">پاسخ سوالات پرتکرار درباره دوره‌ها، دسترسی، پرداخت و پشتیبانی آکادمی.</p>
      <?php endif; ?>
    </div>
  </section>

  <section class="container-site py-12 md:py-16 max-w-3xl">
    <?php if ($items) : ?>
    <div class="rounded-3xl border border-border bg-card px-5 md:px-6 shadow-soft">
      <?php foreach ($items as $f) : ?>
      <div class="acc border-b border-dashed border-border last:border-0">
        <button type="button" class="acc-toggle w-full py-4 flex items-center justify-between gap-4 text-start text-[14.5px] font-bold hover:text-violet-700 transition-colors" aria-expanded="false">
          <span><?php echo esc_html($f['q']); ?></span>
          <svg class="size-4 shrink-0 text-muted-foreground" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
        </button>
        <div class="acc-body">
          <div class="pb-4 fa-line text-[13.5px] leading-7 text-muted-foreground article-prose">
            <?php echo wp_kses_post($f['a']); ?>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php else : ?>
    <div class="article-prose rounded-3xl border border-border bg-card p-6 md:p-8 shadow-soft">
      <?php echo $raw; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- filtered content. ?>
    </div>
    <?php endif; ?>
  </section>
</main>

<?php
endwhile;

get_footer();

<?php

if (!defined('ABSPATH')) {
    exit;
}

get_header();
?>

<main id="main-content" class="flex-1">
  <section class="relative overflow-hidden border-b border-border">
    <div class="absolute inset-0 dot-grid opacity-40" aria-hidden="true"></div>
    <div class="container-site relative pt-12 pb-10 md:pt-16 md:pb-14">
      <span class="inline-flex items-center gap-2 rounded-full bg-accent px-3.5 py-1.5 text-[13px] font-bold text-accent-foreground">نتایج یادگیری</span>
      <h1 class="mt-5 text-2xl md:text-4xl font-black">نمونه‌کار <span class="mark-violet">دانشجویان</span></h1>
      <p class="mt-4 fa-line text-[15px] text-muted-foreground max-w-2xl">پروژه‌هایی که دانشجویان آکادمی در مسیر دوره‌ها ساخته‌اند.</p>
    </div>
  </section>

  <section class="container-site py-12 md:py-16">
    <?php if (have_posts()) : ?>
    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
      <?php while (have_posts()) : the_post();
          $student = (string) get_post_meta(get_the_ID(), '_nasim_work_student', true);
          $result  = (string) get_post_meta(get_the_ID(), '_nasim_work_result', true);
          $url     = (string) get_post_meta(get_the_ID(), '_nasim_work_url', true);
          $cid     = (int) get_post_meta(get_the_ID(), '_nasim_work_course_id', true);
          $course  = $cid ? get_post($cid) : null;
      ?>
      <article <?php post_class('rounded-3xl border border-border bg-card overflow-hidden shadow-soft'); ?>>
        <a href="<?php echo esc_url($url ?: get_permalink()); ?>" <?php echo $url ? 'target="_blank" rel="noopener noreferrer"' : ''; ?> class="block aspect-[4/3] bg-sand overflow-hidden">
          <?php if (has_post_thumbnail()) : ?>
            <?php the_post_thumbnail('large', ['class' => 'w-full h-full object-cover']); ?>
          <?php else : ?>
            <span class="grid place-items-center h-full text-muted-foreground text-sm font-bold">بدون تصویر</span>
          <?php endif; ?>
        </a>
        <div class="p-5">
          <h2 class="text-[15px] font-extrabold leading-7"><?php the_title(); ?></h2>
          <?php if ($student) : ?>
          <p class="mt-1.5 text-xs font-bold text-violet-700"><?php echo esc_html($student); ?></p>
          <?php endif; ?>
          <?php if ($result) : ?>
          <p class="mt-2 fa-line text-[13px] text-muted-foreground"><?php echo esc_html($result); ?></p>
          <?php endif; ?>
          <?php if ($course instanceof WP_Post) : ?>
          <a class="mt-3 inline-flex text-xs font-bold text-foreground/70 hover:text-violet-700" href="<?php echo esc_url(get_permalink($course)); ?>">دوره: <?php echo esc_html($course->post_title); ?></a>
          <?php endif; ?>
        </div>
      </article>
      <?php endwhile; ?>
    </div>
    <div class="mt-10"><?php the_posts_pagination(['mid_size' => 1, 'prev_text' => 'قبلی', 'next_text' => 'بعدی']); ?></div>
    <?php else : ?>
    <div class="rounded-3xl border border-dashed border-border bg-card p-10 text-center">
      <p class="font-bold">هنوز نمونه‌کاری ثبت نشده.</p>
    </div>
    <?php endif; ?>
  </section>
</main>

<?php
get_footer();

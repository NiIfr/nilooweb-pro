<?php

if (!defined('ABSPATH')) {
    exit;
}

use Elementor\Controls_Manager;
use Elementor\Repeater;

class Nasim_Elementor_Widget_Testimonials extends Nasim_Elementor_Widget_Base
{
    public function get_name(): string
    {
        return 'niloo_testimonials';
    }

    public function get_title(): string
    {
        return __('نیلو · نظرات', 'niloo-web');
    }

    public function get_icon(): string
    {
        return 'eicon-testimonial-carousel';
    }

    public function get_keywords(): array
    {
        return ['testimonial', 'نظرات', 'niloo'];
    }

    public function get_script_depends(): array
    {
        return ['nasim-main'];
    }

    protected function register_content_controls(): void
    {
        $this->start_controls_section('section_content', ['label' => __('محتوا', 'niloo-web')]);

        $this->add_heading_controls('testimonials', [
            'eyebrow'   => (string) nasim_mod('testimonials_eyebrow'),
            'title'     => (string) nasim_mod('testimonials_title'),
            'highlight' => (string) nasim_mod('testimonials_title_highlight'),
        ]);

        $this->add_control('count', [
            'label'       => __('تعداد نظرات پیشخوان', 'niloo-web'),
            'description' => __('وقتی فهرست پایین خالی باشد، همین تعداد از نظرات پیشخوان نشان داده می‌شود.', 'niloo-web'),
            'type'        => Controls_Manager::NUMBER,
            'default'     => (int) nasim_mod('testimonials_count') ?: 6,
            'min'         => 1,
            'max'         => 20,
        ]);

        $review = new Repeater();
        $review->add_control('student_name', [
            'label'       => __('نام دانشجو', 'niloo-web'),
            'type'        => Controls_Manager::TEXT,
            'default'     => __('دانشجو جدید', 'niloo-web'),
            'label_block' => true,
        ]);
        $review->add_control('role', [
            'label'       => __('توضیح کوتاه', 'niloo-web'),
            'type'        => Controls_Manager::TEXT,
            'default'     => __('دانشجوی دوره‌های آکادمی', 'niloo-web'),
            'label_block' => true,
        ]);
        $review->add_control('quote', [
            'label'   => __('متن نظر', 'niloo-web'),
            'type'    => Controls_Manager::TEXTAREA,
            'default' => '',
        ]);
        $review->add_control('instagram', [
            'label'       => __('آیدی اینستاگرام', 'niloo-web'),
            'type'        => Controls_Manager::TEXT,
            'default'     => '',
            'placeholder' => 'student.name',
            'label_block' => true,
        ]);
        $review->add_control('video_file', [
            'label'       => __('ویدیو از کتابخانه', 'niloo-web'),
            'type'        => Controls_Manager::MEDIA,
            'media_types' => ['video'],
            'default'     => ['url' => '', 'id' => ''],
        ]);
        $review->add_control('video_url', [
            'label'       => __('لینک خارجی ویدیو', 'niloo-web'),
            'type'        => Controls_Manager::TEXT,
            'input_type'  => 'url',
            'default'     => '',
            'placeholder' => 'https://',
            'label_block' => true,
        ]);

        $this->add_control('reviews', [
            'label'         => __('نظرات', 'niloo-web'),
            'type'          => Controls_Manager::REPEATER,
            'fields'        => $review->get_controls(),
            'title_field'   => '{{{ student_name || "نظر جدید" }}}',
            'default'       => [],
            'prevent_empty' => false,
        ]);

        $this->end_controls_section();
    }

    protected function render(): void
    {
        $s = $this->get_settings_for_display();
        $items = [];

        foreach ((array) ($s['reviews'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $file = is_array($row['video_file'] ?? null) ? ($row['video_file']['url'] ?? '') : ($row['video_file'] ?? '');
            $link = is_array($row['video_url'] ?? null) ? ($row['video_url']['url'] ?? '') : ($row['video_url'] ?? '');
            $name = (string) ($row['student_name'] ?? $row['name'] ?? '');
            $items[] = [
                'name'       => $name,
                'role'       => (string) ($row['role'] ?? ''),
                'quote'      => (string) ($row['quote'] ?? ''),
                'instagram'  => (string) ($row['instagram'] ?? ''),
                'video_file' => is_string($file) ? $file : '',
                'video_url'  => is_string($link) ? $link : '',
            ];
        }

        $this->with_theme_mods([
            'testimonials_eyebrow'         => $s['testimonials_eyebrow'] ?? '',
            'testimonials_title'           => $s['testimonials_title'] ?? '',
            'testimonials_title_highlight' => $s['testimonials_title_highlight'] ?? '',
            'testimonials_count'           => max(1, (int) ($s['count'] ?? 6)),
        ], static function () use ($items) {
            get_template_part('template-parts/front-page/testimonials', null, ['items' => $items]);
        });
    }
}

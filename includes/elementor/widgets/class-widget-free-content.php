<?php

if (!defined('ABSPATH')) {
    exit;
}

use Elementor\Controls_Manager;

/**
 * ویجت «محتوای رایگان» – رادیو نیل، مجله آموزشی و کپسول رایگان.
 */
class Nasim_Elementor_Widget_Free_Content extends Nasim_Elementor_Widget_Base
{
    public function get_name(): string
    {
        return 'niloo_free_content';
    }

    public function get_title(): string
    {
        return __('نیلو · رادیو، مقاله و دوره', 'niloo-web');
    }

    public function get_icon(): string
    {
        return 'eicon-gallery-grid';
    }

    public function get_keywords(): array
    {
        return ['رایگان', 'رادیو', 'مقاله', 'مجله', 'دوره', 'کپسول', 'free', 'niloo'];
    }

    protected function register_content_controls(): void
    {
        $this->start_controls_section('section_heading', ['label' => __('عنوان بخش', 'niloo-web')]);

        $this->add_control('eyebrow', [
            'label'   => __('تیتر کوچک', 'niloo-web'),
            'type'    => Controls_Manager::TEXT,
            'default' => 'محتوای رایگان',
        ]);
        $this->add_control('title', [
            'label'   => __('عنوان', 'niloo-web'),
            'type'    => Controls_Manager::TEXT,
            'default' => 'قبل از خرید، با سبک ما آشنا شو',
        ]);
        $this->add_control('lead', [
            'label'   => __('توضیح', 'niloo-web'),
            'type'    => Controls_Manager::TEXTAREA,
            'default' => 'رادیو نیل، مقالات و آموزش‌های رایگان؛ ارتباط بلندمدت با برند، بدون هیچ هزینه‌ای.',
        ]);

        $this->end_controls_section();

        $this->start_controls_section('section_radio', ['label' => __('رادیو نیل', 'niloo-web')]);

        $this->add_control('show_radio', [
            'label'        => __('نمایش رادیو', 'niloo-web'),
            'type'         => Controls_Manager::SWITCHER,
            'return_value' => 'yes',
            'default'      => 'yes',
        ]);
        $this->add_control('radio_title', [
            'label'     => __('عنوان کارت', 'niloo-web'),
            'type'      => Controls_Manager::TEXT,
            'default'   => 'رادیو نیل',
            'condition' => ['show_radio' => 'yes'],
        ]);
        $this->add_control('radio_lead', [
            'label'     => __('توضیح کارت', 'niloo-web'),
            'type'      => Controls_Manager::TEXT,
            'default'   => 'پادکست تخصصی تکنولوژی و وب با صدای نیلوفر وفایی.',
            'condition' => ['show_radio' => 'yes'],
        ]);
        $this->add_control('radio_count', [
            'label'     => __('تعداد قسمت', 'niloo-web'),
            'type'      => Controls_Manager::NUMBER,
            'default'   => 3,
            'min'       => 1,
            'max'       => 6,
            'condition' => ['show_radio' => 'yes'],
        ]);
        $this->add_control('radio_more_label', [
            'label'     => __('متن لینک', 'niloo-web'),
            'type'      => Controls_Manager::TEXT,
            'default'   => 'همه قسمت‌ها',
            'condition' => ['show_radio' => 'yes'],
        ]);
        $this->add_control('radio_more_url', [
            'label'     => __('لینک همه قسمت‌ها', 'niloo-web'),
            'type'      => Controls_Manager::URL,
            'default'   => ['url' => function_exists('nasim_radio_url') ? nasim_radio_url() : home_url('/blog/')],
            'condition' => ['show_radio' => 'yes'],
        ]);

        $this->end_controls_section();

        $this->start_controls_section('section_articles', ['label' => __('مجله آموزشی', 'niloo-web')]);

        $this->add_control('show_articles', [
            'label'        => __('نمایش مقالات', 'niloo-web'),
            'type'         => Controls_Manager::SWITCHER,
            'return_value' => 'yes',
            'default'      => 'yes',
        ]);
        $this->add_control('articles_title', [
            'label'     => __('عنوان کارت', 'niloo-web'),
            'type'      => Controls_Manager::TEXT,
            'default'   => 'مجله آموزشی',
            'condition' => ['show_articles' => 'yes'],
        ]);
        $this->add_control('articles_count', [
            'label'     => __('تعداد مقاله', 'niloo-web'),
            'type'      => Controls_Manager::NUMBER,
            'default'   => 3,
            'min'       => 1,
            'max'       => 6,
            'condition' => ['show_articles' => 'yes'],
        ]);
        $this->add_control('articles_more_label', [
            'label'     => __('متن لینک', 'niloo-web'),
            'type'      => Controls_Manager::TEXT,
            'default'   => 'همه مقالات',
            'condition' => ['show_articles' => 'yes'],
        ]);
        $this->add_control('articles_more_url', [
            'label'     => __('لینک مجله', 'niloo-web'),
            'type'      => Controls_Manager::URL,
            'default'   => ['url' => function_exists('nasim_blog_url') ? nasim_blog_url() : home_url('/blog/')],
            'condition' => ['show_articles' => 'yes'],
        ]);

        $this->end_controls_section();

        $this->start_controls_section('section_course', ['label' => __('کارت دوره', 'niloo-web')]);

        $this->add_control('show_course', [
            'label'        => __('نمایش دوره', 'niloo-web'),
            'type'         => Controls_Manager::SWITCHER,
            'return_value' => 'yes',
            'default'      => 'yes',
        ]);
        $this->add_control('course_id', [
            'label'       => __('دوره', 'niloo-web'),
            'type'        => Controls_Manager::SELECT2,
            'options'     => $this->course_options(),
            'label_block' => true,
            'description' => __('اگر خالی باشد، کپسول اولترا نشان داده می‌شود.', 'niloo-web'),
            'condition'   => ['show_course' => 'yes'],
        ]);
        $this->add_control('course_cta', [
            'label'     => __('متن دکمه دوره', 'niloo-web'),
            'type'      => Controls_Manager::TEXT,
            'default'   => 'شروع کن',
            'condition' => ['show_course' => 'yes'],
        ]);
        $this->add_control('course_badge', [
            'label'     => __('برچسب رایگان', 'niloo-web'),
            'type'      => Controls_Manager::TEXT,
            'default'   => 'رایگان',
            'condition' => ['show_course' => 'yes'],
        ]);

        $this->end_controls_section();
    }

    protected function render(): void
    {
        $s = $this->get_settings_for_display();
        get_template_part('template-parts/front-page/free-content', null, [
            'eyebrow'             => (string) ($s['eyebrow'] ?? ''),
            'title'               => (string) ($s['title'] ?? ''),
            'lead'                => (string) ($s['lead'] ?? ''),
            'show_radio'          => 'yes' === ($s['show_radio'] ?? 'yes'),
            'radio_title'         => (string) ($s['radio_title'] ?? ''),
            'radio_lead'          => (string) ($s['radio_lead'] ?? ''),
            'radio_count'         => (int) ($s['radio_count'] ?? 3),
            'radio_more_label'    => (string) ($s['radio_more_label'] ?? ''),
            'radio_more_url'      => (string) ($s['radio_more_url']['url'] ?? ''),
            'show_articles'       => 'yes' === ($s['show_articles'] ?? 'yes'),
            'articles_title'      => (string) ($s['articles_title'] ?? ''),
            'articles_count'      => (int) ($s['articles_count'] ?? 3),
            'articles_more_label' => (string) ($s['articles_more_label'] ?? ''),
            'articles_more_url'   => (string) ($s['articles_more_url']['url'] ?? ''),
            'show_course'         => 'yes' === ($s['show_course'] ?? 'yes'),
            'course_id'           => absint($s['course_id'] ?? 0),
            'course_cta'          => (string) ($s['course_cta'] ?? ''),
            'course_badge'        => (string) ($s['course_badge'] ?? ''),
        ]);
    }
}

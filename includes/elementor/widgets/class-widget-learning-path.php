<?php

if (!defined('ABSPATH')) {
    exit;
}

use Elementor\Controls_Manager;

/**
 * ویجت «مسیر یادگیری ۵ مرحله‌ای».
 */
class Nasim_Elementor_Widget_Learning_Path extends Nasim_Elementor_Widget_Base
{
    public function get_name(): string
    {
        return 'niloo_learning_path';
    }

    public function get_title(): string
    {
        return __('نیلو · مسیر یادگیری', 'niloo-web');
    }

    public function get_icon(): string
    {
        return 'eicon-navigation-horizontal';
    }

    public function get_keywords(): array
    {
        return ['مسیر', 'یادگیری', 'path', 'steps', 'niloo'];
    }

    protected function register_content_controls(): void
    {
        $this->start_controls_section('section_heading', ['label' => __('عنوان بخش', 'niloo-web')]);

        $this->add_control('eyebrow', [
            'label'   => __('تیتر کوچک', 'niloo-web'),
            'type'    => Controls_Manager::TEXT,
            'default' => 'مسیر یادگیری',
        ]);
        $this->add_control('title', [
            'label'   => __('عنوان', 'niloo-web'),
            'type'    => Controls_Manager::TEXT,
            'default' => 'طبق سطح فعلی‌ات مسیر را انتخاب کن؛',
        ]);
        $this->add_control('title_muted', [
            'label'   => __('ادامه عنوان', 'niloo-web'),
            'type'    => Controls_Manager::TEXT,
            'default' => 'نه طبق حرف همه',
        ]);
        $this->add_control('lead', [
            'label'   => __('توضیح', 'niloo-web'),
            'type'    => Controls_Manager::TEXTAREA,
            'default' => 'به‌جای لیست طولانی دوره‌ها، مسیر از صفر تا ورود به بازار کار را طی کن. هر مرحله به دوره مرتبط خودش وصل است.',
        ]);

        $this->end_controls_section();
    }

    protected function render(): void
    {
        $s = $this->get_settings_for_display();
        get_template_part('template-parts/front-page/learning-path', null, [
            'eyebrow'     => (string) ($s['eyebrow'] ?? ''),
            'title'       => (string) ($s['title'] ?? ''),
            'title_muted' => (string) ($s['title_muted'] ?? ''),
            'lead'        => (string) ($s['lead'] ?? ''),
        ]);
    }
}

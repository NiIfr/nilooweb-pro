<?php

if (!defined('ABSPATH')) {
    exit;
}

use Elementor\Controls_Manager;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Typography;
use Elementor\Widget_Base;

/**
 * Shared helpers for Niloo Elementor widgets.
 */
abstract class Nasim_Elementor_Widget_Base extends Widget_Base
{
    /** @var array<string, mixed> */
    private static $mod_stack = [];

    public function get_categories(): array
    {
        return ['niloo-web'];
    }

    public function get_style_depends(): array
    {
        return ['nasim-main', 'nasim-tailwind', 'nasim-design', 'nasim-home'];
    }

    /**
     * Temporary theme_mod overrides while rendering a template part.
     *
     * @param array<string, mixed> $mods
     */
    protected function with_theme_mods(array $mods, callable $callback): void
    {
        $filters = [];

        foreach ($mods as $key => $value) {
            if (null === $value || '' === $value) {
                continue;
            }
            $filter = static function () use ($value) {
                return $value;
            };
            $filters[$key] = $filter;
            add_filter("theme_mod_{$key}", $filter, 50);
        }

        // nasim_mod() ignores theme_mod filters when the content source is "theme"; use the override stack too.
        $previous = $GLOBALS['nasim_mod_overrides'] ?? [];
        $GLOBALS['nasim_mod_overrides'] = array_merge($previous, array_filter($mods, static function ($value) {
            return null !== $value && '' !== $value;
        }));

        try {
            $callback();
        } finally {
            $GLOBALS['nasim_mod_overrides'] = $previous;
            foreach ($filters as $key => $filter) {
                remove_filter("theme_mod_{$key}", $filter, 50);
            }
        }
    }

    /**
     * Render a front-page template part with optional mod overrides.
     *
     * @param array<string, mixed> $mods
     */
    protected function render_template(string $slug, array $mods = []): void
    {
        $this->with_theme_mods($mods, static function () use ($slug) {
            get_template_part('template-parts/front-page/' . $slug);
        });
    }

    /**
     * Content controls live on each widget. Style controls are shared so every
     * widget can be recoloured and respaced from Elementor's Style tab.
     */
    protected function register_controls(): void
    {
        $this->register_content_controls();
        $this->register_design_controls();
    }

    protected function register_content_controls(): void
    {
    }

    protected function register_design_controls(): void
    {
        $this->start_controls_section('section_style_box', [
            'label' => __('باکس', 'niloo-web'),
            'tab'   => Controls_Manager::TAB_STYLE,
        ]);

        $this->add_control('box_bg', [
            'label'     => __('پس‌زمینه', 'niloo-web'),
            'type'      => Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} > .elementor-widget-container' => 'background-color: {{VALUE}};',
            ],
        ]);

        $this->add_responsive_control('box_padding', [
            'label'      => __('فاصله داخلی', 'niloo-web'),
            'type'       => Controls_Manager::DIMENSIONS,
            'size_units' => ['px', 'em', 'rem'],
            'selectors'  => [
                '{{WRAPPER}} > .elementor-widget-container' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
            ],
        ]);

        $this->add_responsive_control('box_radius', [
            'label'      => __('گردی گوشه', 'niloo-web'),
            'type'       => Controls_Manager::SLIDER,
            'size_units' => ['px', 'rem'],
            'range'      => ['px' => ['min' => 0, 'max' => 48]],
            'selectors'  => [
                '{{WRAPPER}} > .elementor-widget-container' => 'border-radius: {{SIZE}}{{UNIT}}; overflow: hidden;',
            ],
        ]);

        $this->end_controls_section();

        $this->start_controls_section('section_style_type', [
            'label' => __('نوشته‌ها', 'niloo-web'),
            'tab'   => Controls_Manager::TAB_STYLE,
        ]);

        $this->add_control('title_color', [
            'label'     => __('رنگ عنوان', 'niloo-web'),
            'type'      => Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} h2' => 'color: {{VALUE}};',
            ],
        ]);

        $this->add_group_control(Group_Control_Typography::get_type(), [
            'name'     => 'title_typo',
            'label'    => __('تایپوگرافی عنوان', 'niloo-web'),
            'selector' => '{{WRAPPER}} h2',
        ]);

        $this->add_control('heading_color', [
            'label'     => __('رنگ تیتر کارت', 'niloo-web'),
            'type'      => Controls_Manager::COLOR,
            'separator' => 'before',
            'selectors' => [
                '{{WRAPPER}} h3' => 'color: {{VALUE}};',
            ],
        ]);

        $this->add_group_control(Group_Control_Typography::get_type(), [
            'name'     => 'heading_typo',
            'label'    => __('تایپوگرافی تیتر کارت', 'niloo-web'),
            'selector' => '{{WRAPPER}} h3',
        ]);

        $this->add_control('text_color', [
            'label'     => __('رنگ متن', 'niloo-web'),
            'type'      => Controls_Manager::COLOR,
            'separator' => 'before',
            'selectors' => [
                '{{WRAPPER}} p' => 'color: {{VALUE}};',
            ],
        ]);

        $this->add_group_control(Group_Control_Typography::get_type(), [
            'name'     => 'text_typo',
            'label'    => __('تایپوگرافی متن', 'niloo-web'),
            'selector' => '{{WRAPPER}} p',
        ]);

        $this->add_responsive_control('text_align', [
            'label'     => __('چینش', 'niloo-web'),
            'type'      => Controls_Manager::CHOOSE,
            'options'   => [
                'right'  => ['title' => __('راست', 'niloo-web'), 'icon' => 'eicon-text-align-right'],
                'center' => ['title' => __('وسط', 'niloo-web'), 'icon' => 'eicon-text-align-center'],
                'left'   => ['title' => __('چپ', 'niloo-web'), 'icon' => 'eicon-text-align-left'],
            ],
            'selectors' => [
                '{{WRAPPER}}' => 'text-align: {{VALUE}};',
            ],
        ]);

        $this->end_controls_section();

        $this->start_controls_section('section_style_card', [
            'label' => __('کارت‌ها', 'niloo-web'),
            'tab'   => Controls_Manager::TAB_STYLE,
        ]);

        $this->add_control('card_bg', [
            'label'     => __('پس‌زمینه کارت', 'niloo-web'),
            'type'      => Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} .niloo-el-card' => 'background-color: {{VALUE}};',
            ],
        ]);

        $this->add_control('card_dark_bg', [
            'label'     => __('پس‌زمینه کارت تیره', 'niloo-web'),
            'type'      => Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} .niloo-el-card-dark' => 'background-color: {{VALUE}};',
            ],
        ]);

        $this->add_control('card_border_color', [
            'label'     => __('رنگ خط کارت', 'niloo-web'),
            'type'      => Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} .niloo-el-card' => 'border-color: {{VALUE}};',
            ],
        ]);

        $this->add_group_control(Group_Control_Border::get_type(), [
            'name'     => 'card_border',
            'selector' => '{{WRAPPER}} .niloo-el-card, {{WRAPPER}} .niloo-el-card-dark',
        ]);

        $this->add_responsive_control('card_radius', [
            'label'      => __('گردی کارت', 'niloo-web'),
            'type'       => Controls_Manager::SLIDER,
            'size_units' => ['px', 'rem'],
            'range'      => ['px' => ['min' => 0, 'max' => 40]],
            'selectors'  => [
                '{{WRAPPER}} .niloo-el-card, {{WRAPPER}} .niloo-el-card-dark' => 'border-radius: {{SIZE}}{{UNIT}};',
            ],
        ]);

        $this->add_responsive_control('card_padding', [
            'label'      => __('فاصله داخلی کارت', 'niloo-web'),
            'type'       => Controls_Manager::DIMENSIONS,
            'size_units' => ['px', 'em', 'rem'],
            'selectors'  => [
                '{{WRAPPER}} .niloo-el-card, {{WRAPPER}} .niloo-el-card-dark' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
            ],
        ]);

        $this->add_group_control(Group_Control_Box_Shadow::get_type(), [
            'name'     => 'card_shadow',
            'selector' => '{{WRAPPER}} .niloo-el-card, {{WRAPPER}} .niloo-el-card-dark',
        ]);

        $this->end_controls_section();

        $this->start_controls_section('section_style_btn', [
            'label' => __('دکمه‌ها', 'niloo-web'),
            'tab'   => Controls_Manager::TAB_STYLE,
        ]);

        $this->add_control('btn_color', [
            'label'     => __('رنگ متن دکمه', 'niloo-web'),
            'type'      => Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} .btn, {{WRAPPER}} .niloo-el-btn' => 'color: {{VALUE}};',
            ],
        ]);

        $this->add_control('btn_bg', [
            'label'     => __('پس‌زمینه دکمه', 'niloo-web'),
            'type'      => Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} .btn, {{WRAPPER}} .niloo-el-btn' => 'background-color: {{VALUE}};',
            ],
        ]);

        $this->add_group_control(Group_Control_Typography::get_type(), [
            'name'     => 'btn_typo',
            'label'    => __('تایپوگرافی دکمه', 'niloo-web'),
            'selector' => '{{WRAPPER}} .btn, {{WRAPPER}} .niloo-el-btn',
        ]);

        $this->add_responsive_control('btn_padding', [
            'label'      => __('فاصله داخلی دکمه', 'niloo-web'),
            'type'       => Controls_Manager::DIMENSIONS,
            'size_units' => ['px', 'em', 'rem'],
            'selectors'  => [
                '{{WRAPPER}} .btn, {{WRAPPER}} .niloo-el-btn' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
            ],
        ]);

        $this->add_responsive_control('btn_radius', [
            'label'      => __('گردی دکمه', 'niloo-web'),
            'type'       => Controls_Manager::SLIDER,
            'size_units' => ['px', 'rem'],
            'range'      => ['px' => ['min' => 0, 'max' => 40]],
            'selectors'  => [
                '{{WRAPPER}} .btn, {{WRAPPER}} .niloo-el-btn' => 'border-radius: {{SIZE}}{{UNIT}};',
            ],
        ]);

        $this->end_controls_section();

        $this->start_controls_section('section_style_accent', [
            'label' => __('رنگ تاکید', 'niloo-web'),
            'tab'   => Controls_Manager::TAB_STYLE,
        ]);

        $this->add_control('accent_color', [
            'label'     => __('بنفش تاکید', 'niloo-web'),
            'type'      => Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} .text-violet-700, {{WRAPPER}} .text-violet-800, {{WRAPPER}} .text-violet-300' => 'color: {{VALUE}};',
                '{{WRAPPER}} .bg-violet-100' => 'background-color: color-mix(in srgb, {{VALUE}} 16%, white);',
                '{{WRAPPER}} .bg-violet-400' => 'background-color: {{VALUE}};',
            ],
        ]);

        $this->add_control('violet_surface', [
            'label'       => __('پس‌زمینه بنفش', 'niloo-web'),
            'type'        => Controls_Manager::COLOR,
            'description' => __('سطح‌های بنفش همین ویجت، مثل کارت‌ها و نوارها.', 'niloo-web'),
            'selectors'   => [
                '{{WRAPPER}}' => '--niloo-violet: {{VALUE}};',
            ],
        ]);

        $this->add_control('link_color', [
            'label'     => __('رنگ لینک', 'niloo-web'),
            'type'      => Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} a.niloo-el-link' => 'color: {{VALUE}};',
            ],
        ]);

        $this->end_controls_section();
    }

    protected function add_heading_controls(string $prefix, array $defaults = []): void
    {
        $this->add_control($prefix . '_eyebrow', [
            'label'   => __('تیتر کوچک', 'niloo-web'),
            'type'    => Controls_Manager::TEXT,
            'default' => $defaults['eyebrow'] ?? '',
        ]);
        $this->add_control($prefix . '_title', [
            'label'   => __('عنوان', 'niloo-web'),
            'type'    => Controls_Manager::TEXT,
            'default' => $defaults['title'] ?? '',
        ]);
        $this->add_control($prefix . '_title_highlight', [
            'label'   => __('عنوان رنگی', 'niloo-web'),
            'type'    => Controls_Manager::TEXT,
            'default' => $defaults['highlight'] ?? '',
        ]);
    }

    /**
     * @return array<int, array{id:int,title:string}>
     */
    protected function course_options(): array
    {
        $posts = get_posts([
            'post_type'      => 'nasim_course',
            'post_status'    => 'publish',
            'posts_per_page' => 100,
            'orderby'        => ['menu_order' => 'ASC', 'title' => 'ASC'],
        ]);

        $out = [];
        foreach ($posts as $post) {
            $out[(string) $post->ID] = $post->post_title;
        }

        return $out;
    }
}

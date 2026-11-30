<?php

if (!defined('ABSPATH')) {
    exit;
}

use Elementor\Controls_Manager;

class Nasim_Elementor_Widget_Bundles extends Nasim_Elementor_Widget_Base
{
    public function get_name(): string
    {
        return 'niloo_bundles';
    }

    public function get_title(): string
    {
        return __('نیلو · منتورینگ مود', 'niloo-web');
    }

    public function get_icon(): string
    {
        return 'eicon-products';
    }

    public function get_keywords(): array
    {
        return ['bundle', 'package', 'پکیج', 'منتورینگ', 'niloo'];
    }

    protected function register_content_controls(): void
    {
        $this->start_controls_section('section_content', ['label' => __('محتوا', 'niloo-web')]);

        $this->add_heading_controls('bundles_home', [
            'eyebrow'   => (string) nasim_mod('bundles_home_eyebrow'),
            'title'     => (string) nasim_mod('bundles_home_title'),
            'highlight' => (string) nasim_mod('bundles_home_title_highlight'),
        ]);

        $this->add_control('bundles_home_description', [
            'label'   => __('یک خط توضیح زیر عنوان', 'niloo-web'),
            'type'    => Controls_Manager::TEXTAREA,
            'default' => (string) nasim_mod('bundles_home_description'),
        ]);

        $this->add_control('limit', [
            'label'       => __('تعداد کارت', 'niloo-web'),
            'description' => __('وقتی کارت راست و چپ را خودت انتخاب نکنی، همین تعداد از پکیج‌ها نشان داده می‌شود.', 'niloo-web'),
            'type'        => Controls_Manager::NUMBER,
            'min'         => 1,
            'max'         => 12,
            'default'     => 2,
        ]);

        $choices = $this->bundle_choices();

        $this->add_control('card_right', [
            'label'   => __('کارت سمت راست', 'niloo-web'),
            'type'    => Controls_Manager::SELECT,
            'options' => $choices,
            'default' => '',
        ]);

        $this->add_control('card_left', [
            'label'   => __('کارت سمت چپ', 'niloo-web'),
            'type'    => Controls_Manager::SELECT,
            'options' => $choices,
            'default' => '',
        ]);

        $this->add_control('lilac_side', [
            'label'   => __('کارت بنفش روشن', 'niloo-web'),
            'type'    => Controls_Manager::SELECT,
            'options' => [
                'right' => __('سمت راست', 'niloo-web'),
                'left'  => __('سمت چپ', 'niloo-web'),
            ],
            'default' => 'right',
        ]);

        $this->end_controls_section();
    }

    /**
     * @return array<string, string>
     */
    private function bundle_choices(): array
    {
        $out = ['' => __('خودکار', 'niloo-web')];
        if (!function_exists('nasim_get_bundles')) {
            return $out;
        }
        foreach (nasim_get_bundles(-1) as $bundle) {
            $out[(string) $bundle->ID] = $bundle->post_title;
        }

        return $out;
    }

    protected function render(): void
    {
        $s = $this->get_settings_for_display();

        $this->with_theme_mods([
            'bundles_home_eyebrow'         => $s['bundles_home_eyebrow'] ?? '',
            'bundles_home_title'           => $s['bundles_home_title'] ?? '',
            'bundles_home_title_highlight' => $s['bundles_home_title_highlight'] ?? '',
            'bundles_home_description'     => $s['bundles_home_description'] ?? '',
        ], static function () use ($s) {
            $right = absint($s['card_right'] ?? 0);
            $left  = absint($s['card_left'] ?? 0);
            get_template_part('template-parts/front-page/bundles', null, [
                'limit'      => max(1, (int) ($s['limit'] ?? 2)),
                'bundle_ids' => array_values(array_filter([$right, $left])),
                'lilac_side' => 'left' === ($s['lilac_side'] ?? 'right') ? 'left' : 'right',
            ]);
        });
    }
}

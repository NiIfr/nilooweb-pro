<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Register Niloo Elementor category + widgets.
 */
final class Nasim_Elementor_Bootstrap
{
    public static function init(): void
    {
        add_action('elementor/elements/categories_registered', [__CLASS__, 'register_category']);
        add_action('elementor/widgets/register', [__CLASS__, 'register_widgets']);
        add_action('elementor/frontend/after_register_styles', [__CLASS__, 'register_editor_assets']);
        add_action('elementor/frontend/after_register_scripts', [__CLASS__, 'register_editor_assets']);
        add_action('elementor/preview/enqueue_styles', [__CLASS__, 'preview_styles']);
        add_action('elementor/editor/footer', [__CLASS__, 'editor_panel_script']);
        add_action('elementor/frontend/after_enqueue_styles', [__CLASS__, 'frontend_styles']);
        add_action('wp_enqueue_scripts', [__CLASS__, 'register_editor_assets'], 5);
    }

    /**
     * @param \Elementor\Elements_Manager $manager
     */
    public static function register_category($manager): void
    {
        $manager->add_category('niloo-web', [
            'title' => __('ویجت های اکادمی', 'niloo-web'),
            'icon'  => 'fa fa-plug',
        ], 0);
    }

    /**
     * @param \Elementor\Widgets_Manager $manager
     */
    public static function register_widgets($manager): void
    {
        require_once THEME_DIR . '/includes/elementor/class-widget-base.php';

        $widgets = [
            'class-widget-free-content.php'  => 'Nasim_Elementor_Widget_Free_Content',
            'class-widget-hero.php'          => 'Nasim_Elementor_Widget_Hero',
            'class-widget-benefits.php'      => 'Nasim_Elementor_Widget_Benefits',
            'class-widget-courses.php'       => 'Nasim_Elementor_Widget_Courses',
            'class-widget-course-card.php'   => 'Nasim_Elementor_Widget_Course_Card',
            'class-widget-bundles.php'       => 'Nasim_Elementor_Widget_Bundles',
            'class-widget-learning-path.php' => 'Nasim_Elementor_Widget_Learning_Path',
            'class-widget-radio-nil.php'     => 'Nasim_Elementor_Widget_Radio_Nil',
            'class-widget-articles.php'      => 'Nasim_Elementor_Widget_Articles',
            'class-widget-about.php'         => 'Nasim_Elementor_Widget_About',
            'class-widget-testimonials.php'  => 'Nasim_Elementor_Widget_Testimonials',
            'class-widget-newsletter.php'    => 'Nasim_Elementor_Widget_Newsletter',
        ];

        foreach ($widgets as $file => $class) {
            $path = THEME_DIR . '/includes/elementor/widgets/' . $file;
            if (!is_readable($path)) {
                continue;
            }
            require_once $path;
            if (!class_exists($class)) {
                continue;
            }
            try {
                $widget = new $class();
            } catch (\Throwable $e) {
                continue;
            }
            // Elementor 3.5+ register(); older register_widget_type().
            if (method_exists($manager, 'register')) {
                $manager->register($widget);
            } else {
                $manager->register_widget_type($widget);
            }
        }
    }

    /**
     * Register the theme stylesheet and script before Elementor asks for them.
     * Missing handles used to leave widgets blank in the editor.
     */
    public static function register_editor_assets(): void
    {
        $style_ver = function_exists('nasim_asset_version') ? nasim_asset_version('/assets/css/theme.css') : null;
        if (!wp_style_is('nasim-theme', 'registered')) {
            wp_register_style('nasim-theme', THEME_URL . '/assets/css/theme.css', [], $style_ver);
        }
        foreach (['nasim-design', 'nasim-home', 'nasim-tailwind'] as $handle) {
            if (!wp_style_is($handle, 'registered')) {
                wp_register_style($handle, false, ['nasim-theme']);
            }
        }
        if (!wp_script_is('nasim-main', 'registered')) {
            wp_register_script(
                'nasim-main',
                THEME_URL . '/assets/js/script.js',
                [],
                function_exists('nasim_asset_version') ? nasim_asset_version('/assets/js/script.js') : null,
                true
            );
        }
    }

    /**
     * Pin the academy category to the top of the Elementor widget panel.
     */
    public static function editor_panel_script(): void
    {
        $js = <<<'JS'
(function () {
  function pinAcademyCategory() {
    var list = document.getElementById('elementor-panel-categories');
    var cat = document.getElementById('elementor-panel-category-niloo-web');
    if (!list || !cat || cat.parentElement !== list || list.firstElementChild === cat) {
      return;
    }
    list.prepend(cat);
  }
  function boot() {
    pinAcademyCategory();
    var panel = document.getElementById('elementor-panel-content-wrapper') || document.getElementById('elementor-panel');
    if (panel && window.MutationObserver) {
      new MutationObserver(function () {
        if (document.getElementById('elementor-panel-categories')) {
          pinAcademyCategory();
        }
      }).observe(panel, { childList: true, subtree: true });
    }
  }
  if (window.elementor && elementor.on) {
    elementor.on('panel:init', boot);
  } else {
    document.addEventListener('DOMContentLoaded', boot);
  }
})();
JS;
        echo '<script>' . $js . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput -- static editor script.
    }

    public static function preview_styles(): void
    {
        self::register_editor_assets();
        wp_enqueue_style('nasim-theme');
    }

    public static function frontend_styles(): void
    {
        self::register_editor_assets();
        wp_enqueue_style('nasim-theme');
    }
}

/**
 * Boot when Elementor is ready.
 */
function nasim_elementor_widgets_boot(): void
{
    if (!did_action('elementor/loaded') && !class_exists('\Elementor\Plugin')) {
        return;
    }
    Nasim_Elementor_Bootstrap::init();
}
add_action('elementor/loaded', 'nasim_elementor_widgets_boot');

// Fallback if theme loads after Elementor already fired `elementor/loaded`.
if (did_action('elementor/loaded')) {
    nasim_elementor_widgets_boot();
}

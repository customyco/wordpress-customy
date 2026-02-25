<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Main EDS Plugin Singleton.
 * Bootstraps all subsystems and wires WordPress hooks.
 */
final class EDS_Plugin
{

    private static ?EDS_Plugin $instance = null;

    public EDS_Template_Registry $templates;
    public EDS_Block_Registry $blocks;
    public EDS_Schema_Validator $validator;
    public EDS_Variable_Engine $variables;
    public EDS_Conditional_Engine $conditionals;
    public EDS_Media_Handler $media;
    public EDS_Style_Injector $styles;
    public EDS_Page_Creator $creator;

    private function __construct()
    {
        $this->init_components();
        $this->register_hooks();
    }

    public static function instance(): self
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function init_components(): void
    {
        $this->templates = new EDS_Template_Registry();
        $this->blocks = new EDS_Block_Registry();
        $this->validator = new EDS_Schema_Validator();
        $this->variables = new EDS_Variable_Engine();
        $this->conditionals = new EDS_Conditional_Engine();
        $this->media = new EDS_Media_Handler();
        $this->styles = new EDS_Style_Injector();
        $this->creator = new EDS_Page_Creator(
            $this->templates,
            $this->validator,
            $this->variables,
            $this->conditionals,
            $this->media,
            $this->styles
        );
    }

    private function register_hooks(): void
    {
        // REST API
        add_action('rest_api_init', [$this, 'register_rest_routes']);

        // Admin UI
        if (is_admin()) {
            new EDS_Admin_Page($this);
            new EDS_Admin_Notices();
        }

        // WP-CLI
        if (defined('WP_CLI') && WP_CLI && class_exists('EDS_CLI_Commands')) {
            \WP_CLI::add_command('eds', 'EDS_CLI_Commands');
        }

        // i18n
        add_action('init', [$this, 'load_textdomain']);

        // ── Html widget enhancements (applied at render time to ALL pages) ────
        // Delegates to EDS_Template_Registry::apply_html_fixes() which centralizes
        // ALL transforms: Google Fonts, display:flex, shortcodes, and any future fix.
        // Adding a fix to apply_html_fixes() automatically applies it to every
        // existing page on the next load — no DB updates needed.
        add_filter('elementor/widget/render_content', function (string $content, $widget): string {
            if ($widget->get_name() !== 'html') {
                return $content;
            }

            // Run all HTML pipeline fixes (fonts, flex, future fixes…)
            $content = EDS_Plugin::instance()->templates->apply_html_fixes($content);

            // Process WordPress shortcodes
            return do_shortcode($content);
        }, 10, 2);



        // ── Whitelist advanced CSS properties ─────────────────────────────────
        // WordPress kses strips flex/grid properties from inline styles.
        // This filter adds them to the allowed list so they survive sanitization.
        add_filter('safe_style_css', function (array $styles): array {
            $styles[] = 'display';
            $styles[] = 'flex-direction';
            $styles[] = 'flex-wrap';
            $styles[] = 'flex';
            $styles[] = 'align-items';
            $styles[] = 'align-self';
            $styles[] = 'justify-content';
            $styles[] = 'justify-self';
            $styles[] = 'gap';
            $styles[] = 'row-gap';
            $styles[] = 'column-gap';
            $styles[] = 'grid-template-columns';
            $styles[] = 'grid-template-rows';
            $styles[] = 'grid-column';
            $styles[] = 'grid-row';
            $styles[] = 'object-fit';
            $styles[] = 'object-position';
            $styles[] = 'aspect-ratio';
            return $styles;
        });
    }


    public function register_rest_routes(): void
    {
        $templates_controller = new EDS_Templates_Controller($this->templates);
        $templates_controller->register_routes();

        $pages_controller = new EDS_Pages_Controller($this->creator, $this->templates);
        $pages_controller->register_routes();

        $blocks_controller = new EDS_Blocks_Controller($this->blocks);
        $blocks_controller->register_routes();
    }

    public function load_textdomain(): void
    {
        load_plugin_textdomain(
            'elementor-design-system',
            false,
            dirname(plugin_basename(EDS_PLUGIN_FILE)) . '/languages'
        );
    }

    /**
     * Prevent cloning.
     */
    private function __clone()
    {
    }
}

<?php
declare(strict_types=1);

namespace CourseStream\AustralianRto;

class Plugin 
{
    /**
     * Entry point for bootstrapping plugin systems and core WordPress bindings.
     * Triggered inside your main plugin file via the 'plugins_loaded' action hook.
     */
    public static function boot(): void 
    {
        Settings::init();
        RestController::init();
        Shortcode::init();
        ShortcodeCourses::init();
        ShortcodeCourseDetails::init();

        // Bind asset registrations to WordPress engine asset streams
        add_action('wp_enqueue_scripts', [self::class, 'enqueue_public_assets']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue_admin_assets']);
    }
    /**
     * Factory engine to dynamically generate an active service instance.
     * Throws an ApiError 503 instead of failing silently or using arbitrary defaults.
     *
     * @return Courses
     * @throws ApiError
     */
    public static function get_course_service(): Courses
    {
        if (!Settings::is_configured()) {
            throw new ApiError(503, 'service_unconfigured');
        }

        // Dynamically pull the global site configuration timezone string from WordPress core
        $wp_timezone = wp_timezone_string();

        $config = [
            'rto_id'      => (string) Settings::get('csar_id'),
            'public_base' => (string) Settings::get('csar_base_url'), // Mapped to the unified single box
            'timezone'    => $wp_timezone,
        ];

        // The vendor client uses the combined URL box for both endpoints
        $vendor = new Vendor(
            (string) Settings::get('csar_base_url'),
            (int) Settings::get('timeout'),
            'WordPress/' . get_bloginfo('version') . '; ' . home_url() // Clean, dynamic WordPress core User-Agent
        );

        return new Courses($config, $vendor);
    }
    public static function enqueue_public_assets(): void
    {
        // Enqueues the standalone stylesheet to public posts or pages loading shortcodes
        wp_enqueue_style(
            'csar-style-css',
            plugins_url('assets/css/style.css', CSAR_PLUGIN_FILE),
            [],
            '1.1.0'
        );
    }

        public static function enqueue_admin_assets(string $hook): void
    {
        if ($hook !== 'toplevel_page_csar-dashboard') {
            return;
        }

        // Required so wp.media() works when clicking "Select Image"
        wp_enqueue_media();

        wp_enqueue_style(
            'csar-style-css',
            plugins_url('assets/css/style.css', CSAR_PLUGIN_FILE),
            [],
            '1.1.0'
        );

        wp_enqueue_script(
            'csar-admin-js',
            plugins_url('assets/js/script.js', CSAR_PLUGIN_FILE),
            ['jquery', 'media-upload'],
            '1.1.0',
            true
        );
    }



}

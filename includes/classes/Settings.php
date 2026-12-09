<?php
declare(strict_types=1);

namespace CourseStream\AustralianRto;

final class Settings
{
    public const OPTION_KEY    = 'csar_settings';
    public const OVERRIDES_KEY = 'csar_course_overrides';
    private const GROUP_KEY    = 'csar_settings_group';
    private const OVERRIDES_GROUP = 'csar_overrides_group';
    private const SECTION_ID   = 'csar_main_section';

    public static function init(): void
    {
        add_action('admin_init', [self::class, 'register_settings']);
        add_action('admin_menu', [self::class, 'add_admin_menu']);
        add_filter('submenu_file', [self::class, 'highlight_active_submenu']);
        add_action('admin_notices', [self::class, 'render_configuration_notice']);
        add_action('wp_ajax_csar_api_test_connection', [self::class, 'ajax_test_connection']);
        add_action('wp_ajax_csar_preview_course_ticker', [self::class, 'ajax_preview_course_ticker']);
        add_action('wp_ajax_csar_preview_course_details', [self::class, 'ajax_preview_course_details']);
    }

    public static function is_configured(): bool
    {
        $options = get_option(self::OPTION_KEY);
        if (!is_array($options)) {
            return false;
        }
        return !empty($options['csar_base_url']) && !empty($options['csar_id']);
    }

    public static function get(string $key): mixed
    {
        $options = get_option(self::OPTION_KEY);
        if (!is_array($options) || !array_key_exists($key, $options)) {
            return $key === 'timeout' ? 15 : '';
        }
        return $options[$key];
    }

    public static function get_course_overrides(): array
    {
        $overrides = get_option(self::OVERRIDES_KEY, []);
        return is_array($overrides) ? $overrides : [];
    }

    public static function register_settings(): void
    {
        register_setting(self::GROUP_KEY, self::OPTION_KEY, [
            'type'              => 'array',
            'sanitize_callback' => [self::class, 'validate_settings'],
            'default'           => [],
        ]);

        register_setting(self::OVERRIDES_GROUP, self::OVERRIDES_KEY, [
            'type'              => 'array',
            'sanitize_callback' => [self::class, 'validate_overrides'],
            'default'           => [],
        ]);

        add_settings_section(
            self::SECTION_ID,
            'Upstream RTO Platform Configuration',
            '__return_empty_string',
            'csar-dashboard'
        );

        $fields = [
            'csar_base_url' => 'RTO Base URL',
            'csar_id'       => 'RTO Provider ID',
            'timeout'       => 'HTTP Timeout (seconds)',
        ];

        foreach ($fields as $id => $title) {
            add_settings_field(
                $id,
                $title,
                [self::class, 'render_field_callback'],
                'csar-dashboard',
                self::SECTION_ID,
                ['id' => $id]
            );
        }
    }

    public static function validate_settings(array $input): array
    {
        $output          = [];
        $errors          = [];
        $timeout_default = 15;

        $output['csar_id'] = sanitize_key($input['csar_id'] ?? '');

        $url = esc_url_raw(trim((string) ($input['csar_base_url'] ?? '')));
        if ($url !== '') {
            if (strncasecmp($url, 'https://', 8) !== 0) {
                $errors[]                = 'RTO Base URL must use a secure HTTPS origin.';
                $output['csar_base_url'] = '';
            } else {
                $output['csar_base_url'] = rtrim($url, '/');
            }
        } else {
            $output['csar_base_url'] = '';
        }

        $timeout = isset($input['timeout']) ? (int) $input['timeout'] : $timeout_default;
        if ($timeout <= 0 || $timeout > 120) {
            $errors[]          = 'Timeout must be a positive integer (1-120).';
            $output['timeout'] = $timeout_default;
        } else {
            $output['timeout'] = $timeout;
        }

        if (!empty($errors)) {
            add_settings_error('csar_messages', 'validation_failed', implode(' ', $errors), 'error');
        }

        return $output;
    }

    public static function validate_overrides(?array $input): array
    {
        $clean = [];
        if (!is_array($input)) {
            return $clean;
        }

        foreach ($input as $rawCode => $row) {
            $code = strtoupper(sanitize_text_field((string) $rawCode));
            if ($code === '' || !is_array($row)) {
                continue;
            }

            $category     = sanitize_text_field(trim((string) ($row['category'] ?? '')));
            $image_id     = isset($row['image_id']) ? absint($row['image_id']) : 0;
            $mode         = sanitize_text_field(trim((string) ($row['mode'] ?? '')));
            $spots        = isset($row['spots']) && $row['spots'] !== '' ? absint($row['spots']) : '';
            $time         = sanitize_text_field(trim((string) ($row['time'] ?? '')));
            $units        = sanitize_text_field(trim((string) ($row['units'] ?? '')));
            $grid_note    = sanitize_text_field(trim((string) ($row['grid_note'] ?? '')));
            $bullets      = sanitize_textarea_field(trim((string) ($row['bullets'] ?? '')));
            $details_note = sanitize_text_field(trim((string) ($row['details_note'] ?? '')));
            $page_id      = isset($row['page_id']) ? absint($row['page_id']) : 0;

            $hasValue = ($category !== '' || $image_id > 0 || $mode !== '' || $spots !== '' ||
                         $time !== '' || $units !== '' || $grid_note !== '' || $bullets !== '' ||
                         $details_note !== '' || $page_id > 0);

            if ($hasValue) {
                $clean[$code] = [
                    'category'     => $category,
                    'image_id'     => $image_id,
                    'mode'         => $mode,
                    'spots'        => $spots,
                    'time'         => $time,
                    'units'        => $units,
                    'grid_note'    => $grid_note,
                    'bullets'      => $bullets,
                    'details_note' => $details_note,
                    'page_id'      => $page_id,
                ];
            }
        }

        return $clean;
    }

    public static function add_admin_menu(): void
    {
        $icon_svg = 'data:image/svg+xml;base64,' . base64_encode(
            '<svg xmlns="http://w3.org" viewBox="0 0 24 24" fill="black"><path d="M12 3L1 9l4 2.18v6L12 21l7-3.82v-6l2-1.09V17h2V9L12 3zm6.82 6L12 12.72 5.18 9 12 5.28 18.82 9zM17 15.99l-5 2.73-5-2.73v-3.72L12 15l5-2.73v3.72z"/></svg>'
        );

        add_menu_page(
            'CourseStream for Australian RTO',
            'Course Stream RTO',
            'manage_options',
            'csar-dashboard',
            [self::class, 'render_settings_page'],
            $icon_svg,
            26
        );

        add_submenu_page(
            'csar-dashboard',
            'General Settings — CourseStream RTO',
            'General Settings',
            'manage_options',
            'csar-dashboard',
            [self::class, 'render_settings_page']
        );

        $submenus = [
            'course_customizations' => 'Course Customizations',
            'ticker_preview'        => 'Ticker Preview',
            'courses_grid'          => 'Courses Grid',
            'course_details'        => 'Course Details',
            'developer_hub'         => 'Developer Hub',
        ];

        foreach ($submenus as $tab_slug => $label) {
            add_submenu_page(
                'csar-dashboard',
                $label . ' — CourseStream RTO',
                $label,
                'manage_options',
                'csar-dashboard&tab=' . $tab_slug,
                [self::class, 'render_settings_page']
            );
        }
    }


    public static function highlight_active_submenu(?string $submenu_file): ?string
    {
        global $plugin_page;
        if ($plugin_page !== 'csar-dashboard') {
            return $submenu_file;
        }

        $raw_tab = filter_input(INPUT_GET, 'tab', FILTER_DEFAULT);
        $tab     = !empty($raw_tab) ? sanitize_key($raw_tab) : 'general';

        return ($tab === 'general') ? 'csar-dashboard' : 'csar-dashboard&tab=' . $tab;
    }


    public static function render_settings_page(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Unauthorized access.', 'coursestream-for-australian-rto'));
        }

        $csar_raw_tab = filter_input(INPUT_GET, 'tab', FILTER_DEFAULT);
        $active_tab   = 'general';

        if (!empty($csar_raw_tab)) {
            $csar_allowed_tabs  = [
                'general',
                'course_customizations',
                'ticker_preview',
                'courses_grid',
                'course_details',
                'developer_hub',
            ];
            $csar_sanitized_tab = sanitize_key($csar_raw_tab);
            if (in_array($csar_sanitized_tab, $csar_allowed_tabs, true)) {
                $active_tab = $csar_sanitized_tab;
            }
        }

        $base_url = admin_url('admin.php?page=csar-dashboard');
        ?>
        <div class="wrap">
            <h1>CourseStream for Australian RTO Control Center</h1>

            <nav class="nav-tab-wrapper" style="margin-bottom: 20px;">
                <a href="<?php echo esc_url($base_url . '&tab=general'); ?>" class="nav-tab <?php echo $active_tab === 'general' ? 'nav-tab-active' : ''; ?>">General Settings</a>
                <a href="<?php echo esc_url($base_url . '&tab=course_customizations'); ?>" class="nav-tab <?php echo $active_tab === 'course_customizations' ? 'nav-tab-active' : ''; ?>">Course Customizations</a>
                <a href="<?php echo esc_url($base_url . '&tab=ticker_preview'); ?>" class="nav-tab <?php echo $active_tab === 'ticker_preview' ? 'nav-tab-active' : ''; ?>">Ticker Preview</a>
                <a href="<?php echo esc_url($base_url . '&tab=courses_grid'); ?>" class="nav-tab <?php echo $active_tab === 'courses_grid' ? 'nav-tab-active' : ''; ?>">Courses Grid</a>
                <a href="<?php echo esc_url($base_url . '&tab=course_details'); ?>" class="nav-tab <?php echo $active_tab === 'course_details' ? 'nav-tab-active' : ''; ?>">Course Details</a>
                <a href="<?php echo esc_url($base_url . '&tab=developer_hub'); ?>" class="nav-tab <?php echo $active_tab === 'developer_hub' ? 'nav-tab-active' : ''; ?>">Developer Hub 🛠️</a>
            </nav>

            <?php if ($active_tab === 'general') : ?>
                <form action="options.php" method="post">
                    <?php
                    settings_fields(self::GROUP_KEY);
                    do_settings_sections('csar-dashboard');
                    ?>
                    <div style="display: flex; align-items: center; gap: 15px; margin-top: 20px;">
                        <?php submit_button('', 'primary', 'submit', false); ?>
                        <?php if (self::is_configured()) : ?>
                            <button type="button" id="rto-api-test-btn" class="button button-secondary" data-nonce="<?php echo esc_attr(wp_create_nonce('csar_api_test_nonce')); ?>">Test Upstream Connection</button>
                            <span id="rto-api-test-result" style="font-weight: bold;"></span>
                        <?php else : ?>
                            <button type="button" class="button button-secondary" disabled>Test Upstream Connection</button>
                        <?php endif; ?>
                    </div>
                </form>

                        <?php elseif ($active_tab === 'course_customizations') :
                $overrides = self::get_course_overrides();
                $courses   = [];
                if (self::is_configured()) {
                    try {
                        $catalog = Plugin::get_course_service()->courses();
                        $courses = $catalog['courses'] ?? [];
                    } catch (\Exception $e) {
                        $courses = [];
                    }
                }
                ?>
                <div class="card" style="max-width: 100%; margin-top: 0; padding: 20px;">
                    <h2>Course Display &amp; Content Customizations</h2>
                    <p>Configure optional display details per course (category badge, image, spots, class times, units, notes, and WordPress details page link). Any field left blank is automatically hidden on the frontend.</p>

                    <?php if (empty($courses)) : ?>
                        <p><strong>No courses loaded:</strong> Please configure your RTO Base URL and Provider ID in General Settings first.</p>
                    <?php else : ?>
                        <form action="options.php" method="post">
                            <?php settings_fields(self::OVERRIDES_GROUP); ?>

                            <div style="display: flex; flex-direction: column; gap: 18px; margin-top: 18px;">
                                <?php foreach ($courses as $c) :
                                    $code         = strtoupper((string) ($c['courseCode'] ?? ''));
                                    $name         = (string) ($c['courseName'] ?? '');
                                    $row          = $overrides[$code] ?? [];
                                    $category     = (string) ($row['category'] ?? '');
                                    $image_id     = (int) ($row['image_id'] ?? 0);
                                    $image_url    = $image_id > 0 ? (string) wp_get_attachment_image_url($image_id, 'medium') : '';
                                    $mode         = (string) ($row['mode'] ?? '');
                                    $spots        = $row['spots'] ?? '';
                                    $time         = (string) ($row['time'] ?? '');
                                    $units        = (string) ($row['units'] ?? '');
                                    $grid_note    = (string) ($row['grid_note'] ?? '');
                                    $bullets      = (string) ($row['bullets'] ?? '');
                                    $details_note = (string) ($row['details_note'] ?? '');
                                    $page_id      = (int) ($row['page_id'] ?? 0);
                                    $prefix       = self::OVERRIDES_KEY . '[' . $code . ']';
                                    ?>
                                    <div class="rto-dev-section" style="margin-bottom: 0;">
                                        <h3 style="margin-top: 0; border-bottom: 1px solid #e2e8f0; padding-bottom: 10px;">
                                            <span style="background: #04183b; color: #fff; padding: 3px 8px; border-radius: 4px; font-size: 12px; margin-right: 8px;"><?php echo esc_html($code); ?></span>
                                            <?php echo esc_html($name); ?>
                                        </h3>

                                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 16px; margin-top: 14px;">
                                            <div>
                                                <label><strong>Category Header Label</strong></label><br>
                                                <input type="text" name="<?php echo esc_attr($prefix . '[category]'); ?>" value="<?php echo esc_attr($category); ?>" placeholder="e.g. Security / First Aid" class="regular-text" style="width: 100%;" />
                                            </div>

                                            <div>
                                                <label><strong>Delivery Mode</strong></label><br>
                                                <input type="text" name="<?php echo esc_attr($prefix . '[mode]'); ?>" value="<?php echo esc_attr($mode); ?>" placeholder="e.g. Face-To-Face" class="regular-text" style="width: 100%;" />
                                            </div>

                                            <div>
                                                <label><strong>Available Spots</strong></label><br>
                                                <input type="number" min="0" name="<?php echo esc_attr($prefix . '[spots]'); ?>" value="<?php echo esc_attr((string) $spots); ?>" placeholder="e.g. 16" class="small-text" style="width: 100%;" />
                                            </div>

                                            <div>
                                                <label><strong>Class Time</strong></label><br>
                                                <input type="text" name="<?php echo esc_attr($prefix . '[time]'); ?>" value="<?php echo esc_attr($time); ?>" placeholder="e.g. 09:30 AM - 6:30 PM" class="regular-text" style="width: 100%;" />
                                            </div>

                                            <div>
                                                <label><strong>Units Summary (Grid Card)</strong></label><br>
                                                <input type="text" name="<?php echo esc_attr($prefix . '[units]'); ?>" value="<?php echo esc_attr($units); ?>" placeholder="e.g. Plan And Implement Services" class="regular-text" style="width: 100%;" />
                                            </div>

                                            <div>
                                                <label><strong>View Details Page Link</strong></label><br>
                                                <?php
                                                wp_dropdown_pages([
                                                    'name'              => esc_attr($prefix . '[page_id]'),
                                                    'selected'          => absint($page_id),
                                                    'show_option_none'  => '— Default Enrolment Link —',
                                                    'option_none_value' => '0',
                                                ]);
                                                ?>
                                            </div>

                                            <div>
                                                <label><strong>Grid Card Footer Note</strong></label><br>
                                                <input type="text" name="<?php echo esc_attr($prefix . '[grid_note]'); ?>" value="<?php echo esc_attr($grid_note); ?>" placeholder="e.g. See The Course Section For Details." class="regular-text" style="width: 100%;" />
                                            </div>

                                            <div>
                                                <label><strong>Course Details Table Bottom Note</strong></label><br>
                                                <input type="text" name="<?php echo esc_attr($prefix . '[details_note]'); ?>" value="<?php echo esc_attr($details_note); ?>" placeholder="e.g. Balance Is Paid In The Office..." class="regular-text" style="width: 100%;" />
                                            </div>
                                        </div>

                                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; margin-top: 14px;">
                                            <div>
                                                <label><strong>Course Hero Image</strong></label>
                                                <div class="csar-media-field" style="display: flex; align-items: center; gap: 12px; margin-top: 6px;">
                                                    <input type="hidden" class="csar-media-id" name="<?php echo esc_attr($prefix . '[image_id]'); ?>" value="<?php echo esc_attr((string) $image_id); ?>" />
                                                    <img class="csar-media-preview" src="<?php echo esc_url($image_url); ?>" alt="" style="width: 72px; height: 50px; object-fit: cover; border-radius: 6px; border: 1px solid #cbd5e1; <?php echo $image_url === '' ? 'display:none;' : ''; ?>" />
                                                    <button type="button" class="button csar-media-upload-btn">Select Image</button>
                                                    <button type="button" class="button-link-delete csar-media-remove-btn" style="<?php echo $image_url === '' ? 'display:none;' : ''; ?>">Remove</button>
                                                </div>
                                            </div>

                                            <div>
                                                <label><strong>Course Details Key Bullet Points (1 per line)</strong></label><br>
                                                <textarea name="<?php echo esc_attr($prefix . '[bullets]'); ?>" rows="3" style="width: 100%; margin-top: 6px;" placeholder="Duration: 2 Weeks&#10;CPP20218 Certificate II in Security Operations"><?php echo esc_textarea($bullets); ?></textarea>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <div style="margin-top: 20px;">
                                <?php submit_button('Save All Course Customizations', 'primary', 'submit', false); ?>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>

            <?php elseif ($active_tab === 'ticker_preview') :
                $ticker_courses = [];
                if (self::is_configured()) {
                    try {
                        $catalog        = Plugin::get_course_service()->courses();
                        $ticker_courses = $catalog['courses'] ?? [];
                    } catch (\Exception $e) {
                        $ticker_courses = [];
                    }
                }
                ?>
                <div class="card" style="max-width: 100%; margin-top: 0; padding: 20px;">
                    <h2>Live Ticker Shortcode Renderer</h2>
                    <p>Configure scroll speed and choose whether to display all courses or filter for specific course codes:</p>

                    <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 12px; margin: 12px 0;">
                        <label for="csar-ticker-speed-input"><strong>Scroll Speed (sec/card):</strong></label>
                        <input type="number" id="csar-ticker-speed-input" min="1" max="30" value="5" class="small-text" />
                        <select id="csar-ticker-speed-preset">
                            <option value="3">Fast (3s)</option>
                            <option value="5" selected>Normal (5s)</option>
                            <option value="8">Slow (8s)</option>
                            <option value="12">Extra Slow (12s)</option>
                        </select>
                    </div>

                    <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 16px; margin: 12px 0;">
                        <strong>Course Filter:</strong>
                        <label><input type="radio" name="csar_ticker_filter_mode" value="all" checked /> All Courses</label>
                        <label><input type="radio" name="csar_ticker_filter_mode" value="specific" /> Specific Courses</label>
                    </div>

                    <div id="csar-ticker-specific-controls" style="display: none; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 12px; margin: 12px 0;">
                        <?php if (!empty($ticker_courses)) : ?>
                            <p style="margin-top: 0;"><strong>Select Courses to Include:</strong></p>
                            <div style="display: flex; flex-wrap: wrap; gap: 10px 18px; margin-bottom: 12px;">
                                <?php foreach ($ticker_courses as $tc) :
                                    $tc_code = (string) ($tc['courseCode'] ?? '');
                                    $tc_name = (string) ($tc['courseName'] ?? '');
                                    ?>
                                    <label style="display: inline-flex; align-items: center; gap: 5px;">
                                        <input type="checkbox" class="csar-ticker-course-checkbox" value="<?php echo esc_attr($tc_code); ?>" />
                                        <span><strong><?php echo esc_html($tc_code); ?></strong> — <?php echo esc_html($tc_name); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 10px;">
                            <label for="csar-ticker-codes-input"><strong>Course Codes (comma-separated):</strong></label>
                            <input type="text" id="csar-ticker-codes-input" class="regular-text" style="max-width: 280px; text-transform: uppercase;" placeholder="e.g. CPP20218, SITHFAB021" />
                            <button type="button" id="csar-ticker-apply-filter-btn" class="button button-secondary" data-nonce="<?php echo esc_attr(wp_create_nonce('csar_preview_ticker_nonce')); ?>">Apply Filter</button>
                        </div>
                    </div>

                    <div class="rto-copy-shortcode-container">
                        <div class="rto-clickable-code" id="csar-ticker-shortcode-box" title="Click to Copy Shortcode">
                            [csar_course_ticker speed="5"]
                            <span class="rto-copy-tooltip">Copied!</span>
                        </div>
                        <p class="rto-hint-desc">Click to Copy</p>
                    </div>

                    <hr style="margin: 20px 0; border: 0; border-top: 1px solid #eee;" />
                    <h3>Dynamic Front-End Real-Time Layout Render Pass:</h3>
                    <div id="csar-ticker-preview-container" style="background: transparent; padding: 10px; border: 1px dashed #ccc; border-radius: 8px; margin-top: 15px;">
                        <?php echo do_shortcode('[csar_course_ticker speed="5"]'); ?>
                    </div>
                </div>

            <?php elseif ($active_tab === 'courses_grid') : 
                    $grid_courses = [];
                    try {
                        $resp         = Plugin::get_course_service()->courses();
                        $grid_courses = $resp['courses'] ?? [];
                    } catch (\Exception $e) {
                        $grid_courses = [];
                    }
                    ?>
                    <div class="rto-preview-controls" style="margin-bottom: 18px; padding: 16px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px;">
                        <strong style="display: block; margin-bottom: 10px; color: #04183b;">Courses to Display:</strong>
                        <label style="margin-right: 18px; cursor: pointer;">
                            <input type="radio" name="csar_grid_filter_mode" value="all" checked /> All Active Courses
                        </label>
                        <label style="cursor: pointer;">
                            <input type="radio" name="csar_grid_filter_mode" value="specific" /> Specific Courses
                        </label>

                        <div id="csar-grid-specific-wrap" style="display: none; margin-top: 12px; padding-top: 12px; border-top: 1px solid #e2e8f0;">
                            <?php if (!empty($grid_courses)) : ?>
                                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 8px;">
                                    <?php foreach ($grid_courses as $gc) :
                                        $g_code = strtoupper((string) ($gc['courseCode'] ?? ''));
                                        $g_name = (string) ($gc['courseName'] ?? '');
                                        if ($g_code === '') {
                                            continue;
                                        }
                                        ?>
                                        <label style="display: flex; align-items: center; gap: 6px; font-size: 13px; cursor: pointer;">
                                            <input type="checkbox" class="csar-grid-code-cb" value="<?php echo esc_attr($g_code); ?>" checked />
                                            <span><strong><?php echo esc_html($g_code); ?></strong> — <?php echo esc_html($g_name); ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            <?php else : ?>
                                <p style="margin: 0; color: #64748b; font-size: 13px;">No active courses loaded from API.</p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="rto-shortcode-box" style="margin-bottom: 20px; display: flex; align-items: center; gap: 10px;">
                        <label for="csar-grid-shortcode-input" style="font-weight: 600; color: #04183b;">Shortcode:</label>
                        <input type="text" id="csar-grid-shortcode-input" value="[csar_courses_grid]" readonly class="regular-text code" style="background: #f1f5f9;" />
                        <button type="button" class="button csar-copy-shortcode" data-target="#csar-grid-shortcode-input">Copy Shortcode</button>
                    </div>

                    <div class="rto-live-preview-area">
                        <?php echo do_shortcode('[csar_courses_grid]'); ?>
                    </div>


            <?php elseif ($active_tab === 'course_details') :
                $available_courses = [];
                $default_code      = 'CPP20218';

                if (self::is_configured()) {
                    try {
                        $catalog           = Plugin::get_course_service()->courses();
                        $available_courses = $catalog['courses'] ?? [];
                        if (!empty($available_courses[0]['courseCode'])) {
                            $default_code = (string) $available_courses[0]['courseCode'];
                        }
                    } catch (\Exception $e) {
                        $available_courses = [];
                    }
                }
                ?>
                <div class="card" style="max-width: 100%; margin-top: 0; padding: 20px;">
                    <h2>Live Course Details Shortcode Renderer</h2>
                    <p>Select or type a course code to update the shortcode and preview its live layout:</p>

                    <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 12px; margin: 12px 0;">
                        <?php if (!empty($available_courses)) : ?>
                            <label for="csar-details-course-select"><strong>Select Course:</strong></label>
                            <select id="csar-details-course-select">
                                <?php foreach ($available_courses as $c) :
                                    $c_code = (string) ($c['courseCode'] ?? '');
                                    $c_name = (string) ($c['courseName'] ?? '');
                                    ?>
                                    <option value="<?php echo esc_attr($c_code); ?>" <?php selected($c_code, $default_code); ?>>
                                        <?php echo esc_html($c_code . ' — ' . $c_name); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>

                        <label for="csar-details-code-input"><strong>Or Type Code:</strong></label>
                        <input type="text" id="csar-details-code-input" value="<?php echo esc_attr($default_code); ?>" class="regular-text" style="max-width: 160px; text-transform: uppercase;" placeholder="e.g. CPP20218" />
                        <button type="button" id="csar-details-preview-btn" class="button button-secondary" data-nonce="<?php echo esc_attr(wp_create_nonce('csar_preview_details_nonce')); ?>">Load Preview</button>
                    </div>

                    <div class="rto-copy-shortcode-container">
                        <div class="rto-clickable-code" id="csar-details-shortcode-box" title="Click to Copy Shortcode">
                            [csar_course_details code="<?php echo esc_html($default_code); ?>"]
                            <span class="rto-copy-tooltip">Copied!</span>
                        </div>
                        <p class="rto-hint-desc">Click to Copy</p>
                    </div>

                    <hr style="margin: 20px 0; border: 0; border-top: 1px solid #eee;" />
                    <h3>Dynamic Real-Time Layout Render Pass:</h3>
                    <div id="csar-details-preview-container" style="background: #f8fafc; padding: 15px; border: 1px dashed #cbd5e1; border-radius: 8px; margin-top: 15px;">
                        <?php echo do_shortcode('[csar_course_details code="' . esc_attr($default_code) . '"]'); ?>
                    </div>
                </div>

            <?php elseif ($active_tab === 'developer_hub') : ?>
                <div class="wrap" style="padding: 10px 0;">
                    <h2>Developer Integration &amp; Customization Matrix</h2>
                    <p class="description" style="margin-bottom: 20px;">Use these native WordPress filter hooks inside your theme's <code>functions.php</code> file to manipulate raw API data payloads or completely replace the default HTML layouts with your own design frameworks.</p>

                    <div class="rto-dev-section">
                        <h3>1. Course Ticker Marquee Customization (`[csar_course_ticker]`)</h3>
                        <p><strong>Filter Data Payload Array:</strong></p>
                                            <div class="rto-dev-section">
                        <h3>1. Course Ticker Marquee Customization (`[csar_course_ticker]`)</h3>
                        <p><strong>Filter Data Payload Array:</strong></p>
                        <pre class="rto-code-block">add_filter('csar_ticker_sessions_data', function(array $sessions) {
    return $sessions;
});</pre>
                        <p><strong>Completely Replace Default HTML Layout String:</strong></p>
                        <pre class="rto-code-block">add_filter('csar_ticker_output_html', function(string $html, array $sessions) {
    return $html;
}, 10, 2);</pre>
                    </div>

                    <div class="rto-dev-section">
                        <h3>2. Course Catalog Grid Customization (`[csar_courses_grid]`)</h3>
                        <p><strong>Filter Data Payload Array:</strong></p>
                        <pre class="rto-code-block">add_filter('csar_courses_grid_data', function(array $courses) {
    return $courses;
});</pre>
                        <p><strong>Completely Replace Default HTML Layout String:</strong></p>
                        <pre class="rto-code-block">add_filter('csar_courses_grid_output_html', function(string $html, array $courses) {
    return $html;
}, 10, 2);</pre>
                    </div>

                    <div class="rto-dev-section">
                        <h3>3. Course Details Customization (`[csar_course_details code="..."]`)</h3>
                        <p><strong>Filter Data Payload Array (Flattened Intake Rows):</strong></p>
                        <pre class="rto-code-block">add_filter('csar_course_flat_rows_data', function(array $flatRows, string $courseCode) {
    return $flatRows;
}, 10, 2);</pre>
                        <p><strong>Completely Replace Default HTML Layout String:</strong></p>
                        <pre class="rto-code-block">add_filter('csar_course_details_output_html', function(string $html, array $flatRows, string $courseCode) {
    return $html;
}, 10, 3);</pre>
                    </div>

                                        <div class="rto-dev-section">
                        <h3>4. Building Custom Course Search Forms (PHP Helper Functions)</h3>
                        <p>Use these global helper functions in your theme template or custom shortcode to build your own search form without exposing API endpoints:</p>
                        <ul style="list-style-type: disc; padding-left: 20px; font-size: 13px; line-height: 1.8; margin-bottom: 12px;">
                            <li><code>csar_get_locations()</code> — Returns a sorted, unique array of active campus locations.</li>
                            <li><code>csar_get_courses(array $args = [])</code> — Returns enriched courses (accepts optional <code>'location'</code> and <code>'search'</code> keys) with <code>detailsUrl</code> automatically resolved from <strong>Course Customizations</strong>.</li>
                            <li><code>csar_get_location_course_map()</code> — Returns a ready-to-encode <code>location =&gt; courses</code> map for instant browser-side filtering.</li>
                        </ul>

                        <p><strong>Starter Search Form Template (Location &rarr; Course &rarr; Redirect to Details Page):</strong></p>
                        <pre class="rto-code-block">&lt;?php
$locations  = function_exists('csar_get_locations') ? csar_get_locations() : [];
$course_map = function_exists('csar_get_location_course_map') ? csar_get_location_course_map() : ['all' =&gt; []];
?&gt;
&lt;form id="custom-rto-search" data-course-map="&lt;?php echo esc_attr(wp_json_encode($course_map)); ?&gt;"&gt;
    &lt;label for="rto-loc-select"&gt;Location&lt;/label&gt;
    &lt;select id="rto-loc-select"&gt;
        &lt;option value="all"&gt;Any Location&lt;/option&gt;
        &lt;?php foreach ($locations as $loc) : ?&gt;
            &lt;option value="&lt;?php echo esc_attr($loc); ?&gt;"&gt;&lt;?php echo esc_html($loc); ?&gt;&lt;/option&gt;
        &lt;?php endforeach; ?&gt;
    &lt;/select&gt;

    &lt;label for="rto-course-select"&gt;Course&lt;/label&gt;
    &lt;select id="rto-course-select"&gt;
        &lt;option value=""&gt;Select Course&lt;/option&gt;
        &lt;?php foreach ($course_map['all'] as $c) : ?&gt;
            &lt;option value="&lt;?php echo esc_url($c['detailsUrl']); ?&gt;"&gt;
                &lt;?php echo esc_html($c['code'] . ' - ' . $c['name']); ?&gt;
            &lt;/option&gt;
        &lt;?php endforeach; ?&gt;
    &lt;/select&gt;

    &lt;button type="submit"&gt;Find Courses&lt;/button&gt;
&lt;/form&gt;

&lt;script&gt;
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('custom-rto-search');
    if (!form) return;

    const map = JSON.parse(form.dataset.courseMap || '{}');
    const locSelect = document.getElementById('rto-loc-select');
    const courseSelect = document.getElementById('rto-course-select');

    locSelect.addEventListener('change', function () {
        const list = map[this.value] || [];
        courseSelect.innerHTML = '&lt;option value=""&gt;Select Course&lt;/option&gt;';
        list.forEach(function (item) {
            const opt = document.createElement('option');
            opt.value = item.detailsUrl;
            opt.textContent = item.code + ' - ' + item.name;
            courseSelect.appendChild(opt);
        });
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (courseSelect.value) {
            window.location.href = courseSelect.value;
        }
    });
});
&lt;/script&gt;</pre>
                    </div>

                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    public static function render_field_callback(array $args): void
    {
        $id    = $args['id'];
        $val   = self::get($id);
        $type  = ($id === 'timeout') ? 'number' : 'text';
        $class = ($id === 'timeout') ? 'small-text' : 'regular-text';

        echo sprintf(
            '<input type="%s" id="%s" name="%s[%s]" value="%s" class="%s" />',
            esc_attr($type),
            esc_attr($id),
            esc_attr(self::OPTION_KEY),
            esc_attr($id),
            esc_attr((string) $val),
            esc_attr($class)
        );
    }

    public static function render_configuration_notice(): void
    {
        if (!self::is_configured() && current_user_can('manage_options')) {
            echo sprintf(
                '<div class="notice notice-warning is-dismissible"><p><strong>CourseStream for Australian RTO:</strong> Setup incomplete. Please configure your credentials on the <a href="%s">Settings Page</a>.</p></div>',
                esc_url(admin_url('admin.php?page=csar-dashboard'))
            );
        }
    }

    public static function ajax_test_connection(): void
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Unauthorized privilege level.'], 403);
        }
        if (!check_ajax_referer('csar_api_test_nonce', 'nonce', false)) {
            wp_send_json_error(['message' => 'Security token verification context expired.'], 403);
        }

        try {
            $service     = Plugin::get_course_service();
            $fieldsData  = $service->formFields();
            $fieldsCount = is_array($fieldsData) ? count($fieldsData) : 0;

            wp_send_json_success(['count' => $fieldsCount]);
        } catch (ApiError $e) {
            wp_send_json_error(['message' => "Upstream API Error [{$e->errorCode}] (HTTP Status {$e->status})"]);
        } catch (\Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }

    public static function ajax_preview_course_ticker(): void
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Unauthorized privilege level.'], 403);
        }
        if (!check_ajax_referer('csar_preview_ticker_nonce', 'nonce', false)) {
            wp_send_json_error(['message' => 'Security token verification failed.'], 403);
        }

        $speed = isset($_POST['speed']) ? max(1, (int) $_POST['speed']) : 5;
        $codes = isset($_POST['codes']) ? sanitize_text_field(wp_unslash($_POST['codes'])) : '';
        $codes = strtoupper(trim($codes));

        $shortcode = '[csar_course_ticker speed="' . esc_attr((string) $speed) . '"';
        if ($codes !== '') {
            $shortcode .= ' codes="' . esc_attr($codes) . '"';
        }
        $shortcode .= ']';

        $html = do_shortcode($shortcode);
        wp_send_json_success(['html' => $html]);
    }

    public static function ajax_preview_course_details(): void
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Unauthorized privilege level.'], 403);
        }
        if (!check_ajax_referer('csar_preview_details_nonce', 'nonce', false)) {
            wp_send_json_error(['message' => 'Security token verification failed.'], 403);
        }

        $code = isset($_POST['code']) ? sanitize_text_field(wp_unslash($_POST['code'])) : '';
        $code = strtoupper(trim($code));

        if ($code === '') {
            wp_send_json_error(['message' => 'Please enter a valid course code.']);
        }

        $html = do_shortcode('[csar_course_details code="' . esc_attr($code) . '"]');
        wp_send_json_success(['html' => $html]);
    }
}





<?php
/**
 * Uninstall Handler for CourseStream for Australian RTO
 *
 * @package CourseStream\AustralianRto
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

$csar_option_name    = 'csar_settings';
$csar_overrides_name = 'csar_course_overrides';

if (is_multisite()) {
    $csar_sites = get_sites(['fields' => 'ids', 'number' => 0]);

    foreach ($csar_sites as $csar_site_id) {
        switch_to_blog((int) $csar_site_id);
        delete_option($csar_option_name);
        delete_option($csar_overrides_name);
        restore_current_blog();
    }
} else {
    delete_option($csar_option_name);
    delete_option($csar_overrides_name);
}
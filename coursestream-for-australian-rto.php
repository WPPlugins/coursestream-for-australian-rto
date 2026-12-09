<?php
/**
 * Plugin Name:       CourseStream for Australian RTO
 * Plugin URI:        https://abinrimal.github.io
 * Description:       An enterprise-grade, high-performance integration engine designed to connect WordPress natively with upstream training systems via an Open API framework.
 * Version:           1.1.0
 * Requires at least: 5.6
 * Requires PHP:      8.0
 * Author:            Abin Rimal
 * License:           GPLv2 or later
 * Text Domain:       coursestream-for-australian-rto
 */

if (!defined('ABSPATH')) {
    exit;
}
define('CSAR_PLUGIN_FILE', __FILE__);

spl_autoload_register('csar_autoloader');

function csar_autoloader(string $class): void
{
    $prefix = 'CourseStream\\AustralianRto\\';
    $len    = strlen($prefix);

    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }

    $relative = substr($class, $len);
    $file     = plugin_dir_path(__FILE__) . 'includes/classes/' . str_replace('\\', '/', $relative) . '.php';

    if (file_exists($file)) {
        require_once $file;
    }
}

\CourseStream\AustralianRto\Plugin::boot();

/**
 * Fetch active courses enriched with Course Customizations and resolved details URLs.
 *
 * @param array{location?: string, search?: string} $args Optional filter arguments.
 * @return array<int, array<string, mixed>>
 */
function csar_get_courses(array $args = []): array
{
    try {
        $service  = \CourseStream\AustralianRto\Plugin::get_course_service();
        $response = $service->courses();
        $courses  = $response['courses'] ?? [];
    } catch (\Exception $e) {
        return [];
    }

    $overrides = \CourseStream\AustralianRto\Settings::get_course_overrides();
    $baseUrl   = rtrim((string) \CourseStream\AustralianRto\Settings::get('csar_base_url'), '/');
    $rtoId     = (string) \CourseStream\AustralianRto\Settings::get('csar_id');

    $locationFilter = isset($args['location']) ? trim((string) $args['location']) : '';
    $searchFilter   = isset($args['search']) ? trim((string) $args['search']) : '';

    $enriched = [];

    foreach ($courses as $course) {
        $code     = strtoupper((string) ($course['courseCode'] ?? ''));
        $name     = (string) ($course['courseName'] ?? '');
        $campuses = is_array($course['campuses'] ?? null) ? $course['campuses'] : [];
        $custom   = is_array($overrides[$code] ?? null) ? $overrides[$code] : [];

        // Collect unique campus locations for this course
        $courseLocations = [];
        foreach ($campuses as $campus) {
            $loc = trim((string) ($campus['location'] ?? ''));
            if ($loc !== '' && !in_array($loc, $courseLocations, true)) {
                $courseLocations[] = $loc;
            }
        }

        // Apply optional location filter
        if ($locationFilter !== '') {
            $matchedLoc = false;
            foreach ($courseLocations as $loc) {
                if (strcasecmp($loc, $locationFilter) === 0) {
                    $matchedLoc = true;
                    break;
                }
            }
            if (!$matchedLoc) {
                continue;
            }
        }

        // Apply optional keyword search filter (code or name)
        if ($searchFilter !== '') {
            $haystack = $code . ' ' . $name;
            if (stripos($haystack, $searchFilter) === false) {
                continue;
            }
        }

        // Resolve WordPress Course Details Page URL (or fallback to general enrolment link)
        $fallbackUrl = ($baseUrl !== '' && $rtoId !== '' && $code !== '')
            ? $baseUrl . '/Form/Index?formType=1&directLink=true&id=' . rawurlencode($rtoId) . '&courseCode=' . rawurlencode($code)
            : '';

        $pageId     = (int) ($custom['page_id'] ?? 0);
        $detailsUrl = $pageId > 0 ? (string) get_permalink($pageId) : '';
        if ($detailsUrl === '') {
            $detailsUrl = $fallbackUrl;
        }

        $imageId  = (int) ($custom['image_id'] ?? 0);
        $imageUrl = $imageId > 0 ? (string) wp_get_attachment_image_url($imageId, 'medium_large') : '';

        $enriched[] = [
            'courseCode' => $code,
            'courseName' => $name,
            'fromFee'    => $course['fromFee'] ?? null,
            'locations'  => $courseLocations,
            'detailsUrl' => $detailsUrl,
            'imageUrl'   => $imageUrl,
            'custom'     => $custom,
            'campuses'   => $campuses,
        ];
    }

    return apply_filters('csar_helper_courses_data', $enriched, $args);
}

/**
 * Return a sorted, deduplicated list of all active campus locations.
 *
 * @return array<int, string>
 */
function csar_get_locations(): array
{
    $courses   = csar_get_courses();
    $locations = [];

    foreach ($courses as $course) {
        foreach ($course['locations'] as $loc) {
            if (!in_array($loc, $locations, true)) {
                $locations[] = $loc;
            }
        }
    }

    sort($locations, SORT_NATURAL | SORT_FLAG_CASE);
    return apply_filters('csar_helper_locations_data', $locations);
}

/**
 * Return a location-to-courses lookup map for instant client-side search forms.
 *
 * @return array<string, array<int, array{code: string, name: string, detailsUrl: string}>>
 */
function csar_get_location_course_map(): array
{
    $courses = csar_get_courses();
    $map     = ['all' => []];

    foreach ($courses as $course) {
        $item = [
            'code'       => $course['courseCode'],
            'name'       => $course['courseName'],
            'detailsUrl' => $course['detailsUrl'],
        ];

        $map['all'][] = $item;

        foreach ($course['locations'] as $loc) {
            $map[$loc][] = $item;
        }
    }

    return $map;
}

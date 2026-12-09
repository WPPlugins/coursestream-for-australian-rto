=== CourseStream for Australian RTO ===
Contributors: abinrimal
Donate link: https://abinrimal.github.io
Tags: rto, marquee-ticker, courses-grid, pricing-table, open-api
Requires at least: 5.6
Tested up to: 7.1
Stable tag: 1.1.1
Requires PHP: 8.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect WordPress with Australian RTO Student Management System (SMS) portals (*.rto.net.au) to sync live course catalogs, intakes, and fees.

== Description ==

CourseStream for Australian RTO is a solution built to bridge WordPress with any upstream training provider platform utilizing an Open API framework in Australia.

Unlike traditional integration methods that bloat your database, this plugin fetches and processes streaming data payloads dynamically using a single, centralized RTO Base URL configuration field. It uses the native WordPress HTTP transport layer (`wp_remote_get`), respects site-wide timezone constraints, and implements a hard-stop validation pipeline (requiring HTTPS origins and validating remote payloads) to ensure optimal security and speed.

Out of the box, the plugin equips your site with responsive frontend shortcodes—including an infinite scrolling marquee ticker, a course catalog card grid, and a chronological intake pricing table. Theme developers can also use built-in hooks and filters to customize data arrays or replace the default HTML layouts entirely.

== Installation ==

1. Upload the `coursestream-for-australian-rto` folder to your server's `/wp-content/plugins/` directory.
2. Log into the WordPress admin dashboard and click **Activate** on the **Plugins** screen.
3. Click **CourseStream RTO** (or **RTO Course API**) in the left sidebar navigation menu.
4. Enter your secure `https://` **RTO Base URL**, **RTO Provider ID**, and **HTTP Timeout**, then click **Save Changes**.
5. Click **Test Upstream Connection** to verify live communication with your platform.

== Shortcodes Reference ==

= 1. Infinite Moving Marquee Ticker =
`[csar_course_ticker]`
Outputs an infinite looping, smooth horizontal scrolling tracking marquee built with pure CSS transitions. Pauses dynamically when a user hovers over a course card.

= 2. Course Catalog Grid =
`[csar_courses_grid]`
Generates a responsive multi-column card gallery featuring color accent ribbons, course details, and compact campus intake tables.

= 3. Chronological Intake Pricing Table =
`[csar_course_details code="CPP20218"]`
Flattens multi-campus intake dates into individual table rows sorted chronologically by start date.

== Developer API Extensibility Guide (Filters Matrix) ==

Theme designers can hook into the processing engine directly within their theme's `functions.php` file:

= A. Intercepting or Modifying Raw Data Arrays =

`
add_filter('csar_ticker_sessions_data', function(array $sessions) {
    return $sessions;
});

add_filter('csar_courses_grid_data', function(array $courses) {
    return $courses;
});

add_filter('csar_course_flat_rows_data', function(array $flatRows, string $courseCode) {
    return $flatRows;
}, 10, 2);
`

= B. Replacing Default HTML Layouts =

`
add_filter('csar_ticker_output_html', function(string $html, array $sessions) {
    return $html;
}, 10, 2);

add_filter('csar_courses_grid_output_html', function(string $html, array $courses) {
    return $html;
}, 10, 2);

add_filter('csar_course_details_output_html', function(string $html, array $flatRows, string $courseCode) {
    return $html;
}, 10, 3);
`

== Screenshots ==

1. CourseStream Control Center — General Settings and live upstream connection tester.
2. Course Customizations — Per-course category labels, hero images, class times, bullet points, and details page links.
3. Live Course Ticker Marquee — Hardware-accelerated horizontal ticker with scroll speed and course code filtering.
4. Course Catalog Grid — Responsive multi-column course cards with live campus intake tables.
5. Course Details View — Full two-column course overview with chronological intake pricing table.


== Changelog ==

= 1.1.0 =
* Added Course Customizations tab for optional category headers, hero images, delivery modes, available spots, class timings, unit summaries, bullet points, notes, and WordPress details page links.
* Added dynamic scroll speed control and All/Specific course code filtering (`speed` and `codes` attributes) to the Ticker Preview tab and `[csar_course_ticker]` shortcode.
* Added interactive course selector preview to the Course Details tab and full two-column Course Details card layout (`layout="full"` default, `layout="table"` optional).
* Added global PHP search helpers (`csar_get_locations()`, `csar_get_courses()`, and `csar_get_location_course_map()`) with a starter search form recipe in the Developer Hub.

= 1.1.1 =
* Added All/Specific course filtering (`codes` attribute) and live shortcode builder to the Courses Grid tab.
* Fixed equal-height horizontal alignment across Course Catalog Grid cards.
* Improved mobile responsive layout for the Course Details table and Course Ticker marquee.



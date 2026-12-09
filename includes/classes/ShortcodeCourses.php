<?php
declare(strict_types=1);

namespace CourseStream\AustralianRto;

final class ShortcodeCourses
{
    public static function init(): void
    {
        add_shortcode('csar_courses_grid', [self::class, 'render_grid']);
    }

    public static function render_grid(array $atts = []): string
    {
        $clean    = shortcode_atts(['codes' => ''], $atts, 'csar_courses_grid');
        $codesRaw = trim((string) $clean['codes']);

        $filterCodes = [];
        if ($codesRaw !== '') {
            $filterCodes = array_values(array_filter(array_map(
                static fn (string $c): string => strtoupper(trim($c)),
                explode(',', $codesRaw)
            )));
        }

        try {
            $service  = Plugin::get_course_service();
            $response = $service->courses();
            $courses  = $response['courses'] ?? [];

            if (!empty($filterCodes)) {
                $courses = array_values(array_filter(
                    $courses,
                    static fn (array $c): bool => in_array(strtoupper((string) ($c['courseCode'] ?? '')), $filterCodes, true)
                ));
            }

            // Merge admin Course Customizations into each course item
            $overrides = Settings::get_course_overrides();
            foreach ($courses as &$courseItem) {
                $codeKey = strtoupper((string) ($courseItem['courseCode'] ?? ''));
                if ($codeKey !== '' && isset($overrides[$codeKey])) {
                    $courseItem['custom'] = $overrides[$codeKey];
                }
            }
            unset($courseItem);
            $courses = apply_filters('csar_courses_grid_data', $courses);

        } catch (\Exception $e) {
            return '<div class="rto-grid-error">Course Catalog is temporarily unavailable.</div>';
        }

        $override = apply_filters('csar_courses_grid_output_html', '', $courses);
        if ('' !== $override) {
            return wp_kses_post($override);
        }

        if (empty($courses)) {
            return '<div class="rto-grid-empty">No active courses are available at this time.</div>';
        }

        $baseUrl = rtrim((string) Settings::get('csar_base_url'), '/');
        $rtoId   = (string) Settings::get('csar_id');

        ob_start();
        ?>
        <div class="rto-grid-container">
            <?php foreach ($courses as $course) :
                $campuses   = $course['campuses'] ?? [];
                $courseCode = (string) ($course['courseCode'] ?? '');
                $courseName = (string) ($course['courseName'] ?? '');
                $custom     = is_array($course['custom'] ?? null) ? $course['custom'] : [];

                // Category header & right-hand ribbon meta (Delivery Mode • Spots)
                $headerTitle = !empty($custom['category']) ? (string) $custom['category'] : $courseName;
                $ribbonParts = [];
                if (!empty($custom['mode'])) {
                    $ribbonParts[] = (string) $custom['mode'];
                }
                if (isset($custom['spots']) && $custom['spots'] !== '') {
                    $ribbonParts[] = (int) $custom['spots'] . ' Spots';
                }
                $ribbonMeta = implode(' · ', $ribbonParts);

                // Hero image from Media Library or fallback placeholder
                $imageId  = (int) ($custom['image_id'] ?? 0);
                $imageUrl = $imageId > 0 ? (string) wp_get_attachment_image_url($imageId, 'medium_large') : '';
                if ($imageUrl === '') {
                    $imageUrl = plugins_url('assets/images/placeholder.jpg', CSAR_PLUGIN_FILE);
                }

                // Optional Class Time & Units rows
                $classTime = (string) ($custom['time'] ?? '');
                $unitsText = (string) ($custom['units'] ?? '');
                $gridNote  = (string) ($custom['grid_note'] ?? '');

                // General course Book Now URL + optional WordPress Details Page URL
                $fromFee       = isset($course['fromFee']) && $course['fromFee'] !== null ? '$' . number_format((float) $course['fromFee'], 0) : 'Enquire';
                $courseBookUrl = ($baseUrl !== '' && $rtoId !== '' && $courseCode !== '')
                    ? $baseUrl . '/Form/Index?formType=1&directLink=true&id=' . rawurlencode($rtoId) . '&courseCode=' . rawurlencode($courseCode)
                    : '#';

                $pageId     = (int) ($custom['page_id'] ?? 0);
                $detailsUrl = $pageId > 0 ? (string) get_permalink($pageId) : '';
                if ($detailsUrl === '') {
                    $detailsUrl = $courseBookUrl;
                }
                ?>
                <div class="rto-course-grid-card" data-course-code="<?php echo esc_attr(strtoupper($courseCode)); ?>">
                    <div class="rto-grid-card-ribbon">
                        <span class="rto-ribbon-name"><?php echo esc_html($headerTitle); ?></span>
                        <?php if ($ribbonMeta !== '') : ?>
                            <span class="rto-ribbon-spots"><?php echo esc_html($ribbonMeta); ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="rto-grid-card-body">
                        <div class="rto-grid-card-image-box">
                            <img src="<?php echo esc_url($imageUrl); ?>" alt="<?php echo esc_attr($courseName); ?>" class="rto-grid-card-img" />
                        </div>

                        <span class="rto-grid-code-lbl"><?php echo esc_html($courseCode); ?></span>
                        <h3 class="rto-grid-main-title"><?php echo esc_html($courseName); ?></h3>
                        <div class="rto-grid-price-display"><?php echo esc_html($fromFee); ?></div>

                        <?php if ($classTime !== '') : ?>
                            <div class="rto-grid-details-row">
                                <span class="rto-details-lbl">Class Time</span>
                                <span class="rto-details-val"><?php echo esc_html($classTime); ?></span>
                            </div>
                        <?php endif; ?>

                        <?php if ($unitsText !== '') : ?>
                            <div class="rto-grid-details-row">
                                <span class="rto-details-lbl">Units</span>
                                <span class="rto-details-val"><?php echo esc_html($unitsText); ?></span>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($campuses)) : ?>
                            <div class="rto-grid-table-wrap">
                                <table class="rto-grid-campus-table">
                                    <thead>
                                        <tr>
                                            <th>Campus</th>
                                            <th>Course Dates</th>
                                            <th class="rto-th-right">Fee</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($campuses as $campus) :
                                            $nextStart = !empty($campus['nextStartDate']) ? gmdate('d M Y', strtotime($campus['nextStartDate'])) : 'Enquire';
                                            $feeVal    = isset($campus['totalFee']) && $campus['totalFee'] !== null ? '$' . number_format((float) $campus['totalFee'], 0) : 'Enquire';
                                            ?>
                                            <tr>
                                                <td class="rto-td-campus"><?php echo esc_html($campus['location'] ?? 'Online'); ?></td>
                                                <td class="rto-td-dates"><?php echo esc_html($nextStart); ?></td>
                                                <td class="rto-td-fee"><?php echo esc_html($feeVal); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>

                        <?php if ($gridNote !== '') : ?>
                            <p class="rto-grid-footer-notice"><?php echo esc_html($gridNote); ?></p>
                        <?php endif; ?>

                        <div class="rto-grid-card-footer">
                            <a href="<?php echo esc_url($courseBookUrl); ?>" target="_blank" rel="noopener noreferrer" class="rto-grid-cta-btn-book">Book now</a>
                            <a href="<?php echo esc_url($detailsUrl); ?>" <?php echo $pageId > 0 ? '' : 'target="_blank" rel="noopener noreferrer"'; ?> class="rto-grid-cta-btn-details">View Details &rarr;</a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
        return ob_get_clean();
    }
}

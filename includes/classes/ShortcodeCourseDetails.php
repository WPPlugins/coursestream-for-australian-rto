<?php
declare(strict_types=1);

namespace CourseStream\AustralianRto;

final class ShortcodeCourseDetails
{
    public static function init(): void
    {
        add_shortcode('csar_course_details', [self::class, 'render_details']);
    }

    public static function render_details(array $atts = []): string
    {
        $pairs = [
            'code'   => '',
            'layout' => 'full',
        ];
        $clean  = shortcode_atts($pairs, $atts, 'csar_course_details');
        $code   = strtoupper(trim((string) $clean['code']));
        $layout = strtolower(trim((string) $clean['layout']));

        if ($code === '') {
            return '<div class="rto-table-error">Error: Please provide a valid course code attribute.</div>';
        }

        try {
            $service    = Plugin::get_course_service();
            $response   = $service->course($code);
            $courseName = (string) ($response['courseName'] ?? $code);
            $campuses   = $response['campuses'] ?? [];
        } catch (\Exception $e) {
            return '<div class="rto-table-error">Course details layout is temporarily unavailable.</div>';
        }

        if (empty($campuses)) {
            return '<div class="rto-table-empty">No active campus intakes found for course code: ' . esc_html($code) . '</div>';
        }

        $flatRows = [];
        if (isset($campus['totalFee']) && $campus['totalFee'] !== null && (float) $campus['totalFee'] > 0) {
            $feesList[] = (float) $campus['totalFee'];
        }


        foreach ($campuses as $campus) {
            if (isset($campus['totalFee']) && $campus['totalFee'] !== null) {
                $feesList[] = (float) $campus['totalFee'];
            }

            $datesArray = $campus['courseDates'] ?? [];
            if (empty($datesArray)) {
                $flatRows[] = [
                    'location'        => $campus['location'] ?? 'Online',
                    'totalFee'        => $campus['totalFee'],
                    'registrationFee' => $campus['registrationFee'],
                    'startDate'       => '9999-12-31',
                    'dateDisplay'     => 'Enquire for Dates',
                    'bookNowLink'     => $campus['bookNowLink'] ?? '#',
                ];
                continue;
            }

            foreach ($datesArray as $dateItem) {
                $startRaw = $dateItem['start-date'] ?? '';
                $endRaw   = $dateItem['end-date'] ?? '';

                $startFormatted = !empty($startRaw) ? gmdate('d M Y', strtotime($startRaw)) : '';
                $endFormatted   = !empty($endRaw) ? gmdate('d M Y', strtotime($endRaw)) : '';
                $dateDisplay    = (!empty($startFormatted) && !empty($endFormatted)) ? "{$startFormatted} – {$endFormatted}" : 'Enquire for Dates';

                $flatRows[] = [
                    'location'        => $campus['location'] ?? 'Online',
                    'totalFee'        => $campus['totalFee'],
                    'registrationFee' => $campus['registrationFee'],
                    'startDate'       => !empty($startRaw) ? $startRaw : '9999-12-31',
                    'dateDisplay'     => $dateDisplay,
                    'bookNowLink'     => $campus['bookNowLink'] ?? '#',
                ];
            }
        }

        $flatRows = apply_filters('csar_course_flat_rows_data', $flatRows, $code);

        $override = apply_filters('csar_course_details_output_html', '', $flatRows, $code);
        if ('' !== $override) {
            return wp_kses_post($override);
        }

        usort($flatRows, static fn (array $a, array $b): int => strcmp($a['startDate'], $b['startDate']));

        // Pull Course Customizations for the full two-column card view
        $overrides   = Settings::get_course_overrides();
        $custom      = is_array($overrides[$code] ?? null) ? $overrides[$code] : [];
        $headerTitle = !empty($custom['category']) ? (string) $custom['category'] : $courseName;

        $headerMetaParts = [];
        if (!empty($custom['mode'])) {
            $headerMetaParts[] = (string) $custom['mode'];
        }
        if (isset($custom['spots']) && $custom['spots'] !== '') {
            $headerMetaParts[] = (int) $custom['spots'] . ' Spots';
        }
        if (!empty($custom['time'])) {
            $headerMetaParts[] = 'Class Time ' . (string) $custom['time'];
        }
        $headerMeta = implode(' · ', $headerMetaParts);

        $imageId  = (int) ($custom['image_id'] ?? 0);
        $imageUrl = $imageId > 0 ? (string) wp_get_attachment_image_url($imageId, 'large') : '';
        if ($imageUrl === '') {
            $imageUrl = plugins_url('assets/images/placeholder.jpg', CSAR_PLUGIN_FILE);
        }

        $fromFeeText = !empty($feesList) ? 'From $' . number_format(min($feesList), 0) : '';
        $bulletsRaw  = (string) ($custom['bullets'] ?? '');
        $bulletLines = $bulletsRaw !== ''
            ? array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $bulletsRaw))))
            : [];

        $detailsNote = (string) ($custom['details_note'] ?? '');
        $pageId      = (int) ($custom['page_id'] ?? 0);
        $detailsUrl  = $pageId > 0 ? (string) get_permalink($pageId) : '';

                $fromAmount = !empty($feesList) ? '$' . number_format(min($feesList), 0) : '';

        ob_start();
        ?>
        <?php if ($layout !== 'table') : ?>
            <div class="csar-details-card">
                <div class="csar-details-header">
                    <span class="csar-details-cat"><?php echo esc_html($headerTitle); ?></span>
                    <?php if ($headerMeta !== '') : ?>
                        <span class="csar-details-meta"><?php echo esc_html($headerMeta); ?></span>
                    <?php endif; ?>
                </div>

                <div class="csar-details-top-split">
                    <div class="csar-details-img-wrap">
                        <img src="<?php echo esc_url($imageUrl); ?>" alt="<?php echo esc_attr($courseName); ?>" class="csar-details-img" />
                    </div>

                    <div class="csar-details-right">
        <?php endif; ?>

                        <div class="rto-course-table-wrapper">
                            <table class="rto-course-details-table">
                                <thead>
                                    <tr>
                                        <th class="rto-th-campus">Campus</th>
                                        <th class="rto-th-fee">Total Fee</th>
                                        <th class="rto-th-reg">Registration (Online,<br>Non-Refundable)</th>
                                        <th class="rto-th-dates">Course Dates</th>
                                        <th class="rto-th-action"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($flatRows as $row) :
                                        $totalFee = $row['totalFee'] !== null ? '$' . number_format((float) $row['totalFee'], 0) : 'N/A';
                                        $regFee   = $row['registrationFee'] !== null ? '$' . number_format((float) $row['registrationFee'], 0) : '$0';
                                        ?>
                                        <tr>
                                            <td class="rto-td-campus-name" data-label="Campus"><?php echo esc_html($row['location']); ?></td>
                                            <td class="rto-td-total-fee" data-label="Total Fee"><strong><?php echo esc_html($totalFee); ?></strong></td>
                                            <td class="rto-td-reg-fee" data-label="Registration"><?php echo esc_html($regFee); ?></td>
                                            <td class="rto-td-date-range" data-label="Course Dates"><?php echo esc_html($row['dateDisplay']); ?></td>
                                            <td class="rto-td-book-action">
                                                <a href="<?php echo esc_url($row['bookNowLink']); ?>" target="_blank" rel="noopener noreferrer" class="rto-table-book-btn">Book Now</a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <?php if ($layout !== 'table' && $detailsNote !== '') : ?>
                            <p class="csar-details-table-note"><?php echo esc_html($detailsNote); ?></p>
                        <?php endif; ?>

        <?php if ($layout !== 'table') : ?>
                    </div>
                </div>

                <div class="csar-details-bottom">
                    <h3 class="csar-details-title"><?php echo esc_html($courseName); ?></h3>
                    <div class="csar-details-code"><?php echo esc_html($code); ?></div>

                    <?php if ($fromAmount !== '') : ?>
                        <div class="csar-details-from-price">
                            <span class="csar-from-lbl">From</span>
                            <span class="csar-from-val"><?php echo esc_html($fromAmount); ?></span>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($bulletLines)) : ?>
                        <ul class="csar-details-bullets">
                            <?php foreach ($bulletLines as $line) : ?>
                                <li>
                                    <span class="csar-bullet-icon" aria-hidden="true">
                                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="#1992e6" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M21 12a9 9 0 1 1-6.219-8.56" />
                                        <polyline points="9 11 12 14 21 5" />
                                    </svg>
                                    </span>
                                    <span><?php echo esc_html($line); ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <?php if ($detailsUrl !== '') : ?>
                        <div class="csar-details-left-cta">
                            <a href="<?php echo esc_url($detailsUrl); ?>" class="csar-details-view-btn">View Details</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
        <?php
        return ob_get_clean();
    }
}

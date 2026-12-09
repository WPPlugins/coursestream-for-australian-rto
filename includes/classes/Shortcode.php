<?php
declare(strict_types=1);

namespace CourseStream\AustralianRto;

final class Shortcode
{
    public static function init(): void
    {
        add_shortcode('csar_course_ticker', [self::class, 'render_ticker']);
    }

    public static function render_ticker(array $atts = []): string
    {
        $pairs = [
            'limit' => '',
            'speed' => '5',
            'codes' => '',
        ];
        $clean    = shortcode_atts($pairs, $atts, 'csar_course_ticker');
        $limit    = $clean['limit'] !== '' ? (int) $clean['limit'] : null;
        $speed    = max(1, (int) $clean['speed']);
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
            $response = $service->ticker(!empty($filterCodes) ? null : $limit);
            $sessions = $response['sessions'] ?? [];

            if (!empty($filterCodes)) {
                $sessions = array_values(array_filter(
                    $sessions,
                    static fn (array $s): bool => in_array(strtoupper((string) ($s['courseCode'] ?? '')), $filterCodes, true)
                ));
                if ($limit !== null) {
                    $sessions = array_slice($sessions, 0, $limit);
                }
            }

            // Merge admin Course Customizations (spots & class time)
            $overrides = Settings::get_course_overrides();
            foreach ($sessions as &$sessionItem) {
                $codeKey = strtoupper((string) ($sessionItem['courseCode'] ?? ''));
                if ($codeKey !== '' && isset($overrides[$codeKey])) {
                    if ($overrides[$codeKey]['spots'] !== '') {
                        $sessionItem['spots'] = (int) $overrides[$codeKey]['spots'];
                    }
                    if ($overrides[$codeKey]['time'] !== '') {
                        $sessionItem['timeRange'] = (string) $overrides[$codeKey]['time'];
                    }
                }
            }
            unset($sessionItem);

            $sessions = apply_filters('csar_ticker_sessions_data', $sessions);
        } catch (\Exception $e) {
            return '<div class="rto-ticker-error">Course Ticker is temporarily unavailable.</div>';
        }

        $override = apply_filters('csar_ticker_output_html', '', $sessions);
        if ('' !== $override) {
            return wp_kses_post($override);
        }

        if (empty($sessions)) {
            return '<!-- CSAR Ticker: No upcoming active sessions available. -->';
        }

        $duration = max(15, count($sessions) * $speed);

        ob_start();
        ?>
        <div class="rto-ticker-wrapper" style="--csar-ticker-duration: <?php echo esc_attr((string) $duration); ?>s;">
            <div class="rto-ticker-track">
                <?php
                for ($i = 0; $i < 2; $i++) {
                    foreach ($sessions as $session) :
                        $timestamp = strtotime($session['startDate'] ?? 'today');
                        $dayStr    = gmdate('d', $timestamp);
                        $monthStr  = gmdate('M', $timestamp);
                        $hasSpots  = isset($session['spots']) && $session['spots'] !== '';
                        $timeVal   = !empty($session['timeRange']) ? (string) $session['timeRange'] : (!empty($session['time']) ? (string) $session['time'] : '');
                        ?>
                        <div class="rto-ticker-card">
                            <div class="rto-card-calendar">
                                <div class="rto-cal-day">
                                    <span><?php echo esc_html($dayStr); ?></span>
                                    <svg class="rto-cal-notch" viewBox="0 0 60 8" preserveAspectRatio="none" aria-hidden="true">
                                        <path d="M0,0 Q30,8 60,0 L60,8 L0,8 Z" fill="#ffffff" />
                                    </svg>
                                </div>
                                <span class="rto-cal-month"><?php echo esc_html($monthStr); ?></span>
                            </div>

                            <div class="rto-card-body">
                                <h4 class="rto-course-title">
                                    <?php echo esc_html(trim(($session['courseCode'] ?? '') . ' ' . ($session['courseName'] ?? ''))); ?>
                                </h4>
                                <?php if (!empty($session['location']) || $hasSpots || $timeVal !== '') : ?>
                                    <div class="rto-course-meta">
                                        <?php if (!empty($session['location'])) : ?>
                                            <span class="rto-meta-item rto-location">
                                                <svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true">
                                                    <path fill="#04183b" d="M12 2C7.86 2 4.5 5.36 4.5 9.5c0 5.63 7.5 12.5 7.5 12.5s7.5-6.87 7.5-12.5C19.5 5.36 16.14 2 12 2z"/>
                                                    <circle cx="12" cy="9.5" r="3.5" fill="#e2f1fc"/>
                                                </svg>
                                                <?php echo esc_html($session['location']); ?>
                                            </span>
                                        <?php endif; ?>

                                        <?php if ($hasSpots) : ?>
                                            <span class="rto-meta-item rto-spots">
                                                <?php echo esc_html((int) $session['spots'] . ' Spots'); ?>
                                            </span>
                                        <?php endif; ?>

                                        <?php if ($timeVal !== '') : ?>
                                            <span class="rto-meta-item rto-time">
                                                <?php echo esc_html($timeVal); ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="rto-card-action">
                                <a href="<?php echo esc_url($session['bookNowUrl']); ?>" target="_blank" rel="noopener noreferrer" class="rto-book-btn">Book Now</a>
                                <span class="rto-fee-display">
                                    <?php echo $session['totalFee'] !== null ? '$' . esc_html(number_format((float) $session['totalFee'], 0)) : 'Enquire'; ?>
                                </span>
                            </div>
                        </div>
                    <?php
                    endforeach;
                }
                ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}

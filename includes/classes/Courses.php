<?php
declare(strict_types=1);

namespace CourseStream\AustralianRto;

/**
 * Builds course API responses from current RTO platform data.
 */
final class Courses
{
    private \DateTimeZone $tz;
    private string $today;

    public function __construct(private array $cfg, private Vendor $vendor)
    {
        $this->tz = new \DateTimeZone($cfg['timezone']);
        $this->today = (new \DateTimeImmutable('today', $this->tz))->format('Y-m-d');
    }

    /** Upcoming sessions with only the fields needed by the ticker, soonest first. */
    public function ticker(?int $limit): array
    {
        $eligible = $this->eligible();
        $entries = $this->entries($eligible);
        $byId = $this->entriesById($entries);
        $sessions = $this->sessionsByDelId($eligible);
        $rows = [];

        foreach ($sessions as $id => $dates) {
            if (!isset($byId[$id])) {
                continue;
            }
            foreach ($dates as $date) {
                $rows[] = $byId[$id] + ['date' => $date];
            }
        }

        usort($rows, fn ($a, $b) => [
            $a['date']['startDate'],
            $a['date']['endDate'],
            $a['code'],
            $a['location'] ?? '',
        ] <=> [
            $b['date']['startDate'],
            $b['date']['endDate'],
            $b['code'],
            $b['location'] ?? '',
        ]);

        if ($limit !== null) {
            $rows = array_slice($rows, 0, $limit);
        }
        if (!$rows) {
            return ['sessions' => []];
        }

        $fees = $this->totalFees($this->entriesForRows($rows));

        return ['sessions' => array_map(function (array $row) use ($fees): array {
            return [
                'courseCode' => $row['code'],
                'courseName' => $row['name'],
                'location' => $row['location'],
                'startDate' => $row['date']['startDate'],
                'totalFee' => $fees[$row['delId']],
                'bookNowUrl' => $this->bookNowUrl($row['delId'], $row['code']),
            ];
        }, $rows)];
    }

    /** One course with concise campus details and all upcoming dates. */
    public function course(string $code): array
    {
        $eligible = $this->eligible();
        $entries = array_values(array_filter(
            $this->entries($eligible),
            fn ($entry) => strcasecmp($entry['code'], $code) === 0
        ));
        if (!$entries) {
            throw new ApiError(404, 'course_not_found');
        }

        $sessions = $this->sessionsByDelId($eligible);
        $financials = $this->financials($entries);
        $campuses = [];

        foreach ($entries as $entry) {
            $dates = $sessions[$entry['delId']] ?? [];
            $campuses[] = [
                'deliveryModeName' => $entry['name'],
                'location' => $entry['location'],
                'totalFee' => $financials[$entry['delId']]['totalFee'] ?? null,
                'registrationFee'  => $financials[$entry['delId']]['registrationFee'] ?? null,
                'courseDates' => array_map(fn ($date) => [
                    'start-date' => $date['startDate'],
                    'end-date' => $date['endDate'],
                ], $dates),
                'bookNowLink' => $this->bookNowUrl($entry['delId'], $entry['code']),
            ];
        }

        return [
            'courseCode' => $entries[0]['code'],
            'courseName' => $this->courseName($entries),
            'campuses' => $campuses,
        ];
    }

    /** All courses and all campuses, including each upcoming session. */
    public function courses(): array
    {
        $eligible = $this->eligible();
        $entries = $this->entries($eligible);
        $sessions = $this->sessionsByDelId($eligible);
        $financials = $this->financials($entries);
        $byCode = [];

        foreach ($entries as $entry) {
            $byCode[strtoupper($entry['code'])][] = $entry;
        }

        $courses = [];
        foreach ($byCode as $group) {
            $campuses = [];
            $totals = [];
            foreach ($group as $entry) {
                $details = $financials[$entry['delId']];
                if ($details['totalFee'] !== null) {
                    $totals[] = $details['totalFee'];
                }
                $dates = $sessions[$entry['delId']] ?? [];
                $next = $dates[0] ?? null;
                $campuses[] = [
                    'deliveryModeId' => $entry['delId'],
                    'location' => $entry['location'],
                    'nextStartDate' => $next['startDate'] ?? null,
                    'nextEndDate' => $next['endDate'] ?? null,
                    'totalFee' => $details['totalFee'],
                    'fees' => $details['fees'],
                    'registrationFee' => $details['registrationFee'],
                    'paymentPlans' => $details['paymentPlans'],
                    'dates' => $dates,
                    'deliveryMode' => $entry['vendorData'],
                    'bookNowUrl' => $this->bookNowUrl($entry['delId'], $entry['code']),
                ];
            }
            $courses[] = [
                'courseCode' => $group[0]['code'],
                'courseName' => $this->courseName($group),
                'fromFee' => $totals ? min($totals) : null,
                'campuses' => $campuses,
            ];
        }

        return ['courses' => $courses];
    }

    /** Current form-field definitions returned by the enrolment platform. */
    public function formFields(): array
    {
        return $this->fetch([
            'fields' => [
                '/Form/GetCustomPageFieldsList?rtoId=' . rawurlencode($this->cfg['rto_id']),
                $this->formUrl(),
            ],
        ])['fields'];
    }

    /** Current date-range options returned by the platform. */
    public function dateRanges(): array
    {
        return $this->fetch([
            'ranges' => ['/DateUtility/GetDateRangeEnum', $this->formUrl()],
        ])['ranges'];
    }

    /** Full current EligibleGroups response, including platform settings. */
    public function platform(): array
    {
        return $this->eligible();
    }

    private function eligible(): array
    {
        $data = $this->fetch([
            'eligible' => [
                '/SmartEnrol/EligibleGroups?paraProviderId=' . rawurlencode($this->cfg['rto_id']),
                $this->formUrl(),
            ],
        ])['eligible'];

        if (!isset($data['deliveryModes'], $data['groups'])
            || !is_array($data['deliveryModes']) || !is_array($data['groups'])) {
            throw new ApiError(502, 'upstream_unavailable');
    }

    return $data;
}

    /**
     * Upcoming sessions per delivery mode, with the original vendor group data.
     *
     * @return array<int, list<array{startDate: string, endDate: string, vendorData: array}>>
     */
    private function sessionsByDelId(array $eligible): array
    {
        $out = [];
        foreach ($eligible['groups'] as $group) {
            if (empty($group['active']) || empty($group['isAvailableOnEnrolment'])) {
                continue;
            }
            $start = $this->isoDate((string) ($group['startDate'] ?? ''));
            if ($start === null || $start < $this->today) {
                continue;
            }
            $end = $this->isoDate((string) ($group['endDate'] ?? '')) ?? $start;
            foreach ((array) ($group['deliveryModeIds'] ?? []) as $id) {
                $out[(int) $id][] = [
                    'startDate' => $start,
                    'endDate' => $end,
                    'vendorData' => $group,
                ];
            }
        }

        foreach ($out as &$dates) {
            usort($dates, fn ($a, $b) => [
                $a['startDate'],
                $a['endDate'],
                (string) ($a['vendorData']['groupId'] ?? ''),
            ] <=> [
                $b['startDate'],
                $b['endDate'],
                (string) ($b['vendorData']['groupId'] ?? ''),
            ]);
        }
        unset($dates);

        return $out;
    }

    /**
     * Derives all course and campus entries from the vendor response.
     *
     * @return list<array{delId: int, code: string, name: ?string, location: ?string, vendorData: array}>
     */
    private function entries(array $eligible): array
    {
        $locations = [];
        foreach ($eligible['groups'] as $group) {
            $location = trim((string) ($group['location'] ?? ''));
            foreach ((array) ($group['deliveryModeIds'] ?? []) as $id) {
                $id = (int) $id;
                if ($location !== '' && !isset($locations[$id])) {
                    $locations[$id] = $this->titleCase($location);
                }
            }
        }

        $entries = [];
        $seen = [];
        foreach ($eligible['deliveryModes'] as $mode) {
            $id = (int) ($mode['delId'] ?? 0);
            $code = trim((string) ($mode['qualCodes'] ?? ''));
            if ($id <= 0 || $code === '' || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $entries[] = [
                'delId' => $id,
                'code' => $code,
                'name' => trim((string) ($mode['qualName'] ?? '')) ?: null,
                'location' => $locations[$id] ?? null,
                'vendorData' => $mode,
            ];
        }

        return $entries;
    }

    /**
     * Fetches live fees, plans, and the rules belonging to every plan.
     *
     * @param list<array{delId: int, code: string, name: ?string, location: ?string, vendorData: array}> $entries
     * @return array<int, array{totalFee: ?float, fees: array, registrationFee: ?float, paymentPlans: array}>
     */
    public function financials(array $entries): array
    {
        $unique = $this->entriesById($entries);
        if (!$unique) {
            return [];
        }

        $requests = [];
        foreach ($unique as $id => $entry) {
            $referer = $this->bookNowUrl($id, $entry['code']);
            $requests['fees_' . $id] = [
                '/Form/PopulateProgramFees?deliveryModeId=' . $id,
                $referer,
            ];
            $requests['plans_' . $id] = [
                '/ExternalEnrolments/PaymentPlans?deliveryMode=' . $id
                . '&rtoId=' . rawurlencode($this->cfg['rto_id']),
                $referer,
            ];
        }
        $responses = $this->fetch($requests);
        $ruleRequests = [];
        foreach ($unique as $id => $entry) {
            // FIXED LOOKUP EXPRESSION STATEMENT ROW:
            foreach ((array) $responses['plans_' . $id] as $index => $plan) {
                if (!is_array($plan) || !isset($plan['key'])) {
                    continue;
                }
                $key = 'rules_' . $id . '_' . $index;
                $ruleRequests[$key] = [
                    '/Form/PaymentPlanRulesForProgramInstance?paymentPlan='
                    . rawurlencode((string) $plan['key']) . '&deliveryMode=' . $id,
                    $this->bookNowUrl($id, $entry['code']),
                ];
            }
        }
        $rules = $ruleRequests ? $this->fetch($ruleRequests) : [];
        $out = [];

        foreach ($unique as $id => $entry) {
            $feeResponse = $responses['fees_' . $id];
            $plans = [];

            foreach ((array) ($responses['plans_' . $id] ?? []) as $index => $plan) {
                if (!is_array($plan)) {
                    continue;
                }
                $rulesKey = 'rules_' . $id . '_' . $index;
                $planRules = $rules[$rulesKey] ?? ['data' => []];
                
                $plans[] = $plan + [
                    'rules'           => $planRules,
                    'registrationFee' => self::parseRegistrationFee($planRules),
                ];
            }

            $out[$id] = [
                'totalFee'        => self::parseTotalFee($feeResponse),
                'fees'            => $feeResponse,
                'registrationFee' => count($plans) === 1 ? ($plans[0]['registrationFee'] ?? null) : null,
                'paymentPlans'    => $plans,
            ];
        }
        return $out;
    }

    /**
    * Fetches current total tuition fees without requesting payment-plan details.
    *
    * @param list<array{delId: int, code: string, name: ?string, location: ?string, vendorData: array}> $entries
    * @return array<int, ?float>
    */
    private function totalFees(array $entries): array
    {
        $requests = [];
        foreach ($this->entriesById($entries) as $id => $entry) {
            $requests['fees_' . $id] = [
                '/Form/PopulateProgramFees?deliveryModeId=' . $id,
                $this->bookNowUrl($id, $entry['code']),
            ];
        }
        if (!$requests) {
            return [];
        }
        $responses = $this->fetch($requests);
        $fees = [];
        foreach ($this->entriesById($entries) as $id => $entry) {
            $fees[$id] = self::parseTotalFee($responses['fees_' . $id]);
        }
        return $fees;
    }

    /** Requests each endpoint and fails clearly instead of silently substituting stale values. */
    private function fetch(array $requests): array
    {
        $responses = $this->vendor->request($requests);
        $data = [];
        foreach ($responses as $key => $response) {
            if ($response['data'] === null) {
                throw new ApiError(502, 'upstream_unavailable');
            }
            $data[$key] = $response['data'];
        }
        return $data;
    }

    /** Sum every current Tuition row after its discount. */
    public static function parseTotalFee(?array $response): ?float
    {
        $sum = 0.0;
        $found = false;
        foreach ($response['data'] ?? [] as $row) {
            if (strcasecmp((string) ($row['feeType'] ?? ''), 'Tuition') === 0) {
                $sum += (float) ($row['amount'] ?? 0) - (float) ($row['discount'] ?? 0);
                $found = true;
            }
        }
        return $found ? round($sum, 2) : null;
    }

    /** Sum the current "Upon enrolment" rules for one payment plan. */
    public static function parseRegistrationFee(?array $response): ?float
    {
        $sum = 0.0;
        $found = false;
        foreach ($response['data'] ?? [] as $row) {
            if (preg_match('/upon enrolment/i', (string) ($row['description'] ?? ''))) {
                $sum += (float) ($row['amount'] ?? 0) - (float) ($row['discount'] ?? 0);
                $found = true;
            }
        }
        return $found ? round($sum, 2) : null;
    }

    /** @return array<int, array> */
    private function entriesById(array $entries): array
    {
        $byId = [];
        foreach ($entries as $entry) {
            $byId[$entry['delId']] = $entry;
        }
        return $byId;
    }

    /** @return list<array{delId: int, code: string, name: ?string, location: ?string, vendorData: array}> */
    private function entriesForRows(array $rows): array
    {
        return array_values($this->entriesById(array_map(fn ($row) => $row, $rows)));
    }

    private function formUrl(?int $delId = null, ?string $code = null): string
    {
        $url = $this->cfg['public_base']
        . '/Form/Index?formType=1&directLink=true&id=' . rawurlencode($this->cfg['rto_id']);
        if ($delId !== null && $code !== null) {
            $url .= '&del=' . $delId . '&courseCode=' . rawurlencode($code);
        }
        return $url;
    }

    private function bookNowUrl(int $delId, string $code): string
    {
        return $this->formUrl($delId, $code);
    }

    private function courseName(array $entries): string
    {
        foreach ($entries as $entry) {
            if (!empty($entry['name'])) {
                return $entry['name'];
            }
        }
        return $entries[0]['code'];
    }

    private function isoDate(string $value): ?string
    {
        foreach (['!d/m/Y', '!Y-m-d'] as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, $value, $this->tz);
            if ($date !== false) {
                $errors = \DateTimeImmutable::getLastErrors();
                if ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0)) {
                    return $date->format('Y-m-d');
                }
            }
        }
        return null;
    }

    private function titleCase(string $value): string
    {
        return ucwords(strtolower(trim($value)));
    }

}
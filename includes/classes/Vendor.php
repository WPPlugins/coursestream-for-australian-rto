<?php
declare(strict_types=1);

namespace CourseStream\AustralianRto;

/**
 * Calls the RTO platform using native WordPress HTTP API structures.
 * Sends headers matching the platform's expectations and records requests.
 */
final class Vendor
{
    /** @var list<array{path: string, code: int, ms: int, ok: bool, error: string}> */
    private array $log = [];

    public function __construct(
        private string $base,
        private int $timeout,
        private string $userAgent,
        private ?string $caBundle = null
    ) {
    }

    /** Single request. Returns decoded JSON or null on any failure. */
    public function get(string $path, string $referer): ?array
    {
        return $this->getMany(['one' => [$path, $referer]])['one'];
    }

    /**
     * Parallel requests signature adapter.
     * Maps requests sequentially using the native WP HTTP API infrastructure.
     *
     * @param array<string, array{0: string, 1: string}> $requests key => [path, referer]
     * @return array<string, array|null> key => decoded JSON, or null on failure
     */
    public function getMany(array $requests): array
    {
        return array_map(fn ($r) => $r['data'], $this->request($requests));
    }

    /**
     * Executes requests via wp_remote_get while preserving original response dictionary geometry.
     *
     * @param array<string, array{0: string, 1: string}> $requests key => [path, referer]
     * @return array<string, array{data: ?array, code: int, ms: int, error: string}>
     */
    public function request(array $requests): array
    {
        $results = [];

        foreach ($requests as $key => [$path, $referer]) {
            $url = $this->base . $path;
            
            $args = [
                'timeout'     => $this->timeout,
                'user-agent'  => $this->userAgent,
                'sslverify'   => true, // Enforce strict TLS certificate verification
                'headers'     => [
                    'Accept'           => 'application/json, text/javascript, */*; q=0.01',
                    'X-Requested-With' => 'XMLHttpRequest',
                    'Content-Type'     => 'application/json; charset=utf-8',
                    'Referer'          => $referer,
                ],
            ];

            // Safely pass custom file bundle configurations through native constraints
            if ($this->caBundle !== null) {
                $args['sslcertificates'] = $this->caBundle;
            }

            $start_time = microtime(true);
            $response   = wp_remote_get($url, $args);
            $end_time   = microtime(true);
            
            $ms = (int) round(($end_time - $start_time) * 1000);

            // Handle runtime failures explicitly mapped to upstream schemas
            if (is_wp_error($response)) {
                $error_msg = $response->get_error_message();
                $results[$key] = ['data' => null, 'code' => 0, 'ms' => $ms, 'error' => $error_msg];
                $this->log[]   = ['path' => $path, 'code' => 0, 'ms' => $ms, 'ok' => false, 'error' => $error_msg];
                continue;
            }

            $code = (int) wp_remote_retrieve_response_code($response);
            $body = wp_remote_retrieve_body($response);
            
            $error = '';
            $data  = null;

            if ($code !== 200) {
                $error = 'HTTP ' . $code;
            } else {
                $json = json_decode($body, true);
                if (!is_array($json)) {
                    $error = 'response was not JSON';
                } else {
                    $data = $json;
                }
            }

            $results[$key] = ['data' => $data, 'code' => $code, 'ms' => $ms, 'error' => $error];
            $this->log[]   = ['path' => $path, 'code' => $code, 'ms' => $ms, 'ok' => ($data !== null), 'error' => $error];
        }

        return $results;
    }

    /** @return list<array{path: string, code: int, ms: int, ok: bool, error: string}> */
    public function log(): array
    {
        return $this->log;
    }
}

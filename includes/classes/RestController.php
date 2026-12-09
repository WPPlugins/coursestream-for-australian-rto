<?php
namespace CourseStream\AustralianRto;

use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

class RestController {
    
    private const NAMESPACE = 'csar/v1';

    public static function init(): void
    {
        $instance = new self();
        add_action('rest_api_init', [$instance, 'register_routes']);
    }

    /**
     * Registers endpoints, keeping all routes open to public clients.
     */
    public function register_routes(): void
    {
        // 1. Ticker Endpoint
        register_rest_route(self::NAMESPACE, '/ticker', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'get_ticker'],
            'permission_callback' => '__return_true',
            'args'                => [
                'limit' => [
                    'type'              => 'integer',
                    'required'          => false,
                    'sanitize_callback' => 'absint',
                    'validate_callback' => static fn ($value) => $value === null || (int) $value > 0,
                ],
            ],
        ]);

        // 2. All Courses Endpoint (Includes Nested Fees and Payment Plans)
        register_rest_route(self::NAMESPACE, '/courses', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'get_courses'],
            'permission_callback' => '__return_true',
        ]);

        // 3. Single Course Explicit Route Expression Endpoint
        register_rest_route(self::NAMESPACE, '/courses/(?P<courseCode>[A-Za-z0-9_\-]+)', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'get_course'],
            'permission_callback' => '__return_true',
            'args'                => [
                'courseCode' => [
                    'type'              => 'string',
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
        ]);

        // 4. Full Upstream Platform EligibleGroups Response Endpoint
        register_rest_route(self::NAMESPACE, '/platform', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'get_platform'],
            'permission_callback' => static fn () => current_user_can('manage_options'),
        ]);

        // 5. Enrolment Form Field Layout Definitions Endpoint
        register_rest_route(self::NAMESPACE, '/form-fields', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'get_form_fields'],
            'permission_callback' => '__return_true',
        ]);

        // 6. Upstream Platform Date Range Enums Endpoint
        register_rest_route(self::NAMESPACE, '/date-ranges', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'get_date_ranges'],
            'permission_callback' => '__return_true',
        ]);
    }

    // -------------------------------------------------------------------------
    // Endpoint Execution Engines
    // -------------------------------------------------------------------------

    public function get_ticker(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        try {
            $limit   = $request->has_param('limit') ? (int) $request->get_param('limit') : null;
            $service = Plugin::get_course_service();
            return $this->prepare_response($service->ticker($limit));
        } catch (ApiError $e) {
            return $this->handle_error($e);
        }
    }

    public function get_courses(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        try {
            $service = Plugin::get_course_service();
            return $this->prepare_response($service->courses());
        } catch (ApiError $e) {
            return $this->handle_error($e);
        }
    }

    public function get_course(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        try {
            $code    = $request->get_param('courseCode');
            $service = Plugin::get_course_service();
            return $this->prepare_response($service->course($code));
        } catch (ApiError $e) {
            return $this->handle_error($e);
        }
    }

    public function get_platform(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        try {
            $service = Plugin::get_course_service();
            return $this->prepare_response($service->platform());
        } catch (ApiError $e) {
            return $this->handle_error($e);
        }
    }

    public function get_form_fields(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        try {
            $service = Plugin::get_course_service();
            return $this->prepare_response($service->formFields());
        } catch (ApiError $e) {
            return $this->handle_error($e);
        }
    }

    public function get_date_ranges(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        try {
            $service = Plugin::get_course_service();
            return $this->prepare_response($service->dateRanges());
        } catch (ApiError $e) {
            return $this->handle_error($e);
        }
    }

    private function prepare_response(array $data): WP_REST_Response
    {
        $response = new WP_REST_Response($data, 200);
        $response->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        return $response;
    }

    private function handle_error(ApiError $error): WP_Error
    {
        $public_messages = [
            'service_unconfigured' => 'The course system configuration setup is incomplete.',
            'upstream_unavailable' => 'The upstream course service is unavailable.',
            'course_not_found'     => 'The requested course could not be located.',
        ];

        $message = $public_messages[$error->errorCode] ?? 'An unexpected course data tracking error occurred.';

        return new WP_Error(
            $error->errorCode,
            $message,
            ['status' => $error->status]
        );
    }
}

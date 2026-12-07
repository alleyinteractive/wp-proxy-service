<?php
/**
 * Service class file
 *
 * @todo Add caching layer.
 *
 * @package wp-proxy-service
 */

declare(strict_types=1);

namespace Alley\WP\Proxy_Service;

use ReflectionMethod;
use WP_Error;
use WP_Http_Cookie;
use WP_HTTP_Requests_Response;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WpOrg\Requests\Utility\CaseInsensitiveDictionary;

/**
 * Service class.
 */
class Service {

	/**
	 * Set up.
	 */
	public function init(): void {
		add_filter( 'rest_pre_dispatch', [ $this, 'dispatch' ], 10, 3 );
	}

	/**
	 * Dispatch the request.
	 *
	 * @param WP_REST_Response|WP_Error|null $result Response to replace the requested version with. Can be anything
	 *                                               a normal endpoint can return, or null to not hijack the request.
	 * @param WP_REST_Server                 $server  Server instance.
	 * @param WP_REST_Request                $request Request used to generate the response.
	 * @return WP_REST_Response|WP_Error|null Response object on success, or WP_Error object on failure. Null if returning without proxying.
	 */
	public function dispatch( $result, $server, $request ): WP_REST_Response|WP_Error|null {
		/**
		 * Filter whether to proxy the request.
		 *
		 * @param bool $should_proxy_request Whether to proxy the request.
		 * @param WP_REST_Request $request The request.
		 */
		$should_proxy_request = apply_filters( 'wp_proxy_service_should_proxy_request', false, $request );

		if ( ! $should_proxy_request ) {
			return $result;
		}

		// Match request to route and handler.
		$matched = $this->match_request_to_handler( $server, $request );

		if ( is_wp_error( $matched ) ) {
			return $matched;
		}

		$handler = $matched[1];

		// Validate params.
		$check_required = $request->has_valid_params();
		if ( is_wp_error( $check_required ) ) {
			return $check_required;
		}

		// Sanitize params.
		$check_sanitized = $request->sanitize_params();
		if ( is_wp_error( $check_sanitized ) ) {
			return $check_sanitized;
		}

		// Check permission.
		$check_permission = $this->has_permission( $handler, $request );
		if ( is_wp_error( $check_permission ) ) {
			return $check_permission;
		}

		// Build URL.
		$url = $this->get_url( $request );
		if ( is_wp_error( $url ) ) {
			return $url;
		}

		// Get request args.
		$request_args = $this->get_request_args( $request );

		// Get response.
		$response = $this->get_response( $request, $url, $request_args );

		return $response;
	}

	/**
	 * Match request to handler.
	 *
	 * @param WP_REST_Server  $server  Server instance.
	 * @param WP_REST_Request $request Request used to generate the response.
	 * @return array{0: mixed, 1: mixed[]}|WP_Error Array containing the route and handler on success, or WP_Error object on failure.
	 */
	protected function match_request_to_handler( WP_REST_Server $server, WP_REST_Request $request ): array|WP_Error {
		$matched = ( new ReflectionMethod( $server, 'match_request_to_handler' ) )->invoke( $server, $request );

		if ( $matched instanceof WP_Error ) {
			return $matched;
		}

		if ( ! is_array( $matched ) || ! isset( $matched[1] ) || ! is_array( $matched[1] ) ) {
			return new WP_Error(
				'rest_no_route',
				__( 'No route was found matching the URL and request method.', 'wp-proxy-service' ),
				[ 'status' => 404 ]
			);
		}

		return [ $matched[0] ?? null, $matched[1] ];
	}

	/**
	 * Check permission for request.
	 *
	 * @param mixed[]         $handler The handler.
	 * @param WP_REST_Request $request The request.
	 * @return bool|WP_Error True if the request has permission, WP_Error object otherwise.
	 */
	protected function has_permission( array $handler, WP_REST_Request $request ): bool|WP_Error {
		if ( empty( $handler['permission_callback'] ) ) {
			return true;
		}

		if ( ! is_callable( $handler['permission_callback'] ) ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'Sorry, you are not allowed to do that.', 'wp-proxy-service' ),
				[ 'status' => rest_authorization_required_code() ]
			);
		}

		$permission = call_user_func( $handler['permission_callback'], $request );

		if ( is_wp_error( $permission ) ) {
			return $permission;
		}

		if ( false === $permission || null === $permission ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'Sorry, you are not allowed to do that.', 'wp-proxy-service' ),
				[ 'status' => rest_authorization_required_code() ]
			);
		}

		return true;
	}

	/**
	 * Build the destination URL.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return string|WP_Error The URL or WP_Error object on failure.
	 */
	protected function get_url( WP_REST_Request $request ): string|WP_Error {
		/**
		 * Filter the destination URL.
		 *
		 * @param string $url URL.
		 * @param WP_REST_Request $request The request.
		 */
		$url = apply_filters( 'wp_proxy_service_url', '', $request );

		if ( empty( $url ) ) {
			return new WP_Error(
				'missing_destination_url',
				__( 'A destination URL must be specified.', 'wp-proxy-service' ),
				[ 'status' => 500 ]
			);
		}

		$request_params = $this->get_request_params( $request );
		return add_query_arg( $request_params, $url );
	}

	/**
	 * Get request args.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return array {
	 *     The request arguments.
	 *
	 *     @type string|string[] $headers Optional. The request headers. Defaults to empty array.
	 *     @type string          $method Optional. The request method. Defaults to 'GET'.
	 *     @type float           $timeout Optional. The request timeout. Defaults to 5.
	 * }
	 *
	 * @phpstan-return array{headers?: string|string[], method?: string, timeout?: float}
	 */
	protected function get_request_args( WP_REST_Request $request ): array {
		$defaults = [
			'headers' => [],
		];

		/**
		 * Filter the request args.
		 *
		 * @param array{headers?: string|string[], method?: string, timeout?: float} $defaults The request args.
		 * @param WP_REST_Request $request The request.
		 */
		return apply_filters( 'wp_proxy_service_request_args', $defaults, $request );
	}

	/**
	 * Get request params.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return mixed[] Request params.
	 *
	 * @phpstan-return mixed[]
	 */
	protected function get_request_params( WP_REST_Request $request ): array {
		/**
		 * Filter the request params.
		 *
		 * @param array $params The request params.
		 * @param WP_REST_Request $request The request.
		 */
		return apply_filters( 'wp_proxy_service_request_params', $request->get_params(), $request );
	}

	/**
	 * Get response.
	 *
	 * @param WP_REST_Request $request The request.
	 * @param string          $url The URL.
	 * @param array           $args {
	 *               Optional. The request arguments.
	 *
	 *     @type string|string[] $headers Optional. The request headers. Defaults to empty array.
	 *     @type string          $method Optional. The request method. Defaults to 'GET'.
	 *     @type float           $timeout Optional. The request timeout. Defaults to 5.
	 * }
	 * @return WP_REST_Response|WP_Error The response.
	 *
	 * @phpstan-param array{headers?: string|string[], method?: string, timeout?: float} $args
	 */
	protected function get_response( WP_REST_Request $request, string $url, array $args = [] ): WP_REST_Response|WP_Error {
		/**
		 * Filter the response before the request.
		 *
		 * @param mixed $response The response. Return a non-null value to short-circuit the remote request.
		 * @param WP_REST_Request $request The request.
		 * @param string $url The URL.
		 */
		$response = apply_filters( 'wp_proxy_service_response_before_request', null, $request, $url );

		if ( null !== $response ) {
			return rest_ensure_response( $response );
		}

		$response = $this->safe_wp_remote_request( $url, $args );

		/**
		 * Filter the response after the request.
		 *
		 * @param array|WP_Error $response The response.
		 * @param WP_REST_Request $request The request.
		 * @param string $url The URL.
		 */
		$response = apply_filters( 'wp_proxy_service_response_after_request', $response, $request, $url );

		// Check for a successful response.
		if ( is_wp_error( $response ) ) {
			return new WP_REST_Response(
				[
					'message' => 'Failed to fetch data',
					'error'   => $response->get_error_message(),
				],
				500
			);
		}

		$rest_response = new WP_REST_Response( wp_remote_retrieve_body( $response ) );

		// Set status code from the original HTTP response.
		$status = wp_remote_retrieve_response_code( $response );
		if ( ! is_int( $status ) ) {
			$status = 200;
		}
		$rest_response->set_status( $status );

		// Set headers.
		$headers = wp_remote_retrieve_headers( $response );
		foreach ( $headers as $name => $values ) {
			foreach ( (array) $values as $value ) {
				if ( is_string( $name ) && is_string( $value ) ) {
					$rest_response->header( $name, $value, false );
				}
			}
		}
		$rest_response->header( 'X-Proxied-By', 'wp-proxy-service' );

		// TODO: Add cookie support.

		return rest_ensure_response( $rest_response );
	}

	/**
	 * Wrapper for wp_remote_request.
	 *
	 * Similar to vip_safe_wp_remote_get, as it ensures a max timeout of 3 seconds.
	 * Less forgiving than vip_safe_wp_remote_get which will retry a request 3 times.
	 * This starts to pull back requests after just one failure.
	 *
	 * @todo Update with retry and threshold support.
	 *
	 * @param string $url URL.
	 * @param array  $request_args {
	 *      The request arguments.
	 *
	 *     @type string|string[] $headers Optional. The request headers. Defaults to empty array.
	 *     @type string          $method Optional. The request method. Defaults to 'GET'.
	 *     @type float           $timeout Optional. The request timeout. Defaults to 3.
	 * }
	 * @return array|WP_Error {
	 *     The response array or a WP_Error on failure.
	 *
	 *     @type CaseInsensitiveDictionary      $headers       Array of response headers keyed by their name.
	 *     @type string                         $body          Response body.
	 *     @type array                          $response      {
	 *         Data about the HTTP response.
	 *
	 *         @type int    $code    HTTP response code.
	 *         @type string $message HTTP response message.
	 *     }
	 *     @type int|WP_Http_Cookie[]           $cookies       Array of response cookies.
	 *     @type WP_HTTP_Requests_Response|null $http_response Raw HTTP response object.
	 * }
	 *
	 * @phpstan-param array{headers?: string|string[], method?: string, timeout?: float} $request_args
	 * @phpstan-return array{'headers': CaseInsensitiveDictionary, 'body': string, 'response': array{'code': int, 'message': string}, 'cookies': array<int, WP_Http_Cookie>, 'http_response': WP_HTTP_Requests_Response|null}|WP_Error
	 */
	protected function safe_wp_remote_request( string $url, array $request_args ): array|WP_Error {
		$timeout = $request_args['timeout'] ?? null;

		// Ensure the timeout is set and at most 3 seconds.
		$request_args['timeout'] = is_numeric( $timeout ) && $timeout > 0 ? min( 3, (float) $timeout ) : 3;

		return wp_remote_request( $url, $request_args );
	}
}

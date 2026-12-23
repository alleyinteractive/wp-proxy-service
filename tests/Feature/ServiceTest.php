<?php
/**
 * WP Proxy Service Tests: Service Test
 *
 * @package wp-proxy-service
 */

declare(strict_types=1);

namespace Alley\WP\Proxy_Service\Tests\Feature;

use Alley\WP\Proxy_Service\Service;
use Alley\WP\Proxy_Service\Tests\TestCase;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Tests for the proxy service.
 */
class ServiceTest extends TestCase {
	/**
	 * REST namespace for the test route.
	 */
	protected string $namespace = 'namespace/v1';

	/**
	 * Test route.
	 */
	protected string $route = '/test';

	/**
	 * Register the test route before each test.
	 */
	protected function setUp(): void {
		parent::setUp();

		add_action( 'rest_api_init', $this->register_rest_routes( ... ) );
	}

	/**
	 * Register the REST routes.
	 */
	public function register_rest_routes(): void {
		register_rest_route(
			$this->namespace,
			$this->route,
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => '__return_null',
				'permission_callback' => '__return_true',
			]
		);
	}

	/**
	 * Build a request to the test route.
	 */
	protected function make_request(): WP_REST_Request {
		return new WP_REST_Request( 'GET', "/{$this->namespace}{$this->route}" );
	}

	/**
	 * Invoke a protected method on the service.
	 *
	 * @param Service $service The service instance.
	 * @param string  $method  The method name.
	 * @param mixed   ...$args The method arguments.
	 */
	protected function invoke( Service $service, string $method, mixed ...$args ): mixed {
		return ( new ReflectionMethod( $service, $method ) )->invoke( $service, ...$args );
	}

	/**
	 * Data provider for test_dispatch.
	 *
	 * @return array<string, array{callable, Closure(mixed): bool}>
	 */
	public static function data_dispatch(): array {
		return [
			'should not proxy' => [
				'__return_false',
				fn ( $value ): bool => null === $value,
			],
			'should proxy'     => [
				'__return_true',
				fn ( $value ): bool => $value instanceof WP_REST_Response,
			],
		];
	}

	/**
	 * Test the dispatch method.
	 *
	 * @param callable                 $should_proxy Callback for the should-proxy filter.
	 * @param Closure(mixed): bool     $expected     Assertion callback for the result.
	 */
	#[DataProvider( 'data_dispatch' )]
	public function test_dispatch( callable $should_proxy, Closure $expected ): void {
		$this->fake_request( 'https://example.org' )->with_body( 'pear' );

		$service = new Service();
		$service->init();

		add_filter( 'wp_proxy_service_should_proxy_request', $should_proxy );
		add_filter( 'wp_proxy_service_url', fn (): string => 'https://example.org' );

		$result = $service->dispatch( null, rest_get_server(), $this->make_request() );

		$this->assertTrue( $expected( $result ) );
	}

	/**
	 * Data provider for test_get_response.
	 *
	 * @return array<string, array{string, callable, callable, string}>
	 */
	public static function data_get_response(): array {
		return [
			'unfiltered response'              => [
				'apple',
				fn ( $value ) => $value,
				fn ( $value ) => $value,
				'apple',
			],
			'filtered response before request' => [
				'grapefruit',
				fn (): string => 'pear',
				fn ( $value ) => $value,
				'pear',
			],
			'filtered response after request'  => [
				'orange',
				fn ( $value ) => $value,
				function ( array $value ): array {
					$value['body'] = 'peach';
					return $value;
				},
				'peach',
			],
		];
	}

	/**
	 * Test the get_response method.
	 *
	 * @param string   $body                   The faked remote response body.
	 * @param callable $filter_before_request  Callback for the before-request filter.
	 * @param callable $filter_after_request   Callback for the after-request filter.
	 * @param string   $expected               The expected response data.
	 */
	#[DataProvider( 'data_get_response' )]
	public function test_get_response( string $body, callable $filter_before_request, callable $filter_after_request, string $expected ): void {
		$this->fake_request( 'https://example.org' )->with_body( $body );

		add_filter( 'wp_proxy_service_response_before_request', $filter_before_request );
		add_filter( 'wp_proxy_service_response_after_request', $filter_after_request );

		$result = $this->invoke( new Service(), 'get_response', $this->make_request(), 'https://example.org' );

		$this->assertInstanceOf( WP_REST_Response::class, $result );
		$this->assertSame( $expected, $result->get_data() );
	}

	/**
	 * Test that get_response passes through the remote status and headers.
	 */
	public function test_get_response_passes_through_status_and_headers(): void {
		$this->fake_request( 'https://example.org' )
			->with_response_code( 404 )
			->with_header( 'X-Remote', 'yes' )
			->with_body( 'missing' );

		$result = $this->invoke( new Service(), 'get_response', $this->make_request(), 'https://example.org' );

		$this->assertInstanceOf( WP_REST_Response::class, $result );
		$this->assertSame( 404, $result->get_status() );

		$headers = array_change_key_case( $result->get_headers() );
		$this->assertSame( 'yes', $headers['x-remote'] ?? null );
		$this->assertSame( 'wp-proxy-service', $headers['x-proxied-by'] ?? null );
	}

	/**
	 * Test that get_response reports a bad gateway when the remote status is not a valid HTTP status.
	 */
	public function test_get_response_replaces_invalid_status(): void {
		$this->fake_request( 'https://example.org' )->with_response_code( 999 );

		$result = $this->invoke( new Service(), 'get_response', $this->make_request(), 'https://example.org' );

		$this->assertInstanceOf( WP_REST_Response::class, $result );
		$this->assertSame( 502, $result->get_status() );
	}

	/**
	 * Data provider for test_get_url.
	 *
	 * @return array<string, array{callable, Closure(mixed): bool}>
	 */
	public static function data_get_url(): array {
		return [
			'unfiltered url' => [
				fn ( string $value ): string => $value,
				fn ( $value ): bool => is_wp_error( $value ),
			],
			'filtered url'   => [
				fn (): string => 'https://example.com',
				fn ( $value ): bool => 'https://example.com' === $value,
			],
		];
	}

	/**
	 * Test the get_url method.
	 *
	 * @param callable             $filter   Callback for the URL filter.
	 * @param Closure(mixed): bool $expected Assertion callback for the result.
	 */
	#[DataProvider( 'data_get_url' )]
	public function test_get_url( callable $filter, Closure $expected ): void {
		add_filter( 'wp_proxy_service_url', $filter );

		$result = $this->invoke( new Service(), 'get_url', $this->make_request() );

		$this->assertTrue( $expected( $result ) );
	}

	/**
	 * Data provider for test_get_request_params.
	 *
	 * @return array<string, array{callable, array<string, string>}>
	 */
	public static function data_get_request_params(): array {
		return [
			'unfiltered params' => [
				fn ( array $value ): array => $value,
				[ 'poultry' => 'chicken' ],
			],
			'filtered params'   => [
				fn (): array => [ 'poultry' => 'turkey' ],
				[ 'poultry' => 'turkey' ],
			],
		];
	}

	/**
	 * Test the get_request_params method.
	 *
	 * @param callable              $filter   Callback for the request params filter.
	 * @param array<string, string> $expected The expected params.
	 */
	#[DataProvider( 'data_get_request_params' )]
	public function test_get_request_params( callable $filter, array $expected ): void {
		$request = $this->make_request();
		$request->set_param( 'poultry', 'chicken' );

		add_filter( 'wp_proxy_service_request_params', $filter );

		$this->assertSame( $expected, $this->invoke( new Service(), 'get_request_params', $request ) );
	}

	/**
	 * Data provider for test_get_url_encodes_params.
	 *
	 * @return array<string, array{array<mixed>, callable, string}>
	 */
	public static function data_get_url_encodes_params(): array {
		$unfiltered = fn ( array $params ): array => $params;

		return [
			'reserved characters in a value' => [
				[ 'q' => 'salt & pepper=#1' ],
				$unfiltered,
				'q=salt%20%26%20pepper%3D%231',
			],
			'percent and plus signs'         => [
				[ 'q' => '50%25+1' ],
				$unfiltered,
				'q=50%2525%2B1',
			],
			'reserved characters in a key'   => [
				[ 'a&b' => 'c' ],
				$unfiltered,
				'a%26b=c',
			],
			'array param'                    => [
				[
					'tags' => [ 'a&b', 'c' ],
					'meta' => [ 'x&y' => [ 'z' => 'd e' ] ],
				],
				$unfiltered,
				'tags%5B0%5D=a%26b&tags%5B1%5D=c&meta%5Bx%26y%5D%5Bz%5D=d%20e',
			],
			'non-string values'              => [
				[
					'page' => 2,
					'on'   => true,
					'off'  => false,
					'none' => null,
				],
				$unfiltered,
				'page=2&on=1',
			],
			'values encoded by a filter'     => [
				[
					'q'    => 'salt & pepper',
					'tags' => [ 'a&b', 'c d' ],
				],
				fn ( array $params ): array => urlencode_deep( $params ),
				'q=salt+%26+pepper&tags%5B0%5D=a%26b&tags%5B1%5D=c+d',
			],
			'raw value added by a filter'    => [
				[ 'q' => 'salt' ],
				fn ( array $params ): array => $params + [ 'extra' => 'a&b' ],
				'q=salt&extra=a%26b',
			],
		];
	}

	/**
	 * Test that get_url encodes the forwarded params exactly once.
	 *
	 * @param array<mixed> $params   The request params.
	 * @param callable     $filter   Callback for the request params filter.
	 * @param string       $expected The expected query string.
	 */
	#[DataProvider( 'data_get_url_encodes_params' )]
	public function test_get_url_encodes_params( array $params, callable $filter, string $expected ): void {
		$request = $this->make_request();
		$request->set_query_params( $params );

		add_filter( 'wp_proxy_service_url', fn (): string => 'https://example.com/?key=1' );
		add_filter( 'wp_proxy_service_request_params', $filter );

		$this->assertSame( "https://example.com/?key=1&{$expected}", $this->invoke( new Service(), 'get_url', $request ) );
	}
}

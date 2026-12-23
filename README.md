# WP Proxy Service

Contributors: alleyinteractive

Tags: alleyinteractive, wp-proxy-service

Stable tag: 0.1.1

Requires at least: 6.5

Tested up to: 7.0

Requires PHP: 8.3

License: GPL v2 or later

[![Testing Suite](https://github.com/alleyinteractive/wp-proxy-service/actions/workflows/all-pr-tests.yml/badge.svg?branch=develop)](https://github.com/alleyinteractive/wp-proxy-service/actions/workflows/all-pr-tests.yml)

A library to proxy a remote request through a WP REST API endpoint.

## Installation

You can install the package via Composer:

```bash
composer require alleyinteractive/wp-proxy-service
```

## Usage

Register a REST route as usual, then boot the service and tell it which requests to proxy and where to send them:

```php
use Alley\WP\Proxy_Service\Service;

( new Service() )->init();

add_filter(
	'wp_proxy_service_should_proxy_request',
	fn ( bool $should_proxy, WP_REST_Request $request ): bool => '/my-plugin/v1/weather' === $request->get_route(),
	10,
	2,
);

add_filter( 'wp_proxy_service_url', fn (): string => 'https://api.example.com/weather' );
```

The service runs on `rest_pre_dispatch`. For a matching request, it validates and sanitizes the request params, runs the route's permission callback, forwards the params as query args to the remote URL, and returns the remote body, status code, and headers as the REST response. Remote requests time out after at most 3 seconds.

### Filters

| Filter | Description |
| --- | --- |
| `wp_proxy_service_should_proxy_request` | Whether to proxy the request. Defaults to `false`. |
| `wp_proxy_service_url` | The destination URL. Required. |
| `wp_proxy_service_request_params` | The params sent as query args to the destination URL. Keys and values are URL-encoded automatically; values the filter has already encoded are not encoded again. |
| `wp_proxy_service_request_args` | The arguments passed to `wp_remote_request()`. |
| `wp_proxy_service_response_before_request` | Return a non-null value to skip the remote request and respond with it instead. |
| `wp_proxy_service_response_after_request` | The remote response before it is converted to a REST response. |

## Testing

Run `composer test` to run PHPCS, PHPStan, Rector, and PHPUnit. Tests are powered by [Mantle](https://mantle.alley.com/) and can be found in the `tests` directory.

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## Credits

This project is actively maintained by [Alley Interactive](https://github.com/alleyinteractive). Like what you see? [Come work with us](https://alley.com/careers/).

- [Alley](https://github.com/Alley)
- [All Contributors](../../contributors)

## License

The GNU General Public License (GPL) license. Please see [License File](LICENSE) for more information.

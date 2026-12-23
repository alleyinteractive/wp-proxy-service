# Changelog

All notable changes to `WP Proxy Service` will be documented in this file.

## Unreleased

- Require PHP 8.3 and test against PHP 8.3 through 8.6.
- Upgrade to Mantle 1.24 and align tooling with `create-wordpress-plugin` (PHPStan level max, Rector).
- Pass multi-value remote headers through to the REST response.
- Return a `rest_forbidden` error instead of a fatal when a route's permission callback is not callable.
- URL-encode the keys and values of forwarded request params. Values already encoded by a `wp_proxy_service_request_params` filter are not encoded again.
- Return a 502 when the remote response has a status code outside 100–599.

## 0.1.0 - 202X-XX-XX

- Initial release

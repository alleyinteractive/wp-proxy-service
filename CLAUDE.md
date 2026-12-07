# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this repo is

A Composer library (not a standalone plugin) that proxies a WordPress REST API request to a remote URL. `Alley\WP\Proxy_Service\Service` hooks `rest_pre_dispatch` and is driven entirely by `wp_proxy_service_*` filters. Tooling follows [create-wordpress-plugin](https://github.com/alleyinteractive/create-wordpress-plugin).

## Rules

- Code in `src/` follows WordPress coding standards (via `alleyinteractive/alley-coding-standards`), WordPress `class-{slug}.php` file names, strict types, and must pass PHPStan level max.
- Code in `tests/` extends `tests/TestCase.php`, uses Mantle Testkit utilities (e.g. `$this->fake_request()` for HTTP), and follows PSR-4 (`Alley\WP\Proxy_Service\Tests\` → `tests/`).
- Remote requests are blocked in tests by `Prevent_Remote_Requests`; fake every remote call.
- Hook callbacks in `src/` stay as `[ $this, 'method' ]` arrays so consumers can `remove_filter()` them (Rector's first-class-callable rule is skipped there).
- Ensure all linting checks pass (phpcs/phpstan/rector).

## Common commands

```sh
composer test         # runs @lint then @phpunit
composer phpunit      # PHPUnit only
composer phpstan      # PHPStan at level max (src/)
composer phpcs        # alley-coding-standards
composer rector       # dry-run; `composer rector:fix` to apply
composer lint:fix     # rector:fix + phpcbf
```

Run a single test: `vendor/bin/phpunit --filter ServiceTest`. Set `MANTLE_USE_SQLITE=true` to run tests without MySQL.

## Conventions to respect

- PHP 8.3+, WordPress 6.5+. CI tests PHP 8.3–8.6 against the latest WordPress.
- Consult [`https://mantle.alley.com/llms.txt`](https://mantle.alley.com/llms.txt) for Mantle testing APIs before writing custom helpers.

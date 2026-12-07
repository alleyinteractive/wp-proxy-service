<?php
/**
 * WP Proxy Service Tests: Bootstrap
 *
 * @package wp-proxy-service
 */

declare(strict_types=1);

/**
 * Visit {@see https://mantle.alley.com/testing/test-framework.html} to learn more.
 */
\Mantle\Testing\manager()
	// Rsync the plugin to plugins/wp-proxy-service when testing.
	->maybe_rsync_plugin()
	->install();

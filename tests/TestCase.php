<?php
/**
 * WP Proxy Service Tests: Base Test Class
 *
 * @package wp-proxy-service
 */

declare(strict_types=1);

namespace Alley\WP\Proxy_Service\Tests;

use Mantle\Testing\Concerns\Prevent_Remote_Requests;
use Mantle\Testkit\Test_Case as TestkitTest_Case;

/**
 * WP Proxy Service Base Test Case
 */
abstract class TestCase extends TestkitTest_Case {
	use Prevent_Remote_Requests;
}

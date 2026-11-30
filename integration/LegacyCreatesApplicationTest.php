<?php

namespace Hampel\Testing\Integration;

/**
 * An add-on that still has its own tests/CreatesApplication.php. A trait method takes precedence
 * over an inherited one, so its boot is used rather than the framework's.
 *
 * That boot calls \XF::start() inside the test, which closes PHPUnit's output buffer, and the
 * framework puts it back. PHPUnit 13.2 and later report a test whose buffer is not put back their
 * own way as risky, so the probe runs in a process of its own, where failOnRisky fails the run.
 */
class LegacyCreatesApplicationTest extends TestCase
{
	public function test_a_consumers_own_boot_is_used_and_no_test_is_risky()
	{
		[$output, $exitCode] = $this->runProbeInItsOwnProcess('LegacyBootProbe.php');

		if (!str_contains((string) file_get_contents(\XF::getRootDirectory() . '/src/utf8.php'), 'function_exists'))
		{
			// XenForo 2.3.0 cannot survive a second \XF::start() in a process, and this boot's
			// first is the second: the framework has already started XenForo
			$this->assertStringContainsString('Cannot redeclare utf8_isASCII()', $output);

			return;
		}

		$this->assertStringContainsString('OK (3 tests, 4 assertions)', $output);
		$this->assertSame(0, $exitCode);
	}
}

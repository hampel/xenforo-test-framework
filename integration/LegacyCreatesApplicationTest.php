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

		$this->assertStringContainsString('OK (3 tests, 4 assertions)', $output);
		$this->assertSame(0, $exitCode);
	}
}

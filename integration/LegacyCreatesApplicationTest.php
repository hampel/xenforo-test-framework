<?php

namespace Hampel\Testing\Integration;

/**
 * An add-on that still has its own tests/CreatesApplication.php. A trait method takes precedence
 * over an inherited one, so its boot is used rather than the framework's.
 *
 * That boot calls \XF::start() inside the test, which closes PHPUnit's output buffer. The buffer
 * is put back, and up to PHPUnit 13.1 that is the end of it. From 13.2 PHPUnit reports the test as
 * risky all the same, so the probe runs in a process of its own and both outcomes are read from
 * its output.
 */
class LegacyCreatesApplicationTest extends TestCase
{
	public function test_a_consumers_own_boot_is_used_and_its_tests_pass()
	{
		[$output, $exitCode] = $this->runProbeInItsOwnProcess('LegacyBootProbe.php');

		$this->assertStringNotContainsString('Failures:', $output);
		$this->assertStringNotContainsString('Errors:', $output);

		if ($this->aStartInsideATestIsRisky())
		{
			$this->assertMatchesRegularExpression('/^Tests: 3, Assertions: \d+, Risky: 3\.$/m', $output);
			$this->assertStringContainsString('closed output buffers other than its own', $output);
			$this->assertSame(1, $exitCode, 'failOnRisky is set, so the run fails');
		}
		else
		{
			$this->assertMatchesRegularExpression('/^OK \(3 tests, \d+ assertions\)$/m', $output);
			$this->assertSame(0, $exitCode);
		}
	}
}

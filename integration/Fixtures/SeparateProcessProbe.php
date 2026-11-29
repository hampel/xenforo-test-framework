<?php

namespace Hampel\Testing\Integration\Fixtures;

use Hampel\Testing\Integration\TestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A test class that runs each test in a process of its own. PHPUnit calls setUpBeforeClass()
 * inside the test there, so XenForo is started with the test's output buffer open, which PHPUnit
 * 13.2 and later report as a risky test.
 *
 * Run in its own process by SecondBootTest, so that either outcome can be read from its output.
 * Not named *Test.php, so the suite does not collect it.
 */
#[RunTestsInSeparateProcesses]
class SeparateProcessProbe extends TestCase
{
	public function test_the_application_boots_in_a_process_of_its_own()
	{
		$this->assertSame(1, $this->app()->db()->fetchOne('SELECT 1'));
		$this->assertSame(
			realpath((string) getenv('XF_ROOT')),
			$this->getStaticProperty(\Hampel\Testing\TestCase::class, 'rootStartedBeforeTests')
		);
	}

	public function test_and_so_does_the_next_test()
	{
		$this->assertSame(['None/None'], $this->app()->isolatedAddOnIds());
	}
}

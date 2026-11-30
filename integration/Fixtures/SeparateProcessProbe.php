<?php

namespace Hampel\Testing\Integration\Fixtures;

use Hampel\Testing\Integration\TestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A test class that runs each test in a process of its own. PHPUnit calls setUpBeforeClass()
 * inside the test there, so XenForo is started with the test's output buffer open.
 *
 * Run in its own process by SecondBootTest, so that a risky test fails that run and not the
 * suite's. Not named *Test.php, so the suite does not collect it.
 */
#[RunTestsInSeparateProcesses]
class SeparateProcessProbe extends TestCase
{
	public function test_the_application_boots_in_a_process_of_its_own()
	{
		$this->assertSame(1, $this->app()->db()->fetchOne('SELECT 1'));
	}

	public function test_and_so_does_the_next_test()
	{
		$this->assertSame(['None/None'], $this->app()->isolatedAddOnIds());
	}

	public function test_and_output_written_in_the_test_is_still_captured()
	{
		echo 'written in a process of its own';

		$this->expectOutputString('written in a process of its own');
	}
}

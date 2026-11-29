<?php

namespace Hampel\Testing\Integration\Fixtures;

use Hampel\Testing\Integration\TestCase;

/**
 * An add-on that still has its own tests/CreatesApplication.php, as the scaffold shipped it before
 * the framework booted the application itself.
 */
trait LegacyCreatesApplication
{
	/** @var bool */
	public $legacyBootRan = false;

	public function createApplication()
	{
		require_once "{$this->rootDir}/src/XF.php";

		\XF::start($this->rootDir);

		$this->legacyBootRan = true;

		return \XF::setupApp('Hampel\Testing\App', ['xf-addons' => $this->addonsToLoad]);
	}
}

/**
 * Run in its own process by LegacyCreatesApplicationTest, because a boot that calls \XF::start()
 * inside a test is reported as risky by PHPUnit 13.2 and later, and only a whole run's output
 * shows which it was. Not named *Test.php, so the suite does not collect it.
 */
class LegacyBootProbe extends TestCase
{
	use LegacyCreatesApplication;

	public function test_a_consumers_own_boot_still_wins_over_the_inherited_one()
	{
		$this->assertTrue(
			$this->legacyBootRan,
			'the trait method should have booted the application, not TestCase::createApplication()'
		);
	}

	public function test_and_that_boot_still_gets_add_on_isolation()
	{
		$this->assertSame(['None/None'], $this->app()->isolatedAddOnIds());
	}

	public function test_and_output_written_before_a_boot_is_still_there_after_it()
	{
		$level = ob_get_level();

		echo 'written before the boot';

		// the first application goes the way tearDown() sends it
		$this->app()->db()->closeConnection();
		$this->destroyProperty(\XF::class, 'app');
		$this->restoreErrorHandlers();

		$this->refreshApplication();

		$this->assertSame($level, ob_get_level(), 'the buffers \XF::start() closed are open again');
		$this->expectOutputString('written before the boot');
	}
}

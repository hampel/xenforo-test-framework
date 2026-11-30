<?php

namespace Hampel\Testing\Integration\Fixtures;

use Hampel\Testing\App;
use Hampel\Testing\Integration\TestCase;

/**
 * A suite whose setUpBeforeClass() does not call the framework's, so XenForo is not started
 * before the first test and every boot calls \XF::start() inside one, as every boot did before
 * the framework had a setUpBeforeClass().
 *
 * Run in its own process by SecondBootTest, because whether XenForo was started before the first
 * test is settled once for a process. Not named *Test.php, so the suite does not collect it.
 */
class StartInsideATestProbe extends TestCase
{
	public static function setUpBeforeClass(): void
	{
		// deliberately not the parent's
	}

	/**
	 * What \XF::start() leaves that a later boot depends on. The class aliases are not here: an
	 * alias cannot be undone in a process, so a replay that skipped that step could not be told
	 * apart.
	 *
	 * @return array<string, mixed>
	 */
	private function xenforoState(): array
	{
		// set_error_handler() pushes and restore_error_handler() pops, so the pair reads the
		// current handler without changing it; the same for the exception handler
		$errorHandler = set_error_handler(fn () => false);
		restore_error_handler();

		$exceptionHandler = set_exception_handler(fn () => null);
		restore_exception_handler();

		return [
			'root' => \XF::getRootDirectory(),
			'source' => \XF::getSourceDirectory(),
			'autoloader' => spl_object_id(\XF::$autoLoader),
			'error handler' => $errorHandler,
			'exception handler' => $exceptionHandler,
		];
	}

	public function test_the_application_boots_without_the_start_before_the_first_test()
	{
		$this->assertInstanceOf(App::class, $this->app());
		$this->assertSame(1, $this->app()->db()->fetchOne('SELECT 1'));
		$this->assertNull(
			$this->getStaticProperty(\Hampel\Testing\TestCase::class, 'rootStartedBeforeTests'),
			'this probe is only worth reading when XenForo was not started before the first test'
		);
	}

	public function test_a_start_inside_a_test_holds_the_real_path_of_the_root()
	{
		$this->assertStringStartsWith('../', $this->rootDir, 'SecondBootTest hands this probe a relative root');
		$this->assertSame(realpath($this->rootDir), \XF::getRootDirectory());
	}

	/**
	 * XenForo 2.3.0's src/utf8.php has no function_exists() guards, so the second \XF::start() in
	 * a process is a fatal error there. On such a forum a boot inside a test replays start()
	 * without that require. The forum here guards the file, so the replay is driven directly and
	 * compared with what start() left.
	 */
	public function test_a_replayed_start_leaves_xenforo_as_start_left_it()
	{
		// setUp() booted through \XF::start(); this is what it left
		$before = $this->xenforoState();
		$this->assertSame(['XF', 'handlePhpError'], $before['error handler']);
		$this->assertSame(['XF', 'handleException'], $before['exception handler']);

		// the first application goes the way tearDown() sends it, handlers handed back to PHPUnit,
		// and the two values start() sets are cleared, so that the replay has to set them
		$this->app()->db()->closeConnection();
		$this->destroyProperty(\XF::class, 'app');
		$this->restoreErrorHandlers();
		\XF::$time = 0;
		$hasReservedMemory = property_exists(\XF::class, 'reservedMemory');
		if ($hasReservedMemory)
		{
			(new \ReflectionClass(\XF::class))->setStaticPropertyValue('reservedMemory', '');
		}

		$this->assertNotSame($before['error handler'], $this->xenforoState()['error handler'], 'the handlers are handed back, so the replay can be seen to install them');

		// the second boot is the framework's own createApplication() with the replay in place of
		// \XF::start(); the output buffers are put back around it as refreshApplication() puts
		// them, because standardizeEnvironment() closes them
		$base = new \ReflectionClass(\Hampel\Testing\TestCase::class);
		$app = $base->getMethod('withOutputBuffersPutBack')->invoke(
			null,
			function ()
			{
				$this->replayXenForoStart();

				return \XF::setupApp(App::class, ['xf-addons' => $this->addonsToLoad]);
			},
			$base->getMethod('phpunitOutputBuffer')->invoke($this)
		);

		$this->app = $app;

		$this->assertInstanceOf(App::class, $app);
		$this->assertSame($app, \XF::app());
		$this->assertSame(1, $app->db()->fetchOne('SELECT 1'), 'the second application works');
		$this->assertGreaterThan(0, \XF::$time, 'the request time is set');
		if ($hasReservedMemory)
		{
			$this->assertSame(32768, strlen($this->getStaticProperty(\XF::class, 'reservedMemory')));
		}
		$this->assertSame($before, $this->xenforoState());
	}
}

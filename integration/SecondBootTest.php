<?php

namespace Hampel\Testing\Integration;

use Hampel\Testing\App;

/**
 * \XF::start() runs once in a process, before the first test, and every test's boot repeats what
 * it does apart from two steps: the require of src/utf8.php, which XenForo 2.3.0 cannot survive
 * twice, and standardizeEnvironment(), which closes PHPUnit's output buffer.
 */
class SecondBootTest extends TestCase
{
	/**
	 * What \XF::start() leaves that a later boot depends on. The class aliases are not here: an
	 * alias cannot be undone in a process, so a boot that skipped that step could not be told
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

	/**
	 * Send the application the way tearDown() sends it, handlers handed back to PHPUnit.
	 */
	private function discardTheApplication(): void
	{
		$this->app()->db()->closeConnection();
		$this->destroyProperty(\XF::class, 'app');
		$this->restoreErrorHandlers();
	}

	public function test_xenforo_was_started_before_the_first_test()
	{
		$this->assertSame(
			realpath((string) getenv('XF_ROOT')),
			$this->getStaticProperty(\Hampel\Testing\TestCase::class, 'rootStartedBeforeTests')
		);
	}

	public function test_a_boot_leaves_xenforo_as_start_left_it()
	{
		$before = $this->xenforoState();
		$this->assertSame(['XF', 'handlePhpError'], $before['error handler']);
		$this->assertSame(['XF', 'handleException'], $before['exception handler']);

		// the two values start() sets are cleared as well, so that the boot has to set them
		$this->discardTheApplication();
		\XF::$time = 0;
		$hasReservedMemory = property_exists(\XF::class, 'reservedMemory');
		if ($hasReservedMemory)
		{
			(new \ReflectionClass(\XF::class))->setStaticPropertyValue('reservedMemory', '');
		}

		$this->assertNotSame($before['error handler'], $this->xenforoState()['error handler'], 'the handlers are handed back, so the boot can be seen to install them');

		$this->refreshApplication();

		$this->assertInstanceOf(App::class, $this->app());
		$this->assertSame($this->app(), \XF::app());
		$this->assertSame(1, $this->app()->db()->fetchOne('SELECT 1'), 'the second application works');
		$this->assertGreaterThan(0, \XF::$time, 'the request time is set');
		if ($hasReservedMemory)
		{
			$this->assertSame(32768, strlen($this->getStaticProperty(\XF::class, 'reservedMemory')));
		}
		$this->assertSame($before, $this->xenforoState());
	}

	public function test_a_boot_puts_the_environment_back_as_start_left_it()
	{
		$left = [
			'error reporting' => error_reporting(),
			'timezone' => date_default_timezone_get(),
			'locale' => setlocale(LC_ALL, '0'),
			'encoding' => mb_internal_encoding(),
		];

		// XenForo's own values, so that a boot which put back whatever it found would not pass
		$this->assertSame(E_ALL & ~E_DEPRECATED, $left['error reporting']);
		$this->assertSame('UTC', $left['timezone']);
		$this->assertSame('C', $left['locale']);
		$this->assertSame('UTF-8', $left['encoding']);

		$this->discardTheApplication();

		try
		{
			error_reporting(E_ERROR);
			date_default_timezone_set('Australia/Melbourne');
			$this->assertNotFalse(setlocale(LC_ALL, 'C.UTF-8'), 'this system has no C.UTF-8 locale to change to');
			mb_internal_encoding('ISO-8859-1');

			$this->refreshApplication();

			$this->assertSame($left, [
				'error reporting' => error_reporting(),
				'timezone' => date_default_timezone_get(),
				'locale' => setlocale(LC_ALL, '0'),
				'encoding' => mb_internal_encoding(),
			]);
		}
		finally
		{
			error_reporting($left['error reporting']);
			date_default_timezone_set($left['timezone']);
			setlocale(LC_ALL, $left['locale']);
			mb_internal_encoding($left['encoding']);
		}
	}

	public function test_a_boot_closes_no_output_buffer()
	{
		$closed = false;

		// a buffer that says when it is closed, which the default one PHPUnit opens up to 13.1
		// cannot; anything that closed PHPUnit's would have to close this one first
		ob_start(function (string $buffer, int $phase) use (&$closed)
		{
			if ($phase & PHP_OUTPUT_HANDLER_FINAL)
			{
				$closed = true;
			}

			return '';
		});

		$level = ob_get_level();

		try
		{
			$this->discardTheApplication();
			$this->refreshApplication();

			$this->assertFalse($closed, 'the boot closed an output buffer');
			$this->assertSame($level, ob_get_level());
		}
		finally
		{
			if (!$closed && ob_get_level() === $level)
			{
				ob_end_clean();
			}
		}
	}

	/**
	 * This harness hands its root to the start, because the root comes from the environment. An
	 * add-on's suite declares it as the default of $rootDir, which is where the start reads it,
	 * and PHPUnit 13.2 and later report a test that started XenForo itself as risky.
	 */
	public function test_a_suite_that_declares_its_root_is_started_from_the_declaration()
	{
		$dir = $this->createTempDirectory();

		// relative to the directory the run starts in, as an add-on's '../../../..' is
		$root = var_export(
			str_repeat('../', substr_count((string) getcwd(), '/')) . ltrim((string) realpath(\XF::getRootDirectory()), '/'),
			true
		);

		file_put_contents("$dir/ZzDeclaredRootProbe.php", <<<PHP
			<?php

			class ZzDeclaredRootProbe extends \Hampel\Testing\TestCase
			{
				protected \$rootDir = $root;

				protected \$addonsToLoad = ['None/None'];

				public function test_xenforo_was_started_from_the_declared_root()
				{
					\$this->assertSame(
						realpath(\$this->rootDir),
						\$this->getStaticProperty(\Hampel\Testing\TestCase::class, 'rootStartedBeforeTests')
					);
					\$this->assertStringStartsWith('../', \$this->rootDir);
					\$this->assertSame(1, \$this->app()->db()->fetchOne('SELECT 1'));
				}

				public function test_and_a_second_test_boots_as_well()
				{
					\$this->assertSame(['None/None'], \$this->app()->isolatedAddOnIds());
				}
			}
			PHP);

		[$output, $exitCode] = $this->runProbeInItsOwnProcess("$dir/ZzDeclaredRootProbe.php");

		$this->assertStringContainsString('OK (2 tests, 4 assertions)', $output);
		$this->assertSame(0, $exitCode);
	}

	/**
	 * A suite that is not started before its first test still boots, and on XenForo 2.3.0 its
	 * second boot replays start() without the require. PHPUnit 13.2 and later report each of those
	 * tests as risky, so both are read from a run of their own.
	 */
	public function test_a_suite_not_started_before_its_first_test_still_boots()
	{
		[$output, $exitCode] = $this->runProbeInItsOwnProcess('StartInsideATestProbe.php');

		$this->assertStringNotContainsString('Failures:', $output);
		$this->assertStringNotContainsString('Errors:', $output);

		if ($this->aStartInsideATestIsRisky())
		{
			$this->assertMatchesRegularExpression('/^Tests: 2, Assertions: \d+, Risky: 2\.$/m', $output);
			$this->assertStringContainsString('closed output buffers other than its own', $output);
			$this->assertSame(1, $exitCode, 'failOnRisky is set, so the run fails');
		}
		else
		{
			$this->assertMatchesRegularExpression('/^OK \(2 tests, \d+ assertions\)$/m', $output);
			$this->assertSame(0, $exitCode);
		}
	}

	/**
	 * In a process of its own a test has XenForo started inside it, since that is where PHPUnit
	 * calls setUpBeforeClass() there.
	 */
	public function test_a_test_in_a_process_of_its_own_still_boots()
	{
		[$output, $exitCode] = $this->runProbeInItsOwnProcess('SeparateProcessProbe.php');

		$this->assertStringNotContainsString('Failures:', $output);
		$this->assertStringNotContainsString('Errors:', $output);

		if ($this->aStartInsideATestIsRisky())
		{
			$this->assertMatchesRegularExpression('/^Tests: 2, Assertions: \d+, Risky: 2\.$/m', $output);
			$this->assertStringContainsString('closed output buffers other than its own', $output);
			$this->assertSame(1, $exitCode, 'failOnRisky is set, so the run fails');
		}
		else
		{
			$this->assertMatchesRegularExpression('/^OK \(2 tests, \d+ assertions\)$/m', $output);
			$this->assertSame(0, $exitCode);
		}
	}

	public function test_the_replay_is_for_a_utf8_without_guards_only()
	{
		$detector = new \ReflectionMethod(\Hampel\Testing\TestCase::class, 'utf8FunctionsAreGuardedIn');

		$dir = $this->createTempDirectory();

		file_put_contents("$dir/guarded.php", "<?php\nif (!function_exists('utf8_isASCII'))\n{\n\tfunction utf8_isASCII(\$str) {}\n}\n");
		file_put_contents("$dir/unguarded.php", "<?php\nfunction utf8_isASCII(\$str) {}\n");

		$this->assertTrue($detector->invoke(null, "$dir/guarded.php"));
		$this->assertFalse($detector->invoke(null, "$dir/unguarded.php"), 'a file declaring its functions bare is the one the replay is for');
		$this->assertTrue($detector->invoke(null, "$dir/missing.php"), 'a file that cannot be read is left to \XF::start() to report');
	}
}

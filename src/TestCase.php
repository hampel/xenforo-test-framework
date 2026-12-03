<?php

namespace Hampel\Testing;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Mockery\MockInterface;
use PHPUnit\Framework\TestCase as BaseTestCase;
use XF\Util\File;

abstract class TestCase extends BaseTestCase
{
	use Concerns\InteractsWithBbCode;
	use Concerns\InteractsWithCommands;
	use Concerns\InteractsWithDeprecations;
	use Concerns\InteractsWithContainer;
	use Concerns\InteractsWithDatabase;
	use Concerns\InteractsWithEntityManager;
	use Concerns\InteractsWithErrors;
	use Concerns\InteractsWithEvents;
	use Concerns\InteractsWithFilesystem;
	use Concerns\InteractsWithHttp;
	use Concerns\InteractsWithJobs;
	use Concerns\InteractsWithLanguage;
	use Concerns\InteractsWithLogger;
	use Concerns\InteractsWithMail;
	use Concerns\InteractsWithNodes;
	use Concerns\InteractsWithOptions;
	use Concerns\InteractsWithPsrLog;
	use Concerns\InteractsWithRegistry;
	use Concerns\InteractsWithRequest;
	use Concerns\InteractsWithRoutes;
	use Concerns\InteractsWithSimpleCache;
	use Concerns\InteractsWithTempFiles;
	use Concerns\InteractsWithTemplates;
	use Concerns\InteractsWithTime;
	use Concerns\InteractsWithVisitor;
	use Concerns\UsesReflection;

	/**
	 * The XenForo application instance. Null until setUp() boots one, so read it through app(),
	 * which returns the application and never null.
	 *
	 * @var App|null
	 */
	protected $app;

	/**
	 * Path to your XenForo root directory, relative to the add-on directory the tests run from.
	 *
	 * '../../../..' suits an add-on id carrying a vendor - src/addons/Vendor/AddonId. Without
	 * one - src/addons/AddonId - use '../../..'. An absolute path works too. No trailing slash.
	 *
	 * @var string
	 */
	protected $rootDir = '../../../..';

	/**
	 * The add-on ids to load, and nothing else. An id matching nothing - 'None/None' - loads no
	 * add-ons at all; an empty array loads every add-on installed on the forum.
	 *
	 * Declared here so the framework can read it. Your own tests/TestCase.php overrides it, and
	 * that is still where you set it.
	 *
	 * @var string[]
	 */
	protected $addonsToLoad = [];

	/**
	 * The callbacks that should be run after the application is created.
	 *
	 * @var array
	 */
	protected $afterApplicationCreatedCallbacks = [];

	/**
	 * The callbacks that should be run before the application is destroyed.
	 *
	 * @var array
	 */
	protected $beforeApplicationDestroyedCallbacks = [];


	/**
	 * Indicates if we have made it through the base setUp function.
	 *
	 * @var bool
	 */
	protected $setUpHasRun = false;

	/**
	 * The root \XF::start() ran against before the first test of this process, resolved. Null
	 * when it has not: the root was not a forum, or a subclass replaced setUpBeforeClass().
	 *
	 * @var string|null
	 */
	private static $rootStartedBeforeTests;

	/**
	 * What \XF::standardizeEnvironment() left when it ran before the first test, for the settings
	 * a test or PHPUnit can change afterwards.
	 *
	 * @var array{errorReporting: int, timezone: string, locale: string|false, encoding: string, pharWrapper: bool}|null
	 */
	private static $environmentStartLeft;

	/**
	 * Whether XenForo has been asked for its install lock in this process.
	 *
	 * @var bool
	 */
	private static $installLockAsked = false;

	/**
	 * Start XenForo once for the process, before PHPUnit opens the first test's output buffer.
	 *
	 * A subclass that declares its own setUpBeforeClass() calls this one first.
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void
	{
		parent::setUpBeforeClass();

		static::startXenForoBeforeTheFirstTest();
	}

	/**
	 * \XF::start(), once in a process and outside any test. It closes every output buffer that is
	 * open, and inside a test one of those is PHPUnit's own, which PHPUnit 13.2 and later report
	 * as a risky test. Every test's boot then repeats what start() does apart from that.
	 *
	 * Nothing happens when the root has no src/XF.php, so that the first test's boot reports it.
	 *
	 * @param string|null $rootDir - the XenForo root; by default the value the test class declares
	 *                               for $rootDir
	 *
	 * @return void
	 */
	protected static function startXenForoBeforeTheFirstTest($rootDir = null)
	{
		if (self::$rootStartedBeforeTests !== null)
		{
			return;
		}

		if ($rootDir === null)
		{
			$rootDir = (new \ReflectionClass(static::class))->getDefaultProperties()['rootDir'] ?? null;
		}

		if (!is_string($rootDir) || !is_file("{$rootDir}/src/XF.php"))
		{
			return;
		}

		// no buffer of a test's is open here, except when PHPUnit runs the test in a process of
		// its own: there it calls this inside the test. A buffer with a handler of its own cannot
		// be put back from a static method, so the start is left to the test's boot, which can
		foreach (ob_get_status(true) AS $buffer)
		{
			if ($buffer['name'] !== 'default output handler')
			{
				return;
			}
		}

		require_once "{$rootDir}/src/XF.php";

		$rootDir = self::realRoot($rootDir);

		self::withOutputBuffersPutBack(function () use ($rootDir)
		{
			\XF::start($rootDir);
		});

		self::$rootStartedBeforeTests = $rootDir;
		self::$environmentStartLeft = [
			'errorReporting' => error_reporting(),
			'timezone' => date_default_timezone_get(),
			'locale' => setlocale(LC_ALL, '0'),
			'encoding' => (string) mb_internal_encoding(),
			'pharWrapper' => in_array('phar', stream_get_wrappers(), true),
		];

		// the handlers start() installed belong to no test, and PHPUnit reports a test that ends
		// with fewer handlers than it began with
		self::popXenForoHandlers();
	}

	/**
	 * Boot the XenForo application this test runs against.
	 *
	 * Override it for a different boot, passing $addonsToLoad to XF::setupApp() as 'xf-addons'.
	 * A CreatesApplication trait in the consuming add-on overrides it too, since a trait method
	 * takes precedence over an inherited one.
	 *
	 * @return App
	 */
	public function createApplication()
	{
		require_once "{$this->rootDir}/src/XF.php";

		$this->startXenForo();

		return \XF::setupApp(App::class, ['xf-addons' => $this->addonsToLoad]);
	}

	/**
	 * \XF::start() - or, for the second boot in a process on a XenForo whose src/utf8.php cannot be
	 * required twice, the same steps without that require.
	 *
	 * @return void
	 */
	private function startXenForo()
	{
		if (self::$rootStartedBeforeTests !== null && self::$rootStartedBeforeTests === realpath($this->rootDir))
		{
			$this->repeatXenForoStart();
			return;
		}

		if (function_exists('utf8_isASCII') && !self::utf8FunctionsAreGuardedIn("{$this->rootDir}/src/utf8.php"))
		{
			$this->replayXenForoStart();
			return;
		}

		\XF::start(self::realRoot($this->rootDir));
	}

	/**
	 * The root XenForo is started with: absolute, with symbolic links resolved, as the __DIR__
	 * XenForo's own entry points start it with is. $rootDir is usually relative to the directory
	 * the run began in, and XenForo builds every path it uses from its root, so a relative one
	 * would point somewhere else as soon as code under test changed directory.
	 *
	 * @param string $rootDir
	 *
	 * @return string
	 */
	private static function realRoot($rootDir)
	{
		$real = realpath($rootDir);

		return $real === false ? $rootDir : $real;
	}

	/**
	 * The steps of \XF::start() apart from the require of src/utf8.php. XenForo 2.3.0 declares the
	 * functions in that file without function_exists() guards, and \XF::start() requires it on every
	 * call, so booting a second time in one process is a fatal error there; later 2.3 releases guard
	 * them. Everything else start() does can be repeated: the autoloader returns early once it is
	 * installed, the class aliases are idempotent, and the handlers and shutdown functions are the
	 * ones the first boot installed. The root and source directories are left as the first boot set
	 * them.
	 *
	 * @return void
	 */
	protected function replayXenForoStart()
	{
		\XF::$time = time();

		\XF::standardizeEnvironment();

		$this->replayXenForoStartAfterEnvironment();
	}

	/**
	 * What every test's boot does once \XF::start() has run before the first test: the steps of
	 * start() apart from the require of src/utf8.php and from standardizeEnvironment(), which
	 * would close PHPUnit's output buffer. The settings standardizeEnvironment() makes are put
	 * back as it left them instead, since PHPUnit lowers error_reporting for the length of a test
	 * and an earlier test may have changed the others - the phar stream wrapper among them.
	 *
	 * @return void
	 */
	private function repeatXenForoStart()
	{
		\XF::$time = time();

		$environment = self::$environmentStartLeft;

		error_reporting($environment['errorReporting']);
		date_default_timezone_set($environment['timezone']);
		if ($environment['locale'] !== false)
		{
			setlocale(LC_ALL, $environment['locale']);
		}
		mb_internal_encoding($environment['encoding']);

		// standardizeEnvironment() unregisters the phar stream wrapper, and a test that restored
		// it to read a phar would otherwise leave it registered for every test after it
		if (!$environment['pharWrapper'] && in_array('phar', stream_get_wrappers(), true))
		{
			stream_wrapper_unregister('phar');
		}

		$this->replayXenForoStartAfterEnvironment();
	}

	/**
	 * @return void
	 */
	private function replayXenForoStartAfterEnvironment()
	{
		\XF::startAutoloader();
		\XF::setupClassAliases();

		if (property_exists(\XF::class, 'reservedMemory'))
		{
			$this->writeStaticProperty(\XF::class, 'reservedMemory', str_repeat('x', 32768));
		}

		register_shutdown_function(['XF', 'triggerRunOnce']);

		set_error_handler(['XF', 'handlePhpError']);
		set_exception_handler(['XF', 'handleException']);
		register_shutdown_function(['XF', 'handleFatalError']);
	}

	/**
	 * Whether a utf8.php guards its function declarations with function_exists(), as XenForo 2.3.12
	 * and later do and 2.3.0 does not. A file that cannot be read is reported guarded, so that
	 * \XF::start() meets it and reports the problem itself. Read once per file in a process.
	 */
	private static function utf8FunctionsAreGuardedIn(string $file): bool
	{
		static $guarded = [];

		if (!array_key_exists($file, $guarded))
		{
			$contents = is_file($file) ? file_get_contents($file) : false;
			$guarded[$file] = ($contents === false) || str_contains($contents, 'function_exists');
		}

		return $guarded[$file];
	}

	/**
	 * Setup the test environment.
	 *
	 * @return void
	 */
	protected function setUp(): void
	{
		if (! $this->app)
		{
			$this->refreshApplication();
		}

		$this->requireAddOnIsolationApplied($this->addonsToLoad, $this->app()->isolatedAddOnIds());
		$this->requireExtensionsCanApply($this->app()->extension());

		$this->disableAutoJobRunner();

		$this->setUpTraits();

		foreach ($this->afterApplicationCreatedCallbacks AS $callback)
		{
			call_user_func($callback);
		}

		$this->setUpHasRun = true;
	}

	/**
	 * Refuse a suite that asked for add-on isolation and did not get it - $addonsToLoad set, with
	 * a CreatesApplication that does not pass it to XF::setupApp().
	 *
	 * Only the missing case is refused; a boot given a different list is allowed.
	 *
	 * @param string[] $wanted - the ids the test class asks for
	 * @param string[] $applied - the ids the application was actually given
	 *
	 * @return void
	 */
	protected function requireAddOnIsolationApplied(array $wanted, array $applied)
	{
		if (!$wanted || $applied)
		{
			return;
		}

		throw new \LogicException(
			'This suite sets $addonsToLoad to [' . implode(', ', $wanted) . '], but the '
				. 'application was booted without it, so no add-on isolation is in effect: every '
				. 'add-on installed on the forum is active, including any shipping their own '
				. 'PHPUnit and Mockery for yours to collide with.' . "\n\n"
				. 'Your tests/CreatesApplication.php does not pass the ids on. This framework boots '
				. 'the application itself, so delete that file and the "use CreatesApplication;" '
				. 'line in tests/TestCase.php.'
				. "\n\n"
				. 'If you need a boot of your own, pass the ids to it:' . "\n\n"
				. '    return \XF::setupApp(\'Hampel\Testing\App\', '
				. '[\'xf-addons\' => $this->addonsToLoad]);' . "\n\n"
				. 'See UPGRADING.md.'
		);
	}

	/**
	 * Refuse a suite whose add-on list would extend a class this run has already resolved.
	 *
	 * The mirror of the documented case where `$addonsToLoad` cannot remove an extension. A test
	 * class naming more add-ons than its siblings gets their class extensions only when it happens
	 * to run first: the resolution is cached for the whole process, and the proxy XenForo aliased
	 * to reach it is a `class_alias()` PHP cannot declare twice.
	 *
	 * Refused rather than documented alone, because what a test sees instead is XenForo's own class
	 * with the extension's methods missing - so the failure arrives inside somebody else's code,
	 * naming neither the add-on nor the list, and it moves with the order the classes ran in.
	 *
	 * Only the widening direction. Narrowing is the documented case and a test can want it, which
	 * is what `requireClassNotExtended()` is for.
	 *
	 * @param \XF\Extension $extension - the application's, which is this package's subclass unless
	 *                                   listeners are switched off in config.php
	 *
	 * @return void
	 */
	protected function requireExtensionsCanApply($extension)
	{
		if (!($extension instanceof Extension))
		{
			// enableListeners is off, so nothing here recorded what was applied to what
			return;
		}

		$cannot = $extension->extensionsThatCannotApply();

		if (!$cannot)
		{
			return;
		}

		$lines = [];

		foreach ($cannot AS $class => $extensions)
		{
			$lines[] = '    ' . $class . ' is not extended by ' . implode(', ', $extensions);
		}

		throw new \LogicException(
			'A class extension the add-ons this suite loads register cannot be applied, because the '
				. 'class was already resolved in this run under a list that did not have it:'
				. "\n\n" . implode("\n", $lines) . "\n\n"
				. 'XenForo caches that resolution for the whole process and aliases a proxy class to '
				. 'reach the extension, which PHP cannot declare twice - so the first resolution in '
				. 'a run is the one every later test gets. This test class would exercise XenForo\'s '
				. 'own class with the extension\'s methods missing, and it would pass or fail '
				. 'depending on which test class ran first.'
				. "\n\n"
				. 'Declare one $addonsToLoad for the whole suite, in tests/TestCase.php, naming every '
				. 'add-on whose class extensions or content types your tests reach - rather than a '
				. 'different list per test class. A test class that needs a different list on purpose '
				. 'can run in its own process instead, with PHPUnit\'s #[RunTestsInSeparateProcesses] '
				. 'attribute. See DOCS.md, "Unit Test Configuration".'
		);
	}

	/**
	 * Return our application instance
	 *
	 * @return App
	 */
	public function app()
	{
		if ($this->app === null)
		{
			throw new \LogicException(
				'The XenForo application has not been booted. app() is only available once setUp() '
				. 'has run - call it from a test, not from a data provider or a constructor.'
			);
		}

		return $this->app;
	}

	/**
	 * Refresh the application instance.
	 *
	 * @return void
	 */
	protected function refreshApplication()
	{
		// a boot that calls \XF::start() inside a test closes PHPUnit's output buffer; the
		// framework's own boot starts XenForo before the first test and closes nothing
		$this->app = self::withOutputBuffersPutBack(
			function ()
			{
				return $this->createApplication();
			},
			$this->phpunitOutputBuffer()
		);

		$this->askXenForoForItsInstallLock();

		// what a test logs stays out of the forum's error log unless the test asks otherwise
		$this->fakesErrors();
	}

	/**
	 * XenForo's error logger writes nothing unless it finds install-lock.php in internal-data,
	 * and from some release on it keeps the first answer for the life of the process. Asked here,
	 * before a test can point internal-data anywhere else, the answer kept is the forum's own;
	 * asked first by a test that had swapped internal-data, it would be "not installed" for
	 * every test after it.
	 *
	 * Once in a process, and the filesystem is left unbuilt if that is how it was found, so that
	 * a test which changes the adapters in the config still meets a filesystem built from them.
	 *
	 * @return void
	 */
	private function askXenForoForItsInstallLock()
	{
		if (self::$installLockAsked)
		{
			return;
		}

		self::$installLockAsked = true;

		$container = $this->app->container();
		$filesystemWasBuilt = $container->isCached('fs');

		File::installLockExists(false);

		if (!$filesystemWasBuilt)
		{
			$container->decache('fs');
		}
	}

	/**
	 * The object PHPUnit keeps its output buffer for this test in, and the level that buffer is
	 * at. From PHPUnit 13.2 the buffer has a handler that records its being closed, and the test
	 * is reported as risky however faithfully another is opened in its place; starting it again
	 * through this object is the one way to put it back.
	 *
	 * Both are private to PHPUnit, so null is the answer whenever they are not there to read: an
	 * earlier PHPUnit, which opens a plain buffer, or a later one that keeps it elsewhere.
	 *
	 * @return array{0: object, 1: int}|null
	 */
	private function phpunitOutputBuffer()
	{
		try
		{
			$buffer = (new \ReflectionProperty(BaseTestCase::class, 'outputBuffer'))->getValue($this);

			if (!is_object($buffer) || !is_callable([$buffer, 'start']))
			{
				return null;
			}

			$level = (new \ReflectionProperty($buffer, 'bufferingLevel'))->getValue($buffer);

			return is_int($level) ? [$buffer, $level] : null;
		}
		catch (\Throwable $e)
		{
			return null;
		}
	}

	/**
	 * Run something that may call \XF::start(), which closes every open output buffer, and open
	 * as many again afterwards, holding what the innermost one held.
	 *
	 * @template T
	 *
	 * @param (callable(): T) $callback
	 * @param array{0: object, 1: int}|null $phpunit - what phpunitOutputBuffer() returned, when
	 *                                                 one of the open buffers is PHPUnit's
	 *
	 * @return T
	 */
	private static function withOutputBuffersPutBack(callable $callback, $phpunit = null)
	{
		$level = ob_get_level();
		$outputBuffer = $level ? (string) ob_get_contents() : '';

		$result = $callback();

		if (ob_get_level() < $level)
		{
			while (ob_get_level() < $level)
			{
				if ($phpunit && ob_get_level() === $phpunit[1] - 1)
				{
					$phpunit[0]->start();
				}
				else
				{
					\ob_start();
				}
			}

			echo $outputBuffer;
		}

		return $result;
	}

	/**
	 * Turn off the auto job runner
	 */
	protected function disableAutoJobRunner()
	{
		$this->app['job.runTime'] = false;
	}

	/**
	 * A deadlock, or a row that changed under the test, reaches PHPUnit as a database error with a
	 * trace into the code under test and nothing naming the cause - which on a development forum
	 * shared between suites is usually another suite writing the same rows at the same time, and
	 * reads as a regression until the other process is found. PHPUnit has recorded the error by
	 * the time teardown runs and prints what it recorded, so the cause is written to the run's
	 * output beside it, on standard error, which PHPUnit does not capture.
	 *
	 * @return void
	 */
	private function noteARowLostToAnotherTransaction()
	{
		$status = $this->status();

		if (!$status->isError() || !$this->isLostToAnotherTransaction($status->message()))
		{
			return;
		}

		fwrite(STDERR, sprintf(
			"\n%s::%s: another transaction on this database held a row this test needed. On a"
			. " development forum shared between suites that is usually another add-on's suite running"
			. ' at the same time: re-run on an idle forum before reading it as a defect. See'
			. " UsesDatabaseTransactions in DOCS.md.\n",
			static::class,
			$this->name()
		));
	}

	/**
	 * @param string $message
	 *
	 * @return bool a deadlock (1213), a lock wait that timed out (1205), or a row that changed since
	 *              the transaction read it (1020, snapshot isolation)
	 */
	private function isLostToAnotherTransaction($message): bool
	{
		return (bool) preg_match('/MySQL query error \\[(1020|1205|1213)\\]/', $message);
	}

	/**
	 * Boot the testing helper traits.
	 *
	 * @return array
	 */
	protected function setUpTraits()
	{
		$uses = array_flip($this->classUsesRecursive(static::class));

		if (isset($uses[Concerns\InteractsWithEntityManager::class]))
		{
			$this->setUpEntityManager();
		}

		if (isset($uses[Concerns\InteractsWithLanguage::class]))
		{
			$this->setUpLanguage();
		}

		if (isset($uses[Concerns\InteractsWithOptions::class]))
		{
			$this->setUpOptions();
		}

		if (isset($uses[Concerns\InteractsWithRoutes::class]))
		{
			$this->setUpRoutes();
		}

		if (isset($uses[Concerns\InteractsWithTime::class]))
		{
			$this->setUpTime();
		}

		if (isset($uses[Concerns\InteractsWithVisitor::class]))
		{
			$this->setUpVisitor();
		}

		// opt-in per test class - this trait is deliberately not composed in above, because it
		// needs a real database connection and changes how the test behaves
		if (isset($uses[Concerns\UsesDatabaseTransactions::class])
			&& method_exists($this, 'setUpDatabaseTransactions')
		)
		{
			$this->setUpDatabaseTransactions();
		}

		return $uses;
	}

	/**
	 * Clean up the testing environment before the next test.
	 *
	 * @return void
	 */
	protected function tearDown(): void
	{
		$this->noteARowLostToAnotherTransaction();

		// first, and outside the check for an application, so a test that failed during boot still
		// has anything it created removed
		$this->removeTempDirectories();

		if ($this->app)
		{
			foreach ($this->beforeApplicationDestroyedCallbacks AS $callback)
			{
				call_user_func($callback);
			}

			// close the database connection to avoid connection limit issues (unless it's been mocked)
			$db = $this->app->db();
			if (!($db instanceof MockInterface))
			{
				$this->app()->db()->closeConnection();
			}

			// \XF::$runOnce is a static nothing else clears, and a closure left in it is bound to
			// the app this teardown is about to destroy. Discarded rather than triggered: running it
			// here would execute deferred work after a transaction has already rolled back.
			$this->writeStaticProperty(\XF::class, 'runOnce', []);

			// \XF::$visitor is a static too, and a visitor left in it belongs to the app being
			// destroyed. The next test's \XF::visitor() builds a fresh guest when it is empty.
			\XF::setVisitor(null);

			$this->destroyProperty(\XF::class, 'app');
		}

		// a test that skipped before the application booted has no XenForo to autoload XF\Extension
		// against, and a class that was never loaded has had nothing added to it; the false stops the
		// check itself loading it
		if (class_exists(Extension::class, false))
		{
			Extension::forgetClassExtensionsAddedByTest();
		}
		$this->restoreStaticProperties();
		$this->restoreErrorHandlers();

		$this->setUpHasRun = false;

		if (class_exists('Mockery'))
		{
			$this->addToAssertionCount(\Mockery::getContainer()->mockery_getExpectationCount());

			\Mockery::close();
		}

		if (class_exists(Carbon::class))
		{
			Carbon::setTestNow();
		}

		if (class_exists(CarbonImmutable::class))
		{
			CarbonImmutable::setTestNow();
		}

		$this->afterApplicationCreatedCallbacks = [];
		$this->beforeApplicationDestroyedCallbacks = [];
	}

	/**
	 * Register a callback to be run after the application is created.
	 *
	 * @param  callable  $callback
	 * @return void
	 */
	public function afterApplicationCreated(callable $callback)
	{
		$this->afterApplicationCreatedCallbacks[] = $callback;

		if ($this->setUpHasRun)
		{
			call_user_func($callback);
		}
	}

	/**
	 * Register a callback to be run before the application is destroyed.
	 *
	 * @param  callable  $callback
	 * @return void
	 */
	protected function beforeApplicationDestroyed(callable $callback)
	{
		$this->beforeApplicationDestroyedCallbacks[] = $callback;
	}

	/**
	 * Hand PHPUnit back its error and exception handlers.
	 *
	 * XF::start() installs its own and never removes them, so without this every test that
	 * boots XenForo is reported as risky - "test code or tested code did not remove its own
	 * error handlers" - and failOnRisky cannot be used at all.
	 *
	 * The handlers stay in place for the duration of the test, so code under test still sees
	 * XenForo's error handling as it would in production. Only the teardown differs.
	 *
	 * @return void
	 */
	protected function restoreErrorHandlers()
	{
		self::popXenForoHandlers();
	}

	/**
	 * @return void
	 */
	private static function popXenForoHandlers()
	{
		// bounded rather than while(true): a test that booted the app more than once will have
		// stacked more than one, and anything unexpected should not hang the suite
		for ($i = 0; $i < 10; $i++)
		{
			if (!self::isXenForoHandler(self::currentErrorHandler()))
			{
				break;
			}

			restore_error_handler();
		}

		for ($i = 0; $i < 10; $i++)
		{
			if (!self::isXenForoHandler(self::currentExceptionHandler()))
			{
				break;
			}

			restore_exception_handler();
		}
	}

	/**
	 * @return callable|null
	 */
	private static function currentErrorHandler()
	{
		// setting a handler returns the one it replaced, and restoring puts it straight back -
		// there is no read-only way to ask PHP what is installed
		$handler = set_error_handler(null);
		restore_error_handler();

		return $handler;
	}

	/**
	 * @return callable|null
	 */
	private static function currentExceptionHandler()
	{
		$handler = set_exception_handler(null);
		restore_exception_handler();

		return $handler;
	}

	/**
	 * @param mixed $handler
	 *
	 * @return bool
	 */
	private static function isXenForoHandler($handler)
	{
		// \XF is in the global namespace, so \XF::class is the string 'XF'
		return is_array($handler)
			&& count($handler) === 2
			&& $handler[0] === \XF::class;
	}

	public static function trace()
	{
		$cwd = getcwd();

		$e = new \Exception();
		$trace = explode("\n", $e->getTraceAsString());
		// reverse array to make steps line up chronologically
		$trace = array_reverse($trace);
		array_shift($trace); // remove {main}
		array_pop($trace); // remove call to this method
		$length = count($trace);
		$result = [];

		for ($i = 0; $i < $length; $i++)
		{
			$result[] = ($i + 1) . ')' . str_replace("{$cwd}/", '', substr($trace[$i], strpos($trace[$i], ' '))); // replace '#someNum' with '$i)', set the right ordering
		}

		return "\t" . implode("\n\t", $result);
	}
}

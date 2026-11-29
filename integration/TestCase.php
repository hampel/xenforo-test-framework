<?php

namespace Hampel\Testing\Integration;

use Hampel\Testing\TestCase as BaseTestCase;
use PHPUnit\Runner\Version;

/**
 * Base class for this package's own integration tests.
 *
 * These are not the scaffold in tests/, which consuming add-ons copy. This directory is
 * export-ignored.
 *
 * Unlike an add-on's suite, this harness lives outside any forum, so $rootDir is absolute and
 * comes from the environment:
 *
 *     XF_ROOT=/srv/www/myforum composer integration
 */
abstract class TestCase extends BaseTestCase
{
	/**
	 * Absolute path to a XenForo 2.3 root, from the environment.
	 *
	 * The suite runs on the framework's own createApplication(), so it tests that boot.
	 *
	 * @var string
	 */
	protected $rootDir;

	/**
	 * Load no add-ons at all.
	 *
	 * An empty array would load every add-on installed in the forum, and any that ship their
	 * own PHPUnit and Mockery then collide with ours. An id that matches nothing keeps every
	 * add-on's autoloading, class extensions and code event listeners out.
	 *
	 * @var array
	 */
	protected $addonsToLoad = ['None/None'];

	public static function setUpBeforeClass(): void
	{
		// $rootDir has no default to read here, so the root is handed over
		static::startXenForoBeforeTheFirstTest(getenv('XF_ROOT') ?: null);

		parent::setUpBeforeClass();
	}

	protected function setUp(): void
	{
		$root = getenv('XF_ROOT');

		if (!$root || !is_file("{$root}/src/XF.php"))
		{
			$this->markTestSkipped(
				'Set XF_ROOT to a XenForo 2.3 root to run the integration tests, '
				. 'eg XF_ROOT=/srv/www/myforum composer integration'
			);
		}

		$this->rootDir = $root;

		parent::setUp();
	}

	/**
	 * Run a probe class in a PHPUnit process of its own, on this harness's configuration.
	 *
	 * @param string $probe - a file name in Fixtures/, or an absolute path
	 * @param string[] $arguments - further PHPUnit arguments
	 * @param string|null $xfRoot - the root that run is given; by default the forum this one is on
	 *
	 * @return array{0: string, 1: int} - the output, standard error included, and the exit code
	 */
	protected function runProbeInItsOwnProcess(string $probe, array $arguments = [], ?string $xfRoot = null): array
	{
		$command = 'XF_ROOT=' . escapeshellarg($xfRoot ?? \XF::getRootDirectory())
			. ' ' . escapeshellarg(PHP_BINARY)
			. ' ' . escapeshellarg(dirname(__DIR__) . '/vendor/bin/phpunit')
			. ' -c ' . escapeshellarg(__DIR__ . '/phpunit.xml')
			. ' ' . escapeshellarg(str_starts_with($probe, '/') ? $probe : __DIR__ . '/Fixtures/' . $probe)
			// a cache of its own, so that the probe's result is not recorded as this run's
			. ' --cache-directory ' . escapeshellarg($this->createTempDirectory())
			. ' --colors=never';

		foreach ($arguments AS $argument)
		{
			$command .= ' ' . escapeshellarg($argument);
		}

		$lines = [];
		$exitCode = 1;

		exec($command . ' 2>&1', $lines, $exitCode);

		return [implode("\n", $lines), $exitCode];
	}

	/**
	 * Whether this PHPUnit reports a test that called \XF::start() as risky. From 13.2 it notices
	 * that its output buffer was closed even when another is opened in its place.
	 */
	protected function aStartInsideATestIsRisky(): bool
	{
		return version_compare(Version::id(), '13.2.0', '>=');
	}
}

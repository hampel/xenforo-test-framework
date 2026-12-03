<?php

namespace Hampel\Testing\Integration\Fixtures;

use Hampel\Testing\Concerns\UsesDatabaseTransactions;
use Hampel\Testing\Integration\TestCase;
use XF\Util\File;

/**
 * The first test of a process swaps internal-data and then asks for the real error log. XenForo
 * looks for install-lock.php there before it logs, and a release that keeps the first answer
 * would keep "not installed" for this test and for the one after it.
 *
 * Run in its own process by TemplateErrorLoggingTest, because the answer is kept for the life of
 * a process and the order is the point. Not named *Test.php, so the suite does not collect it.
 */
class InstallLockProbe extends TestCase
{
	use UsesDatabaseTransactions;

	public function test_the_real_log_is_written_after_internal_data_was_swapped()
	{
		// the first boot of a process is where XenForo is asked for its lock, and asking builds
		// the filesystem: it is left unbuilt, as a test that changes the adapters by hand expects
		// (nothing here may ask XenForo for the lock itself: that would be the asking under test)
		$this->assertFalse($this->app()->container()->isCached('fs'));

		$this->swapFs('internal-data');
		$this->assertFalse($this->app()->fs()->has('internal-data://install-lock.php'), 'the swapped internal-data has no lock');

		if (!$this->xenforoKeepsTheFirstAnswer())
		{
			// XenForo asks the swapped filesystem every time, and would log nothing
			$this->expectException(\LogicException::class);
			$this->expectExceptionMessage('install-lock.php');
		}

		$this->usesRealErrorLog();

		$this->assertSame($this->rowsTheForumWritesFromTheCommandLine(), $this->rowsWrittenByLogging('zz install lock probe one'));
	}

	public function test_and_by_the_test_after_it()
	{
		$this->usesRealErrorLog();

		$this->assertSame($this->rowsTheForumWritesFromTheCommandLine(), $this->rowsWrittenByLogging('zz install lock probe two'));
	}

	private function xenforoKeepsTheFirstAnswer(): bool
	{
		return array_key_exists(
			'installLockExists',
			(new \ReflectionMethod(File::class, 'installLockExists'))->getStaticVariables()
		);
	}

	/**
	 * XenForo 2.3.0's logger writes nothing from the command line.
	 */
	private function rowsTheForumWritesFromTheCommandLine(): int
	{
		return \XF::$versionId >= 2030170 ? 1 : 0;
	}

	private function rowsWrittenByLogging(string $message): int
	{
		$db = $this->app()->db();

		$before = (int) $db->fetchOne('SELECT COUNT(*) FROM xf_error_log');
		\XF::logError($message);

		return (int) $db->fetchOne('SELECT COUNT(*) FROM xf_error_log') - $before;
	}
}

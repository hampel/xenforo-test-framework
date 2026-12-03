<?php

namespace Hampel\Testing\Integration\Fixtures;

use Hampel\Testing\Integration\TestCase;
use League\Flysystem\Memory\MemoryAdapter;
use XF\Util\File;

/**
 * A suite whose internal-data has no install-lock.php from the start, as a forum that was never
 * installed has none: the application is handed over with an empty internal-data already mounted,
 * so that is where XenForo is first asked for its lock.
 *
 * Run in its own process by TemplateErrorLoggingTest, because XenForo keeps the answer for the
 * life of a process. Not named *Test.php, so the suite does not collect it.
 */
class InstallLockAbsentProbe extends TestCase
{
	public function createApplication()
	{
		$app = parent::createApplication();

		$config = $app->config();
		$config['fsAdapters']['internal-data'] = function ()
		{
			return new MemoryAdapter();
		};
		$app->container()->set('config', $config);
		$app->container()->decache('fs');

		return $app;
	}

	public function test_the_real_log_is_refused_where_xenforo_would_write_nothing()
	{
		$this->assertFalse(File::installLockExists(false));

		$this->expectException(\LogicException::class);
		$this->expectExceptionMessage('install-lock.php');

		$this->usesRealErrorLog();
	}

	public function test_and_the_fake_is_still_there_to_assert_on()
	{
		\XF::logError('zz install lock absent probe');

		$this->assertErrorLogged('zz install lock absent probe');
	}
}

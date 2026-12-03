<?php

namespace Hampel\Testing\Integration;

use Hampel\Testing\Concerns\UsesDatabaseTransactions;
use Hampel\Testing\Error;

/**
 * A test starts with the error fake installed, so a template error stays out of the forum's real
 * error log, and usesRealErrorLog() is how a test asks for the forum's own logger. Each half has
 * its positive beside it: that nothing was written proves little unless something was logged.
 *
 * The class runs in a transaction, so the rows the real logger writes are rolled back.
 */
class TemplateErrorLoggingTest extends TestCase
{
	use UsesDatabaseTransactions;

	public function test_a_template_error_stays_out_of_the_error_log_by_default()
	{
		$template = $this->givenATemplateThatErrors();

		$before = $this->errorLogRows();
		$html = $this->renderTemplate($template);
		$after = $this->errorLogRows();

		$this->assertSame($before, $after, 'nothing should reach xf_error_log from an ordinary test');

		// and the error is still there to assert on - the fake hides it from the forum, not from
		// the test. Without the fake getErrorFake() throws, so this half fails on any forum
		$this->assertNotEmpty($this->app()->templater()->getTemplateErrors());
		$this->assertNotSame('', $html);
		$this->assertNotEmpty(
			array_filter($this->getLoggedMessages(), function ($message)
			{
				return strpos($message, 'Template error: ') === 0;
			}),
			'the fake holds the template error'
		);
	}

	public function test_a_logged_error_stays_out_of_the_error_log_by_default()
	{
		$before = $this->errorLogRows();
		\XF::logError('zzerrorlog default probe');

		$this->assertSame($before, $this->errorLogRows());
		$this->assertErrorLogged('zzerrorlog default probe');
	}

	public function test_the_real_error_log_is_written_when_a_test_asks_for_it()
	{
		$this->usesRealErrorLog();

		$this->assertNotInstanceOf(Error::class, $this->app()->error(), 'the forum\'s own handler is back');

		// XenForo 2.3.0's logger writes nothing from the command line: it fails on the empty IP
		// address a request has there, and swallows the failure. So what a template error should
		// add is whatever the forum's own logger adds when it is handed an exception
		$forumLogsFromTheCommandLine = $this->app()->error()->logException(new \Exception('a probe of the logger'));
		$this->assertSame(
			\XF::$versionId >= 2030170,
			$forumLogsFromTheCommandLine,
			'only XenForo 2.3.0 is known to log nothing from the command line'
		);

		$template = $this->givenATemplateThatErrors();

		$before = $this->errorLogRows();
		$this->renderTemplate($template);
		$after = $this->errorLogRows();

		if (!$forumLogsFromTheCommandLine)
		{
			$this->assertSame($before, $after, 'this forum logs nothing from the command line');

			return;
		}

		$this->assertGreaterThan($before, $after, 'a template error reaches the real logger');
	}

	public function test_the_handler_put_back_is_the_one_the_container_held()
	{
		$mine = new \XF\Error($this->app());

		$this->usesRealErrorLog();
		$this->swap('error', $mine);
		$this->fakesErrors();
		$this->assertInstanceOf(Error::class, $this->app()->error());

		$this->usesRealErrorLog();

		$this->assertSame($mine, $this->app()->error());
	}

	public function test_a_fake_installed_after_the_real_log_keeps_the_rows_out_again()
	{
		$this->usesRealErrorLog();
		$fake = $this->fakesErrors();

		$before = $this->errorLogRows();
		\XF::logError('zzerrorlog after the real log');

		$this->assertSame($before, $this->errorLogRows());
		$this->assertSame($fake, $this->app()->error());
		$this->assertErrorLogged('zzerrorlog after the real log');
	}

	public function test_a_second_fake_replaces_the_first()
	{
		$first = $this->getErrorFake();
		\XF::logError('zzerrorlog logged to the first');

		$second = $this->fakesErrors();
		\XF::logError('zzerrorlog logged to the second');

		$this->assertNotSame($first, $second);
		$this->assertSame($second, $this->app()->error());
		$this->assertErrorLogged('zzerrorlog logged to the second');
		$this->assertErrorNotLogged('zzerrorlog logged to the first');
	}

	public function test_asking_for_the_fake_after_the_real_log_says_what_happened()
	{
		$this->usesRealErrorLog();

		$this->expectException(\Exception::class);
		$this->expectExceptionMessage('this test called usesRealErrorLog()');

		$this->getErrorFake();
	}

	/**
	 * XenForo logs nothing unless it finds install-lock.php in internal-data, and keeps the first
	 * answer for the life of the process, so the order is the subject: the swap comes first, in
	 * the first test of a process of its own.
	 */
	public function test_the_real_log_is_written_whichever_test_swapped_internal_data_first()
	{
		[$output, $exitCode] = $this->runProbeInItsOwnProcess('InstallLockProbe.php');

		$this->assertMatchesRegularExpression('/^OK \(2 tests, \d+ assertions\)$/m', $output);
		$this->assertSame(0, $exitCode);
	}

	public function test_the_real_log_is_refused_where_xenforo_finds_no_install_lock()
	{
		[$output, $exitCode] = $this->runProbeInItsOwnProcess('InstallLockAbsentProbe.php');

		$this->assertMatchesRegularExpression('/^OK \(2 tests, \d+ assertions\)$/m', $output);
		$this->assertSame(0, $exitCode);
	}

	/**
	 * A template of this test's own that raises a template error when rendered.
	 *
	 * This used to render a core template, on the belief that it could not render cleanly without
	 * a visitor. It renders cleanly: on a forum with no third-party template modifications it
	 * raises nothing at all, and the errors that made this test pass were other add-ons' - a
	 * modification reading a column its own entity extension declares, which isolation leaves
	 * absent. So the test asserted its own premise only on one long-lived install.
	 *
	 * @return string - the type:title to render
	 */
	private function givenATemplateThatErrors()
	{
		$title = 'zzerrorlog_' . substr(md5(uniqid('', true)), 0, 6);

		$this->createEntity('XF:Template', [
			'style_id' => 0,
			'type' => 'public',
			'title' => $title,
			// XenForo only allows a template to call a method whose name reads as an accessor
			// (XF\Util\Php::nameIndicatesReadOnly), so the identifier goes after a `get_`
			'template' => '<div>{{ $nope.get_zzerrorlog_marker() }}</div>',
			'addon_id' => '',
		]);

		return 'public:' . $title;
	}

	/**
	 * @return int
	 */
	private function errorLogRows()
	{
		return (int) $this->app()->db()->fetchOne('SELECT COUNT(*) FROM xf_error_log');
	}
}

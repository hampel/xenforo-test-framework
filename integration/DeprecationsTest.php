<?php

namespace Hampel\Testing\Integration;

use Hampel\Testing\Integration\Fixtures\DeprecatingAddOn\Code;
use Hampel\Testing\Integration\Fixtures\DeprecatingAddOn\tests\Helper;
use PHPUnit\Framework\ExpectationFailedException;

/**
 * collectDeprecations() puts a handler in front of XenForo's and charges each deprecation to the
 * code that caused it. A fixture directory stands for the add-on, with a vendor and a tests
 * directory inside it.
 */
class DeprecationsTest extends TestCase
{
	protected function addOnDirectory($addOnId)
	{
		// an id other than the probe's goes to the real lookup, which finds no such add-on
		return $addOnId === 'Probe/AddOn' ? __DIR__ . '/Fixtures/DeprecatingAddOn' : parent::addOnDirectory($addOnId);
	}

	public function test_without_the_helper_a_deprecation_is_hidden_where_xenforo_masks_it()
	{
		if (error_reporting() & E_DEPRECATED)
		{
			// XenForo 2.3.0 leaves E_DEPRECATED on, and its handler turns the same call into an error
			$this->expectException(\ErrorException::class);
			$this->expectExceptionMessage('[E_DEPRECATED]');
		}

		// the control for everything below: the same call, and where XenForo masks the level
		// nothing is seen
		$this->assertSame(0, (new Code())->own());
	}

	public function test_a_deprecation_in_the_add_ons_own_file_is_collected()
	{
		$found = $this->collectDeprecations(fn () => (new Code())->own(), 'Probe/AddOn');

		$this->assertCount(1, $found);
		$this->assertSame('Code.php', $found[0]['file']);
		$this->assertTrue($found[0]['direct']);
		$this->assertFalse($found[0]['user']);
		$this->assertStringContainsString('strlen()', $found[0]['message']);
	}

	public function test_a_null_passed_into_core_is_charged_to_the_add_on_line_that_passed_it()
	{
		$found = $this->collectDeprecations(fn () => (new Code())->nullIntoCore(), 'Probe/AddOn');

		$this->assertNotEmpty($found);

		foreach ($found AS $entry)
		{
			$this->assertSame('Code.php', $entry['file']);
			$this->assertTrue($entry['direct']);
			$this->assertStringEndsWith('Ip.php', $entry['raised_in']);
		}
	}

	public function test_a_null_passed_into_vendor_code_is_direct_and_a_defect_deeper_in_it_is_not()
	{
		$passed = $this->collectDeprecations(fn () => (new Code())->nullIntoLibrary(), 'Probe/AddOn');
		$deeper = $this->collectDeprecations(fn () => (new Code())->libraryOwnDefect(), 'Probe/AddOn');

		$this->assertCount(1, $passed);
		$this->assertTrue($passed[0]['direct']);

		$this->assertCount(1, $deeper);
		$this->assertFalse($deeper[0]['direct']);
		$this->assertSame('Code.php', $deeper[0]['file']);
	}

	public function test_a_deprecation_from_the_add_ons_tests_directory_is_not_charged()
	{
		$this->assertSame([], $this->collectDeprecations(fn () => Helper::own(), 'Probe/AddOn'));

		// and one from this test file is nobody's
		$this->assertSame([], $this->collectDeprecations(fn () => strlen(null), 'Probe/AddOn'));
	}

	public function test_a_user_deprecation_of_the_add_on_is_collected_and_the_code_runs_on()
	{
		$result = null;
		$found = $this->collectDeprecations(function () use (&$result)
		{
			$result = (new Code())->user();
		}, 'Probe/AddOn');

		$this->assertSame('ran on', $result);
		$this->assertCount(1, $found);
		$this->assertTrue($found[0]['user']);
	}

	public function test_a_user_deprecation_nobody_is_charged_with_fails_as_it_did()
	{
		$this->expectException(\ErrorException::class);
		$this->expectExceptionMessage('raised by the test');

		$this->collectDeprecations(fn () => trigger_error('raised by the test', E_USER_DEPRECATED), 'Probe/AddOn');
	}

	public function test_an_error_that_is_not_a_deprecation_still_reaches_xenforo()
	{
		$this->expectException(\ErrorException::class);
		$this->expectExceptionMessage('Undefined array key');

		$this->collectDeprecations(fn () => (new Code())->warns(), 'Probe/AddOn');
	}

	public function test_the_mask_and_the_handler_are_put_back_even_when_the_callback_throws()
	{
		$reporting = error_reporting();
		$handler = set_error_handler(null);
		restore_error_handler();

		try
		{
			$this->collectDeprecations(fn () => throw new \RuntimeException('stop'), 'Probe/AddOn');
			$this->fail('the exception should have come through');
		}
		catch (\RuntimeException $e)
		{
		}

		$after = set_error_handler(null);
		restore_error_handler();

		$this->assertSame($reporting, error_reporting());
		$this->assertSame($handler, $after);
	}

	public function test_the_assertion_fails_on_a_direct_deprecation_and_names_both_ends()
	{
		try
		{
			$this->assertNoDeprecations(fn () => (new Code())->nullIntoCore(), 'Probe/AddOn');
		}
		catch (ExpectationFailedException $e)
		{
			$reported = print_r($e->getComparisonFailure()->getActual(), true);

			$this->assertStringContainsString('Code.php:', $reported);
			$this->assertStringContainsString('Ip.php:', $reported);

			return;
		}

		$this->fail('a direct deprecation should have failed the assertion');
	}

	public function test_the_assertion_passes_on_clean_code_and_on_a_deeper_deprecation()
	{
		$this->assertNoDeprecations(fn () => (new Code())->clean(), 'Probe/AddOn');
		$this->assertNoDeprecations(fn () => (new Code())->libraryOwnDefect(), 'Probe/AddOn');
	}

	public function test_a_deprecation_of_xenforos_own_reached_through_the_add_on_is_not_direct()
	{
		// building a public router raises a deprecation inside XenForo on PHP 8.5, whoever asks
		// for the router. Where it is raised it is charged to the add-on line that asked, and it
		// is not direct, so it does not fail the assertion
		$found = $this->collectDeprecations(fn () => (new Code())->buildsRouter($this->app()), 'Probe/AddOn');

		foreach ($found AS $entry)
		{
			$this->assertFalse($entry['direct'], $entry['message'] . ' raised in ' . $entry['raised_in']);
		}

		$this->assertNoDeprecations(fn () => (new Code())->buildsRouter($this->app()), 'Probe/AddOn');
	}

	public function test_an_add_on_with_no_directory_is_refused()
	{
		$this->expectException(\LogicException::class);
		$this->expectExceptionMessage('has no directory');

		$this->collectDeprecations(fn () => null, 'ZzProbe/Missing');
	}

	public function test_naming_no_add_on_without_isolation_is_refused()
	{
		$this->expectException(\LogicException::class);
		$this->expectExceptionMessage('whose deprecations to collect');

		// this suite isolates None/None, so there is no single add-on to assume
		$this->collectDeprecations(fn () => null);
	}
}

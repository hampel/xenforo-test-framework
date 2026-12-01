<?php

namespace Hampel\Testing\Integration;

/**
 * XenForo unregisters the phar stream wrapper when it starts, and code that has to read a phar
 * restores it. Every test starts without it, as a request does, whatever an earlier test did.
 *
 * test_a_ and test_b_ are a pair: the second is what shows the first's restore did not last.
 */
class PharWrapperTest extends TestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		if (!extension_loaded('phar'))
		{
			$this->markTestSkipped('This PHP has no phar extension, so there is no wrapper to restore.');
		}
	}

	public function test_a_a_test_starts_without_the_wrapper_and_can_restore_it()
	{
		$this->assertNotContains('phar', stream_get_wrappers());

		$this->assertTrue(stream_wrapper_restore('phar'));

		$this->assertContains('phar', stream_get_wrappers());
	}

	public function test_b_the_next_test_starts_without_it_again()
	{
		$this->assertNotContains('phar', stream_get_wrappers());
	}

	/** restoring it twice in one process is what a wrapper left registered turns into a notice */
	public function test_c_it_can_be_restored_again_without_a_notice()
	{
		$this->assertTrue(stream_wrapper_restore('phar'));

		$this->assertContains('phar', stream_get_wrappers());
	}
}

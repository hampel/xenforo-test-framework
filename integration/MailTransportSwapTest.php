<?php

namespace Hampel\Testing\Integration;

use Hampel\Testing\Mail\TestTransport;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/**
 * swapMailTransport() with a transport of the test's own: one that extends TestTransport, which
 * the mail assertions can read, and one that does not.
 */
class MailTransportSwapTest extends TestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		// a queue() that misses the transport would otherwise leave a MailSend job on the forum
		$this->fakesJobs();
	}

	private function newMail()
	{
		return $this->app()->mailer()->newMail()
			->setTo('recipient@example.com', 'Recipient')
			->setContent('Test subject', '<p>Test body</p>');
	}

	/**
	 * A transport that counts what it is handed and extends TestTransport.
	 */
	private function countingTransport(): TestTransport
	{
		return new class extends TestTransport
		{
			/** @var int */
			public $handed = 0;

			protected function doSend(SentMessage $message): void
			{
				$this->handed++;

				parent::doSend($message);
			}
		};
	}

	/**
	 * A transport that has nothing to do with TestTransport.
	 */
	private function foreignTransport(): AbstractTransport
	{
		return new class extends AbstractTransport
		{
			/** @var int */
			public $handed = 0;

			protected function doSend(SentMessage $message): void
			{
				$this->handed++;
			}

			public function __toString(): string
			{
				return 'foreign://';
			}
		};
	}

	public function test_the_transport_handed_over_is_returned_and_is_the_one_in_the_container()
	{
		$transport = $this->countingTransport();

		$this->assertSame($transport, $this->swapMailTransport($transport));
		$this->assertSame($transport, $this->app()->container()['mailer.transport']);
	}

	public function test_send_reaches_the_transport_and_the_mail_assertions_read_it()
	{
		$transport = $this->swapMailTransport($this->countingTransport());

		$this->assertNoMailSent();

		$this->newMail()->send();

		$this->assertSame(1, $transport->handed);
		$this->assertMailSentTimes(1);
		$this->assertSame($transport, $this->getMailTransport());
	}

	public function test_queue_reaches_the_transport_too()
	{
		$transport = $this->swapMailTransport($this->countingTransport());

		$this->newMail()->queue();

		$this->assertSame(1, $transport->handed);
		$this->assertNoJobsQueued();
	}

	public function test_a_mailer_resolved_before_the_swap_is_rebuilt()
	{
		$this->app()->mailer();

		$transport = $this->swapMailTransport($this->countingTransport());

		$this->newMail()->queue();

		$this->assertSame(1, $transport->handed);
	}

	public function test_a_second_transport_replaces_the_first()
	{
		$first = $this->swapMailTransport($this->countingTransport());
		$this->newMail()->queue();
		$this->assertSame(1, $first->handed);

		$second = $this->swapMailTransport($this->countingTransport());
		$this->newMail()->queue();

		$this->assertSame(1, $first->handed);
		$this->assertSame(1, $second->handed);
		$this->assertMailSentTimes(1);
	}

	public function test_a_transport_swapped_in_after_the_fake_replaces_it_and_the_fake_replaces_it_back()
	{
		$fake = $this->fakesMail();
		$this->app()->mailer();

		$transport = $this->swapMailTransport($this->countingTransport());
		$this->newMail()->send();

		$this->assertSame(1, $transport->handed);
		$this->assertCount(0, $fake->getSentEmails());

		$this->app()->mailer();
		$again = $this->fakesMail();
		$this->newMail()->send();

		$this->assertSame(1, $transport->handed);
		$this->assertCount(1, $again->getSentEmails());
	}

	public function test_a_transport_that_is_not_a_test_transport_is_sent_through()
	{
		$transport = $this->swapMailTransport($this->foreignTransport());

		$this->assertNotFalse($this->newMail()->send());
		$this->newMail()->queue();

		$this->assertSame(2, $transport->handed);
	}

	public function test_the_mail_assertions_say_why_they_cannot_read_such_a_transport()
	{
		$this->swapMailTransport($this->foreignTransport());

		$this->expectException(\Exception::class);
		$this->expectExceptionMessage('a transport that extends ' . TestTransport::class);

		$this->assertNoMailSent();
	}
}

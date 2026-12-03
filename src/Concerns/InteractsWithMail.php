<?php

namespace Hampel\Testing\Concerns;

use Hampel\Testing\Mail\TestTransport;
use PHPUnit\Framework\Assert as PHPUnit;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use XF\Container;

trait InteractsWithMail
{
	/**
	 * Allow us to assert that emails were (or were not) sent as a result of executing our test code, without
	 * side-effects (ie no emails actually get sent). Mail queueing is disabled, so all mail goes via the test
	 * transport.
	 *
	 * @return TestTransport
	 */
	protected function fakesMail()
	{
		// Disable mail queueing. enableMailQueue is a config.php value, NOT an option - XenForo has
		// never had an option of that name. It is read once, where the container builds `mailer`,
		// and XF\Mail\Mailer keeps it as a plain bool. So setOption() wrote somewhere nothing reads,
		// queue() went on enqueuing a MailSend job, and the transport saw nothing at all.
		$this->setConfig('enableMailQueue', false);

		$this->swap('mailer.transport', function (Container $c)
		{
			return new TestTransport();
		});

		// XF\Mail\Mailer takes both the transport and the queue flag as constructor arguments and
		// keeps them by value, and `mailer` is its own cached container entry - so neither swap above
		// reaches a mailer that has already been resolved. That includes a second fakesMail() in the
		// same test, and any test that touched the mailer before calling this.
		$this->app()->container()->decache('mailer');

		return $this->getMailTransport();
	}

	/**
	 * Send the forum's mail through a transport of the test's own, such as a subclass of
	 * TestTransport that does something as each message is sent. Mail queueing is disabled, so
	 * queue() reaches the transport as send() does.
	 *
	 * The mail assertions read a TestTransport, so they work when the transport extends it and
	 * throw when it does not.
	 *
	 * @template T of TransportInterface
	 *
	 * @param T $transport
	 *
	 * @return T
	 */
	protected function swapMailTransport(TransportInterface $transport)
	{
		// the queue flag and the decache, for the reasons fakesMail() gives
		$this->setConfig('enableMailQueue', false);

		$this->swap('mailer.transport', $transport);

		$this->app()->container()->decache('mailer');

		return $transport;
	}

	/**
	 * @return TestTransport
	 *
	 * @throws \Exception - when the transport installed is not a TestTransport
	 */
	protected function getMailTransport()
	{
		$transport = $this->app['mailer.transport'];
		if (!($transport instanceof TestTransport))
		{
			throw new \Exception(
				'Test mailer transport not set up - call fakesMail() first, or hand'
				. ' swapMailTransport() a transport that extends ' . TestTransport::class
			);
		}
		return $transport;
	}

	/**
	 * Return an array of all sent emails
	 *
	 * @return array
	 * @throws \Exception
	 */
	protected function getSentMail()
	{
		return $this->getMailTransport()->getSentEmails();
	}

	/**
	 * Assert if mail was sent based on a truth-test callback.
	 *
	 * @param (callable(Email): mixed)|int|null $callback
	 * @return void
	 *
	 * @throws \Exception
	 */
	protected function assertMailSent($callback = null)
	{
		if (is_numeric($callback))
		{
			$this->assertMailSentTimes($callback);
			return;
		}

		$message = "The expected mail was not sent.";

		$sentMail = $this->sentMail($callback);

		PHPUnit::assertTrue(
			count($sentMail) > 0,
			$message
		);
	}

	/**
	 * Assert that email was sent a number of times.
	 *
	 * @param int $times
	 * @return void
	 *
	 * @throws \Exception
	 */
	protected function assertMailSentTimes($times = 1)
	{
		$sentMail = $this->getSentMail();

		PHPUnit::assertTrue(
			($count = count($sentMail)) === $times,
			"Mail was sent {$count} times instead of {$times} times."
		);
	}

	/**
	 * Determine if mail was not sent based on a truth-test callback.
	 *
	 * @param (callable(Email): mixed)|null $callback
	 * @return void
	 *
	 * @throws \Exception
	 */
	protected function assertMailNotSent($callback = null)
	{
		$sentMail = $this->sentMail($callback);

		PHPUnit::assertTrue(
			count($sentMail) === 0,
			"Unexpected mail was sent."
		);
	}

	/**
	 * Assert that no mail was sent.
	 *
	 * @return void
	 *
	 * @throws \Exception
	 */
	protected function assertNoMailSent()
	{
		$sentMail = $this->getSentMail();

		PHPUnit::assertEmpty($sentMail, 'Mail was sent unexpectedly.');
	}

	/**
	 * Get all of the emails matching a truth-test callback.
	 *
	 * @param (callable(Email): mixed)|null $callback
	 * @return array
	 *
	 * @throws \Exception
	 */
	private function sentMail($callback = null)
	{
		$callback = $callback ?: function ()
		{
			return true;
		};

		$sentEmail = $this->getSentMail();

		return array_filter($sentEmail, function ($mail) use ($callback)
		{
			return $callback($mail);
		});
	}
}

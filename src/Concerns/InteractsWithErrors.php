<?php

namespace Hampel\Testing\Concerns;

use Hampel\Testing\Error;
use PHPUnit\Framework\Assert as PHPUnit;
use XF\Container;
use XF\Util\File;

trait InteractsWithErrors
{
	/**
	 * What the container held under `error` before a fake went in, so that usesRealErrorLog()
	 * can put the same thing back.
	 *
	 * @var mixed
	 */
	private $forumErrorHandler;

	/**
	 * Install a fresh error fake: what the code under test logs is kept in memory for the
	 * assertions below, and nothing is written to the forum's `xf_error_log`.
	 *
	 * Every test starts with one installed, so this is only needed to start again from an empty
	 * fake part-way through a test, or after usesRealErrorLog().
	 *
	 * @return Error
	 */
	protected function fakesErrors()
	{
		if (!($this->app['error'] instanceof Error))
		{
			$this->forumErrorHandler = $this->app()->container()->getOriginal('error');
		}

		$this->swap('error', function (Container $c)
		{
			return new Error($this->app);
		});

		return $this->getErrorFake();
	}

	/**
	 * Put the forum's own error handler back for the rest of this test, so that what the code
	 * under test logs is written to `xf_error_log` as it would be on a live forum.
	 *
	 * For a test whose subject is the log itself: one that reads the rows a logged error leaves,
	 * or that asserts none were written. Run it under UsesDatabaseTransactions, or remove the
	 * rows it writes.
	 *
	 * XenForo's logger writes nothing when it finds no install-lock.php in internal-data, so
	 * this refuses there: the forum's handler would be back and the log would stay empty.
	 *
	 * @return void
	 * @throws \LogicException
	 */
	protected function usesRealErrorLog()
	{
		if (!File::installLockExists(false))
		{
			throw new \LogicException(
				'usesRealErrorLog(): XenForo writes nothing to xf_error_log unless it finds'
				. ' install-lock.php in internal-data, and it found none. A test that points'
				. ' internal-data somewhere else writes that file there first'
			);
		}

		if (!($this->app['error'] instanceof Error))
		{
			return;
		}

		$this->swap('error', $this->forumErrorHandler);
	}

	/**
	 * @return Error
	 * @throws \Exception
	 */
	protected function getErrorFake()
	{
		$manager = $this->app['error'];
		if (!($manager instanceof Error))
		{
			throw new \Exception(
				"The error fake is not installed: this test called usesRealErrorLog(). "
				. "Call fakesErrors() to install it again"
			);
		}
		return $manager;
	}

	/**
	 * Return an array of all exceptions
	 *
	 * Note that errors are stored as exceptions of type \ErrorException
	 *
	 * @return array<int, array{
	 *     exception_date: int,
	 *     exception_type: string,
	 *     message: string,
	 *     filename: string,
	 *     line: int,
	 *     trace_string: string,
	 *     request_state: string|false,
	 *     raw_exception: \Throwable,
	 * }>
	 * @throws \Exception
	 */
	protected function getExceptions()
	{
		return $this->getErrorFake()->getExceptions();
	}

	/**
	 * Return an array of all errors
	 *
	 * @return array<int, array{
	 *     exception_date: int,
	 *     exception_type: string,
	 *     message: string,
	 *     filename: string,
	 *     line: int,
	 *     trace_string: string,
	 *     request_state: string|false,
	 *     raw_exception: \Throwable,
	 * }>
	 * @throws \Exception
	 */
	protected function getErrors()
	{
		return $this->exceptionsOf(\ErrorException::class);
	}

	/**
	 * The message of everything logged, in the order it was logged.
	 *
	 * assertErrorLogged() matches a whole message and assertExceptionLogged() takes a class, so a
	 * test asking what reached the log at all had to map getExceptions() by hand. Errors are
	 * recorded as \ErrorException entries, so they are in here too.
	 *
	 * Each message carries the prefix passed to \XF::logException(), as the logged row does.
	 *
	 * @return string[]
	 *
	 * @throws \Exception
	 */
	protected function getLoggedMessages()
	{
		return array_values(array_map(function (array $exception)
		{
			return $exception['message'];
		}, $this->getExceptions()));
	}

	/**
	 * Assert that an exception of the given class was logged.
	 *
	 * @param string $class - the exception class
	 * @param int|string|(callable(array{
	 *     exception_date: int,
	 *     exception_type: string,
	 *     message: string,
	 *     filename: string,
	 *     line: int,
	 *     trace_string: string,
	 *     request_state: string|false,
	 *     raw_exception: \Throwable,
	 * }): mixed)|null $filter - a count, a string the logged message must contain, or a
	 *                                       callback given the logged entry. The message carries
	 *                                       the prefix passed to \XF::logException(), so the
	 *                                       prefix itself is a string you can match on
	 *
	 * @return void
	 *
	 * @throws \Exception
	 */
	protected function assertExceptionLogged($class, $filter = null)
	{
		if (is_numeric($filter))
		{
			$this->assertExceptionLoggedTimes($class, $filter);
			return;
		}

		$loggedExceptions = $this->loggedExceptions($class, $filter);

		PHPUnit::assertTrue(
			count($loggedExceptions) > 0,
			"The expected [{$class}] exception was not logged."
		);
	}

	/**
	 * Assert an error was logged matching the supplied message.
	 *
	 * @param string|null $message - omit to assert that any error at all was logged
	 * @return void
	 *
	 * @throws \Exception
	 */
	protected function assertErrorLogged($message = null)
	{
		$loggedErrors = $this->loggedErrors($message);

		PHPUnit::assertTrue(
			count($loggedErrors) > 0,
			"The expected error was not logged."
		);
	}

	/**
	 * Assert that an exception was logged a number of times.
	 *
	 * @param string $class
	 * @param int $times
	 * @return void
	 *
	 * @throws \Exception
	 */
	protected function assertExceptionLoggedTimes($class, $times = 1)
	{
		$loggedExceptions = $this->loggedExceptions($class);

		PHPUnit::assertTrue(
			($count = count($loggedExceptions)) === $times,
			"The expected [{$class}] exception was logged {$count} times instead of {$times} times."
		);
	}

	/**
	 * Assert that no exception of the given class was logged.
	 *
	 * Unlike assertExceptionLogged(), a count is not accepted here - there is no number of
	 * exceptions that counts as none - and one is refused rather than reaching the filter, where
	 * PHP would reject it as not callable. Use assertExceptionLoggedTimes() to assert a count.
	 *
	 * @param string $class - the exception class
	 * @param string|(callable(array{
	 *     exception_date: int,
	 *     exception_type: string,
	 *     message: string,
	 *     filename: string,
	 *     line: int,
	 *     trace_string: string,
	 *     request_state: string|false,
	 *     raw_exception: \Throwable,
	 * }): mixed)|null $filter - a string the logged message must contain, or a callback
	 *                                       given the logged entry. Narrowing the assertion this
	 *                                       way asserts that no exception of that class MATCHING
	 *                                       the filter was logged, not that none was logged at all
	 *
	 * @return void
	 *
	 * @throws \Exception
	 */
	protected function assertExceptionNotLogged($class, $filter = null)
	{
		if (is_numeric($filter))
		{
			throw new \LogicException(
				'assertExceptionNotLogged() takes no count: there is no number of exceptions that'
				. ' counts as none. To assert how many times one was logged, use'
				. ' assertExceptionLoggedTimes($class, $times); to assert none at all, pass only the'
				. ' class.'
			);
		}

		$loggedExceptions = $this->loggedExceptions($class, $filter);

		PHPUnit::assertTrue(
			count($loggedExceptions) === 0,
			"Unexpected [{$class}] exception was logged."
		);
	}

	/**
	* Determine if error matching message was not logged
	*
	* @param string|null $message - omit to assert that no error at all was logged
	* @return void
	*
	* @throws \Exception
	*/
	protected function assertErrorNotLogged($message = null)
	{
		$loggedErrors = $this->loggedErrors($message);

		PHPUnit::assertTrue(
			count($loggedErrors) === 0,
			"Unexpected error was logged."
		);
	}

	/**
	 * Assert that no exceptions were logged.
	 *
	 * @return void
	 *
	 * @throws \Exception
	 */
	protected function assertNoExceptionsLogged()
	{
		$loggedExceptions = $this->getExceptions();

		PHPUnit::assertEmpty($loggedExceptions, 'Exceptions were logged unexpectedly.');
	}

	/**
	 * Assert that no errors were logged
	 *
	 * @return void
	 *
	 * @throws \Exception
	 */
	protected function assertNoErrorsLogged()
	{
		$loggedErrors = $this->getErrors();

		PHPUnit::assertTrue(
			count($loggedErrors) === 0,
			"Unexpected error was logged."
		);
	}

	/**
	 * Assert that nothing logged contains the given text.
	 *
	 * For the assertion the others cannot express: that a credential, a token or a user's data did
	 * not reach the log, whatever else was logged. The per-message assertions need the message, and
	 * the point here is not knowing what the message would be.
	 *
	 * **Pair it with an assertion that something was logged**, or with one about the code path that
	 * logs: a run that logged nothing contains the text either, so on its own this passes without
	 * having examined anything.
	 *
	 * @param string $needle - the text that must not appear in any logged message
	 * @param string|null $message - prefixed to the failure
	 *
	 * @return void
	 *
	 * @throws \Exception
	 */
	protected function assertNothingLoggedContains($needle, $message = null)
	{
		$this->requireLogNeedle($needle);

		$found = array_values(array_filter(
			$this->getLoggedMessages(),
			function ($logged) use ($needle)
			{
				return strpos($logged, (string) $needle) !== false;
			}
		));

		$describe = 'these logged messages contain ' . var_export((string) $needle, true);

		PHPUnit::assertSame(
			[],
			$found,
			$message === null || $message === '' ? $describe : "$message - $describe"
		);
	}

	/**
	 * Refuse a needle that makes the assertion meaningless.
	 *
	 * strpos() finds an empty value at position 0 of anything, so an empty needle is contained in
	 * every message that was logged and in none that was not - the result describes whether
	 * anything was logged rather than whether the text appeared.
	 *
	 * @param mixed $needle
	 *
	 * @return void
	 */
	private function requireLogNeedle($needle)
	{
		if (is_string($needle) && $needle !== '')
		{
			return;
		}

		throw new \LogicException(
			'assertNothingLoggedContains() takes the text that must not appear in a logged message,'
			. ' and was given ' . (is_string($needle) ? 'an empty string' : get_debug_type($needle))
			. '. An empty value is found at position 0 of anything, so the assertion would report'
			. ' whether anything was logged at all rather than whether the text appeared.'
		);
	}

	/**
	 * Get all of the logged exceptions matching the given filter.
	 *
	 * @param string $class
	 * @param string|(callable(array{
	 *     exception_date: int,
	 *     exception_type: string,
	 *     message: string,
	 *     filename: string,
	 *     line: int,
	 *     trace_string: string,
	 *     request_state: string|false,
	 *     raw_exception: \Throwable,
	 * }): mixed)|null $filter
	 * @return array
	 *
	 * @throws \Exception
	 */
	private function loggedExceptions($class, $filter = null)
	{
		if (! $this->hasLoggedException($class))
		{
			return [];
		}

		if (is_string($filter))
		{
			// the common case is the house rule that every logged message starts with the add-on's
			// prefix, which reads badly as a closure
			$needle = $filter;
			$filter = function (array $logged) use ($needle)
			{
				return strpos($logged['message'], $needle) !== false;
			};
		}

		$filter = $filter ?: function ()
		{
			return true;
		};

		$loggedExceptions = $this->exceptionsOf($class);

		return array_filter($loggedExceptions, function ($exception) use ($filter)
		{
			return $filter($exception);
		});
	}

	/**
	 * Get all of the logged errors matching the supplied message.
	 *
	 * @param string|null $message - null matches every logged error
	 * @return array
	 *
	 * @throws \Exception
	 */
	private function loggedErrors($message = null)
	{
		if (! $this->hasLoggedErrors())
		{
			return [];
		}

		$loggedErrors = $this->getErrors();

		if ($message === null)
		{
			return $loggedErrors;
		}

		return array_filter($loggedErrors, function ($exception) use ($message)
		{
			return $exception['message'] === strval($message);
		});
	}

	/**
	 * Determine if the given exception has been logged.
	 *
	 * @param  string  $class
	 * @return bool
	 * @throws \Exception
	 */
	protected function hasLoggedException($class)
	{
		$exceptions = $this->exceptionsOf($class);

		return count($exceptions) > 0;
	}

	/**
	 * Determine if the given error has been logged.
	 *
	 * @return bool
	 * @throws \Exception
	 */
	protected function hasLoggedErrors()
	{
		$errors = $this->getErrors();

		return count($errors) > 0;
	}

	/**
	 * Get all of the logged exceptions for a given type.
	 *
	 * @param  string  $class
	 * @return array<int, array{
	 *     exception_date: int,
	 *     exception_type: string,
	 *     message: string,
	 *     filename: string,
	 *     line: int,
	 *     trace_string: string,
	 *     request_state: string|false,
	 *     raw_exception: \Throwable,
	 * }>
	 * @throws \Exception
	 */
	private function exceptionsOf($class)
	{
		$exceptions = $this->getExceptions();

		return array_filter($exceptions, function ($exception) use ($class)
		{
			return $exception['raw_exception'] instanceof $class;
		});
	}
}

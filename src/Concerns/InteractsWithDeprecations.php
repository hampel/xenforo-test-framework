<?php

namespace Hampel\Testing\Concerns;

use PHPUnit\Framework\Assert as PHPUnit;

trait InteractsWithDeprecations
{
	/**
	 * The deprecations an add-on's code causes while a callback runs.
	 *
	 * XenForo masks E_DEPRECATED at boot and its error handler honours the mask, so a PHP
	 * deprecation never reaches a test or the error log. This puts a handler in front of XenForo's
	 * for the one call, which PHP calls whatever the mask says, and charges each deprecation to
	 * the code that caused it: the walk starts where PHP raised it and goes up the call stack past XenForo,
	 * vendor code and this framework, and the first frame left is the one charged. A deprecation
	 * is kept only when that frame is in the add-on and outside its tests and vendor directories.
	 *
	 * **Each entry says whether the add-on's code is one call from where it was raised.** A null
	 * the add-on passes into a core function is raised in core's file, one call away, and is the
	 * add-on's to fix. A deprecation raised deeper is as likely to be XenForo's own - building a
	 * public router on PHP 8.5 raises one whoever asks for the router - so it is reported with
	 * 'direct' false, for the caller to judge.
	 *
	 * Everything else is left as it was: an error that is not a deprecation goes to the handler
	 * that was installed, as does an E_USER_DEPRECATED the add-on did not cause.
	 *
	 * @param (callable(): mixed) $callback
	 * @param string|null $addOnId - defaults to the add-on $addonsToLoad isolates, when it names one
	 *
	 * @return array<int, array{message: string, file: string, line: int, raised_in: string, raised_line: int, direct: bool, user: bool}>
	 */
	protected function collectDeprecations(callable $callback, $addOnId = null)
	{
		$addOnId = $addOnId ?: $this->soleIsolatedAddOnId('whose deprecations to collect');
		$root = rtrim($this->addOnDirectory($addOnId), '/\\');

		if (!is_dir($root))
		{
			throw new \LogicException(
				"'$addOnId' has no directory at '$root', so no deprecation could be charged to it"
				. ' and this would report none having looked at nothing. Check the id.'
			);
		}

		$root = realpath($root) . DIRECTORY_SEPARATOR;
		$skipped = $this->pathsNeverChargedWithADeprecation();
		$collected = [];

		$previous = set_error_handler(
			function ($level, $message, $file, $line) use (&$collected, &$previous, $root, $skipped)
			{
				if (!($level & (E_DEPRECATED | E_USER_DEPRECATED)))
				{
					return $previous ? $previous($level, $message, $file, $line) : false;
				}

				// where it was raised, then each call site above it. The handler's own frame
				// repeats the first, and an internal function's frame has no file
				$sites = [[$file, $line]];

				foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) AS $frame)
				{
					if (isset($frame['file']) && [$frame['file'], $frame['line'] ?? 0] !== end($sites))
					{
						$sites[] = [$frame['file'], $frame['line'] ?? 0];
					}
				}

				$passed = 0;

				foreach ($sites AS [$path, $at])
				{
					$real = realpath($path) ?: $path;
					$inAddOn = strpos($real, $root) === 0;
					$local = $inAddOn ? substr($real, strlen($root)) : '';

					$skip = !$inAddOn && array_filter($skipped, fn ($prefix) => strpos($real, $prefix) === 0);
					$skip = $skip || strpos($real, DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR) !== false;

					if ($skip)
					{
						$passed++;

						continue;
					}

					if ($inAddOn && strpos($local, 'tests' . DIRECTORY_SEPARATOR) !== 0)
					{
						$collected[] = [
							'message' => $message,
							'file' => $local,
							'line' => $at,
							'raised_in' => $file,
							'raised_line' => $line,
							'direct' => $passed <= 1,
							'user' => (bool) ($level & E_USER_DEPRECATED),
						];

						return true;
					}

					break;
				}

				// not the add-on's: a PHP deprecation stays masked, as it is outside this call,
				// and a user deprecation goes where it would have gone
				if ($level & E_USER_DEPRECATED)
				{
					return $previous ? $previous($level, $message, $file, $line) : false;
				}

				return true;
			}
		);

		try
		{
			$callback();
		}
		finally
		{
			restore_error_handler();
		}

		return $collected;
	}

	/**
	 * Assert that an add-on's code causes no deprecation while a callback runs.
	 *
	 * Fails on the deprecations collectDeprecations() marks direct. One raised deeper in XenForo
	 * does not fail this, since it is as likely to be XenForo's own.
	 *
	 * @param (callable(): mixed) $callback
	 * @param string|null $addOnId - defaults to the add-on $addonsToLoad isolates, when it names one
	 *
	 * @return void
	 */
	protected function assertNoDeprecations(callable $callback, $addOnId = null)
	{
		$direct = [];

		foreach ($this->collectDeprecations($callback, $addOnId) AS $entry)
		{
			if ($entry['direct'])
			{
				$direct[] = $entry['file'] . ':' . $entry['line'] . ' ' . $entry['message']
					. ($entry['raised_in'] === $entry['file'] ? '' : ' (raised in ' . $entry['raised_in'] . ':' . $entry['raised_line'] . ')');
			}
		}

		PHPUnit::assertSame([], array_values(array_unique($direct)), 'The add-on code caused these deprecations');
	}

	/**
	 * Where an add-on's files are.
	 *
	 * @param string $addOnId
	 *
	 * @return string
	 */
	protected function addOnDirectory($addOnId)
	{
		return \XF::getAddOnDirectory() . \XF::$DS . str_replace('/', \XF::$DS, $addOnId);
	}

	/**
	 * Code a deprecation is never charged to: XenForo outside its add-ons, and this framework.
	 * Anything under a vendor directory is passed over as well, wherever it is.
	 *
	 * @return array<int, string>
	 */
	private function pathsNeverChargedWithADeprecation()
	{
		$source = realpath(\XF::getSourceDirectory()) . DIRECTORY_SEPARATOR;
		$addOns = realpath(\XF::getAddOnDirectory()) . DIRECTORY_SEPARATOR;

		$paths = [dirname(__DIR__) . DIRECTORY_SEPARATOR];

		foreach (scandir($source) ?: [] AS $entry)
		{
			$path = $source . $entry;

			if ($entry !== '.' && $entry !== '..' && $path . DIRECTORY_SEPARATOR !== $addOns)
			{
				$paths[] = is_dir($path) ? $path . DIRECTORY_SEPARATOR : $path;
			}
		}

		return $paths;
	}
}

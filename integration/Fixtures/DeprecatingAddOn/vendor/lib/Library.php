<?php

namespace Hampel\Testing\Integration\Fixtures\DeprecatingAddOn\vendor\lib;

/**
 * Stands for code under a vendor directory, which a deprecation is never charged to.
 */
class Library
{
	public static function length($value)
	{
		return strlen($value);
	}

	public static function outer()
	{
		return self::inner();
	}

	private static function inner()
	{
		return strlen(null);
	}
}

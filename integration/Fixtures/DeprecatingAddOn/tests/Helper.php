<?php

namespace Hampel\Testing\Integration\Fixtures\DeprecatingAddOn\tests;

/**
 * Stands for the add-on's own test code, whose deprecations are not the add-on's.
 */
class Helper
{
	public static function own()
	{
		return strlen(null);
	}
}

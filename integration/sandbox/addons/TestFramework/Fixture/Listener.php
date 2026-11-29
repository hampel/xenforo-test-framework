<?php

namespace TestFramework\Fixture;

use XF\App;

/**
 * An app_setup listener, so that the add-on isolation tests have one to find excluded.
 */
class Listener
{
	public static function appSetup(App $app)
	{
	}
}

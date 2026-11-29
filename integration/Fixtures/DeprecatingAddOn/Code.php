<?php

namespace Hampel\Testing\Integration\Fixtures\DeprecatingAddOn;

use XF\Util\Ip;

/**
 * Stands for an add-on's own code, each method causing a deprecation a different way.
 */
class Code
{
	public function own()
	{
		return strlen(null);
	}

	public function nullIntoCore()
	{
		return Ip::convertIpBinaryToString(null);
	}

	public function nullIntoLibrary()
	{
		return vendor\lib\Library::length(null);
	}

	public function libraryOwnDefect()
	{
		return vendor\lib\Library::outer();
	}

	public function user()
	{
		trigger_error('an old method of the add-on', E_USER_DEPRECATED);

		return 'ran on';
	}

	public function buildsRouter($app)
	{
		$app->container()->decache('router.public');
		$app->container()->decache('router');

		return $app->router('public')->buildLink('index');
	}

	public function clean()
	{
		return strlen('fine');
	}

	public function warns()
	{
		$empty = [];

		return $empty['nope'];
	}
}

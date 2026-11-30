<?php

namespace Hampel\Testing\Concerns;

trait InteractsWithOptions
{
	private $originalOptions = [];

	protected function setUpOptions()
	{
		$this->originalOptions = $this->app()->options();

		$this->beforeApplicationDestroyed(function ()
		{
			$this->restoreOptions();
		});
	}

	/**
	 * Set an array of options key=>value pairs
	 *
	 * @param  array  $newOptions
	 * @return \ArrayObject<string, mixed> - XenForo's live options object, so it can be mutated further
	 */
	protected function setOptions(array $newOptions)
	{
		$options = $this->app()->options();

		foreach ($newOptions AS $key => $value)
		{
			$options[$key] = $value;
		}

		return $options;
	}

	/**
	 * Set a single option
	 *
	 * @param $key
	 * @param $value
	 */
	protected function setOption($key, $value)
	{
		$options = $this->app()->options();
		$options[$key] = $value;
	}

	private function restoreOptions()
	{
		$app = $this->app();
		$app['options'] = $this->originalOptions;
	}
}

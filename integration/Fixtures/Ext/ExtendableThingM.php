<?php

namespace Hampel\Testing\Integration\Fixtures\Ext;

class ExtendableThingM extends XFCP_ExtendableThingM
{
	public function describe()
	{
		return 'extended ' . parent::describe();
	}
}

<?php

namespace Hampel\Testing\Integration;

use XF\Entity\Admin;
use XF\Mvc\Reply\AbstractReply;

/**
 * A built user whose user_id is changed afterwards loses the relations it was built with, and
 * XenForo reads them from the forum instead. The helpers that use a visitor refuse to go on.
 */
class BuiltVisitorIdTest extends TestCase
{
	public function test_acting_as_a_built_user_whose_id_was_changed_is_refused()
	{
		$user = $this->buildVisitor(['user_id' => 7, 'user_state' => 'valid']);
		$user->setTrusted('user_id', 42);

		$this->expectException(\LogicException::class);
		$this->expectExceptionMessage('changed from 7 to 42 after it was built');

		$this->actingAs($user);
	}

	public function test_the_refusal_names_the_call_that_builds_the_user_with_that_id()
	{
		$user = $this->buildVisitor(['user_id' => 7, 'user_state' => 'valid']);
		$user->setTrusted('user_id', 42);

		$this->expectException(\LogicException::class);
		$this->expectExceptionMessage("actingAsMember(['user_id' => 42])");

		$this->actingAs($user);
	}

	public function test_a_dispatch_is_refused_once_the_visitor_has_another_id()
	{
		$this->actingAsMember()->setTrusted('user_id', 42);

		$this->expectException(\LogicException::class);
		$this->expectExceptionMessage('changed from 1 to 42 after it was built');

		$this->dispatch('help/terms');
	}

	public function test_an_action_called_directly_is_refused_too()
	{
		$this->actingAsAdministrator(['notice' => true])->setTrusted('user_id', 42);

		$this->expectException(\LogicException::class);
		$this->expectExceptionMessage('changed from 1 to 42 after it was built');

		$this->callAction('XF:Notice', 'save', 'admin', ['title' => 'x', 'message' => 'y']);
	}

	public function test_a_render_is_refused_too()
	{
		$this->actingAsMember()->setTrusted('user_id', 42);

		$this->expectException(\LogicException::class);
		$this->expectExceptionMessage('changed from 1 to 42 after it was built');

		$this->renderTemplate('public:login');
	}

	/**
	 * The quiet half: on the id of a real administrator nothing is null, and the built user
	 * answers for its admin permissions from the forum's own record.
	 */
	public function test_a_built_administrator_moved_to_a_real_id_is_refused_before_it_reads_the_forum()
	{
		$realAdmin = (int) $this->app()->db()->fetchOne(
			'SELECT user_id FROM xf_admin WHERE user_id <> 7 ORDER BY user_id LIMIT 1'
		);

		if (!$realAdmin)
		{
			$this->markTestSkipped('This forum has no administrator record to be mistaken for.');
		}

		$user = $this->actingAsMember(['user_id' => 7, 'is_admin' => true]);
		$this->assertNull($user->Admin);

		$user->setTrusted('user_id', $realAdmin);

		// what the refusal is for: the record is now the forum's
		$this->assertInstanceOf(Admin::class, $user->Admin);

		$this->expectException(\LogicException::class);
		$this->expectExceptionMessage("changed from 7 to $realAdmin after it was built");

		$this->dispatch('notices', 'admin');
	}

	public function test_an_id_given_when_building_is_not_refused()
	{
		$this->actingAsMember(['user_id' => 42]);

		$this->assertInstanceOf(AbstractReply::class, $this->dispatch('help/terms'));
		$this->assertNotNull(\XF::visitor()->Option);
	}

	public function test_setting_the_id_a_built_user_already_has_is_not_refused()
	{
		$user = $this->actingAsMember(['user_id' => 42]);
		$user->setTrusted('user_id', 42);

		$this->assertInstanceOf(AbstractReply::class, $this->dispatch('help/terms'));
		$this->assertNotNull($user->Option);
	}

	public function test_another_column_changed_on_a_built_user_is_not_refused()
	{
		$user = $this->actingAsMember();
		$user->setTrusted('username', 'Renamed');

		$this->assertInstanceOf(AbstractReply::class, $this->dispatch('help/terms'));
		$this->assertSame('Renamed', \XF::visitor()->username);
	}

	public function test_a_user_made_as_an_entity_keeps_setting_its_id_this_way()
	{
		$this->actingAsMember();

		$other = $this->makeEntity('XF:User', ['username' => 'Other']);
		$other->setTrusted('user_id', 42);

		$this->assertInstanceOf(AbstractReply::class, $this->dispatch('help/terms'));
		$this->assertSame(42, $other->user_id);
	}
	/**
	 * The other way to a user with an id, and the one the first reads the forum through: an
	 * unsaved entity loads a relation by its key, and a built user was given each of them.
	 */
	public function test_a_built_user_reads_nothing_from_the_forums_user_of_its_id()
	{
		$realAdmin = (int) $this->app()->db()->fetchOne(
			'SELECT user_id FROM xf_admin ORDER BY user_id LIMIT 1'
		);

		if (!$realAdmin)
		{
			$this->markTestSkipped('This forum has no administrator record to read.');
		}

		$unsaved = $this->makeEntity('XF:User', ['username' => 'Unsaved']);
		$unsaved->setTrusted('user_id', $realAdmin);

		// the control: this is the forum's own row
		$this->assertSame($realAdmin, $unsaved->Option->user_id);
		$this->assertInstanceOf(Admin::class, $unsaved->Admin);

		$built = $this->buildVisitor(['user_id' => $realAdmin, 'username' => 'Built']);

		$this->assertNotNull($built->Option);
		$this->assertNotSame($realAdmin, $built->Option->user_id);
		$this->assertNotSame($realAdmin, $built->Profile->user_id);
		$this->assertNotSame($realAdmin, $built->Privacy->user_id);
		$this->assertNotSame($realAdmin, $built->Auth->user_id);
		$this->assertNull($built->Admin);
	}
}

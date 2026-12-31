<?php

namespace Hampel\Testing\Integration;

use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use XF\Entity\User;
use XF\Repository\UserRepository;
use XF\Service\User\EmailStopService;

/**
 * mockRepository(), mockEntity() and mockService() must honour every identifier spelling XenForo
 * accepts, and mockService() must refuse one that resolves to nothing.
 */
class MockIdentifierTest extends TestCase
{
	/**
	 * The spelling that always worked. Here so the normalisation cannot be "fixed" by breaking it.
	 */
	public function test_the_canonical_short_name_still_resolves()
	{
		$this->mockRepository('XF:User', function ($mock)
		{
			$mock->expects()->getGuestUser()->andReturn('mocked');
		});

		$this->assertSame('mocked', $this->app()->repository('XF:User')->getGuestUser());
	}

	/**
	 * XF 2.3 named the class UserRepository, so this is a natural thing to write - and getRepository()
	 * trims the suffix before it looks the mock up, so before normalisation the mock sat under a key
	 * nothing consulted and the real repository ran.
	 */
	public function test_a_suffixed_short_name_reaches_the_same_mock()
	{
		$this->mockRepository('XF:UserRepository', function ($mock)
		{
			$mock->expects()->getGuestUser()->andReturn('mocked');
		});

		$this->assertSame('mocked', $this->app()->repository('XF:User')->getGuestUser());
	}

	/** Same again for a full class name, which getRepository() also accepts. */
	public function test_a_full_class_name_reaches_the_same_mock()
	{
		$this->mockRepository(UserRepository::class, function ($mock)
		{
			$mock->expects()->getGuestUser()->andReturn('mocked');
		});

		$this->assertSame('mocked', $this->app()->repository('XF:User')->getGuestUser());
	}

	/**
	 * The spelling the code under test asks with varies too. XenForo 2.3.0 looks a repository up
	 * under the suffixed name when asked for the class, so asking with one spelling alone cannot
	 * show a mock stored where nothing looks.
	 */
	#[DataProvider('repositorySpellings')]
	public function test_a_repository_mocked_by_one_spelling_answers_to_every_other($mocked, $asked)
	{
		$mock = $this->mockRepository($mocked);

		$this->assertSame($mock, $this->app()->repository($asked));
	}

	public static function repositorySpellings(): array
	{
		return self::pairs(['XF:User', 'XF:UserRepository', UserRepository::class]);
	}

	#[DataProvider('repositorySpellings')]
	public function test_a_second_repository_mock_replaces_the_first($mocked, $asked)
	{
		$first = $this->mockRepository($asked);
		$second = $this->mockRepository($mocked);

		$this->assertNotSame($first, $second);
		$this->assertSame($second, $this->app()->repository($asked));
	}

	#[DataProvider('entitySpellings')]
	public function test_an_entity_mocked_by_one_spelling_answers_to_the_other($mocked, $asked)
	{
		$mock = $this->mockEntity($mocked);

		$this->assertInstanceOf(User::class, $mock);
		$this->assertSame($mock, $this->app()->em()->create($asked));
	}

	public static function entitySpellings(): array
	{
		return self::pairs(['XF:User', User::class]);
	}

	#[DataProvider('entitySpellings')]
	public function test_a_second_entity_mock_replaces_the_first($mocked, $asked)
	{
		$first = $this->mockEntity($asked);
		$second = $this->mockEntity($mocked);

		$this->assertNotSame($first, $second);
		$this->assertSame($second, $this->app()->em()->create($asked));
	}

	public function test_an_entity_that_is_not_mocked_is_still_the_real_one()
	{
		$this->mockEntity('XF:User');

		$this->assertNotInstanceOf(MockInterface::class, $this->app()->em()->create('XF:Thread'));
	}

	/** A standalone mock needs no real entity behind it, so its name may be of no known shape. */
	public function test_a_standalone_entity_mock_may_have_a_name_that_is_no_entitys()
	{
		$mock = $this->mockEntity('foo', false);

		$this->assertSame($mock, $this->app()->em()->create('foo'));
	}

	/**
	 * Every pairing of a spelling to mock with and a spelling to ask with.
	 */
	private static function pairs(array $spellings): array
	{
		$pairs = [];
		foreach ($spellings AS $mocked)
		{
			foreach ($spellings AS $asked)
			{
				$pairs["$mocked asked for as $asked"] = [$mocked, $asked];
			}
		}

		return $pairs;
	}

	/**
	 * mockService() must resolve through the class alias map before checking the class exists: XF 2.3
	 * renamed the service to EmailStopService, so the name the short form builds does not exist on
	 * disk even though the short form is correct.
	 */
	public function test_a_service_short_name_mocks_the_class_xf_would_build()
	{
		$this->mockService('XF:User\EmailStop', function ($mock)
		{
			$mock->expects()->stop('list')->once();
		});

		$service = $this->app()->service('XF:User\EmailStop');

		$this->assertInstanceOf(EmailStopService::class, $service);

		$service->stop('list');
	}

	/**
	 * Mockery would build an untyped double for a class that does not exist, meeting every
	 * expectation.
	 */
	public function test_a_service_that_does_not_exist_is_refused()
	{
		$this->expectException(\LogicException::class);
		$this->expectExceptionMessage('Could not find service');

		$this->mockService('XF:User\NoSuchServiceExistsHere');
	}
}

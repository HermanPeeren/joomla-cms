<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  User
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\User;

use Joomla\CMS\Session\SessionManager;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserAccountService;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;
use Joomla\Tests\Unit\UnitTestCase;

/**
 * Test class for \Joomla\CMS\User\UserAccountService
 *
 * No Joomla application and no database: every dependency is passed in through the constructor.
 *
 * @package     Joomla.UnitTest
 * @subpackage  User
 * @since       __DEPLOY_VERSION__
 */
class UserAccountServiceTest extends UnitTestCase
{
    /**
     * Creates the service with the given doubles.
     *
     * @param   DatabaseInterface          $db              The database double
     * @param   ?UserFactoryInterface      $userFactory     The user factory double
     * @param   array                      $config          Global configuration values
     * @param   ?\SessionHandlerInterface  $sessionHandler  The session handler double; null means it must not be used
     *
     * @return  UserAccountService
     *
     * @since   __DEPLOY_VERSION__
     */
    private function createService(
        DatabaseInterface $db,
        ?UserFactoryInterface $userFactory = null,
        array $config = [],
        ?\SessionHandlerInterface $sessionHandler = null
    ): UserAccountService {
        return new UserAccountService(
            $db,
            $userFactory ?? $this->createStub(UserFactoryInterface::class),
            new Registry($config),
            function () use ($sessionHandler): SessionManager {
                if ($sessionHandler === null) {
                    $this->fail('The session manager must not be created in this test.');
                }

                return new SessionManager($sessionHandler);
            }
        );
    }

    /**
     * Creates a database double whose queries return the given result.
     *
     * @param   string  $method  The load method that is called, e.g. loadResult
     * @param   mixed   $result  What it returns
     *
     * @return  DatabaseInterface
     *
     * @since   __DEPLOY_VERSION__
     */
    private function createDb(string $method, $result): DatabaseInterface
    {
        $db = $this->createStub(DatabaseInterface::class);
        $db->method('createQuery')->willReturnCallback(fn () => $this->getQueryStub($db));
        $db->method('quoteName')->willReturnArgument(0);
        $db->method($method)->willReturn($result);

        return $db;
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testGetUserIdByUsernameReturnsTheId(): void
    {
        $service = $this->createService($this->createDb('loadResult', '42'));

        $this->assertSame(42, $service->getUserIdByUsername('admin'));
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testGetUserIdByUsernameReturnsZeroForAnUnknownUser(): void
    {
        $service = $this->createService($this->createDb('loadResult', null));

        $this->assertSame(0, $service->getUserIdByUsername('nobody'));
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testAddUserToGroupDoesNothingWhenTheUserIsAlreadyInTheGroup(): void
    {
        $user         = $this->createMock(User::class);
        $user->groups = [2, 8];
        $user->expects($this->never())->method('save');

        $userFactory = $this->createStub(UserFactoryInterface::class);
        $userFactory->method('loadUserById')->willReturn($user);

        $db = $this->createMock(DatabaseInterface::class);
        $db->expects($this->never())->method('createQuery');

        $this->assertSame($user, $this->createService($db, $userFactory)->addUserToGroup(5, 8));
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testAddUserToGroupThrowsForAnUnknownGroup(): void
    {
        $user         = $this->createMock(User::class);
        $user->groups = [2];
        $user->expects($this->never())->method('save');

        $userFactory = $this->createStub(UserFactoryInterface::class);
        $userFactory->method('loadUserById')->willReturn($user);

        $this->expectException(\RuntimeException::class);

        $this->createService($this->createDb('loadResult', null), $userFactory)->addUserToGroup(5, 99);
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testAddUserToGroupAddsTheGroupAndSavesTheUser(): void
    {
        $user         = $this->createMock(User::class);
        $user->groups = [2];
        $user->expects($this->once())->method('save')->willReturn(true);

        $userFactory = $this->createStub(UserFactoryInterface::class);
        $userFactory->method('loadUserById')->willReturn($user);

        $result = $this->createService($this->createDb('loadResult', 8), $userFactory)->addUserToGroup(5, 8);

        $this->assertSame([2, 8], $result->groups);
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testActivateUserUnblocksAndSavesTheUser(): void
    {
        $user        = $this->createMock(User::class);
        $user->block = 1;
        $user->expects($this->once())->method('save')->willReturn(true);

        $userFactory = $this->createMock(UserFactoryInterface::class);
        $userFactory->expects($this->once())->method('loadUserById')->with(7)->willReturn($user);

        $this->assertTrue($this->createService($this->createDb('loadResult', 7), $userFactory)->activateUser('abc'));
        $this->assertSame(0, $user->block);
        $this->assertSame('', $user->activation);
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testDestroyUserSessionsDoesNothingWithoutSessionMetadata(): void
    {
        $db = $this->createMock(DatabaseInterface::class);
        $db->expects($this->never())->method('createQuery');

        $this->assertFalse($this->createService($db, null, ['session_metadata' => 0])->destroyUserSessions(5));
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testDestroyUserSessionsKeepsTheGivenSession(): void
    {
        $handler = $this->createMock(\SessionHandlerInterface::class);
        $handler->expects($this->exactly(2))
            ->method('destroy')
            ->willReturnCallback(function (string $id): bool {
                $this->assertContains($id, ['a', 'c']);

                return true;
            });

        $service = $this->createService($this->createDb('loadColumn', ['a', 'b', 'c']), null, [], $handler);

        $this->assertTrue($service->destroyUserSessions(5, 'b'));
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function testDestroyUserSessionsDoesNotCreateTheSessionManagerWhenThereIsNothingToDestroy(): void
    {
        $service = $this->createService($this->createDb('loadColumn', ['b']));

        $this->assertFalse($service->destroyUserSessions(5, 'b'));
    }
}

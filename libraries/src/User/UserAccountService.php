<?php

/**
 * Joomla! Content Management System
 *
 * @copyright  (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\CMS\User;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Session\SessionManager;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;
use Joomla\Utilities\ArrayHelper;

\defined('_JEXEC') or die;

/**
 * Database-backed operations on user accounts: lookup by username, group membership, activation and session cleanup.
 *
 * This is the injectable replacement for the static database methods of {@see UserHelper}. All dependencies are
 * passed in through the constructor; the service is registered as a shared service in the container
 * ({@see \Joomla\CMS\Service\Provider\User}).
 *
 * Unlike the static methods, this service does not touch global request state: it does not update cached
 * User instances or the identity in the session. That remains the job of the deprecated static proxies in
 * {@see UserHelper}, and of the caller.
 *
 * @since  __DEPLOY_VERSION__
 */
final class UserAccountService
{
    /**
     * Creates the SessionManager when it is first needed.
     *
     * The SessionManager can only be created after the session has been started, so it is resolved lazily.
     *
     * @var    \Closure(): SessionManager
     * @since  __DEPLOY_VERSION__
     */
    private \Closure $sessionManagerFactory;

    /**
     * Constructor.
     *
     * @param   DatabaseInterface     $db                     The database
     * @param   UserFactoryInterface  $userFactory            The user factory
     * @param   Registry              $config                 The global configuration
     * @param   \Closure              $sessionManagerFactory  Returns the SessionManager; called only when needed
     *
     * @since   __DEPLOY_VERSION__
     */
    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly UserFactoryInterface $userFactory,
        private readonly Registry $config,
        \Closure $sessionManagerFactory
    ) {
        $this->sessionManagerFactory = $sessionManagerFactory;
    }

    /**
     * Returns the id of the user with the given username.
     *
     * @param   string  $username  The username to search on.
     *
     * @return  integer  The user id, or 0 if no such user exists.
     *
     * @since   __DEPLOY_VERSION__
     */
    public function getUserIdByUsername(string $username): int
    {
        $query = $this->db->createQuery()
            ->select($this->db->quoteName('id'))
            ->from($this->db->quoteName('#__users'))
            ->where($this->db->quoteName('username') . ' = :username')
            ->bind(':username', $username)
            ->setLimit(1);
        $this->db->setQuery($query);

        return (int) $this->db->loadResult();
    }

    /**
     * Adds a user to a group and saves the user.
     *
     * @param   integer  $userId   The id of the user.
     * @param   integer  $groupId  The id of the group.
     *
     * @return  User  The user, with its groups as they are after the change.
     *
     * @since   __DEPLOY_VERSION__
     * @throws  \RuntimeException  If the group does not exist.
     */
    public function addUserToGroup(int $userId, int $groupId): User
    {
        $user = $this->userFactory->loadUserById($userId);

        if (\in_array($groupId, $user->groups)) {
            return $user;
        }

        $query = $this->db->createQuery()
            ->select($this->db->quoteName('id'))
            ->from($this->db->quoteName('#__usergroups'))
            ->where($this->db->quoteName('id') . ' = :groupId')
            ->bind(':groupId', $groupId, ParameterType::INTEGER);
        $this->db->setQuery($query);

        if ($this->db->loadResult() === null) {
            throw new \RuntimeException('Access Usergroup Invalid');
        }

        $user->groups[$groupId] = $groupId;

        // Reindex the array for prepared statements binding
        $user->groups = array_values($user->groups);

        $user->save();

        return $user;
    }

    /**
     * Sets the groups of a user and saves the user.
     *
     * @param   integer  $userId  The id of the user.
     * @param   array    $groups  The ids of the groups to put the user in.
     *
     * @return  User  The user, with its groups as they are after the change.
     *
     * @since   __DEPLOY_VERSION__
     */
    public function setUserGroups(int $userId, array $groups): User
    {
        $user         = $this->userFactory->loadUserById($userId);
        $user->groups = ArrayHelper::toInteger($groups);

        // As in UserHelper::setUserGroups(): every group id that exists is also added with itself as key
        $query = $this->db->createQuery()
            ->select($this->db->quoteName(['id', 'title']))
            ->from($this->db->quoteName('#__usergroups'))
            ->whereIn($this->db->quoteName('id'), $user->groups);
        $this->db->setQuery($query);

        foreach ($this->db->loadObjectList() as $result) {
            $user->groups[$result->id] = $result->id;
        }

        $user->save();

        return $user;
    }

    /**
     * Activates a blocked user that has never logged in, identified by its activation string.
     *
     * @param   string  $activation  The activation string.
     *
     * @return  boolean  True on success.
     *
     * @since   __DEPLOY_VERSION__
     */
    public function activateUser(string $activation): bool
    {
        $query = $this->db->createQuery()
            ->select($this->db->quoteName('id'))
            ->from($this->db->quoteName('#__users'))
            ->where($this->db->quoteName('activation') . ' = :activation')
            ->where($this->db->quoteName('block') . ' = 1')
            ->where($this->db->quoteName('lastvisitDate') . ' IS NULL')
            ->bind(':activation', $activation);
        $this->db->setQuery($query);
        $id = (int) $this->db->loadResult();

        if (!$id) {
            Log::add(Text::_('JLIB_USER_ERROR_UNABLE_TO_FIND_USER'), Log::WARNING, 'jerror');

            return false;
        }

        $user             = $this->userFactory->loadUserById($id);
        $user->block      = 0;
        $user->activation = '';

        if (!$user->save()) {
            Log::add($user->getError(), Log::WARNING, 'jerror');

            return false;
        }

        return true;
    }

    /**
     * Destroys the active sessions of a user.
     *
     * Does nothing when session metadata is not tracked (global configuration "session_metadata").
     *
     * @param   integer      $userId         The id of the user.
     * @param   string|null  $keepSessionId  A session id to keep, normally the one of the current request.
     * @param   integer|null $clientId       Only destroy the sessions of this application client.
     *
     * @return  boolean  True when sessions were destroyed.
     *
     * @since   __DEPLOY_VERSION__
     */
    public function destroyUserSessions(int $userId, ?string $keepSessionId = null, ?int $clientId = null): bool
    {
        if (!$this->config->get('session_metadata', true)) {
            return false;
        }

        try {
            $query = $this->db->createQuery()
                ->select($this->db->quoteName('session_id'))
                ->from($this->db->quoteName('#__session'))
                ->where($this->db->quoteName('userid') . ' = :userid')
                ->bind(':userid', $userId, ParameterType::INTEGER);

            if ($clientId !== null) {
                $query->where($this->db->quoteName('client_id') . ' = :client_id')
                    ->bind(':client_id', $clientId, ParameterType::INTEGER);
            }

            $this->db->setQuery($query);
            $sessionIds = $this->db->loadColumn();
        } catch (ExecutionFailureException) {
            return false;
        }

        // Convert PostgreSQL Session IDs into strings (see GitHub #33822)
        foreach ($sessionIds as &$sessionId) {
            if (\is_resource($sessionId) && get_resource_type($sessionId) === 'stream') {
                $sessionId = stream_get_contents($sessionId);
            }
        }

        unset($sessionId);

        if ($keepSessionId !== null) {
            $sessionIds = array_diff($sessionIds, [$keepSessionId]);
        }

        if (empty($sessionIds)) {
            return false;
        }

        ($this->sessionManagerFactory)()->destroySessions($sessionIds);

        try {
            $this->db->setQuery(
                $this->db->createQuery()
                    ->delete($this->db->quoteName('#__session'))
                    ->whereIn($this->db->quoteName('session_id'), $sessionIds, ParameterType::LARGE_OBJECT)
            );
            $this->db->execute();
        } catch (ExecutionFailureException) {
            // No issue, let things go
        }

        return true;
    }
}

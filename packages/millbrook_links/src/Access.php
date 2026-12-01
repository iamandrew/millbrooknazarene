<?php

namespace Concrete\Package\MillbrookLinks;

use Concrete\Core\User\Group\Group;
use Concrete\Core\User\User;

class Access
{
    public const GROUP_NAME = 'Link Managers';

    public static function group(): ?Group
    {
        return Group::getByName(self::GROUP_NAME);
    }

    public static function canManage(?User $user = null): bool
    {
        $user = $user ?: new User();
        if (!$user->isRegistered()) {
            return false;
        }

        if ($user->isSuperUser()) {
            return true;
        }

        $administrators = Group::getByID(ADMIN_GROUP_ID);
        if ($administrators && $user->inGroup($administrators)) {
            return true;
        }

        $managers = self::group();

        return $managers && $user->inGroup($managers);
    }
}

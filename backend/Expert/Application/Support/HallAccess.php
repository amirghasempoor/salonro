<?php

namespace Expert\Application\Support;

use App\Enums\Roles;
use App\Models\Expert;
use App\Models\Hall;

/**
 * Who may run a hall: its owner, or a platform admin, who may act on any hall
 * as if it were theirs. Every "is this the owner?" check goes through here, so
 * the admin gets the owner's powers and nothing more: the other conditions a
 * policy adds (the discount belongs to the hall, the expert is a member, the
 * owner is not deactivating herself) still apply.
 */
final class HallAccess
{
    public static function isAdmin(Expert $expert): bool
    {
        return $expert->hasRole(Roles::Admin->value);
    }

    public static function managesHall(Expert $expert, Hall $hall): bool
    {
        return $expert->id === $hall->owner_id || self::isAdmin($expert);
    }

    /**
     * The owner, an admin, or any member of the hall.
     */
    public static function canEnterHall(Expert $expert, Hall $hall): bool
    {
        return self::managesHall($expert, $hall)
            || $hall->experts()->where('experts.id', $expert->id)->exists();
    }
}

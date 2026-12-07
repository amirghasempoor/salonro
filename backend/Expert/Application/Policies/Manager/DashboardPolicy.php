<?php

namespace Expert\Application\Policies\Manager;

use App\Models\Expert;
use App\Models\Hall;
use Expert\Application\Support\HallAccess;

class DashboardPolicy
{
    /**
     * The hall's reports and customers are the owner's alone; staff see only
     * their own reservations elsewhere.
     */
    public function view(Expert $expert, Hall $hall): bool
    {
        return HallAccess::managesHall($expert, $hall);
    }
}

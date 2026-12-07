<?php

namespace Expert\Application\Policies\Manager;

use App\Models\Expert;
use App\Models\Hall;
use Expert\Application\Support\HallAccess;

class HallPolicy
{
    public function view(Expert $expert, Hall $hall): bool
    {
        return HallAccess::canEnterHall($expert, $hall);
    }

    public function update(Expert $expert, Hall $hall): bool
    {
        return HallAccess::managesHall($expert, $hall);
    }

    public function delete(Expert $expert, Hall $hall): bool
    {
        return HallAccess::managesHall($expert, $hall);
    }
}

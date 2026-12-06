<?php

namespace Expert\Application\Policies\Manager;

use App\Models\Expert;
use App\Models\Hall;
use App\Models\HallService;
use Expert\Application\Support\HallAccess;

class HallServicePolicy
{
    public function view(Expert $expert, Hall $hall): bool
    {
        return HallAccess::managesHall($expert, $hall);
    }

    public function store(Expert $expert, Hall $hall): bool
    {
        return HallAccess::managesHall($expert, $hall);
    }

    public function show(Expert $expert, HallService $hallService): bool
    {
        return HallAccess::managesHall($expert, $hallService->hall);
    }

    public function update(Expert $expert, HallService $hallService): bool
    {
        return HallAccess::managesHall($expert, $hallService->hall);
    }

    public function delete(Expert $expert, HallService $hallService): bool
    {
        return HallAccess::managesHall($expert, $hallService->hall);
    }
}

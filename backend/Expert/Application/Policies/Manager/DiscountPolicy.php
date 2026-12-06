<?php

namespace Expert\Application\Policies\Manager;

use App\Models\Discount;
use App\Models\Expert;
use App\Models\Hall;
use Expert\Application\Support\HallAccess;

class DiscountPolicy
{
    /**
     * Hall-level abilities (list, create): the hall's owning manager only.
     */
    public function forHall(Expert $expert, Hall $hall): bool
    {
        return HallAccess::managesHall($expert, $hall);
    }

    /**
     * Discount-level abilities: the hall's owner, and the discount must actually
     * belong to that hall (so a manager can't reach another hall's discount
     * through their own hall id).
     */
    public function forDiscount(Expert $expert, Hall $hall, Discount $discount): bool
    {
        return HallAccess::managesHall($expert, $hall) && $discount->hall_id === $hall->id;
    }
}

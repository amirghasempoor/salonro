<?php

namespace Expert\Application\Policies\Manager;

use App\Models\Expert;
use App\Models\Hall;
use App\Models\JobOffer;
use App\Models\JobOfferApplication;
use Expert\Application\Support\HallAccess;

class JobOfferPolicy
{
    public function forHall(Expert $manager, Hall $hall): bool
    {
        return HallAccess::managesHall($manager, $hall);
    }

    public function forJobOffer(Expert $manager, JobOffer $jobOffer): bool
    {
        return HallAccess::managesHall($manager, $jobOffer->hall);
    }

    public function forApplication(Expert $manager, JobOfferApplication $application): bool
    {
        return HallAccess::managesHall($manager, $application->jobOffer->hall);
    }
}

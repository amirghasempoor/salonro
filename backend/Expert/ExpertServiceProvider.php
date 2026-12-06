<?php

namespace Expert;

use Expert\Application\Console\Commands\CompletePastReservations;
use Expert\Application\Console\Commands\GrantAdmin;
use Expert\Application\Persistence\EloquentExpertHallRepository;
use Expert\Application\Persistence\Manager\EloquentJobOfferApplicationRepository;
use Expert\Application\Persistence\Reservation\EloquentReservationRepository;
use Expert\Application\Policies\Manager\DashboardPolicy;
use Expert\Application\Policies\Manager\DiscountPolicy;
use Expert\Application\Policies\Manager\HallPolicy;
use Expert\Application\Policies\Manager\HallServicePolicy;
use Expert\Application\Policies\Manager\JobOfferPolicy;
use Expert\Application\Policies\Manager\StaffPolicy;
use Expert\Application\Policies\MyServicePolicy;
use Expert\Application\Policies\ReservationPolicy;
use Expert\Domain\Repositories\ExpertHallRepositoryInterface;
use Expert\Domain\Repositories\Manager\JobOfferApplicationRepositoryInterface;
use Expert\Domain\Repositories\Reservation\ReservationRepositoryInterface;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class ExpertServiceProvider extends ServiceProvider
{
    /**
     * Interface-to-implementation bindings resolved by the container.
     *
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        ExpertHallRepositoryInterface::class => EloquentExpertHallRepository::class,
        JobOfferApplicationRepositoryInterface::class => EloquentJobOfferApplicationRepository::class,
        ReservationRepositoryInterface::class => EloquentReservationRepository::class,
    ];

    /**
     * Gate abilities are registered explicitly by name (not via Gate::policy(), which
     * binds a single class to a whole model) so each capability's policy can own a
     * distinct, prefixed slice of abilities without colliding with another
     * capability's abilities for the same underlying model.
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([CompletePastReservations::class, GrantAdmin::class]);

            $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
                $schedule->command('reservations:complete-past')->everyFiveMinutes()->withoutOverlapping();
            });
        }

        Gate::define('hall.view', [HallPolicy::class, 'view']);
        Gate::define('hall.update', [HallPolicy::class, 'update']);
        Gate::define('hall.delete', [HallPolicy::class, 'delete']);

        Gate::define('hallService.view', [HallServicePolicy::class, 'view']);
        Gate::define('hallService.store', [HallServicePolicy::class, 'store']);
        Gate::define('hallService.show', [HallServicePolicy::class, 'show']);
        Gate::define('hallService.update', [HallServicePolicy::class, 'update']);
        Gate::define('hallService.delete', [HallServicePolicy::class, 'delete']);

        Gate::define('myService.show', [MyServicePolicy::class, 'show']);
        Gate::define('myService.update', [MyServicePolicy::class, 'update']);
        Gate::define('myService.delete', [MyServicePolicy::class, 'delete']);

        Gate::define('staff.view', [StaffPolicy::class, 'view']);
        Gate::define('staff.store', [StaffPolicy::class, 'store']);
        Gate::define('staff.show', [StaffPolicy::class, 'show']);
        Gate::define('staff.toggleActivation', [StaffPolicy::class, 'toggleActivation']);
        Gate::define('staff.delete', [StaffPolicy::class, 'delete']);

        Gate::define('dashboard.view', [DashboardPolicy::class, 'view']);

        Gate::define('discount.view', [DiscountPolicy::class, 'forHall']);
        Gate::define('discount.store', [DiscountPolicy::class, 'forHall']);
        Gate::define('discount.show', [DiscountPolicy::class, 'forDiscount']);
        Gate::define('discount.update', [DiscountPolicy::class, 'forDiscount']);
        Gate::define('discount.delete', [DiscountPolicy::class, 'forDiscount']);

        Gate::define('reservation.view', [ReservationPolicy::class, 'forHall']);
        Gate::define('reservation.store', [ReservationPolicy::class, 'forHall']);
        Gate::define('reservation.experts', [ReservationPolicy::class, 'forHallOwner']);
        Gate::define('reservation.show', [ReservationPolicy::class, 'forReservationHall']);
        Gate::define('reservation.update', [ReservationPolicy::class, 'forReservation']);
        Gate::define('reservation.delete', [ReservationPolicy::class, 'forReservation']);

        Gate::define('jobOffer.view', [JobOfferPolicy::class, 'forHall']);
        Gate::define('jobOffer.store', [JobOfferPolicy::class, 'forHall']);
        Gate::define('jobOffer.show', [JobOfferPolicy::class, 'forJobOffer']);
        Gate::define('jobOffer.update', [JobOfferPolicy::class, 'forJobOffer']);
        Gate::define('jobOffer.delete', [JobOfferPolicy::class, 'forJobOffer']);
        Gate::define('jobOffer.applications', [JobOfferPolicy::class, 'forJobOffer']);
        Gate::define('jobOffer.acceptApplication', [JobOfferPolicy::class, 'forApplication']);
        Gate::define('jobOffer.rejectApplication', [JobOfferPolicy::class, 'forApplication']);
    }
}

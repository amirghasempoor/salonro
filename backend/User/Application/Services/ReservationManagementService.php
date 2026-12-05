<?php

namespace User\Application\Services;

use App\Models\Expert;
use App\Models\Hall;
use App\Models\Reservation;
use App\Models\User;
use App\Models\WorkingHour;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Shared\Facades\DataTable\DataTableFacade;
use Shared\Services\ReservationCancellation;
use Shared\Services\StaffSchedule;
use Throwable;
use User\Domain\Repositories\HallRepositoryInterface;

class ReservationManagementService
{
    public function __construct(
        private readonly HallRepositoryInterface $hallRepository,
        private readonly ReservationCancellation $cancellation,
        private readonly StaffSchedule $schedule,
    ) {}

    public function index(Request $request, User $user): array
    {
        $query = Reservation::query()->where('user_id', '=', $user->id);

        return DataTableFacade::run(
            $query,
            $request,
            allowedFilters: ['*'],
            allowedRelations: ['services:id,sub_cat_name'],
            allowedSortings: ['*'],
            allowedSelects: [
                'id', 'hall_name', 'state_name', 'start_time', 'finish_time',
            ]
        );
    }

    /**
     * @throws Throwable
     */
    public function destroy(Reservation $reservation): void
    {
        $this->cancellation->execute($reservation);
    }

    /**
     * Staff at the hall who provide at least one of the requested services —
     * so a customer booking can see who they're able to choose from, what
     * each of them charges, and how long it'll take.
     *
     * @param  list<int>  $serviceIds
     * @return list<array{id: int, first_name: string, last_name: string, avatar: ?string, services: list<array{id: int, sub_cat_name: string, price: mixed, duration: mixed}>}>
     */
    public function staff(Hall $hall, array $serviceIds): array
    {
        $hallEntity = $this->hallRepository->find($hall->id);

        return array_map(
            fn (array $member) => [
                'id' => $member['id'],
                'first_name' => $member['first_name'],
                'last_name' => $member['last_name'],
                'avatar' => $member['avatar'],
                'services' => array_values(array_filter(
                    $member['services'],
                    fn (array $service) => in_array($service['id'], $serviceIds),
                )),
            ],
            $hallEntity->staffOffering($serviceIds),
        );
    }

    /**
     * The working hours a staff member has at this hall, so the customer can
     * pick a slot the expert is actually available for.
     *
     * @return Collection<int, WorkingHour>
     */
    public function staffWorkingHours(Hall $hall, Expert $expert): Collection
    {
        return $expert->workingHoursAtHall($hall->id)->get(['day', 'from', 'to']);
    }

    /**
     * The staff member's free slots in the requested period, at this hall:
     * their recurring working hours there, minus any slot they're already
     * booked for — at this hall or any other, since a double-booked expert
     * isn't available anywhere.
     *
     * @return list<array{start_time: string, finish_time: string}>
     */
    public function staffSchedule(Request $request): array
    {
        return $this->schedule->freeSlots(
            Expert::query()->findOrFail($request->expert_id),
            (int) $request->hall_id,
            Carbon::parse($request->from_date),
            Carbon::parse($request->to_date),
        );
    }
}

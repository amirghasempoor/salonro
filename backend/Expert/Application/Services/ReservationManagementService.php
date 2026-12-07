<?php

namespace Expert\Application\Services;

use App\Models\Expert;
use App\Models\ExpertHall;
use App\Models\ExpertService;
use App\Models\HallService;
use Expert\Application\Support\HallAccess;
use App\Models\Hall;
use App\Models\Reservation;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Shared\Facades\DataTable\DataTableFacade;
use Shared\Services\ReservationCancellation;
use Shared\Services\StaffSchedule;
use Throwable;

class ReservationManagementService
{
    public function __construct(
        private readonly ReservationCancellation $cancellation,
        private readonly StaffSchedule $schedule,
    ) {}

    /**
     * The hall's owner sees every reservation in it; any other staff member
     * sees only their own.
     */
    public function index(Request $request, Hall $hall, Expert $expert): array
    {
        $query = Reservation::query()->with('services')->where('hall_id', '=', $hall->id);

        if (! HallAccess::managesHall($expert, $hall)) {
            $query->where('expert_id', '=', $expert->id);
        }

        return DataTableFacade::run(
            $query,
            $request,
            allowedFilters: ['*'],
            allowedSortings: ['*'],
            allowedSelects: [
                'id', 'hall_id', 'expert_id', 'state_id', 'user_name', 'state_name', 'expert_name', 'start_time', 'finish_time',
                'total_price', 'discount_id', 'discount_amount',
            ]
        );
    }

    /**
     * Active staff of the hall (owner included) who can be booked for a service:
     * the hall offers it and the expert has priced it with a duration.
     *
     * @return list<array{id: int, name: string, price: int, duration: int}>
     */
    public function bookableExperts(Hall $hall, int $serviceId): array
    {
        $offered = HallService::query()
            ->where('hall_id', $hall->id)->where('service_id', $serviceId)->where('is_active', true)
            ->exists();

        if (! $offered) {
            return [];
        }

        return ExpertService::query()
            ->where('serviceable_type', ExpertHall::class)
            ->whereIn('serviceable_id', ExpertHall::query()
                ->where('hall_id', $hall->id)->where('is_active', true)->select('id'))
            ->where('service_id', $serviceId)
            ->whereNotNull('price')->whereNotNull('duration')
            ->with('serviceable.expert')
            ->get()
            ->map(fn (ExpertService $es) => [
                'id' => $es->serviceable->expert_id,
                'name' => $es->serviceable->expert->full_name,
                'price' => (int) $es->price,
                'duration' => (int) $es->duration,
            ])
            ->values()
            ->all();
    }

    /**
     * The expert's free slots at this hall in the period. When a service is
     * given, the expert's duration for it comes back too, so the front end can
     * keep only the windows long enough for it.
     *
     * @return array{duration: int|null, slots: list<array{start_time: string, finish_time: string}>}
     */
    public function freeSlots(Hall $hall, Expert $expert, Request $request): array
    {
        $duration = null;

        if ($request->filled('service_id')) {
            $duration = ExpertService::query()
                ->where('serviceable_type', ExpertHall::class)
                ->whereIn('serviceable_id', ExpertHall::query()
                    ->where('hall_id', $hall->id)->where('expert_id', $expert->id)->select('id'))
                ->where('service_id', $request->integer('service_id'))
                ->value('duration');
        }

        return [
            'duration' => $duration === null ? null : (int) $duration,
            'slots' => $this->schedule->freeSlots(
                $expert,
                $hall->id,
                Carbon::parse($request->from_date),
                Carbon::parse($request->to_date),
            ),
        ];
    }

    /**
     * @throws Throwable
     */
    public function destroy(Reservation $reservation): void
    {
        $this->cancellation->execute($reservation);
    }
}

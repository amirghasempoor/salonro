<?php

namespace Shared\Reports;

use App\Enums\ReservationStates;
use App\Models\ExpertHall;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read-only figures for one hall. A booking belongs to a period by its start
 * time. "Completed" means state Done: the scheduler turns a reserved booking
 * into Done once its finish time passes. Revenue is the sum of total_price,
 * which is already net of the discount.
 *
 * Periods are [from, to) in the app timezone.
 */
class HallReport
{
    private const int TOP = 5;

    /**
     * @return array<string, mixed>
     */
    public function summary(int $hallId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = $this->rows($hallId, $from, $to);
        $completed = $rows->where('state_id', ReservationStates::Done->value);
        $cancelled = $rows->where('state_id', ReservationStates::Cancel->value);

        $revenue = (int) round($completed->sum('total_price'));
        $customerIds = $completed->pluck('user_id')->unique()->values();
        $newCustomers = $this->firstVisitsIn($hallId, $customerIds, $from);

        $upcoming = DB::table('reservations')
            ->where('hall_id', $hallId)
            ->where('state_id', ReservationStates::Reserve->value)
            ->where('start_time', '>', now())
            ->selectRaw('count(*) as bookings, coalesce(sum(total_price), 0) as value')
            ->first();

        return [
            'period' => $this->period($from, $to),
            'completed' => $completed->count(),
            'revenue' => $revenue,
            'discount_given' => (int) round($completed->sum('discount_amount')),
            'average_ticket' => $completed->isEmpty() ? 0 : (int) round($revenue / $completed->count()),
            'cancelled' => $cancelled->count(),
            'cancellation_rate' => $rows->isEmpty() ? 0.0 : round($cancelled->count() / $rows->count(), 4),
            'customers' => $customerIds->count(),
            'new_customers' => $newCustomers,
            'returning_customers' => $customerIds->count() - $newCustomers,
            'upcoming' => [
                'bookings' => (int) $upcoming->bookings,
                'expected_value' => (int) round((float) $upcoming->value),
            ],
            'active_staff' => ExpertHall::query()->where('hall_id', $hallId)->where('is_active', true)->count(),
            'top_services' => array_slice($this->services($hallId, $from, $to), 0, self::TOP),
            'top_experts' => array_slice($this->experts($hallId, $from, $to), 0, self::TOP),
        ];
    }

    /**
     * One entry per Jalali bucket in the period, empty buckets included.
     *
     * @return list<array{label: string, start: string, end: string, completed: int, cancelled: int, revenue: int, discount: int}>
     */
    public function timeline(int $hallId, CarbonImmutable $from, CarbonImmutable $to, string $group): array
    {
        $buckets = JalaliBuckets::make($from, $to, $group);
        $totals = array_fill(0, count($buckets), ['completed' => 0, 'cancelled' => 0, 'revenue' => 0.0, 'discount' => 0.0]);

        foreach ($this->rows($hallId, $from, $to) as $row) {
            $index = JalaliBuckets::indexOf($buckets, $row->start);

            if ($index === null) {
                continue;
            }

            if ($row->state_id === ReservationStates::Done->value) {
                $totals[$index]['completed']++;
                $totals[$index]['revenue'] += $row->total_price;
                $totals[$index]['discount'] += $row->discount_amount;
            } elseif ($row->state_id === ReservationStates::Cancel->value) {
                $totals[$index]['cancelled']++;
            }
        }

        return array_map(fn (array $bucket, array $total) => [
            'label' => $bucket['label'],
            'start' => $bucket['start']->toDateString(),
            'end' => $bucket['end']->subSecond()->toDateString(),
            'completed' => $total['completed'],
            'cancelled' => $total['cancelled'],
            'revenue' => (int) round($total['revenue']),
            'discount' => (int) round($total['discount']),
        ], $buckets, $totals);
    }

    /**
     * Per expert who had a booking in the period, highest revenue first.
     *
     * @return list<array{expert_id: int, name: string, bookings: int, completed: int, cancelled: int, revenue: int, booked_hours: float, customers: int}>
     */
    public function experts(int $hallId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->rows($hallId, $from, $to)
            ->groupBy('expert_id')
            ->map(function (Collection $rows, int $expertId) {
                $completed = $rows->where('state_id', ReservationStates::Done->value);

                return [
                    'expert_id' => $expertId,
                    'name' => $rows->sortByDesc('start')->first()->expert_name,
                    'bookings' => $rows->count(),
                    'completed' => $completed->count(),
                    'cancelled' => $rows->where('state_id', ReservationStates::Cancel->value)->count(),
                    'revenue' => (int) round($completed->sum('total_price')),
                    'booked_hours' => round($completed->sum(fn ($row) => $row->start->diffInMinutes($row->finish)) / 60, 2),
                    'customers' => $completed->pluck('user_id')->unique()->count(),
                ];
            })
            ->sortByDesc('revenue')
            ->values()
            ->all();
    }

    /**
     * Per service sold on completed bookings in the period, highest revenue
     * first. Revenue here is the line price, before any booking discount.
     *
     * @return list<array{service_id: int, name: string, times_booked: int, revenue: int, average_duration: float}>
     */
    public function services(int $hallId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return DB::table('reservation_services')
            ->join('reservations', 'reservations.id', '=', 'reservation_services.reservation_id')
            ->where('reservations.hall_id', $hallId)
            ->where('reservations.state_id', ReservationStates::Done->value)
            ->where('reservations.start_time', '>=', $from)
            ->where('reservations.start_time', '<', $to)
            ->get([
                'reservation_services.service_id',
                'reservation_services.service_name',
                'reservation_services.price',
                'reservation_services.duration',
                'reservations.start_time',
            ])
            ->groupBy('service_id')
            ->map(fn (Collection $lines, int $serviceId) => [
                'service_id' => $serviceId,
                // The name it was last sold under; a service renamed since keeps its history.
                'name' => $lines->sortByDesc('start_time')->first()->service_name,
                'times_booked' => $lines->count(),
                'revenue' => (int) round($lines->sum('price')),
                'average_duration' => round((float) $lines->avg('duration'), 1),
            ])
            ->sortByDesc('revenue')
            ->values()
            ->all();
    }

    /**
     * Everyone who has booked at the hall, one row each, for the DataTable.
     * Numeric columns are cast so DataTable filters on them work on sqlite too.
     */
    public function customersQuery(int $hallId): EloquentBuilder
    {
        $done = ReservationStates::Done->value;
        $cancel = ReservationStates::Cancel->value;
        $reserve = ReservationStates::Reserve->value;

        $perCustomer = DB::table('reservations')
            ->join('users', 'users.id', '=', 'reservations.user_id')
            ->where('reservations.hall_id', $hallId)
            ->groupBy('reservations.user_id', 'users.first_name', 'users.last_name', 'users.phone_number')
            ->selectRaw(
                'reservations.user_id as id, users.first_name, users.last_name, users.phone_number, '
                .'cast(sum(case when reservations.state_id = ? then 1 else 0 end) as integer) as visits, '
                .'cast(sum(case when reservations.state_id = ? then 1 else 0 end) as integer) as cancellations, '
                .'cast(sum(case when reservations.state_id = ? then reservations.total_price else 0 end) as real) as total_spent, '
                .'min(case when reservations.state_id = ? then reservations.start_time end) as first_visit, '
                .'max(case when reservations.state_id = ? then reservations.start_time end) as last_visit, '
                .'min(case when reservations.state_id = ? and reservations.start_time > ? then reservations.start_time end) as next_upcoming',
                [$done, $cancel, $done, $done, $done, $reserve, now()],
            );

        // An Eloquent builder: DataTable filters look at the model to tell relations from columns.
        return User::query()->fromSub($perCustomer, 'customers')->orderByDesc('total_spent')->orderBy('id');
    }

    /**
     * A customer's totals and bookings at this hall, newest first; null when
     * they have never booked here.
     *
     * @return array<string, mixed>|null
     */
    public function customerHistory(int $hallId, int $userId): ?array
    {
        $reservations = Reservation::query()
            ->where('hall_id', $hallId)
            ->where('user_id', $userId)
            ->orderByDesc('start_time')
            ->orderByDesc('id')
            ->get();

        if ($reservations->isEmpty()) {
            return null;
        }

        // The names the services were booked under, as stored on each line.
        $serviceNames = DB::table('reservation_services')
            ->whereIn('reservation_id', $reservations->modelKeys())
            ->orderBy('id')
            ->get(['reservation_id', 'service_name'])
            ->groupBy('reservation_id');

        $completed = $reservations->where('state_id', ReservationStates::Done->value);

        return [
            'customer' => $this->customersQuery($hallId)->where('id', $userId)->toBase()->first(),
            'totals' => [
                'visits' => $completed->count(),
                'cancellations' => $reservations->where('state_id', ReservationStates::Cancel->value)->count(),
                'total_spent' => (int) round($completed->sum('total_price')),
                'discount_received' => (int) round($completed->sum('discount_amount')),
            ],
            'reservations' => $reservations->map(fn (Reservation $reservation) => [
                'id' => $reservation->id,
                'expert_id' => $reservation->expert_id,
                'expert_name' => $reservation->expert_name,
                'state_id' => $reservation->state_id,
                'state_name' => $reservation->state_name,
                'start_time' => $reservation->start_time->toDateTimeString(),
                'finish_time' => $reservation->finish_time->toDateTimeString(),
                'total_price' => (int) round($reservation->total_price),
                'discount_amount' => (int) $reservation->discount_amount,
                'services' => ($serviceNames[$reservation->id] ?? collect())->pluck('service_name')->values(),
            ])->values(),
        ];
    }

    /**
     * The hall's bookings that start in the period, with parsed times.
     *
     * @return Collection<int, object>
     */
    private function rows(int $hallId, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return DB::table('reservations')
            ->where('hall_id', $hallId)
            ->where('start_time', '>=', $from)
            ->where('start_time', '<', $to)
            ->get(['user_id', 'expert_id', 'expert_name', 'state_id', 'total_price', 'discount_amount', 'start_time', 'finish_time'])
            ->map(function (object $row) {
                $row->state_id = (int) $row->state_id;
                $row->user_id = (int) $row->user_id;
                $row->expert_id = (int) $row->expert_id;
                $row->total_price = (float) $row->total_price;
                $row->discount_amount = (float) $row->discount_amount;
                $row->start = CarbonImmutable::parse($row->start_time);
                $row->finish = CarbonImmutable::parse($row->finish_time);

                return $row;
            });
    }

    /**
     * How many of these customers had their first completed visit at the hall
     * inside the period (on or after $from).
     *
     * @param  Collection<int, int>  $userIds
     */
    private function firstVisitsIn(int $hallId, Collection $userIds, CarbonImmutable $from): int
    {
        if ($userIds->isEmpty()) {
            return 0;
        }

        $returning = DB::table('reservations')
            ->where('hall_id', $hallId)
            ->where('state_id', ReservationStates::Done->value)
            ->where('start_time', '<', $from)
            ->whereIn('user_id', $userIds)
            ->distinct()
            ->count('user_id');

        return $userIds->count() - $returning;
    }

    /**
     * @return array{from: string, to: string, from_jalali: string, to_jalali: string}
     */
    private function period(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $last = $to->subSecond();

        return [
            'from' => $from->toDateString(),
            'to' => $last->toDateString(),
            'from_jalali' => JalaliBuckets::jalaliDate($from),
            'to_jalali' => JalaliBuckets::jalaliDate($last),
        ];
    }
}

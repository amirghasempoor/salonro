<?php

namespace Shared\Reports;

use App\Enums\ReservationStates;
use App\Models\Expert;
use App\Models\Hall;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Figures across every hall, for the platform admin. Same rules as HallReport:
 * a booking belongs to a period by its start time, "completed" is state Done,
 * revenue is total_price (net of discounts). Periods are [from, to).
 */
class PlatformReport
{
    /**
     * @return array<string, mixed>
     */
    public function overview(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $halls = $this->hallRanking($from, $to);

        return [
            'period' => [
                'from' => $from->toDateString(),
                'to' => $to->subSecond()->toDateString(),
                'from_jalali' => JalaliBuckets::jalaliDate($from),
                'to_jalali' => JalaliBuckets::jalaliDate($to->subSecond()),
            ],
            'halls' => [
                'total' => Hall::query()->count(),
                'active' => Hall::query()->where('is_active', true)->count(),
                'created' => Hall::query()->whereBetween('created_at', [$from, $to->subSecond()])->count(),
            ],
            'experts' => [
                'total' => Expert::query()->count(),
                'created' => Expert::query()->whereBetween('created_at', [$from, $to->subSecond()])->count(),
            ],
            'customers' => [
                'total' => User::query()->count(),
                'created' => User::query()->whereBetween('created_at', [$from, $to->subSecond()])->count(),
            ],
            'completed' => array_sum(array_column($halls, 'completed')),
            'cancelled' => array_sum(array_column($halls, 'cancelled')),
            'revenue' => array_sum(array_column($halls, 'revenue')),
            'discount_given' => array_sum(array_column($halls, 'discount_given')),
            'halls_by_revenue' => $halls,
        ];
    }

    /**
     * Every hall with a booking in the period, highest revenue first.
     *
     * @return list<array{hall_id: int, name: string, completed: int, cancelled: int, revenue: int, discount_given: int}>
     */
    private function hallRanking(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $done = ReservationStates::Done->value;
        $cancel = ReservationStates::Cancel->value;

        return DB::table('reservations')
            ->join('halls', 'halls.id', '=', 'reservations.hall_id')
            ->where('reservations.start_time', '>=', $from)
            ->where('reservations.start_time', '<', $to)
            ->groupBy('reservations.hall_id', 'halls.name')
            ->selectRaw(
                'reservations.hall_id, halls.name, '
                .'sum(case when reservations.state_id = ? then 1 else 0 end) as completed, '
                .'sum(case when reservations.state_id = ? then 1 else 0 end) as cancelled, '
                .'sum(case when reservations.state_id = ? then reservations.total_price else 0 end) as revenue, '
                .'sum(case when reservations.state_id = ? then reservations.discount_amount else 0 end) as discount_given',
                [$done, $cancel, $done, $done],
            )
            ->get()
            ->map(fn (object $row) => [
                'hall_id' => (int) $row->hall_id,
                'name' => $row->name,
                'completed' => (int) $row->completed,
                'cancelled' => (int) $row->cancelled,
                'revenue' => (int) round((float) $row->revenue),
                'discount_given' => (int) round((float) $row->discount_given),
            ])
            ->sortBy([['revenue', 'desc'], ['hall_id', 'asc']])
            ->values()
            ->all();
    }
}

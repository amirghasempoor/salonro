<?php

namespace Shared\Services;

use App\Enums\ReservationStates;
use App\Models\Expert;
use App\Models\Reservation;
use App\Models\WorkingHour;
use DateTimeInterface;

/**
 * An expert's free slots at a hall: the recurring working hours there minus
 * every live booking they have, at this hall or any other, since a
 * double-booked expert is unavailable everywhere.
 */
class StaffSchedule
{
    /**
     * @return list<array{start_time: string, finish_time: string}>
     */
    public function freeSlots(Expert $expert, int $hallId, DateTimeInterface $from, DateTimeInterface $to): array
    {
        $workingHours = $expert->workingHoursAtHall($hallId)
            ->get(['day', 'from', 'to'])
            ->map(fn (WorkingHour $window) => [
                'day' => $window->day,
                'from' => $window->from,
                'to' => $window->to,
            ])
            ->all();

        $busySlots = Reservation::query()
            ->where('expert_id', '=', $expert->id)
            ->where('state_id', '!=', ReservationStates::Cancel->value)
            ->where('start_time', '<', $to)
            ->where('finish_time', '>', $from)
            ->get(['start_time', 'finish_time'])
            ->map(fn (Reservation $reservation) => [
                'start' => $reservation->start_time,
                'finish' => $reservation->finish_time,
            ])
            ->all();

        return array_map(
            fn (array $slot) => [
                'start_time' => $slot['start']->format('Y-m-d H:i:s'),
                'finish_time' => $slot['finish']->format('Y-m-d H:i:s'),
            ],
            (new StaffAvailability($workingHours))->freeSlots($from, $to, $busySlots),
        );
    }
}

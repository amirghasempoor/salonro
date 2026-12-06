<?php

namespace Expert\Application\Console\Commands;

use App\Enums\ReservationStates;
use App\Models\Reservation;
use Illuminate\Console\Command;

/**
 * A booking that is still reserved after its finish time has happened: mark it
 * done. Cancelled bookings are never touched, and running it again is harmless.
 */
class CompletePastReservations extends Command
{
    protected $signature = 'reservations:complete-past';

    protected $description = 'Mark reserved bookings whose finish time has passed as done';

    public function handle(): int
    {
        $count = Reservation::query()
            ->where('state_id', ReservationStates::Reserve->value)
            ->where('finish_time', '<', now())
            ->update([
                'state_id' => ReservationStates::Done->value,
                'state_name' => ReservationStates::Done->label(),
                'updated_at' => now(),
            ]);

        $this->info("Marked {$count} reservation(s) as done.");

        return self::SUCCESS;
    }
}

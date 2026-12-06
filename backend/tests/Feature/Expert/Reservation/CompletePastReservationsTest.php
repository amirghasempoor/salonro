<?php

use App\Enums\ReservationStates;
use App\Models\Reservation;

beforeEach(function () {
    seedReservationStates();
});

function reservationAt(ReservationStates $state, string $start, string $finish): Reservation
{
    return Reservation::factory()->create([
        'state_id' => $state->value,
        'state_name' => $state->label(),
        'start_time' => $start,
        'finish_time' => $finish,
    ]);
}

test('a reserved booking whose finish time has passed becomes done', function () {
    $past = reservationAt(ReservationStates::Reserve, now()->subHours(3), now()->subHours(2));

    $this->artisan('reservations:complete-past')->assertSuccessful();

    $past->refresh();
    expect($past->state_id)->toBe(ReservationStates::Done->value)
        ->and($past->state_name)->toBe(ReservationStates::Done->label());
});

test('future, ongoing, cancelled and already done bookings are untouched', function () {
    $future = reservationAt(ReservationStates::Reserve, now()->addHour(), now()->addHours(2));
    $ongoing = reservationAt(ReservationStates::Reserve, now()->subMinutes(30), now()->addMinutes(30));
    $cancelled = reservationAt(ReservationStates::Cancel, now()->subHours(3), now()->subHours(2));
    $done = reservationAt(ReservationStates::Done, now()->subDays(2), now()->subDays(2)->addHour());
    $doneUpdatedAt = $done->updated_at;

    $this->travel(1)->minutes();
    $this->artisan('reservations:complete-past')->assertSuccessful();

    expect($future->fresh()->state_id)->toBe(ReservationStates::Reserve->value)
        ->and($ongoing->fresh()->state_id)->toBe(ReservationStates::Reserve->value)
        ->and($cancelled->fresh()->state_id)->toBe(ReservationStates::Cancel->value)
        ->and($done->fresh()->state_id)->toBe(ReservationStates::Done->value)
        ->and($done->fresh()->updated_at->equalTo($doneUpdatedAt))->toBeTrue();
});

test('running it twice is harmless', function () {
    $past = reservationAt(ReservationStates::Reserve, now()->subHours(3), now()->subHours(2));

    $this->artisan('reservations:complete-past')->expectsOutputToContain('1 reservation')->assertSuccessful();
    $this->artisan('reservations:complete-past')->expectsOutputToContain('0 reservation')->assertSuccessful();

    expect($past->fresh()->state_id)->toBe(ReservationStates::Done->value);
});

test('the command is scheduled every five minutes', function () {
    $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
        ->first(fn ($event) => str_contains($event->command ?? '', 'reservations:complete-past'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('*/5 * * * *');
});

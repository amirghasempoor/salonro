<?php

use App\Enums\ReservationStates;
use App\Models\Expert;
use App\Models\ExpertHall;
use App\Models\ExpertService;
use App\Models\Hall;
use App\Models\HallService;
use App\Models\Reservation;
use App\Models\Service;
use App\Models\WorkingHour;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    seedReservationStates();

    $this->hall = Hall::factory()->create();
    $this->owner = Expert::query()->find($this->hall->owner_id);
    $this->service = Service::factory()->create();
    HallService::factory()->create(['hall_id' => $this->hall->id, 'service_id' => $this->service->id]);

    $this->staff = Expert::factory()->create();
    $this->membership = ExpertHall::factory()->create(['expert_id' => $this->staff->id, 'hall_id' => $this->hall->id]);

    // Working every day 09:00-17:00 at this hall.
    foreach (['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'] as $day) {
        fake()->unique(true);
        WorkingHour::factory()->create([
            'hourable_id' => $this->membership->id,
            'hourable_type' => ExpertHall::class,
            'day' => $day,
            'from' => '09:00:00',
            'to' => '17:00:00',
        ]);
    }

    ExpertService::factory()->create([
        'serviceable_type' => ExpertHall::class,
        'serviceable_id' => $this->membership->id,
        'service_id' => $this->service->id,
        'price' => 100000,
        'duration' => 45,
    ]);

    $this->day = now()->addDays(3)->toDateString();
    $this->url = fn (array $query = [], ?Expert $expert = null) => route(
        'expert.reservation.freeSlots',
        [$this->hall->id, ($expert ?? $this->staff)->id] + $query,
    );
    $this->query = ['from_date' => $this->day.' 00:00:00', 'to_date' => $this->day.' 23:59:59'];
});

test('manager sees the staff member working window as free when nothing is booked', function () {
    Sanctum::actingAs($this->owner, ['*'], 'expert');

    $response = $this->getJson(($this->url)($this->query + ['service_id' => $this->service->id]))->assertOk();

    expect($response->json('data.duration'))->toBe(45);
    expect($response->json('data.slots'))->toBe([
        ['start_time' => $this->day.' 09:00:00', 'finish_time' => $this->day.' 17:00:00'],
    ]);
});

test('an existing booking splits the free window', function () {
    Reservation::factory()->create([
        'hall_id' => $this->hall->id,
        'expert_id' => $this->staff->id,
        'state_id' => ReservationStates::Reserve->value,
        'start_time' => $this->day.' 11:00:00',
        'finish_time' => $this->day.' 12:00:00',
    ]);
    Sanctum::actingAs($this->owner, ['*'], 'expert');

    $slots = $this->getJson(($this->url)($this->query))->assertOk()->json('data.slots');

    expect($slots)->toBe([
        ['start_time' => $this->day.' 09:00:00', 'finish_time' => $this->day.' 11:00:00'],
        ['start_time' => $this->day.' 12:00:00', 'finish_time' => $this->day.' 17:00:00'],
    ]);
});

test('a cancelled booking does not block the window', function () {
    Reservation::factory()->create([
        'hall_id' => $this->hall->id,
        'expert_id' => $this->staff->id,
        'state_id' => ReservationStates::Cancel->value,
        'start_time' => $this->day.' 11:00:00',
        'finish_time' => $this->day.' 12:00:00',
    ]);
    Sanctum::actingAs($this->owner, ['*'], 'expert');

    expect($this->getJson(($this->url)($this->query))->json('data.slots'))->toHaveCount(1);
});

test('duration is null without a service', function () {
    Sanctum::actingAs($this->owner, ['*'], 'expert');

    expect($this->getJson(($this->url)($this->query))->assertOk()->json('data.duration'))->toBeNull();
});

test('only the hall owner can read free slots', function () {
    Sanctum::actingAs($this->staff, ['*'], 'expert');

    $this->getJson(($this->url)($this->query))->assertForbidden();
});

test('an expert outside the hall or deactivated is refused', function () {
    $outsider = Expert::factory()->create();
    $inactive = Expert::factory()->create();
    ExpertHall::factory()->create(['expert_id' => $inactive->id, 'hall_id' => $this->hall->id, 'is_active' => false]);
    Sanctum::actingAs($this->owner, ['*'], 'expert');

    foreach ([$outsider, $inactive] as $expert) {
        $this->getJson(($this->url)($this->query, $expert))->assertStatus(422)->assertJsonValidationErrors('expert');
    }
});

test('the period is validated and capped', function () {
    Sanctum::actingAs($this->owner, ['*'], 'expert');

    $this->getJson(($this->url)([]))->assertStatus(422)->assertJsonValidationErrors(['from_date', 'to_date']);
    $this->getJson(($this->url)(['from_date' => $this->day, 'to_date' => now()->addDays(2)->toDateString()]))
        ->assertStatus(422)->assertJsonValidationErrors('to_date');
    $this->getJson(($this->url)(['from_date' => $this->day, 'to_date' => now()->addDays(80)->toDateString()]))
        ->assertStatus(422)->assertJsonValidationErrors('to_date');
});

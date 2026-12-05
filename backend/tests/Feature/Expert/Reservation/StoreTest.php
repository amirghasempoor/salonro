<?php

use App\Enums\ReservationStates;
use App\Models\Discount;
use App\Models\Expert;
use App\Models\ExpertHall;
use App\Models\ExpertService;
use App\Models\Hall;
use App\Models\HallService;
use App\Models\Reservation;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    seedReservationStates();

    $this->hall = Hall::factory()->create();
    $this->owner = Expert::query()->find($this->hall->owner_id);
    $this->service = Service::factory()->create();

    HallService::factory()->create([
        'hall_id' => $this->hall->id,
        'service_id' => $this->service->id,
    ]);

    $this->expertHall = ExpertHall::factory()->create([
        'expert_id' => $this->owner->id,
        'hall_id' => $this->hall->id,
    ]);
    seedFullWeekWorkingHours($this->expertHall);

    ExpertService::factory()->create([
        'serviceable_type' => ExpertHall::class,
        'serviceable_id' => $this->expertHall->id,
        'service_id' => $this->service->id,
        'price' => 200000,
        'duration' => 60,
    ]);

    $this->payload = [
        'phone_number' => '09120000000',
        'first_name' => 'Ali',
        'last_name' => 'Ahmadi',
        'services' => [['service_id' => $this->service->id]],
        'start_time' => now()->addDay()->toDateTimeString(),
        'finish_time' => now()->addDay()->addHour()->toDateTimeString(),
    ];
});

test('expert should be authenticated to store a reservation', function () {
    $this->postJson(route('expert.reservation.store', [$this->hall->id]), $this->payload)->assertUnauthorized();
});

test('expert should be authenticated with guard expert', function () {
    $expert = Expert::factory()->create();
    Sanctum::actingAs($expert, ['*'], 'user');
    $this->postJson(route('expert.reservation.store', [$this->hall->id]), $this->payload)->assertUnauthorized();
});

test('expert without access to the hall is forbidden', function () {
    $stranger = Expert::factory()->create();
    Sanctum::actingAs($stranger, ['*'], 'expert');
    $this->postJson(route('expert.reservation.store', [$this->hall->id]), $this->payload)->assertForbidden();
});

test('store validates the required fields', function () {
    Sanctum::actingAs($this->owner, ['*'], 'expert');

    $this->postJson(route('expert.reservation.store', [$this->hall->id]), [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['phone_number', 'first_name', 'last_name', 'services', 'start_time', 'finish_time']);
});

test('store rejects a service not offered by the hall', function () {
    $foreignService = Service::factory()->create();

    Sanctum::actingAs($this->owner, ['*'], 'expert');

    $response = $this->postJson(route('expert.reservation.store', [$this->hall->id]), [
        ...$this->payload,
        'services' => [['service_id' => $foreignService->id]],
    ]);

    $response->assertStatus(422);
    $this->assertDatabaseCount('reservations', 0);
});

test('hall owner can store a reservation priced from hall services', function () {
    Sanctum::actingAs($this->owner, ['*'], 'expert');

    $response = $this->postJson(route('expert.reservation.store', [$this->hall->id]), $this->payload);

    $response->assertOk();
    $response->assertExactJson(['message' => __('messages.successful')]);

    $this->assertDatabaseHas('users', [
        'phone_number' => '09120000000',
        'first_name' => 'Ali',
        'last_name' => 'Ahmadi',
    ]);

    $this->assertDatabaseHas('reservations', [
        'hall_id' => $this->hall->id,
        'expert_id' => $this->owner->id,
        'user_name' => 'Ali Ahmadi',
        'state_id' => ReservationStates::Reserve->value,
        'total_price' => 200000,
        'discount_amount' => 0,
        'discount_id' => null,
    ]);

    $this->assertDatabaseHas('reservation_services', [
        'service_id' => $this->service->id,
        'service_name' => $this->service->sub_cat_name,
        'price' => 200000,
        'duration' => 60,
    ]);
});

test('store auto-applies the best matching discount to the server total', function () {
    Discount::factory()->holiday()->percentage(10)->create([
        'hall_id' => $this->hall->id,
        'starts_at' => now()->subDays(2)->toDateString(),
        'ends_at' => now()->addDays(2)->toDateString(),
    ]);

    Sanctum::actingAs($this->owner, ['*'], 'expert');

    $response = $this->postJson(route('expert.reservation.store', [$this->hall->id]), $this->payload);

    $response->assertOk();

    $this->assertDatabaseHas('reservations', [
        'hall_id' => $this->hall->id,
        'discount_amount' => 20000,
        'total_price' => 180000,
    ]);
});

test('store rejects a finish time that is not after the start time', function () {
    Sanctum::actingAs($this->owner, ['*'], 'expert');

    $response = $this->postJson(route('expert.reservation.store', [$this->hall->id]), [
        ...$this->payload,
        'finish_time' => $this->payload['start_time'],
    ]);

    $response->assertStatus(422)->assertJsonValidationErrors(['finish_time']);
    $this->assertDatabaseCount('reservations', 0);
});

test('store rejects a time outside the expert working hours', function () {
    $this->expertHall->workingHours()->delete();

    Sanctum::actingAs($this->owner, ['*'], 'expert');

    $response = $this->postJson(route('expert.reservation.store', [$this->hall->id]), $this->payload);

    $response->assertStatus(422);
    $response->assertJsonPath('message', __('messages.outside_working_hours'));
    $this->assertDatabaseCount('reservations', 0);
});

test('store succeeds when the reservation exactly fits the expert working-hours window', function () {
    $start = Carbon::parse($this->payload['start_time']);
    $finish = Carbon::parse($this->payload['finish_time']);

    $this->expertHall->workingHours()->delete();
    $this->expertHall->workingHours()->create([
        'day' => strtolower($start->format('D')),
        'from' => $start->format('H:i:s'),
        'to' => $finish->format('H:i:s'),
    ]);

    Sanctum::actingAs($this->owner, ['*'], 'expert');

    $response = $this->postJson(route('expert.reservation.store', [$this->hall->id]), $this->payload);

    $response->assertOk();
});

test('store rejects a time that overlaps the expert\'s existing reservation', function () {
    Reservation::factory()->create([
        'expert_id' => $this->owner->id,
        'hall_id' => $this->hall->id,
        'state_id' => ReservationStates::Reserve->value,
        'start_time' => $this->payload['start_time'],
        'finish_time' => $this->payload['finish_time'],
    ]);

    Sanctum::actingAs($this->owner, ['*'], 'expert');

    $response = $this->postJson(route('expert.reservation.store', [$this->hall->id]), $this->payload);

    $response->assertStatus(422);
    $response->assertJsonPath('message', __('messages.reservation_conflict'));
    $this->assertDatabaseCount('reservations', 1);
});

test('store rejects a time that overlaps the same user\'s existing reservation at another hall', function () {
    $existingUser = User::factory()->create(['phone_number' => $this->payload['phone_number']]);

    Reservation::factory()->create([
        'user_id' => $existingUser->id,
        'state_id' => ReservationStates::Reserve->value,
        'start_time' => $this->payload['start_time'],
        'finish_time' => $this->payload['finish_time'],
    ]);

    Sanctum::actingAs($this->owner, ['*'], 'expert');

    $response = $this->postJson(route('expert.reservation.store', [$this->hall->id]), $this->payload);

    $response->assertStatus(422);
    $response->assertJsonPath('message', __('messages.reservation_conflict'));
    $this->assertDatabaseCount('reservations', 1);
});

// ---- manager books for staff ----------------------------------------------
function addStaffWithService($test, array $service = ['price' => 150000, 'duration' => 45], bool $active = true): array
{
    $staff = Expert::factory()->create();
    $membership = ExpertHall::factory()->create([
        'expert_id' => $staff->id,
        'hall_id' => $test->hall->id,
        'is_active' => $active,
    ]);
    fake()->unique(true); // the working-hour factory draws a unique weekday on every call
    seedFullWeekWorkingHours($membership);
    ExpertService::factory()->create([
        'serviceable_type' => ExpertHall::class,
        'serviceable_id' => $membership->id,
        'service_id' => $test->service->id,
    ] + $service);

    return [$staff, $membership];
}

test('manager can book a customer with a staff member, priced from the staff member', function () {
    [$staff] = addStaffWithService($this);
    Sanctum::actingAs($this->owner, ['*'], 'expert');

    $this->postJson(route('expert.reservation.store', [$this->hall->id]), $this->payload + ['expert_id' => $staff->id])
        ->assertOk();

    $this->assertDatabaseHas('reservations', [
        'hall_id' => $this->hall->id,
        'expert_id' => $staff->id,
        'total_price' => 150000,
    ]);
});

test('manager can still book for herself explicitly', function () {
    Sanctum::actingAs($this->owner, ['*'], 'expert');

    $this->postJson(route('expert.reservation.store', [$this->hall->id]), $this->payload + ['expert_id' => $this->owner->id])
        ->assertOk();

    $this->assertDatabaseHas('reservations', ['expert_id' => $this->owner->id, 'total_price' => 200000]);
});

test('a staff member cannot book for another expert', function () {
    [$staff] = addStaffWithService($this);
    Sanctum::actingAs($staff, ['*'], 'expert');

    $this->postJson(route('expert.reservation.store', [$this->hall->id]), $this->payload + ['expert_id' => $this->owner->id])
        ->assertForbidden();
});

test('manager cannot book for an expert outside the hall or deactivated', function () {
    [$inactive] = addStaffWithService($this, active: false);
    $outsider = Expert::factory()->create();
    Sanctum::actingAs($this->owner, ['*'], 'expert');

    foreach ([$inactive->id, $outsider->id] as $id) {
        $this->postJson(route('expert.reservation.store', [$this->hall->id]), $this->payload + ['expert_id' => $id])
            ->assertStatus(422)->assertJsonValidationErrors('expert_id');
    }
});

test('booking a staff member who does not offer the service is refused', function () {
    $staff = Expert::factory()->create();
    $membership = ExpertHall::factory()->create(['expert_id' => $staff->id, 'hall_id' => $this->hall->id]);
    fake()->unique(true);
    seedFullWeekWorkingHours($membership);
    Sanctum::actingAs($this->owner, ['*'], 'expert');

    $this->postJson(route('expert.reservation.store', [$this->hall->id]), $this->payload + ['expert_id' => $staff->id])
        ->assertStatus(422);
    expect(Reservation::query()->count())->toBe(0);
});

test('bookable experts lists active staff who priced the service', function () {
    [$staff] = addStaffWithService($this);
    addStaffWithService($this, active: false);
    ExpertHall::factory()->create(['hall_id' => $this->hall->id]); // member without the service
    Sanctum::actingAs($this->owner, ['*'], 'expert');

    $response = $this->getJson(route('expert.reservation.experts', [$this->hall->id, 'service_id' => $this->service->id]))
        ->assertOk();

    $ids = collect($response->json('data'))->pluck('id')->sort()->values()->all();
    expect($ids)->toBe(collect([$this->owner->id, $staff->id])->sort()->values()->all());
});

test('only the owner can list bookable experts', function () {
    [$staff] = addStaffWithService($this);
    Sanctum::actingAs($staff, ['*'], 'expert');

    $this->getJson(route('expert.reservation.experts', [$this->hall->id, 'service_id' => $this->service->id]))
        ->assertForbidden();
});

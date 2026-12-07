<?php

use App\Enums\ReservationStates;
use App\Models\City;
use App\Models\Discount;
use App\Models\Expert;
use App\Models\ExpertHall;
use App\Models\ExpertService;
use App\Models\Hall;
use App\Models\HallService;
use App\Models\Province;
use App\Models\Reservation;
use App\Models\Service;
use Laravel\Sanctum\Sanctum;

/*
 * An admin acts on any hall through the manager routes, with the owner's powers
 * and no more: every other condition a policy checks still applies.
 */
beforeEach(function () {
    seedRoles();
    seedReservationStates();

    $this->hall = Hall::factory()->create();
    $this->owner = Expert::query()->find($this->hall->owner_id);
    $this->owner->assignRole('manager');
    ExpertHall::factory()->create(['expert_id' => $this->owner->id, 'hall_id' => $this->hall->id]);

    $this->admin = Expert::factory()->create();
    $this->admin->assignRole('admin');

    $this->stranger = Expert::factory()->create();
    $this->stranger->assignRole('manager');
});

test('an admin can open any hall dashboard, a stranger cannot', function () {
    Sanctum::actingAs($this->stranger, ['*'], 'expert');
    $this->getJson(route('expert.dashboard.summary', $this->hall))->assertForbidden();

    Sanctum::actingAs($this->admin, ['*'], 'expert');
    $this->getJson(route('expert.dashboard.summary', $this->hall))->assertOk();
});

test('an admin can edit a hall they do not own', function () {
    Sanctum::actingAs($this->admin, ['*'], 'expert');

    $this->postJson(route('expert.hall.update', $this->hall), [
        'name' => 'Renamed by admin',
        'lat' => '35.7',
        'lng' => '51.4',
        'address' => 'Somewhere',
        'postal_code' => '1234567890',
        'telephone' => '02100000000',
        'province_id' => Province::factory()->create()->id,
        'city_id' => City::factory()->create()->id,
    ])->assertOk();

    expect($this->hall->fresh()->name)->toBe('Renamed by admin')
        ->and($this->hall->fresh()->owner_id)->toBe($this->owner->id);
});

test('an admin can list staff and discounts of any hall', function () {
    Sanctum::actingAs($this->admin, ['*'], 'expert');

    $this->getJson(route('expert.staff.index', $this->hall))->assertOk();
    $this->getJson(route('expert.discount.index', $this->hall))->assertOk();
    $this->getJson(route('expert.services.index', $this->hall))->assertOk();
});

test('an admin sees every reservation of the hall, not only their own', function () {
    $staff = Expert::factory()->create();
    Reservation::factory()->count(2)->create(['hall_id' => $this->hall->id, 'expert_id' => $staff->id, 'state_id' => ReservationStates::Reserve->value]);
    Reservation::factory()->create(['hall_id' => $this->hall->id, 'expert_id' => $this->owner->id, 'state_id' => ReservationStates::Reserve->value]);
    Sanctum::actingAs($this->admin, ['*'], 'expert');

    $this->getJson(route('expert.reservation.index', $this->hall))->assertOk()->assertJsonPath('meta.totalRowCount', 3);
});

test('an admin books, moves and cancels for a staff member of a hall they do not own', function () {
    $service = Service::factory()->create();
    HallService::factory()->create(['hall_id' => $this->hall->id, 'service_id' => $service->id]);
    $staff = Expert::factory()->create();
    $membership = ExpertHall::factory()->create(['expert_id' => $staff->id, 'hall_id' => $this->hall->id]);
    seedFullWeekWorkingHours($membership);
    ExpertService::factory()->create([
        'serviceable_type' => ExpertHall::class, 'serviceable_id' => $membership->id,
        'service_id' => $service->id, 'price' => 200000, 'duration' => 60,
    ]);
    Sanctum::actingAs($this->admin, ['*'], 'expert');

    $this->getJson(route('expert.reservation.experts', [$this->hall, 'service_id' => $service->id]))
        ->assertOk()->assertJsonFragment(['id' => $staff->id]);

    $day = now()->addDays(2)->toDateString();
    $this->getJson(route('expert.reservation.freeSlots', [$this->hall, $staff, 'from_date' => "$day 00:00:00", 'to_date' => "$day 23:59:59", 'service_id' => $service->id]))
        ->assertOk()->assertJsonPath('data.duration', 60);

    $this->postJson(route('expert.reservation.store', $this->hall), [
        'expert_id' => $staff->id,
        'phone_number' => '09120000000', 'first_name' => 'Ali', 'last_name' => 'Ahmadi',
        'services' => [['service_id' => $service->id]],
        'start_time' => "$day 10:00:00", 'finish_time' => "$day 11:00:00",
    ])->assertOk();

    $row = $this->getJson(route('expert.reservation.index', $this->hall))->assertOk()->json('data.0');
    expect($row['expert_id'])->toBe($staff->id)->and($row['hall_id'])->toBe($this->hall->id);

    $this->postJson(route('expert.reservation.update', [$this->hall, $row['id']]), [
        'services' => [['service_id' => $row['services'][0]['id']]],
        'start_time' => "$day 14:00:00", 'finish_time' => "$day 15:00:00",
    ])->assertOk();
    expect(Reservation::query()->find($row['id'])->start_time->format('H:i'))->toBe('14:00');

    $this->deleteJson(route('expert.reservation.destroy', [$this->hall, $row['id']]))->assertOk();
    expect(Reservation::query()->find($row['id'])->state_id)->toBe(ReservationStates::Cancel->value);
});

test('the other policy conditions still hold for an admin', function () {
    Sanctum::actingAs($this->admin, ['*'], 'expert');

    // A discount from another hall is not reachable through this hall.
    $otherDiscount = Discount::factory()->create();
    $this->getJson(route('expert.discount.show', [$this->hall, $otherDiscount]))->assertForbidden();

    // The owner still cannot be deactivated or removed from her own hall.
    $this->postJson(route('expert.staff.toggleActivation', [$this->hall, $this->owner]), ['is_active' => false])->assertForbidden();
    $this->deleteJson(route('expert.staff.destroy', [$this->hall, $this->owner]))->assertForbidden();

    // A reservation from another hall is still a 404 through this hall.
    $elsewhere = Reservation::factory()->create(['state_id' => ReservationStates::Reserve->value]);
    $this->deleteJson(route('expert.reservation.destroy', [$this->hall, $elsewhere]))->assertNotFound();
});

test('a plain manager gains nothing from the change', function () {
    Sanctum::actingAs($this->stranger, ['*'], 'expert');

    $this->getJson(route('expert.staff.index', $this->hall))->assertForbidden();
    $this->getJson(route('expert.discount.index', $this->hall))->assertForbidden();
    $this->deleteJson(route('expert.hall.destroy', $this->hall))->assertForbidden();
});

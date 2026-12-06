<?php

use App\Enums\ReservationStates;
use App\Models\City;
use App\Models\Expert;
use App\Models\ExpertHall;
use App\Models\Hall;
use App\Models\Province;
use App\Models\Reservation;
use App\Models\Service;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->travelTo('2026-12-06 12:00:00');
    seedRoles();
    seedReservationStates();

    $this->admin = Expert::factory()->create();
    $this->admin->assignRole('admin');

    $this->manager = Expert::factory()->create(['first_name' => 'Nazanin', 'last_name' => 'Owner']);
    $this->manager->assignRole('manager');
});

function hallPayload(array $extra = []): array
{
    return [
        'name' => 'Admin made hall',
        'lat' => '35.7',
        'lng' => '51.4',
        'address' => 'Valiasr',
        'postal_code' => '1234567890',
        'telephone' => '02100000000',
        'province_id' => Province::factory()->create()->id,
        'city_id' => City::factory()->create()->id,
        'services' => [Service::factory()->create()->id],
    ] + $extra;
}

test('only an admin can reach the admin routes', function () {
    $routes = [
        ['getJson', route('expert.admin.overview')],
        ['getJson', route('expert.admin.halls')],
        ['postJson', route('expert.admin.storeHall')],
        ['getJson', route('expert.admin.experts')],
        ['getJson', route('expert.admin.customers')],
    ];

    foreach ($routes as [$method, $url]) {
        $this->$method($url)->assertUnauthorized();
    }

    Sanctum::actingAs($this->manager, ['*'], 'expert');
    foreach ($routes as [$method, $url]) {
        $this->$method($url)->assertForbidden();
    }
});

test('an admin creates a hall for a manager, who owns and works in it', function () {
    Sanctum::actingAs($this->admin, ['*'], 'expert');

    $hallId = $this->postJson(route('expert.admin.storeHall'), hallPayload(['owner_id' => $this->manager->id]))
        ->assertOk()->json('data.hall_id');

    $hall = Hall::query()->find($hallId);
    expect($hall->owner_id)->toBe($this->manager->id)
        ->and(ExpertHall::query()->where('hall_id', $hallId)->pluck('expert_id')->all())->toBe([$this->manager->id]);
});

test('the owner of a new hall must exist and be a manager', function () {
    Sanctum::actingAs($this->admin, ['*'], 'expert');
    $plain = Expert::factory()->create();
    $plain->assignRole('expert');

    $this->postJson(route('expert.admin.storeHall'), hallPayload())->assertStatus(422)->assertJsonValidationErrors('owner_id');
    $this->postJson(route('expert.admin.storeHall'), hallPayload(['owner_id' => 999999]))->assertStatus(422)->assertJsonValidationErrors('owner_id');
    $this->postJson(route('expert.admin.storeHall'), hallPayload(['owner_id' => $plain->id]))->assertStatus(422)->assertJsonValidationErrors('owner_id');
    expect(Hall::query()->count())->toBe(0);
});

test('an admin can switch a hall off and on', function () {
    $hall = Hall::factory()->create();
    Sanctum::actingAs($this->admin, ['*'], 'expert');

    $this->postJson(route('expert.admin.setHallActive', $hall), ['is_active' => false])->assertOk();
    expect((bool) $hall->fresh()->is_active)->toBeFalse();

    $this->postJson(route('expert.admin.setHallActive', $hall), ['is_active' => true])->assertOk();
    expect((bool) $hall->fresh()->is_active)->toBeTrue();

    $this->postJson(route('expert.admin.setHallActive', $hall), [])->assertStatus(422)->assertJsonValidationErrors('is_active');
});

test('a hall with upcoming bookings cannot be switched off', function () {
    $hall = Hall::factory()->create();
    Reservation::factory()->create(['hall_id' => $hall->id, 'state_id' => ReservationStates::Reserve->value]);
    Sanctum::actingAs($this->admin, ['*'], 'expert');

    $this->postJson(route('expert.admin.setHallActive', $hall), ['is_active' => false])->assertStatus(409);
    expect((bool) $hall->fresh()->is_active)->toBeTrue();
});

test('the halls list shows every hall with owner and staff size', function () {
    $active = Hall::factory()->create(['owner_id' => $this->manager->id, 'name' => 'Rose']);
    ExpertHall::factory()->count(2)->create(['hall_id' => $active->id]);
    ExpertHall::factory()->create(['hall_id' => $active->id, 'is_active' => false]);
    Hall::factory()->create(['is_active' => false]);
    Sanctum::actingAs($this->admin, ['*'], 'expert');

    $response = $this->getJson(route('expert.admin.halls'))->assertOk();
    $row = collect($response->json('data'))->firstWhere('id', $active->id);

    expect($response->json('meta.totalRowCount'))->toBe(2)
        ->and($row)->toMatchArray(['name' => 'Rose', 'owner_full_name' => 'Nazanin Owner', 'staff_count' => 2]);

    $filters = json_encode([['id' => 'staff_count', 'value' => 1, 'fn' => 'greaterThan', 'datatype' => 'numeric']]);
    $ids = collect($this->getJson(route('expert.admin.halls', ['filters' => $filters]))->json('data'))->pluck('id')->all();
    expect($ids)->toBe([$active->id]);
});

test('the experts list shows roles and halls', function () {
    Hall::factory()->create(['owner_id' => $this->manager->id]);
    Sanctum::actingAs($this->admin, ['*'], 'expert');

    $rows = collect($this->getJson(route('expert.admin.experts'))->assertOk()->json('data'))->keyBy('id');

    expect($rows[$this->manager->id])->toMatchArray(['is_manager' => 1, 'is_admin' => 0, 'halls_owned' => 1])
        ->and($rows[$this->admin->id])->toMatchArray(['is_admin' => 1, 'halls_owned' => 0]);
});

test('the customers list shows visits and spend across halls', function () {
    $user = User::factory()->create();
    Reservation::factory()->create(['user_id' => $user->id, 'state_id' => ReservationStates::Done->value, 'total_price' => 100000, 'start_time' => now()->subDays(3), 'finish_time' => now()->subDays(3)->addHour()]);
    Reservation::factory()->create(['user_id' => $user->id, 'state_id' => ReservationStates::Done->value, 'total_price' => 50000, 'start_time' => now()->subDays(2), 'finish_time' => now()->subDays(2)->addHour()]);
    Reservation::factory()->create(['user_id' => $user->id, 'state_id' => ReservationStates::Cancel->value, 'total_price' => 999999]);
    Sanctum::actingAs($this->admin, ['*'], 'expert');

    $row = collect($this->getJson(route('expert.admin.customers'))->assertOk()->json('data'))->firstWhere('id', $user->id);

    expect($row['visits'])->toBe(2)->and((int) $row['total_spent'])->toBe(150000);
});

test('the overview totals the platform and ranks halls by revenue', function () {
    $small = Hall::factory()->create(['name' => 'Small']);
    $big = Hall::factory()->create(['name' => 'Big', 'is_active' => false]);
    $in = ['start_time' => '2026-11-10 10:00:00', 'finish_time' => '2026-11-10 11:00:00'];
    Reservation::factory()->create(['hall_id' => $small->id, 'state_id' => ReservationStates::Done->value, 'total_price' => 100000, 'discount_amount' => 10000] + $in);
    Reservation::factory()->create(['hall_id' => $big->id, 'state_id' => ReservationStates::Done->value, 'total_price' => 400000] + $in);
    Reservation::factory()->create(['hall_id' => $big->id, 'state_id' => ReservationStates::Cancel->value, 'total_price' => 70000] + $in);
    // Outside the period.
    Reservation::factory()->create(['hall_id' => $small->id, 'state_id' => ReservationStates::Done->value, 'total_price' => 999999, 'start_time' => '2026-09-01 10:00:00', 'finish_time' => '2026-09-01 11:00:00']);
    Sanctum::actingAs($this->admin, ['*'], 'expert');

    $data = $this->getJson(route('expert.admin.overview', ['from' => '2026-10-23', 'to' => '2026-11-21']))->assertOk()->json('data');

    expect($data['completed'])->toBe(2)
        ->and($data['cancelled'])->toBe(1)
        ->and($data['revenue'])->toBe(500000)
        ->and($data['discount_given'])->toBe(10000)
        ->and($data['halls']['active'])->toBe($data['halls']['total'] - 1)
        ->and(array_column($data['halls_by_revenue'], 'name'))->toBe(['Big', 'Small'])
        ->and($data['period']['from_jalali'])->toBe('1405-08-01');
});

test('admin:grant gives and takes the admin role', function () {
    $expert = Expert::factory()->create(['phone_number' => '09121112233']);

    $this->artisan('admin:grant', ['phone_number' => '09121112233'])->assertSuccessful();
    expect($expert->fresh()->hasRole('admin'))->toBeTrue();

    $this->artisan('admin:grant', ['phone_number' => '09121112233', '--revoke' => true])->assertSuccessful();
    expect($expert->fresh()->hasRole('admin'))->toBeFalse();

    $this->artisan('admin:grant', ['phone_number' => '09000000000'])->assertFailed();
});

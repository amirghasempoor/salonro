<?php

use App\Enums\ReservationStates;
use App\Models\Expert;
use App\Models\ExpertHall;
use App\Models\Hall;
use App\Models\Reservation;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

/*
 * Fixed clock: 2026-12-06 is 1405-09-15. Jalali Aban 1405 runs 2026-10-23 .. 2026-11-21,
 * Azar 1405 starts 2026-11-22.
 */
beforeEach(function () {
    $this->travelTo('2026-12-06 12:00:00');
    seedReservationStates();

    $this->hall = Hall::factory()->create();
    $this->owner = Expert::query()->find($this->hall->owner_id);
    ExpertHall::factory()->create(['expert_id' => $this->owner->id, 'hall_id' => $this->hall->id]);

    $this->staff = Expert::factory()->create(['first_name' => 'Sara', 'last_name' => 'Staff']);
    ExpertHall::factory()->create(['expert_id' => $this->staff->id, 'hall_id' => $this->hall->id]);

    $this->cut = Service::factory()->create();
    $this->color = Service::factory()->create();

    $this->ali = User::factory()->create(['first_name' => 'Ali', 'last_name' => 'A', 'phone_number' => '09120000001']);
    $this->mina = User::factory()->create(['first_name' => 'Mina', 'last_name' => 'M', 'phone_number' => '09120000002']);
});

/**
 * A booking at $hall with priced service lines; total is net of the discount.
 *
 * @param  array<int, array{0: Service, 1: int, 2?: string}>  $lines  service, price, stored name
 */
function book(Hall $hall, User $user, Expert $expert, ReservationStates $state, string $start, array $lines, int $discount = 0, int $minutes = 60): Reservation
{
    $base = array_sum(array_map(fn ($line) => $line[1], $lines));

    $reservation = Reservation::factory()->create([
        'hall_id' => $hall->id,
        'user_id' => $user->id,
        'user_name' => $user->first_name.' '.$user->last_name,
        'expert_id' => $expert->id,
        'expert_name' => $expert->first_name.' '.$expert->last_name,
        'state_id' => $state->value,
        'state_name' => $state->label(),
        'start_time' => $start,
        'finish_time' => \Illuminate\Support\Carbon::parse($start)->addMinutes($minutes),
        'total_price' => $base - $discount,
        'discount_amount' => $discount,
    ]);

    foreach ($lines as $line) {
        DB::table('reservation_services')->insert([
            'reservation_id' => $reservation->id,
            'service_id' => $line[0]->id,
            'service_name' => $line[2] ?? $line[0]->sub_cat_name,
            'price' => $line[1],
            'duration' => $minutes,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    return $reservation;
}

/** Aban 1405 as an explicit period. */
function aban(): array
{
    return ['from' => '2026-10-23', 'to' => '2026-11-21'];
}

function seedAban($test): void
{
    // Ali: first visit ever, two completed bookings in Aban, one discounted.
    book($test->hall, $test->ali, $test->owner, ReservationStates::Done, '2026-10-25 10:00:00', [[$test->cut, 100000]]);
    book($test->hall, $test->ali, $test->staff, ReservationStates::Done, '2026-11-10 10:00:00', [[$test->cut, 100000], [$test->color, 300000]], discount: 40000, minutes: 90);
    // Mina: visited in Mehr (before Aban), so she returns in Aban; one cancellation.
    book($test->hall, $test->mina, $test->staff, ReservationStates::Done, '2026-10-01 10:00:00', [[$test->color, 250000]]);
    book($test->hall, $test->mina, $test->staff, ReservationStates::Done, '2026-11-20 16:00:00', [[$test->color, 250000, 'Old color name']]);
    book($test->hall, $test->mina, $test->owner, ReservationStates::Cancel, '2026-11-05 10:00:00', [[$test->cut, 100000]]);
    // Another hall's booking in the same period never counts.
    book(Hall::factory()->create(), $test->ali, $test->owner, ReservationStates::Done, '2026-11-01 10:00:00', [[$test->cut, 999999]]);
    // Upcoming, outside the period.
    book($test->hall, $test->mina, $test->staff, ReservationStates::Reserve, '2026-12-10 10:00:00', [[$test->cut, 120000]]);
}

// ---- access ---------------------------------------------------------------

test('only the hall owner can open the dashboard', function () {
    $routes = ['summary', 'timeline', 'experts', 'services', 'customers'];

    foreach ($routes as $route) {
        $this->getJson(route("expert.dashboard.$route", $this->hall))->assertUnauthorized();
    }

    Sanctum::actingAs($this->staff, ['*'], 'expert');
    foreach ($routes as $route) {
        $this->getJson(route("expert.dashboard.$route", $this->hall))->assertForbidden();
    }

    Sanctum::actingAs(Expert::factory()->create(), ['*'], 'expert');
    $this->getJson(route('expert.dashboard.summary', $this->hall))->assertForbidden();

    Sanctum::actingAs($this->owner, ['*'], 'expert');
    foreach ($routes as $route) {
        $this->getJson(route("expert.dashboard.$route", $this->hall))->assertOk();
    }
});

// ---- summary --------------------------------------------------------------

test('summary counts the hall bookings in the period', function () {
    seedAban($this);
    Sanctum::actingAs($this->owner, ['*'], 'expert');

    $data = $this->getJson(route('expert.dashboard.summary', [$this->hall] + aban()))->assertOk()->json('data');

    expect($data['period'])->toBe(['from' => '2026-10-23', 'to' => '2026-11-21', 'from_jalali' => '1405-08-01', 'to_jalali' => '1405-08-30'])
        ->and($data['completed'])->toBe(3)
        ->and($data['revenue'])->toBe(100000 + 360000 + 250000)
        ->and($data['discount_given'])->toBe(40000)
        ->and($data['average_ticket'])->toBe(236667)
        ->and($data['cancelled'])->toBe(1)
        ->and($data['cancellation_rate'])->toBe(0.25)
        ->and($data['customers'])->toBe(2)
        ->and($data['new_customers'])->toBe(1)
        ->and($data['returning_customers'])->toBe(1)
        ->and($data['upcoming'])->toBe(['bookings' => 1, 'expected_value' => 120000])
        ->and($data['active_staff'])->toBe(2)
        ->and(array_column($data['top_experts'], 'expert_id'))->toBe([$this->staff->id, $this->owner->id]);
});

test('without a period the summary covers the current Jalali month', function () {
    Sanctum::actingAs($this->owner, ['*'], 'expert');

    $period = $this->getJson(route('expert.dashboard.summary', $this->hall))->assertOk()->json('data.period');

    expect($period)->toBe(['from' => '2026-11-22', 'to' => '2026-12-21', 'from_jalali' => '1405-09-01', 'to_jalali' => '1405-09-30']);
});

test('the period is validated', function () {
    Sanctum::actingAs($this->owner, ['*'], 'expert');
    $url = fn (array $query) => route('expert.dashboard.summary', [$this->hall] + $query);

    $this->getJson($url(['from' => '2026-10-01']))->assertStatus(422)->assertJsonValidationErrors('to');
    $this->getJson($url(['from' => '2026-10-10', 'to' => '2026-10-01']))->assertStatus(422)->assertJsonValidationErrors('to');
    $this->getJson($url(['from' => '2025-01-01', 'to' => '2026-06-01']))->assertStatus(422)->assertJsonValidationErrors('to');
    $this->getJson($url(['from' => 'yesterday', 'to' => '2026-10-01']))->assertStatus(422)->assertJsonValidationErrors('from');
    $this->getJson(route('expert.dashboard.timeline', [$this->hall, 'group' => 'year']))->assertStatus(422)->assertJsonValidationErrors('group');
});

// ---- timeline -------------------------------------------------------------

test('timeline buckets by Jalali month with empty months as zero', function () {
    seedAban($this);
    Sanctum::actingAs($this->owner, ['*'], 'expert');

    $data = $this->getJson(route('expert.dashboard.timeline', [$this->hall, 'from' => '2026-09-23', 'to' => '2026-12-21', 'group' => 'month']))
        ->assertOk()->json('data');

    expect($data['group'])->toBe('month')
        ->and(array_column($data['buckets'], 'label'))->toBe(['1405-07', '1405-08', '1405-09'])
        ->and($data['buckets'][0])->toMatchArray(['start' => '2026-09-23', 'end' => '2026-10-22', 'completed' => 1, 'revenue' => 250000])
        ->and($data['buckets'][1])->toMatchArray(['completed' => 3, 'cancelled' => 1, 'revenue' => 710000, 'discount' => 40000])
        ->and($data['buckets'][2])->toMatchArray(['completed' => 0, 'cancelled' => 0, 'revenue' => 0]);
});

test('timeline weeks start on Saturday', function () {
    Sanctum::actingAs($this->owner, ['*'], 'expert');

    $buckets = $this->getJson(route('expert.dashboard.timeline', [$this->hall, 'from' => '2026-11-10', 'to' => '2026-11-21', 'group' => 'week']))
        ->assertOk()->json('data.buckets');

    // 2026-11-10 is a Tuesday: its week began Saturday 2026-11-07 (1405-08-16) and is clipped.
    // 2026-11-21, the last day, is a Saturday: it opens a third, one-day week.
    expect($buckets)->toHaveCount(3)
        ->and($buckets[0])->toMatchArray(['label' => '1405-08-16', 'start' => '2026-11-10', 'end' => '2026-11-13'])
        ->and($buckets[1])->toMatchArray(['label' => '1405-08-23', 'start' => '2026-11-14', 'end' => '2026-11-20'])
        ->and($buckets[2])->toMatchArray(['label' => '1405-08-30', 'start' => '2026-11-21', 'end' => '2026-11-21']);
});

// ---- experts and services -------------------------------------------------

test('experts report per staff member', function () {
    seedAban($this);
    Sanctum::actingAs($this->owner, ['*'], 'expert');

    $experts = collect($this->getJson(route('expert.dashboard.experts', [$this->hall] + aban()))->assertOk()->json('data'))
        ->keyBy('expert_id');

    expect($experts[$this->staff->id])->toMatchArray([
        'name' => 'Sara Staff', 'bookings' => 2, 'completed' => 2, 'cancelled' => 0,
        'revenue' => 610000, 'booked_hours' => 2.5, 'customers' => 2,
    ])->and($experts[$this->owner->id])->toMatchArray([
        'bookings' => 2, 'completed' => 1, 'cancelled' => 1, 'revenue' => 100000, 'booked_hours' => 1, 'customers' => 1,
    ]);
});

test('services report uses line prices and the name it was last sold under', function () {
    seedAban($this);
    Sanctum::actingAs($this->owner, ['*'], 'expert');

    $services = collect($this->getJson(route('expert.dashboard.services', [$this->hall] + aban()))->assertOk()->json('data'))
        ->keyBy('service_id');

    expect($services[$this->color->id])->toMatchArray(['name' => 'Old color name', 'times_booked' => 2, 'revenue' => 550000])
        ->and($services[$this->cut->id])->toMatchArray(['times_booked' => 2, 'revenue' => 200000]);
});

// ---- customers ------------------------------------------------------------

test('customers lists everyone who booked at the hall with their totals', function () {
    seedAban($this);
    Sanctum::actingAs($this->owner, ['*'], 'expert');

    $response = $this->getJson(route('expert.dashboard.customers', $this->hall))->assertOk();
    $rows = collect($response->json('data'))->keyBy('id');

    expect($response->json('meta.totalRowCount'))->toBe(2)
        ->and($rows[$this->mina->id])->toMatchArray([
            'first_name' => 'Mina', 'phone_number' => '09120000002', 'visits' => 2, 'cancellations' => 1,
            'first_visit' => '2026-10-01 10:00:00', 'last_visit' => '2026-11-20 16:00:00', 'next_upcoming' => '2026-12-10 10:00:00',
        ])
        ->and((int) $rows[$this->mina->id]['total_spent'])->toBe(500000)
        ->and($rows[$this->ali->id])->toMatchArray(['visits' => 2, 'next_upcoming' => null])
        ->and((int) $rows[$this->ali->id]['total_spent'])->toBe(460000);
});

test('customers can be filtered on a computed column', function () {
    seedAban($this);
    Sanctum::actingAs($this->owner, ['*'], 'expert');

    $filters = json_encode([['id' => 'total_spent', 'value' => 480000, 'fn' => 'greaterThan', 'datatype' => 'numeric']]);
    $ids = collect($this->getJson(route('expert.dashboard.customers', [$this->hall, 'filters' => $filters]))->assertOk()->json('data'))
        ->pluck('id')->all();

    expect($ids)->toBe([$this->mina->id]);
});

test('a customer history shows their bookings at this hall only', function () {
    seedAban($this);
    Sanctum::actingAs($this->owner, ['*'], 'expert');

    $data = $this->getJson(route('expert.dashboard.customer', [$this->hall, $this->ali]))->assertOk()->json('data');

    expect($data['totals'])->toBe(['visits' => 2, 'cancellations' => 0, 'total_spent' => 460000, 'discount_received' => 40000])
        ->and($data['customer']['phone_number'])->toBe('09120000001')
        ->and($data['reservations'])->toHaveCount(2)
        ->and($data['reservations'][0]['start_time'])->toBe('2026-11-10 10:00:00')
        ->and($data['reservations'][0]['services'])->toHaveCount(2);
});

test('a customer who never booked here is not found', function () {
    Sanctum::actingAs($this->owner, ['*'], 'expert');

    $this->getJson(route('expert.dashboard.customer', [$this->hall, User::factory()->create()]))->assertNotFound();
});

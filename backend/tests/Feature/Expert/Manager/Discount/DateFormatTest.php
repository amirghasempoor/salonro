<?php

use App\Models\Discount;
use App\Models\Expert;
use App\Models\Hall;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

/*
 * Discount dates are calendar days. They go out exactly as they were saved,
 * never as a UTC timestamp of Tehran midnight (which reads as the day before).
 */
beforeEach(function () {
    seedRoles();
    $this->owner = Expert::factory()->create();
    $this->owner->assignRole('manager');
    $this->hall = Hall::factory()->create(['owner_id' => $this->owner->id]);
    $this->discount = Discount::factory()->create([
        'hall_id' => $this->hall->id,
        'starts_at' => '2026-12-01',
        'ends_at' => '2026-12-10',
    ]);
});

test('the manager list and details return discount dates as Y-m-d', function () {
    Sanctum::actingAs($this->owner, ['*'], 'expert');

    $this->getJson(route('expert.discount.index', $this->hall))->assertOk()
        ->assertJsonPath('data.0.starts_at', '2026-12-01')
        ->assertJsonPath('data.0.ends_at', '2026-12-10');

    $this->getJson(route('expert.discount.show', [$this->hall, $this->discount]))->assertOk()
        ->assertJsonPath('data.starts_at', '2026-12-01')
        ->assertJsonPath('data.ends_at', '2026-12-10');
});

test('the customer sees discount dates as Y-m-d', function () {
    Sanctum::actingAs(User::factory()->create(), ['*'], 'user');

    $this->getJson(route('user.discount.show', $this->discount))->assertOk()
        ->assertJsonPath('data.starts_at', '2026-12-01')
        ->assertJsonPath('data.ends_at', '2026-12-10');
});

test('a discount date must be sent as Y-m-d', function () {
    Sanctum::actingAs($this->owner, ['*'], 'expert');

    $this->postJson(route('expert.discount.store', $this->hall), [
        'type' => 'holiday',
        'amount_type' => 'percentage',
        'amount' => 10,
        'starts_at' => '2026-12-01 10:00:00',
        'ends_at' => '12/10/2026',
    ])->assertStatus(422)->assertJsonValidationErrors(['starts_at', 'ends_at']);
});

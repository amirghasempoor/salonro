<?php

use App\Models\Hall;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->user = User::factory()->create();
    Sanctum::actingAs($this->user, ['*'], 'user');
});

test('a customer can favorite a hall and see it in the list', function () {
    $hall = Hall::factory()->create();

    $this->postJson(route('user.favorite.store', $hall))->assertOk();

    $this->assertDatabaseHas('favorite_halls', ['user_id' => $this->user->id, 'hall_id' => $hall->id]);
    $ids = collect($this->getJson(route('user.favorite.index'))->assertOk()->json('data'))->pluck('id')->all();
    expect($ids)->toBe([$hall->id]);
});

test('favoriting twice keeps one row', function () {
    $hall = Hall::factory()->create();

    $this->postJson(route('user.favorite.store', $hall))->assertOk();
    $this->postJson(route('user.favorite.store', $hall))->assertOk();

    expect($this->user->favoriteHalls()->count())->toBe(1);
});

test('a customer can remove a favorite, and removing again is harmless', function () {
    $hall = Hall::factory()->create();
    $this->user->favoriteHalls()->attach($hall->id);

    $this->deleteJson(route('user.favorite.destroy', $hall))->assertOk();
    $this->deleteJson(route('user.favorite.destroy', $hall))->assertOk();

    expect($this->user->favoriteHalls()->count())->toBe(0);
});

test('an inactive hall cannot be favorited', function () {
    $hall = Hall::factory()->create(['is_active' => false]);

    $this->postJson(route('user.favorite.store', $hall))->assertNotFound();
    expect($this->user->favoriteHalls()->count())->toBe(0);
});

test('a missing hall returns 404', function () {
    $this->postJson(route('user.favorite.store', 999999))->assertNotFound();
});

test('the list is newest first, own only, and hides deactivated halls', function () {
    $first = Hall::factory()->create();
    $second = Hall::factory()->create();
    $gone = Hall::factory()->create();
    $other = User::factory()->create();
    $other->favoriteHalls()->attach(Hall::factory()->create()->id);

    $this->postJson(route('user.favorite.store', $first))->assertOk();
    $this->travel(1)->minutes();
    $this->postJson(route('user.favorite.store', $second))->assertOk();
    $this->postJson(route('user.favorite.store', $gone))->assertOk();
    $gone->update(['is_active' => false]);

    $ids = collect($this->getJson(route('user.favorite.index'))->assertOk()->json('data'))->pluck('id')->all();

    expect($ids)->toBe([$second->id, $first->id]);
});

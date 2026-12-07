<?php

use App\Models\Hall;

test('guests cannot use favorites', function () {
    $hall = Hall::factory()->create();

    $this->getJson(route('user.favorite.index'))->assertUnauthorized();
    $this->postJson(route('user.favorite.store', $hall))->assertUnauthorized();
    $this->deleteJson(route('user.favorite.destroy', $hall))->assertUnauthorized();
});

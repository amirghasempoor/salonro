<?php

use Carbon\CarbonImmutable;
use Shared\Reports\JalaliBuckets;

function range_of(array $buckets): array
{
    return array_map(fn ($b) => [$b['label'], $b['start']->toDateString(), $b['end']->toDateString()], $buckets);
}

test('months follow the Jalali calendar and are clipped to the period', function () {
    $buckets = JalaliBuckets::make(CarbonImmutable::parse('2026-11-10'), CarbonImmutable::parse('2026-12-25'), 'month');

    // 1 Azar 1405 = 2026-11-22, 1 Dey 1405 = 2026-12-22.
    expect(range_of($buckets))->toBe([
        ['1405-08', '2026-11-10', '2026-11-22'],
        ['1405-09', '2026-11-22', '2026-12-22'],
        ['1405-10', '2026-12-22', '2026-12-25'],
    ]);
});

test('the year rolls over after Esfand', function () {
    // 1 Farvardin 1406 = 2027-03-21.
    $buckets = JalaliBuckets::make(CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-04-01'), 'month');

    expect(range_of($buckets))->toBe([
        ['1405-12', '2027-03-01', '2027-03-21'],
        ['1406-01', '2027-03-21', '2027-04-01'],
    ]);
});

test('weeks start on Saturday and are named after it', function () {
    $buckets = JalaliBuckets::make(CarbonImmutable::parse('2026-11-10'), CarbonImmutable::parse('2026-11-22'), 'week');

    expect(range_of($buckets))->toBe([
        ['1405-08-16', '2026-11-10', '2026-11-14'],
        ['1405-08-23', '2026-11-14', '2026-11-21'],
        ['1405-08-30', '2026-11-21', '2026-11-22'],
    ])->and($buckets[1]['start']->isSaturday())->toBeTrue();
});

test('days are one bucket each', function () {
    $buckets = JalaliBuckets::make(CarbonImmutable::parse('2026-12-05'), CarbonImmutable::parse('2026-12-08'), 'day');

    expect(array_column($buckets, 'label'))->toBe(['1405-09-14', '1405-09-15', '1405-09-16']);
});

test('a moment is placed in the bucket that holds it', function () {
    $buckets = JalaliBuckets::make(CarbonImmutable::parse('2026-11-10'), CarbonImmutable::parse('2026-12-25'), 'month');

    expect(JalaliBuckets::indexOf($buckets, CarbonImmutable::parse('2026-11-21 23:59:59')))->toBe(0)
        ->and(JalaliBuckets::indexOf($buckets, CarbonImmutable::parse('2026-11-22 00:00:00')))->toBe(1)
        ->and(JalaliBuckets::indexOf($buckets, CarbonImmutable::parse('2026-12-25 00:00:00')))->toBeNull();
});

test('an unknown group is refused', function () {
    JalaliBuckets::make(CarbonImmutable::parse('2026-11-10'), CarbonImmutable::parse('2026-11-12'), 'year');
})->throws(InvalidArgumentException::class);

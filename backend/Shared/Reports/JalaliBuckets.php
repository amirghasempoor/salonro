<?php

namespace Shared\Reports;

use Carbon\CarbonImmutable;
use InvalidArgumentException;
use Morilog\Jalali\CalendarUtils;

/**
 * Splits a period into consecutive Jalali calendar buckets (day, week or
 * month), in the app timezone. Weeks start on Saturday. The first and last
 * buckets are clipped to the period, so the buckets always cover it exactly.
 */
final class JalaliBuckets
{
    public const array GROUPS = ['day', 'week', 'month'];

    /**
     * @param  CarbonImmutable  $from  first moment of the period
     * @param  CarbonImmutable  $to  end of the period, exclusive
     * @return list<array{label: string, start: CarbonImmutable, end: CarbonImmutable}> each end exclusive
     */
    public static function make(CarbonImmutable $from, CarbonImmutable $to, string $group): array
    {
        if (! in_array($group, self::GROUPS, true)) {
            throw new InvalidArgumentException("Unknown bucket group [{$group}].");
        }

        $buckets = [];
        $cursor = $from->startOfDay();

        while ($cursor < $to) {
            $next = match ($group) {
                'day' => $cursor->addDay(),
                'week' => self::nextSaturday($cursor),
                'month' => self::nextJalaliMonth($cursor),
            };

            $buckets[] = [
                'label' => self::label($cursor, $group),
                'start' => $cursor->max($from),
                'end' => $next->min($to),
            ];

            $cursor = $next;
        }

        return $buckets;
    }

    /**
     * Index of the bucket holding $moment, or null when it is outside them all.
     *
     * @param  list<array{label: string, start: CarbonImmutable, end: CarbonImmutable}>  $buckets
     */
    public static function indexOf(array $buckets, CarbonImmutable $moment): ?int
    {
        foreach ($buckets as $index => $bucket) {
            if ($moment >= $bucket['start'] && $moment < $bucket['end']) {
                return $index;
            }
        }

        return null;
    }

    /**
     * Jalali date as Y-m-d, e.g. 1405-09-15.
     */
    public static function jalaliDate(CarbonImmutable $day): string
    {
        [$jy, $jm, $jd] = CalendarUtils::toJalali($day->year, $day->month, $day->day);

        return sprintf('%04d-%02d-%02d', $jy, $jm, $jd);
    }

    private static function label(CarbonImmutable $bucketStart, string $group): string
    {
        $date = self::jalaliDate($bucketStart);

        // A week is named after its Saturday, even when the period clips it.
        return match ($group) {
            'day' => $date,
            'week' => self::jalaliDate(self::previousSaturday($bucketStart)),
            'month' => substr($date, 0, 7),
        };
    }

    private static function previousSaturday(CarbonImmutable $day): CarbonImmutable
    {
        return $day->subDays(($day->dayOfWeek - CarbonImmutable::SATURDAY + 7) % 7)->startOfDay();
    }

    private static function nextSaturday(CarbonImmutable $day): CarbonImmutable
    {
        return self::previousSaturday($day)->addWeek();
    }

    private static function nextJalaliMonth(CarbonImmutable $day): CarbonImmutable
    {
        [$jy, $jm] = CalendarUtils::toJalali($day->year, $day->month, $day->day);
        [$jy, $jm] = $jm === 12 ? [$jy + 1, 1] : [$jy, $jm + 1];
        [$gy, $gm, $gd] = CalendarUtils::toGregorian($jy, $jm, 1);

        return CarbonImmutable::create($gy, $gm, $gd, 0, 0, 0, $day->getTimezone());
    }
}

<?php

namespace Expert\Application\Http\Requests\Manager\Dashboard;

use Carbon\CarbonImmutable;
use Closure;
use DateTimeImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Morilog\Jalali\CalendarUtils;
use Shared\Reports\JalaliBuckets;

/**
 * A report period as two dates (inclusive, app timezone). Both are optional
 * together: without them the period is the current Jalali month.
 */
class PeriodRequest extends FormRequest
{
    /** The longest period one report may cover. */
    public const int MAX_DAYS = 366;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'from' => 'nullable|required_with:to|date_format:Y-m-d',
            'to' => [
                'nullable', 'required_with:from', 'date_format:Y-m-d', 'after_or_equal:from',
                function (string $attribute, mixed $value, Closure $fail) {
                    // Malformed dates are reported by their own rules; false here just skips the span check.
                    $from = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $this->input('from'));
                    $to = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $value);

                    if ($from && $to && $from->diff($to)->days >= self::MAX_DAYS) {
                        $fail(__('validation.max.numeric', ['attribute' => 'period', 'max' => self::MAX_DAYS]));
                    }
                },
            ],
            'group' => 'nullable|in:'.implode(',', JalaliBuckets::GROUPS),
        ];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable} start, and end exclusive
     */
    public function period(): array
    {
        if ($this->filled('from')) {
            return [
                CarbonImmutable::parse($this->input('from'))->startOfDay(),
                CarbonImmutable::parse($this->input('to'))->startOfDay()->addDay(),
            ];
        }

        $today = CarbonImmutable::today();
        [$jy, $jm] = CalendarUtils::toJalali($today->year, $today->month, $today->day);
        [$gy, $gm, $gd] = CalendarUtils::toGregorian($jy, $jm, 1);
        $start = CarbonImmutable::create($gy, $gm, $gd);

        return [$start, $start->addDays(CalendarUtils::jalaliMonthLength($jy, $jm))];
    }

    public function group(): string
    {
        return $this->input('group') ?? 'day';
    }
}

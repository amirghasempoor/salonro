<?php

namespace Expert\Application\Http\Requests\Reservation;

use App\Models\ExpertHall;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class FreeSlotsRequest extends FormRequest
{
    /** The longest period a single call may cover. */
    public const MAX_DAYS = 31;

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
            'from_date' => 'required|date',
            'to_date' => [
                'required', 'date', 'after_or_equal:from_date',
                function (string $attribute, mixed $value, \Closure $fail) {
                    $from = strtotime((string) $this->input('from_date'));
                    $to = strtotime((string) $value);

                    if ($from && $to && Carbon::createFromTimestamp($to)->diffInDays(Carbon::createFromTimestamp($from), true) > self::MAX_DAYS) {
                        $fail(__('validation.max.numeric', ['attribute' => 'period', 'max' => self::MAX_DAYS]));
                    }
                },
            ],
            'service_id' => ['nullable', 'integer', Rule::exists('services', 'id')],
        ];
    }

    /**
     * The expert in the URL must be an active member of the hall.
     */
    public function after(): array
    {
        return [
            function ($validator) {
                $isMember = ExpertHall::query()
                    ->where('hall_id', $this->route('hall')->id)
                    ->where('expert_id', $this->route('expert')->id)
                    ->where('is_active', true)
                    ->exists();

                if (! $isMember) {
                    $validator->errors()->add('expert', __('messages.expert_not_in_hall'));
                }
            },
        ];
    }
}

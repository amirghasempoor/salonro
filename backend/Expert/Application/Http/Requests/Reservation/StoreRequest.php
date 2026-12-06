<?php

namespace Expert\Application\Http\Requests\Reservation;

use App\Models\Hall;
use Expert\Application\Support\HallAccess;
use Expert\Domain\DTOs\Reservation\BookReservationDto;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class StoreRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // Booking for another expert is the hall owner's (or an admin's) privilege.
        $target = $this->input('expert_id');

        return $target === null
            || (int) $target === $this->user('expert')->id
            || HallAccess::managesHall($this->user('expert'), $this->route('hall'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'expert_id' => ['nullable', 'integer', Rule::exists('expert_hall', 'expert_id')
                ->where('hall_id', $this->route('hall')->id)
                ->where('is_active', true)],
            'phone_number' => 'required|string',
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'services' => 'required|array|min:1',
            'services.*.service_id' => 'required|integer|exists:services,id',
            'start_time' => 'required|date',
            'finish_time' => 'required|date|after:start_time',
        ];
    }

    public function toDto(Hall $hall, int $expertId): BookReservationDto
    {
        return new BookReservationDto(
            hallId: $hall->id,
            expertId: $this->integer('expert_id') ?: $expertId,
            phoneNumber: $this->phone_number,
            firstName: $this->first_name,
            lastName: $this->last_name,
            serviceIds: collect($this->services)->pluck('service_id')->all(),
            start: Carbon::parse($this->start_time)->setTimezone(config('app.timezone'))->toImmutable(),
            finish: Carbon::parse($this->finish_time)->setTimezone(config('app.timezone'))->toImmutable(),
        );
    }
}

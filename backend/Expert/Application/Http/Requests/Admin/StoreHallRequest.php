<?php

namespace Expert\Application\Http\Requests\Admin;

use App\Enums\Roles;
use App\Models\Expert;
use Closure;
use Expert\Application\Http\Requests\Manager\Hall\StoreRequest;

/**
 * The manager's hall form plus the owner it is created for, who must be a
 * manager.
 */
class StoreHallRequest extends StoreRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'owner_id' => [
                'required', 'integer', 'exists:experts,id',
                function (string $attribute, mixed $value, Closure $fail) {
                    $owner = Expert::query()->find($value);

                    if ($owner && ! $owner->hasRole(Roles::Manager->value)) {
                        $fail(__('messages.owner_must_be_manager'));
                    }
                },
            ],
        ];
    }

    public function owner(): Expert
    {
        return Expert::query()->findOrFail($this->integer('owner_id'));
    }
}

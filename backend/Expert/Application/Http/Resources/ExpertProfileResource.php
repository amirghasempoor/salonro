<?php

namespace Expert\Application\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExpertProfileResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'first_name' => $this->resource->first_name,
            'last_name' => $this->resource->last_name,
            'avatar' => $this->resource->avatar,
            'gender' => $this->resource->gender,
            'phone_number' => $this->resource->phone_number,
            'roles' => $this->resource->getRoleNames()->values(),
            'halls' => $this->resource->halls->map(
                fn ($hall) => new HallResource($hall, $this->resource)
            ),
            'is_verified' => $this->resource->is_verified,
            'bio' => $this->resource->bio,
            'is_active' => $this->resource->is_active,
        ];
    }
}

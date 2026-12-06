<?php

namespace Expert\Application\Services\Manager;

use App\Enums\ReservationStates;
use App\Models\City;
use App\Models\Expert;
use App\Models\ExpertHall;
use App\Models\Hall;
use App\Models\Province;
use App\Models\Reservation;
use Expert\Application\Http\Requests\Manager\Hall\StoreRequest;
use Expert\Application\Http\Requests\Manager\Hall\UpdateRequest;
use Expert\Domain\Exceptions\Manager\UpcomingReservationsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Shared\Facades\DataTable\DataTableFacade;
use Throwable;

class HallManagementService
{
    public function index(Request $request): array
    {
        $expert = Auth::guard('expert')->user();

        $query = $expert
            ->halls()
            ->select(['halls.id', 'owner_name', 'name', 'lat', 'lng', 'address', 'is_solo'])
            ->withRoleFor($expert);

        return DataTableFacade::run(
            $query,
            $request,
            allowedFilters: ['*'],
            allowedSortings: ['*'],
        );
    }

    /**
     * Create a hall owned by $owner, or by the caller when none is given (an
     * admin creates halls for managers).
     *
     * @throws Throwable
     */
    public function store(StoreRequest $request, ?Expert $owner = null): Hall
    {
        return DB::transaction(function () use ($request, $owner) {
            $owner ??= Auth::guard('expert')->user();
            $province = Province::query()->find($request->province_id);
            $city = City::query()->find($request->city_id);

            $hall = Hall::query()->create([
                'name' => $request->name,
                'owner_id' => $owner->id,
                'owner_name' => $owner->last_name,
                'lat' => $request->lat,
                'lng' => $request->lng,
                'address' => $request->address,
                'postal_code' => $request->postal_code,
                'telephone' => $request->telephone,
                'province_id' => $province->id,
                'province_name' => $province->name,
                'city_id' => $city->id,
                'city_name' => $city->name,
                'description' => $request->description,
                'is_solo' => $request->boolean('is_solo'),
            ]);

            $hall->services()->attach($request->services);

            $hall->experts()->attach($owner->id);

            return $hall;
        });
    }

    /**
     * @throws Throwable
     */
    public function update(UpdateRequest $request, Hall $hall): void
    {
        DB::transaction(function () use ($request, $hall) {
            $province = Province::query()->find($request->province_id);
            $city = City::query()->find($request->city_id);

            $hall->update([
                'name' => $request->name,
                'lat' => $request->lat,
                'lng' => $request->lng,
                'address' => $request->address,
                'postal_code' => $request->postal_code,
                'telephone' => $request->telephone,
                'province_id' => $province->id,
                'province_name' => $province->name,
                'city_id' => $city->id,
                'city_name' => $city->name,
                'description' => $request->description,
            ]);
        });
    }

    /**
     * @throws Throwable
     */
    public function destroy(Hall $hall): void
    {
        throw_if(
            Reservation::query()
                ->where('hall_id', $hall->id)
                ->where('state_id', '!=', ReservationStates::Cancel->value)
                ->where('finish_time', '>', now())
                ->exists(),
            UpcomingReservationsException::forHall(),
        );

        DB::transaction(function () use ($hall) {
            // Everything that hangs off the hall goes with it, so nothing is orphaned
            // and no foreign key blocks the delete.
            foreach (ExpertHall::query()->where('hall_id', $hall->id)->get() as $membership) {
                $membership->services()->detach();
                $membership->workingHours()->delete();
            }

            $hall->workingHours()->delete();
            $hall->jobOffers()->delete();
            $hall->experts()->detach();
            $hall->services()->detach();
            $hall->delete();
        });
    }
}

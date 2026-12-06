<?php

namespace User\Application\Services;

use App\Models\Hall;
use App\Models\User;
use Illuminate\Http\Request;
use Shared\Facades\DataTable\DataTableFacade;

class FavoriteHallService
{
    /**
     * The customer's favorite halls, most recently added first. A hall that has
     * since been deactivated is hidden, as it is everywhere else customers look.
     */
    public function index(Request $request, User $user): array
    {
        $query = Hall::query()
            ->select('halls.*')
            ->join('favorite_halls', 'favorite_halls.hall_id', '=', 'halls.id')
            ->where('favorite_halls.user_id', $user->id)
            ->where('halls.is_active', true)
            ->orderByDesc('favorite_halls.created_at')
            ->orderByDesc('favorite_halls.id');

        return DataTableFacade::run($query, $request, allowedFilters: ['*'], allowedSortings: ['*']);
    }

    /**
     * Idempotent: adding a hall that is already a favorite changes nothing.
     */
    public function add(User $user, Hall $hall): void
    {
        abort_unless($hall->is_active, 404);

        $user->favoriteHalls()->syncWithoutDetaching([$hall->id]);
    }

    /**
     * Idempotent: removing a hall that is not a favorite changes nothing.
     */
    public function remove(User $user, Hall $hall): void
    {
        $user->favoriteHalls()->detach($hall->id);
    }
}

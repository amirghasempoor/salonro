<?php

namespace User\Application\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Hall;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Shared\Traits\ApiResponse;
use User\Application\Services\FavoriteHallService;

class FavoriteHallController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly FavoriteHallService $favoriteHallService) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->favoriteHallService->index($request, Auth::guard('user')->user()));
    }

    public function store(Hall $hall): JsonResponse
    {
        $this->favoriteHallService->add(Auth::guard('user')->user(), $hall);

        return $this->successResponse();
    }

    public function destroy(Hall $hall): JsonResponse
    {
        $this->favoriteHallService->remove(Auth::guard('user')->user(), $hall);

        return $this->successResponse();
    }
}

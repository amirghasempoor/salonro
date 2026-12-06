<?php

namespace Expert\Application\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\Hall;
use App\Models\User;
use Expert\Application\Http\Requests\Manager\Dashboard\PeriodRequest;
use Expert\Application\Services\Manager\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Shared\Traits\ApiResponse;

class DashboardController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly DashboardService $dashboardService) {}

    public function summary(PeriodRequest $request, Hall $hall): JsonResponse
    {
        return $this->successResponse($this->dashboardService->summary($request, $hall));
    }

    public function timeline(PeriodRequest $request, Hall $hall): JsonResponse
    {
        return $this->successResponse($this->dashboardService->timeline($request, $hall));
    }

    public function experts(PeriodRequest $request, Hall $hall): JsonResponse
    {
        return $this->successResponse($this->dashboardService->experts($request, $hall));
    }

    public function services(PeriodRequest $request, Hall $hall): JsonResponse
    {
        return $this->successResponse($this->dashboardService->services($request, $hall));
    }

    public function customers(Request $request, Hall $hall): JsonResponse
    {
        return response()->json($this->dashboardService->customers($request, $hall));
    }

    public function customer(Hall $hall, User $user): JsonResponse
    {
        return $this->successResponse($this->dashboardService->customer($hall, $user));
    }
}

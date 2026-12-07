<?php

namespace Expert\Application\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Hall;
use Expert\Application\Http\Requests\Admin\StoreHallRequest;
use Expert\Application\Http\Requests\Manager\Dashboard\PeriodRequest;
use Expert\Application\Services\Admin\AdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Shared\Traits\ApiResponse;
use Throwable;

class AdminController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly AdminService $adminService) {}

    public function overview(PeriodRequest $request): JsonResponse
    {
        return $this->successResponse($this->adminService->overview(...$request->period()));
    }

    public function halls(Request $request): JsonResponse
    {
        return response()->json($this->adminService->halls($request));
    }

    /**
     * @throws Throwable
     */
    public function storeHall(StoreHallRequest $request): JsonResponse
    {
        $hall = $this->adminService->storeHall($request);

        return $this->successResponse(['hall_id' => $hall->id]);
    }

    /**
     * @throws Throwable
     */
    public function setHallActive(Request $request, Hall $hall): JsonResponse
    {
        $request->validate(['is_active' => 'required|boolean']);

        $this->adminService->setHallActive($hall, $request->boolean('is_active'));

        return $this->successResponse();
    }

    public function experts(Request $request): JsonResponse
    {
        return response()->json($this->adminService->experts($request));
    }

    public function customers(Request $request): JsonResponse
    {
        return response()->json($this->adminService->customers($request));
    }
}

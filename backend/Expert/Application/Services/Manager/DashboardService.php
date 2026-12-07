<?php

namespace Expert\Application\Services\Manager;

use App\Models\Hall;
use App\Models\User;
use Expert\Application\Http\Requests\Manager\Dashboard\PeriodRequest;
use Illuminate\Http\Request;
use Shared\Facades\DataTable\DataTableFacade;
use Shared\Reports\HallReport;

class DashboardService
{
    public function __construct(private readonly HallReport $report) {}

    public function summary(PeriodRequest $request, Hall $hall): array
    {
        return $this->report->summary($hall->id, ...$request->period());
    }

    public function timeline(PeriodRequest $request, Hall $hall): array
    {
        [$from, $to] = $request->period();

        return [
            'group' => $request->group(),
            'buckets' => $this->report->timeline($hall->id, $from, $to, $request->group()),
        ];
    }

    public function experts(PeriodRequest $request, Hall $hall): array
    {
        return $this->report->experts($hall->id, ...$request->period());
    }

    public function services(PeriodRequest $request, Hall $hall): array
    {
        return $this->report->services($hall->id, ...$request->period());
    }

    public function customers(Request $request, Hall $hall): array
    {
        return DataTableFacade::run(
            $this->report->customersQuery($hall->id),
            $request,
            allowedFilters: ['*'],
            allowedSortings: ['*'],
        );
    }

    public function customer(Hall $hall, User $user): array
    {
        $history = $this->report->customerHistory($hall->id, $user->id);

        abort_if($history === null, 404);

        return $history;
    }
}

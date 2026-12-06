<?php

namespace Expert\Application\Services\Admin;

use App\Enums\ReservationStates;
use App\Enums\Roles;
use App\Models\Expert;
use App\Models\Hall;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Expert\Application\Http\Requests\Admin\StoreHallRequest;
use Expert\Application\Services\Manager\HallManagementService;
use Expert\Domain\Exceptions\Manager\UpcomingReservationsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Shared\Facades\DataTable\DataTableFacade;
use Shared\Reports\PlatformReport;
use Throwable;

/**
 * Platform-wide views and the few actions only an admin has. Everything done
 * to a single hall (edit, delete, staff, services, discounts, reservations,
 * reports) goes through the manager endpoints, which admit an admin on any hall.
 */
class AdminService
{
    public function __construct(
        private readonly HallManagementService $halls,
        private readonly PlatformReport $report,
    ) {}

    public function overview(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->report->overview($from, $to);
    }

    /**
     * Every hall, active or not, with its owner and staff size.
     */
    public function halls(Request $request): array
    {
        $perHall = DB::table('halls')
            ->leftJoin('experts as owners', 'owners.id', '=', 'halls.owner_id')
            ->selectRaw(
                'halls.id, halls.name, halls.owner_id, '
                ."trim(coalesce(owners.first_name, '') || ' ' || coalesce(owners.last_name, '')) as owner_full_name, "
                .'owners.phone_number as owner_phone_number, halls.province_name, halls.city_name, '
                .'halls.is_active, halls.is_solo, halls.created_at, '
                .'cast((select count(*) from expert_hall where expert_hall.hall_id = halls.id and expert_hall.is_active = ?) as integer) as staff_count',
                [true],
            );

        return DataTableFacade::run(
            Hall::query()->fromSub($perHall, 'halls')->orderByDesc('id'),
            $request,
            allowedFilters: ['*'],
            allowedSortings: ['*'],
        );
    }

    /**
     * @throws Throwable
     */
    public function storeHall(StoreHallRequest $request): Hall
    {
        return $this->halls->store($request, $request->owner());
    }

    /**
     * An inactive hall is hidden from customers and cannot be booked. It cannot
     * be switched off while customers still hold upcoming bookings there.
     *
     * @throws Throwable
     */
    public function setHallActive(Hall $hall, bool $active): void
    {
        if (! $active) {
            throw_if(
                Reservation::query()
                    ->where('hall_id', $hall->id)
                    ->where('state_id', ReservationStates::Reserve->value)
                    ->where('finish_time', '>', now())
                    ->exists(),
                UpcomingReservationsException::forHall(),
            );
        }

        $hall->update(['is_active' => $active]);
    }

    /**
     * Every expert with their roles and how many halls they own.
     */
    public function experts(Request $request): array
    {
        $roleFlag = fn (Roles $role) => '(select count(*) from model_has_roles '
            .'join roles on roles.id = model_has_roles.role_id '
            .'where model_has_roles.model_id = experts.id and model_has_roles.model_type = ? '
            ."and roles.name = '{$role->value}') > 0";

        $perExpert = DB::table('experts')->selectRaw(
            'experts.id, experts.first_name, experts.last_name, experts.phone_number, experts.email, '
            .'experts.is_active, experts.is_verified, experts.created_at, '
            .'cast(case when '.$roleFlag(Roles::Manager).' then 1 else 0 end as integer) as is_manager, '
            .'cast(case when '.$roleFlag(Roles::Expert).' then 1 else 0 end as integer) as is_expert, '
            .'cast(case when '.$roleFlag(Roles::Admin).' then 1 else 0 end as integer) as is_admin, '
            .'cast((select count(*) from halls where halls.owner_id = experts.id) as integer) as halls_owned, '
            .'cast((select count(*) from expert_hall where expert_hall.expert_id = experts.id) as integer) as halls_joined',
            [Expert::class, Expert::class, Expert::class],
        );

        return DataTableFacade::run(
            Expert::query()->fromSub($perExpert, 'experts')->orderByDesc('id'),
            $request,
            allowedFilters: ['*'],
            allowedSortings: ['*'],
        );
    }

    /**
     * Every customer with their completed visits and spend across all halls.
     */
    public function customers(Request $request): array
    {
        $done = ReservationStates::Done->value;

        $perUser = DB::table('users')->selectRaw(
            'users.id, users.first_name, users.last_name, users.phone_number, users.email, '
            .'users.city_name, users.kyc_status, users.created_at, '
            .'cast((select count(*) from reservations where reservations.user_id = users.id and reservations.state_id = ?) as integer) as visits, '
            .'cast((select coalesce(sum(total_price), 0) from reservations where reservations.user_id = users.id and reservations.state_id = ?) as real) as total_spent',
            [$done, $done],
        );

        return DataTableFacade::run(
            User::query()->fromSub($perUser, 'users')->orderByDesc('id'),
            $request,
            allowedFilters: ['*'],
            allowedSortings: ['*'],
        );
    }
}

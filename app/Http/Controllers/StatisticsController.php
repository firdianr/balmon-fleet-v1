<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\User;
use App\Services\Statistics\DriverStatisticsService;
use App\Services\Statistics\EmployeeStatisticsService;
use App\Services\Statistics\VehicleStatisticsService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;

class StatisticsController extends Controller
{
    public function __construct(
        protected VehicleStatisticsService $vehicleService,
        protected DriverStatisticsService $driverService,
        protected EmployeeStatisticsService $employeeService
    ) {}

    private function resolveFilters(Request $request): array
    {
        $startDate = $request->filled('start_date')
            ? Carbon::parse($request->input('start_date'))->startOfDay()
            : Carbon::now()->startOfYear();

        $endDate = $request->filled('end_date')
            ? Carbon::parse($request->input('end_date'))->endOfDay()
            : Carbon::now()->endOfDay();

        if ($endDate->lt($startDate)) {
            $endDate = $startDate->copy()->endOfDay();
        }

        $vehicleType = $request->input('vehicle_type');
        $department  = trim((string) $request->input('department')) ?: null;

        $teamUserIds = null;
        if ($department !== null) {
            if ($department === EmployeeStatisticsService::UNASSIGNED_TEAM) {
                $teamUserIds = User::whereNull('department')
                    ->orWhere('department', '')
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
            } else {
                $teamUserIds = User::where('department', $department)
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
            }
        }

        return [$startDate, $endDate, $vehicleType, $department, $teamUserIds];
    }

    public function index(Request $request)
    {
        [$startDate, $endDate, $vehicleType, $department, $teamUserIds] = $this->resolveFilters($request);

        $vehicleStats  = $this->vehicleService->getStats($startDate, $endDate, $vehicleType, $teamUserIds);
        $driverStats   = $this->driverService->getStats($startDate, $endDate, $teamUserIds);
        $employeeStats = $this->employeeService->getStats($startDate, $endDate, $department, $teamUserIds);

        // Gabungkan daftar departemen resmi + departemen unik dari database
        $dbDepartments = User::whereNotNull('department')
            ->where('department', '!=', '')
            ->distinct()
            ->pluck('department')
            ->map(fn ($d) => trim($d))
            ->all();

        $departments = collect(array_merge(config('permissions.departments', []), $dbDepartments))
            ->unique()
            ->values();

        // Data manajemen hak akses khusus untuk Admin App
        $allowedRoles = AppSetting::getValue(
            'statistics_allowed_roles',
            config('permissions.statistics_allowed_roles', ['admin_app', 'admin_lap', 'approver'])
        );
        $allowedUserIds = array_map('intval', (array) AppSetting::getValue(
            'statistics_allowed_user_ids',
            config('permissions.statistics_allowed_user_ids', [])
        ));

        $manageableUsers = $request->user()?->isAdminApp()
            ? User::where('is_active', true)
                ->where('role', '!=', 'admin_app')
                ->orderBy('name')
                ->get(['id', 'name', 'nip', 'role', 'department'])
            : collect();

        return view('statistics.index', [
            'startDate'       => $startDate->format('Y-m-d'),
            'endDate'         => $endDate->format('Y-m-d'),
            'vehicleType'     => $vehicleType,
            'department'      => $department,
            'departments'     => $departments,
            'vehicleStats'    => $vehicleStats,
            'driverStats'     => $driverStats,
            'employeeStats'   => $employeeStats,
            'allowedRoles'    => $allowedRoles,
            'allowedUserIds'  => $allowedUserIds,
            'manageableUsers' => $manageableUsers,
        ]);
    }

    public function updatePermissions(Request $request)
    {
        abort_unless(
            $request->user()->role === 'admin_app',
            403,
            'Hanya Admin Aplikasi yang berhak mengubah hak akses statistik.'
        );
        
        $validated = $request->validate([
            'allowed_roles'      => ['nullable', 'array'],
            'allowed_roles.*'    => ['in:admin_app,admin_lap,approver,pegawai,driver'],
            'allowed_user_ids'   => ['nullable', 'array'],
            'allowed_user_ids.*' => ['integer', 'exists:users,id'],
        ]);

        // Pastikan admin_app selalu terdaftar agar tidak terkunci
        $roles = collect($validated['allowed_roles'] ?? [])
            ->push('admin_app')
            ->unique()
            ->values()
            ->all();

        $userIds = collect($validated['allowed_user_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        AppSetting::setValue('statistics_allowed_roles', $roles);
        AppSetting::setValue('statistics_allowed_user_ids', $userIds);

        return back()->with('success', 'Pengaturan hak akses statistik berhasil diperbarui.');
    }

    public function exportPdf(Request $request)
    {
        [$startDate, $endDate, $vehicleType, $department, $teamUserIds] = $this->resolveFilters($request);

        $data = [
            'startDate'     => $startDate,
            'endDate'       => $endDate,
            'vehicleType'   => $vehicleType,
            'department'    => $department,
            'vehicleStats'  => $this->vehicleService->getStats($startDate, $endDate, $vehicleType, $teamUserIds),
            'driverStats'   => $this->driverService->getStats($startDate, $endDate, $teamUserIds),
            'employeeStats' => $this->employeeService->getStats($startDate, $endDate, $department, $teamUserIds),
            'generatedAt'   => now(),
        ];

        $pdf = Pdf::loadView('statistics.pdf', $data)->setPaper('a4', 'landscape');
        $filename = 'Laporan-Statistik-BalmonFleet-' . $startDate->format('Ymd') . '-' . $endDate->format('Ymd') . '.pdf';

        return $pdf->download($filename);
    }

    public function exportExcel(Request $request)
    {
        [$startDate, $endDate, $vehicleType, $department, $teamUserIds] = $this->resolveFilters($request);

        $vehicleStats  = $this->vehicleService->getStats($startDate, $endDate, $vehicleType, $teamUserIds);
        $driverStats   = $this->driverService->getStats($startDate, $endDate, $teamUserIds);
        $employeeStats = $this->employeeService->getStats($startDate, $endDate, $department, $teamUserIds);

        $filename = 'Laporan-Statistik-BalmonFleet-' . $startDate->format('Ymd') . '-' . $endDate->format('Ymd') . '.xls';

        return response()->streamDownload(function () use ($startDate, $endDate, $vehicleType, $department, $vehicleStats, $driverStats, $employeeStats) {
            echo view('statistics.excel', compact(
                'startDate',
                'endDate',
                'vehicleType',
                'department',
                'vehicleStats',
                'driverStats',
                'employeeStats'
            ))->render();
        }, $filename, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
        ]);
    }
}
<?php

namespace App\Http\Controllers;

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

        return [$startDate, $endDate, $vehicleType];
    }

    public function index(Request $request)
    {
        [$startDate, $endDate, $vehicleType] = $this->resolveFilters($request);

        $vehicleStats  = $this->vehicleService->getStats($startDate, $endDate, $vehicleType);
        $driverStats   = $this->driverService->getStats($startDate, $endDate);
        $employeeStats = $this->employeeService->getStats($startDate, $endDate);

        return view('statistics.index', [
            'startDate'     => $startDate->format('Y-m-d'),
            'endDate'       => $endDate->format('Y-m-d'),
            'vehicleType'   => $vehicleType,
            'vehicleStats'  => $vehicleStats,
            'driverStats'   => $driverStats,
            'employeeStats' => $employeeStats,
        ]);
    }

    public function exportPdf(Request $request)
    {
        [$startDate, $endDate, $vehicleType] = $this->resolveFilters($request);

        $data = [
            'startDate'     => $startDate,
            'endDate'       => $endDate,
            'vehicleType'   => $vehicleType,
            'vehicleStats'  => $this->vehicleService->getStats($startDate, $endDate, $vehicleType),
            'driverStats'   => $this->driverService->getStats($startDate, $endDate),
            'employeeStats' => $this->employeeService->getStats($startDate, $endDate),
            'generatedAt'   => now(),
        ];

        $pdf = Pdf::loadView('statistics.pdf', $data)->setPaper('a4', 'landscape');
        $filename = 'Laporan-Statistik-BalmonFleet-' . $startDate->format('Ymd') . '-' . $endDate->format('Ymd') . '.pdf';

        return $pdf->download($filename);
    }

    public function exportExcel(Request $request)
    {
        [$startDate, $endDate, $vehicleType] = $this->resolveFilters($request);

        $vehicleStats  = $this->vehicleService->getStats($startDate, $endDate, $vehicleType);
        $driverStats   = $this->driverService->getStats($startDate, $endDate);
        $employeeStats = $this->employeeService->getStats($startDate, $endDate);

        $filename = 'Laporan-Statistik-BalmonFleet-' . $startDate->format('Ymd') . '-' . $endDate->format('Ymd') . '.xls';

        return response()->streamDownload(function () use ($startDate, $endDate, $vehicleStats, $driverStats, $employeeStats) {
            echo view('statistics.excel', compact('startDate', 'endDate', 'vehicleStats', 'driverStats', 'employeeStats'))->render();
        }, $filename, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
        ]);
    }
}
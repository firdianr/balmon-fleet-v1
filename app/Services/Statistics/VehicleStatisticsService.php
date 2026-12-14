<?php

namespace App\Services\Statistics;

use App\Models\Booking;
use App\Models\TripChecklist;
use App\Models\Vehicle;
use App\Models\VehicleLog;
use Carbon\Carbon;

class VehicleStatisticsService
{
    public function getStats(Carbon $startDate, Carbon $endDate, ?string $vehicleType = null): array
    {
        $vehiclesQuery = Vehicle::query();
        if ($vehicleType && in_array($vehicleType, ['operational', 'monitoring'])) {
            $vehiclesQuery->where('type', $vehicleType);
        }
        $vehicles = $vehiclesQuery->orderBy('code')->get();
        $vehicleIds = $vehicles->pluck('id');

        $validStatuses = ['approved', 'trip_started', 'on_trip', 'trip_completed', 'returned', 'checked', 'completed'];

        $bookings = Booking::with(['log', 'endChecklist'])
            ->whereIn('vehicle_id', $vehicleIds)
            ->whereIn('status', $validStatuses)
            ->whereBetween('start_date', [$startDate, $endDate])
            ->get();

        // Hitung total hari aktif pada rentang filter (minimal 1 hari)
        $periodDays = max(1, $startDate->copy()->startOfDay()->diffInDays($endDate->copy()->endOfDay()) + 1);

        $perVehicle = $vehicles->map(function (Vehicle $v) use ($bookings, $periodDays) {
            $vBookings = $bookings->where('vehicle_id', $v->id);
            $tripCount = $vBookings->count();

            $usedDays = 0;
            $actualHoursSum = 0;
            $actualHoursCount = 0;
            $multiDayTrips = 0;
            $washedTrips = 0;

            foreach ($vBookings as $b) {
                $bStart = Carbon::parse($b->start_date);
                $bEnd   = Carbon::parse($b->end_date);
                $days   = max(1, $bStart->copy()->startOfDay()->diffInDays($bEnd->copy()->startOfDay()) + 1);
                $usedDays += $days;

                // Cek rasio cuci mobil untuk perjalanan multi-hari (>= 1 hari penuh)
                if ($bStart->diffInDays($bEnd) >= 1) {
                    $multiDayTrips++;
                    if ($b->endChecklist && $b->endChecklist->is_washed) {
                        $washedTrips++;
                    }
                }

                // Rata-rata durasi aktual dari log keberangkatan & kepulangan
                if ($b->log && $b->log->checked_out_at && $b->log->checked_in_at) {
                    $actualHoursSum += Carbon::parse($b->log->checked_out_at)
                        ->diffInMinutes(Carbon::parse($b->log->checked_in_at)) / 60;
                    $actualHoursCount++;
                }
            }

            $utilizationRate = min(100, round(($usedDays / $periodDays) * 100, 1));
            $avgDurationHours = $actualHoursCount > 0 ? round($actualHoursSum / $actualHoursCount, 1) : 0;
            $washCompliance = $multiDayTrips > 0 ? round(($washedTrips / $multiDayTrips) * 100, 1) : 100;

            return [
                'id'               => $v->id,
                'label'            => "{$v->brand} {$v->model} ({$v->plate_number})",
                'code'             => $v->code,
                'plate_number'     => $v->plate_number,
                'brand_model'      => "{$v->brand} {$v->model}",
                'type'             => $v->type,
                'drivetrain'       => strtoupper($v->drivetrain),
                'status'           => $v->status,
                'trip_count'       => $tripCount,
                'used_days'        => $usedDays,
                'utilization_rate' => $utilizationRate,
                'avg_hours'        => $avgDurationHours,
                'wash_compliance'  => $washCompliance,
                'multi_day_trips'  => $multiDayTrips,
            ];
        })->sortByDesc('trip_count')->values();

        // Rekap distribusi sisa BBM akhir pada periode terpilih
        $fuelLevels = VehicleLog::whereIn('vehicle_id', $vehicleIds)
            ->whereHas('booking', fn ($q) => $q->whereBetween('start_date', [$startDate, $endDate]))
            ->whereNotNull('end_fuel_level')
            ->selectRaw('end_fuel_level, COUNT(*) as total')
            ->groupBy('end_fuel_level')
            ->pluck('total', 'end_fuel_level')
            ->toArray();

        return [
            'kpi' => [
                'total_units'       => $vehicles->count(),
                'available_units'   => $vehicles->where('status', 'available')->count(),
                'borrowed_units'    => $vehicles->where('status', 'borrowed')->count(),
                'maintenance_units' => $vehicles->where('status', 'maintenance')->count(),
                'total_trips'       => $bookings->count(),
                'avg_utilization'   => $perVehicle->count() > 0 ? round($perVehicle->avg('utilization_rate'), 1) : 0,
            ],
            'charts' => [
                'usage_labels' => $perVehicle->pluck('label')->values(),
                'usage_trips'  => $perVehicle->pluck('trip_count')->values(),
                'usage_days'   => $perVehicle->pluck('used_days')->values(),
                'type_split'   => [
                    'Operational' => $vehicles->where('type', 'operational')->count(),
                    'Monitoring'  => $vehicles->where('type', 'monitoring')->count(),
                ],
                'drivetrain_split' => [
                    '2WD' => $vehicles->where('drivetrain', '2wd')->count(),
                    '4WD' => $vehicles->where('drivetrain', '4wd')->count(),
                ],
                'end_fuel_distribution' => $fuelLevels,
            ],
            'table' => $perVehicle,
        ];
    }
}
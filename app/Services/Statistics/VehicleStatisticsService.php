<?php

namespace App\Services\Statistics;

use App\Models\Booking;
use App\Models\Vehicle;
use App\Models\VehicleLog;
use Carbon\Carbon;

class VehicleStatisticsService
{
    public function getStats(
        Carbon $startDate,
        Carbon $endDate,
        ?string $vehicleType = null,
        ?array $teamUserIds = null
    ): array {
        $rangeStart = $startDate->copy()->startOfDay();
        $rangeEnd   = $endDate->copy()->endOfDay();

        $vehiclesQuery = Vehicle::query();
        if ($vehicleType && in_array($vehicleType, ['operational', 'monitoring'], true)) {
            $vehiclesQuery->where('type', $vehicleType);
        }

        $vehicles   = $vehiclesQuery->orderBy('code')->get();
        $vehicleIds = $vehicles->pluck('id');

        $validStatuses = [
            'approved',
            'trip_started',
            'on_trip',
            'trip_completed',
            'returned',
            'checked',
            'completed',
        ];

        $bookings = $vehicleIds->isEmpty()
            ? collect()
            : Booking::with(['log', 'endChecklist'])
                ->whereIn('vehicle_id', $vehicleIds)
                ->whereIn('status', $validStatuses)
                ->whereBetween('start_date', [$rangeStart, $rangeEnd])
                ->get();

        // Filter berdasarkan Tim/Departemen (Pemohon atau Anggota Tim) jika dipilih
        if ($teamUserIds !== null) {
            $normalizedTeamIds = array_map('intval', $teamUserIds);

            $bookings = $bookings->filter(function (Booking $b) use ($normalizedTeamIds) {
                if (in_array((int) $b->user_id, $normalizedTeamIds, true)) {
                    return true;
                }

                if (is_array($b->participants)) {
                    foreach (array_unique(array_map('intval', $b->participants)) as $pid) {
                        if (in_array($pid, $normalizedTeamIds, true)) {
                            return true;
                        }
                    }
                }

                return false;
            })->values();
        }

        $filteredBookingIds = $bookings->pluck('id');
        $periodDays         = max(1, (int) $rangeStart->copy()->startOfDay()->diffInDays($rangeEnd->copy()->startOfDay()) + 1);

        $perVehicle = $vehicles->map(function (Vehicle $v) use ($bookings, $rangeStart, $rangeEnd, $periodDays) {
            $vBookings = $bookings->where('vehicle_id', $v->id);
            $tripCount = $vBookings->count();

            $usedDays         = 0;
            $actualHoursSum   = 0.0;
            $actualHoursCount = 0;
            $multiDayTrips    = 0;
            $washedTrips      = 0;

            foreach ($vBookings as $b) {
                $bStart      = Carbon::parse($b->start_date);
                $bEnd        = Carbon::parse($b->end_date);
                $clampedFrom = $bStart->copy()->max($rangeStart)->startOfDay();
                $clampedTo   = $bEnd->copy()->min($rangeEnd)->startOfDay();

                if ($clampedTo->gte($clampedFrom)) {
                    $usedDays += (int) $clampedFrom->diffInDays($clampedTo) + 1;
                }

                if (!$bStart->isSameDay($bEnd)) {
                    $multiDayTrips++;
                    if ($b->endChecklist && $b->endChecklist->is_washed) {
                        $washedTrips++;
                    }
                }

                if ($b->log && $b->log->checked_out_at && $b->log->checked_in_at) {
                    $checkedOut = Carbon::parse($b->log->checked_out_at);
                    $checkedIn  = Carbon::parse($b->log->checked_in_at);

                    if ($checkedIn->gt($checkedOut)) {
                        $actualHoursSum += $checkedOut->diffInMinutes($checkedIn) / 60;
                        $actualHoursCount++;
                    }
                }
            }

            $utilizationRate  = min(100, round(($usedDays / $periodDays) * 100, 1));
            $avgDurationHours = $actualHoursCount > 0 ? round($actualHoursSum / $actualHoursCount, 1) : 0;
            $washCompliance   = $multiDayTrips > 0 ? round(($washedTrips / $multiDayTrips) * 100, 1) : 100;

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

        $fuelLevels = $filteredBookingIds->isEmpty()
            ? []
            : VehicleLog::whereIn('vehicle_id', $vehicleIds)
                ->whereIn('booking_id', $filteredBookingIds)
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
                'usage_labels'          => $perVehicle->pluck('label')->values(),
                'usage_trips'           => $perVehicle->pluck('trip_count')->values(),
                'usage_days'            => $perVehicle->pluck('used_days')->values(),
                'end_fuel_distribution' => $fuelLevels,
            ],
            'table' => $perVehicle,
        ];
    }
}
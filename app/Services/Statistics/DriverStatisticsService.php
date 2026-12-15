<?php

namespace App\Services\Statistics;

use App\Models\Booking;
use App\Models\DriverAttendance;
use App\Models\User;
use Carbon\Carbon;

class DriverStatisticsService
{
    public function getStats(Carbon $startDate, Carbon $endDate, ?array $teamUserIds = null): array
    {
        $drivers = User::where('role', 'driver')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $driverIds = $drivers->pluck('id');
        $validStatuses = ['approved', 'trip_started', 'on_trip', 'trip_completed', 'returned', 'checked', 'completed'];

        $bookings = Booking::with(['log', 'startChecklist', 'endChecklist'])
            ->whereIn('driver_id', $driverIds)
            ->whereIn('status', $validStatuses)
            ->whereBetween('start_date', [$startDate, $endDate])
            ->get();

        if ($teamUserIds !== null) {
            $bookings = $bookings->filter(function (Booking $b) use ($teamUserIds) {
                if (in_array((int) $b->user_id, $teamUserIds, true)) {
                    return true;
                }
                if (is_array($b->participants)) {
                    foreach ($b->participants as $pid) {
                        if (in_array((int) $pid, $teamUserIds, true)) {
                            return true;
                        }
                    }
                }
                return false;
            })->values();
        }

        $attendances = DriverAttendance::whereIn('user_id', $driverIds)
            ->where('process_status', 'approved')
            ->where(function ($q) use ($startDate, $endDate) {
                $q->whereBetween('start_date', [$startDate, $endDate])
                  ->orWhereBetween('end_date', [$startDate, $endDate]);
            })
            ->get();

        $periodDays = max(1, $startDate->copy()->startOfDay()->diffInDays($endDate->copy()->endOfDay()) + 1);

        $perDriver = $drivers->map(function (User $driver) use ($bookings, $attendances, $startDate, $endDate, $periodDays) {
            $dBookings = $bookings->where('driver_id', $driver->id);
            $tripCount = $dBookings->count();

            $dutyDays = 0;
            $onTimeCount = 0;
            $loggedCount = 0;
            $completeChecklistCount = 0;

            foreach ($dBookings as $b) {
                $bStart = Carbon::parse($b->start_date);
                $bEnd   = Carbon::parse($b->end_date);
                $dutyDays += max(1, $bStart->copy()->startOfDay()->diffInDays($bEnd->copy()->startOfDay()) + 1);

                if ($b->log && $b->log->checked_in_at) {
                    $loggedCount++;
                    if (Carbon::parse($b->log->checked_in_at)->lte($bEnd)) {
                        $onTimeCount++;
                    }
                }

                if ($b->startChecklist && $b->endChecklist) {
                    $completeChecklistCount++;
                }
            }

            $dAttendances = $attendances->where('user_id', $driver->id);
            $absenceByType = [
                'cuti'       => 0,
                'sakit'      => 0,
                'izin'       => 0,
                'service'    => 0,
                'non_active' => 0,
            ];

            foreach ($dAttendances as $att) {
                $overlapStart = Carbon::parse($att->start_date)->max($startDate)->startOfDay();
                $overlapEnd   = Carbon::parse($att->end_date)->min($endDate)->startOfDay();
                if ($overlapEnd->gte($overlapStart)) {
                    $days = $overlapStart->diffInDays($overlapEnd) + 1;
                    $statusKey = $att->status;
                    if (isset($absenceByType[$statusKey])) {
                        $absenceByType[$statusKey] += $days;
                    }
                }
            }

            $totalAbsenceDays = array_sum($absenceByType);
            $onTimeRate = $loggedCount > 0 ? round(($onTimeCount / $loggedCount) * 100, 1) : 100;
            $checklistRate = $tripCount > 0 ? round(($completeChecklistCount / $tripCount) * 100, 1) : 100;
            $availabilityRate = max(0, round((($periodDays - min($periodDays, $totalAbsenceDays)) / $periodDays) * 100, 1));

            return [
                'id'                => $driver->id,
                'name'              => $driver->name,
                'nip'               => $driver->nip ?? '-',
                'trip_count'        => $tripCount,
                'duty_days'         => $dutyDays,
                'absence_days'      => $totalAbsenceDays,
                'absence_breakdown' => $absenceByType,
                'availability_rate' => $availabilityRate,
                'on_time_rate'      => $onTimeRate,
                'checklist_rate'    => $checklistRate,
            ];
        })->sortByDesc('trip_count')->values();

        return [
            'kpi' => [
                'total_drivers'      => $drivers->count(),
                'total_driver_trips' => $bookings->count(),
                'avg_trips_driver'   => $drivers->count() > 0 ? round($bookings->count() / $drivers->count(), 1) : 0,
                'avg_availability'   => $perDriver->count() > 0 ? round($perDriver->avg('availability_rate'), 1) : 100,
                'avg_on_time_rate'   => $perDriver->count() > 0 ? round($perDriver->avg('on_time_rate'), 1) : 100,
            ],
            'charts' => [
                'driver_names'  => $perDriver->pluck('name')->values(),
                'driver_trips'  => $perDriver->pluck('trip_count')->values(),
                'driver_days'   => $perDriver->pluck('duty_days')->values(),
                'absence_cuti'  => $perDriver->map(fn ($d) => $d['absence_breakdown']['cuti'])->values(),
                'absence_sakit' => $perDriver->map(fn ($d) => $d['absence_breakdown']['sakit'])->values(),
                'absence_izin'  => $perDriver->map(fn ($d) => $d['absence_breakdown']['izin'])->values(),
            ],
            'table' => $perDriver,
        ];
    }
}
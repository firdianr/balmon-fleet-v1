<?php

namespace App\Services\Statistics;

use App\Models\Booking;
use App\Models\DriverAttendance;
use App\Models\User;
use Carbon\Carbon;

class DriverStatisticsService
{
    public function getStats(
        Carbon $startDate,
        Carbon $endDate,
        ?array $teamUserIds = null
    ): array {
        $rangeStart = $startDate->copy()->startOfDay();
        $rangeEnd   = $endDate->copy()->endOfDay();

        $drivers = User::where('role', 'driver')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $driverIds = $drivers->pluck('id');

        $validStatuses = [
            'approved',
            'trip_started',
            'on_trip',
            'trip_completed',
            'returned',
            'checked',
            'completed',
        ];

        $bookings = $driverIds->isEmpty()
            ? collect()
            : Booking::with(['log', 'startChecklist', 'endChecklist'])
                ->whereIn('driver_id', $driverIds)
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

        // Kondisi overlap penuh agar absensi yang melampaui awal & akhir periode tetap tertangkap
        $attendances = $driverIds->isEmpty()
            ? collect()
            : DriverAttendance::whereIn('user_id', $driverIds)
                ->where('process_status', 'approved')
                ->where('start_date', '<=', $rangeEnd)
                ->where('end_date', '>=', $rangeStart)
                ->get();

        $periodDays = max(1, (int) $rangeStart->copy()->startOfDay()->diffInDays($rangeEnd->copy()->startOfDay()) + 1);

        $perDriver = $drivers->map(function (User $driver) use ($bookings, $attendances, $rangeStart, $rangeEnd, $periodDays) {
            $dBookings = $bookings->where('driver_id', $driver->id);
            $tripCount = $dBookings->count();

            $dutyDays               = 0;
            $onTimeCount            = 0;
            $loggedCount            = 0;
            $completeChecklistCount = 0;

            foreach ($dBookings as $b) {
                $bStart      = Carbon::parse($b->start_date);
                $bEnd        = Carbon::parse($b->end_date);
                $clampedFrom = $bStart->copy()->max($rangeStart)->startOfDay();
                $clampedTo   = $bEnd->copy()->min($rangeEnd)->startOfDay();

                if ($clampedTo->gte($clampedFrom)) {
                    $dutyDays += (int) $clampedFrom->diffInDays($clampedTo) + 1;
                }

                // Evaluasi ketepatan waktu pengembalian (checked_in_at <= end_date)
                if ($b->log && $b->log->checked_in_at) {
                    $loggedCount++;
                    if (Carbon::parse($b->log->checked_in_at)->lte($bEnd)) {
                        $onTimeCount++;
                    }
                }

                // Evaluasi kelengkapan checklist awal & akhir
                if ($b->startChecklist && $b->endChecklist) {
                    $completeChecklistCount++;
                }
            }

            // Hitung hari ketidakhadiran per kategori (cuti, sakit, izin, service, non_active)
            $dAttendances  = $attendances->where('user_id', $driver->id);
            $absenceByType = [
                'cuti'       => 0,
                'sakit'      => 0,
                'izin'       => 0,
                'service'    => 0,
                'non_active' => 0,
            ];

            foreach ($dAttendances as $att) {
                $overlapStart = Carbon::parse($att->start_date)->max($rangeStart)->startOfDay();
                $overlapEnd   = Carbon::parse($att->end_date)->min($rangeEnd)->startOfDay();

                if ($overlapEnd->gte($overlapStart)) {
                    $days      = (int) $overlapStart->diffInDays($overlapEnd) + 1;
                    $statusKey = $att->status;

                    if (isset($absenceByType[$statusKey])) {
                        $absenceByType[$statusKey] += $days;
                    }
                }
            }

            $totalAbsenceDays = array_sum($absenceByType);
            $onTimeRate       = $loggedCount > 0 ? round(($onTimeCount / $loggedCount) * 100, 1) : 100;
            $checklistRate    = $tripCount > 0 ? round(($completeChecklistCount / $tripCount) * 100, 1) : 100;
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
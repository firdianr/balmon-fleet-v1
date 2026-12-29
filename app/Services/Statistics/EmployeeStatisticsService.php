<?php

namespace App\Services\Statistics;

use App\Models\Booking;
use App\Models\DraftBooking;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class EmployeeStatisticsService
{
    public const UNASSIGNED_TEAM = 'Tanpa Tim / Belum Diatur';

    public function getStats(
        Carbon $startDate,
        Carbon $endDate,
        ?string $selectedDepartment = null,
        ?array $teamUserIds = null
    ): array {
        $rangeStart = $startDate->copy()->startOfDay();
        $rangeEnd   = $endDate->copy()->endOfDay();

        $selectedDepartment = $selectedDepartment !== null
            ? (trim($selectedDepartment) ?: null)
            : null;

        // Ambil seluruh user untuk peta departemen agar riwayat user nonaktif tetap akurat
        $allUsersForMap = User::orderBy('name')
            ->get(['id', 'name', 'nip', 'jabatan', 'department', 'role', 'is_active']);

        $allUsers = $allUsersForMap->where('is_active', true)->values();

        // Peta user_id => nama tim terstandar
        $userDeptMap = [];
        foreach ($allUsersForMap as $u) {
            $dept = trim((string) $u->department);
            $userDeptMap[(int) $u->id] = $dept !== '' ? $dept : self::UNASSIGNED_TEAM;
        }

        // Turunkan daftar ID tim dari sumber peta yang sama agar KPI, grafik, & tabel konsisten
        if ($selectedDepartment !== null) {
            $normalizedTeamIds = [];
            foreach ($userDeptMap as $uid => $dept) {
                if ($dept === $selectedDepartment) {
                    $normalizedTeamIds[] = (int) $uid;
                }
            }
        } elseif ($teamUserIds !== null) {
            $normalizedTeamIds = array_values(array_unique(array_map('intval', $teamUserIds)));
        } else {
            $normalizedTeamIds = null;
        }

        $allBookings = Booking::whereBetween('start_date', [$rangeStart, $rangeEnd])->get();
        $allDrafts   = DraftBooking::whereBetween('start_date', [$rangeStart, $rangeEnd])->get();

        // Filter booking & draft jika filter Tim dipilih (Pemohon atau Anggota Tim berasal dari tim tersebut)
        $bookings = $allBookings;
        $drafts   = $allDrafts;

        if ($normalizedTeamIds !== null) {
            $bookings = $allBookings->filter(function (Booking $b) use ($normalizedTeamIds) {
                if (in_array((int) $b->user_id, $normalizedTeamIds, true)) {
                    return true;
                }

                if (is_array($b->participants)) {
                    foreach (array_unique(array_map('intval', $b->participants)) as $pid) {
                        if ($pid > 0 && in_array($pid, $normalizedTeamIds, true)) {
                            return true;
                        }
                    }
                }

                return false;
            })->values();

            $drafts = $allDrafts
                ->filter(fn (DraftBooking $d) => in_array((int) $d->user_id, $normalizedTeamIds, true))
                ->values();
        }

        $totalBookings         = $bookings->count();
        $completedCount        = $bookings->where('status', 'completed')->count();
        $canceledRejectedCount = $bookings->whereIn('status', ['canceled', 'rejected'])->count();
        $cancelRate            = $totalBookings > 0 ? round(($canceledRejectedCount / $totalBookings) * 100, 1) : 0;

        $convertedDrafts     = $drafts->where('status', 'converted')->count();
        $draftConversionRate = $drafts->count() > 0 ? round(($convertedDrafts / $drafts->count()) * 100, 1) : 0;

        // Guard durasi persetujuan negatif (Carbon 3 diffInMinutes bertanda) & null created_at
        $approvalHoursSamples = $bookings
            ->filter(fn (Booking $b) => $b->created_at !== null && $b->approved_at !== null)
            ->map(function (Booking $b) {
                $createdAt  = Carbon::parse($b->created_at);
                $approvedAt = Carbon::parse($b->approved_at);

                return $approvedAt->gte($createdAt)
                    ? $createdAt->diffInMinutes($approvedAt) / 60
                    : null;
            })
            ->filter(fn ($hours) => $hours !== null);

        $avgApprovalHours = $approvalHoursSamples->isNotEmpty()
            ? round($approvalHoursSamples->avg(), 1)
            : 0;

        // =========================================================================
        // 1. AGREGASI STATISTIK PER TIM (DEPARTEMEN) — PEMOHON + ANGGOTA TIM
        // =========================================================================
        $canonicalDepts = (array) config('permissions.departments', []);
        $existingDepts  = collect($userDeptMap)->values()->unique()->all();
        $allTeamNames   = collect(array_merge($canonicalDepts, $existingDepts))
            ->map(fn ($d) => trim((string) $d))
            ->filter()
            ->unique()
            ->values();

        // Jika filter tim aktif, tampilkan hanya tim terpilih; jika tidak, tampilkan semua tim
        if ($selectedDepartment !== null) {
            $allTeamNames = collect([$selectedDepartment]);
        }

        $teamBuckets = [];
        foreach ($allTeamNames as $teamName) {
            $memberCount = $allUsers
                ->filter(fn (User $u) => ($userDeptMap[(int) $u->id] ?? self::UNASSIGNED_TEAM) === $teamName)
                ->count();

            $teamBuckets[$teamName] = [
                'department'     => $teamName,
                'member_count'   => $memberCount,
                'as_requester'   => 0,
                'as_participant' => 0,
                'total_activity' => 0,
                'completed'      => 0,
                'canceled'       => 0,
            ];
        }

        foreach ($bookings as $b) {
            $involvedTeamsInBooking = [];

            // A. Pemohon Utama
            $reqDept = $userDeptMap[(int) $b->user_id] ?? self::UNASSIGNED_TEAM;
            if (isset($teamBuckets[$reqDept])) {
                $teamBuckets[$reqDept]['as_requester']++;
                $teamBuckets[$reqDept]['total_activity']++;
                $involvedTeamsInBooking[$reqDept] = true;
            }

            // B. Anggota Tim (JSON participants, deduplikasi & tidak menghitung ulang pemohon utama)
            if (is_array($b->participants)) {
                foreach (array_unique(array_map('intval', $b->participants)) as $pid) {
                    if ($pid <= 0 || $pid === (int) $b->user_id) {
                        continue;
                    }
                    $partDept = $userDeptMap[$pid] ?? self::UNASSIGNED_TEAM;
                    if (isset($teamBuckets[$partDept])) {
                        $teamBuckets[$partDept]['as_participant']++;
                        $teamBuckets[$partDept]['total_activity']++;
                        $involvedTeamsInBooking[$partDept] = true;
                    }
                }
            }

            // C. Status perjalanan per tim yang terlibat (dihitung 1x per trip per tim)
            foreach (array_keys($involvedTeamsInBooking) as $tName) {
                if ($b->status === 'completed') {
                    $teamBuckets[$tName]['completed']++;
                } elseif (in_array($b->status, ['canceled', 'rejected'], true)) {
                    $teamBuckets[$tName]['canceled']++;
                }
            }
        }

        // Sembunyikan bucket "Tanpa Tim" jika 0 member aktif dan 0 aktivitas (kecuali sedang difilter eksplisit)
        if (
            isset($teamBuckets[self::UNASSIGNED_TEAM])
            && $selectedDepartment !== self::UNASSIGNED_TEAM
            && $teamBuckets[self::UNASSIGNED_TEAM]['member_count'] === 0
            && $teamBuckets[self::UNASSIGNED_TEAM]['total_activity'] === 0
        ) {
            unset($teamBuckets[self::UNASSIGNED_TEAM]);
        }

        $perTeam = collect($teamBuckets)
            ->sortByDesc('total_activity')
            ->values();

        // =========================================================================
        // 2. AGREGASI STATISTIK PER NAMA PEGAWAI
        // =========================================================================
        $participantCounts = [];
        foreach ($bookings as $b) {
            if (is_array($b->participants)) {
                foreach (array_unique(array_map('intval', $b->participants)) as $pid) {
                    if ($pid > 0 && $pid !== (int) $b->user_id) {
                        $participantCounts[$pid] = ($participantCounts[$pid] ?? 0) + 1;
                    }
                }
            }
        }

        $bookingsByUser = $bookings->groupBy(fn (Booking $b) => (int) $b->user_id);

        $targetUsers = $selectedDepartment !== null
            ? $allUsersForMap->filter(fn (User $u) => ($userDeptMap[(int) $u->id] ?? self::UNASSIGNED_TEAM) === $selectedDepartment)
            : ($normalizedTeamIds !== null
                ? $allUsersForMap->filter(fn (User $u) => in_array((int) $u->id, $normalizedTeamIds, true))
                : $allUsersForMap);

        $perEmployee = $targetUsers->map(function (User $u) use ($bookingsByUser, $participantCounts, $userDeptMap) {
            $uid           = (int) $u->id;
            $uBookings     = $bookingsByUser->get($uid, collect());
            $asRequester   = $uBookings->count();
            $asParticipant = $participantCounts[$uid] ?? 0;
            $completed     = $uBookings->where('status', 'completed')->count();
            $canceled      = $uBookings->whereIn('status', ['canceled', 'rejected'])->count();

            return [
                'id'             => $u->id,
                'name'           => $u->name,
                'nip'            => $u->nip ?? '-',
                'jabatan'        => $u->jabatan ?? '-',
                'department'     => $userDeptMap[$uid] ?? self::UNASSIGNED_TEAM,
                'is_active'      => (bool) $u->is_active,
                'as_requester'   => $asRequester,
                'as_participant' => $asParticipant,
                'total_activity' => $asRequester + $asParticipant,
                'completed'      => $completed,
                'canceled'       => $canceled,
            ];
        })->filter(fn (array $row) => $row['total_activity'] > 0)
          ->sortByDesc('total_activity')
          ->values();

        // Tren Bulanan
        $bookingsByMonth  = $bookings->groupBy(fn (Booking $b) => Carbon::parse($b->start_date)->format('Y-m'));
        $period           = CarbonPeriod::create($rangeStart->copy()->startOfMonth(), '1 month', $rangeEnd->copy()->endOfMonth());
        $monthLabels      = [];
        $monthlyTotal     = [];
        $monthlyCompleted = [];
        $monthlyCanceled  = [];

        foreach ($period as $dt) {
            $ym            = $dt->format('Y-m');
            $monthLabels[] = $dt->translatedFormat('M Y');

            $inMonth            = $bookingsByMonth->get($ym, collect());
            $monthlyTotal[]     = $inMonth->count();
            $monthlyCompleted[] = $inMonth->where('status', 'completed')->count();
            $monthlyCanceled[]  = $inMonth->whereIn('status', ['canceled', 'rejected'])->count();
        }

        $top10Employees = $perEmployee->take(10);

        return [
            'kpi' => [
                'total_requests'        => $totalBookings,
                'completed_trips'       => $completedCount,
                'draft_conversion_rate' => $draftConversionRate,
                'cancel_reject_rate'    => $cancelRate,
                'avg_approval_hours'    => $avgApprovalHours,
            ],
            'charts' => [
                'month_labels'      => $monthLabels,
                'monthly_total'     => $monthlyTotal,
                'monthly_completed' => $monthlyCompleted,
                'monthly_canceled'  => $monthlyCanceled,
                'top_emp_names'     => $top10Employees->pluck('name')->values(),
                'top_emp_requester' => $top10Employees->pluck('as_requester')->values(),
                'top_emp_team'      => $top10Employees->pluck('as_participant')->values(),
                'team_labels'       => $perTeam->pluck('department')->values(),
                'team_requester'    => $perTeam->pluck('as_requester')->values(),
                'team_participant'  => $perTeam->pluck('as_participant')->values(),
            ],
            'teams' => $perTeam,
            'table' => $perEmployee,
        ];
    }
}
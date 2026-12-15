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

    public function getStats(Carbon $startDate, Carbon $endDate, ?string $selectedDepartment = null, ?array $teamUserIds = null): array
    {
        $allUsers = User::where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'nip', 'jabatan', 'department', 'role']);

        // Peta user_id => nama tim terstandar
        $userDeptMap = [];
        foreach ($allUsers as $u) {
            $dept = trim((string) $u->department);
            $userDeptMap[(int) $u->id] = $dept !== '' ? $dept : self::UNASSIGNED_TEAM;
        }

        $allBookings = Booking::with('user')
            ->whereBetween('start_date', [$startDate, $endDate])
            ->get();

        $allDrafts = DraftBooking::whereBetween('start_date', [$startDate, $endDate])->get();

        // Filter booking & draft jika filter Tim dipilih (Pemohon atau Anggota Tim berasal dari tim tersebut)
        $bookings = $allBookings;
        $drafts = $allDrafts;

        if ($teamUserIds !== null) {
            $bookings = $allBookings->filter(function (Booking $b) use ($teamUserIds) {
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

            $drafts = $allDrafts->filter(fn (DraftBooking $d) => in_array((int) $d->user_id, $teamUserIds, true))->values();
        }

        $totalBookings = $bookings->count();
        $completedCount = $bookings->where('status', 'completed')->count();
        $canceledRejectedCount = $bookings->whereIn('status', ['canceled', 'rejected'])->count();
        $cancelRate = $totalBookings > 0 ? round(($canceledRejectedCount / $totalBookings) * 100, 1) : 0;

        $convertedDrafts = $drafts->where('status', 'converted')->count();
        $draftConversionRate = $drafts->count() > 0 ? round(($convertedDrafts / $drafts->count()) * 100, 1) : 0;

        $approvedBookings = $bookings->whereNotNull('approved_at');
        $avgApprovalHours = $approvedBookings->count() > 0
            ? round($approvedBookings->avg(fn ($b) => Carbon::parse($b->created_at)->diffInMinutes(Carbon::parse($b->approved_at)) / 60), 1)
            : 0;

        // =========================================================================
        // 1. AGREGASI STATISTIK PER TIM (DEPARTEMEN) — PEMOHON + ANGGOTA TIM
        // =========================================================================
        $canonicalDepts = config('permissions.departments', []);
        $existingDepts = collect($userDeptMap)->values()->unique()->all();
        $allTeamNames = collect(array_merge($canonicalDepts, $existingDepts))
            ->map(fn ($d) => trim((string) $d))
            ->filter()
            ->unique()
            ->values();

        // Jika filter tim aktif, tampilkan hanya tim terpilih; jika tidak, tampilkan semua tim
        if ($selectedDepartment) {
            $allTeamNames = collect([$selectedDepartment]);
        }

        $teamBuckets = [];
        foreach ($allTeamNames as $teamName) {
            $memberCount = $allUsers->filter(fn ($u) => ($userDeptMap[(int) $u->id] ?? self::UNASSIGNED_TEAM) === $teamName)->count();
            // Sembunyikan bucket "Tanpa Tim" jika 0 member dan 0 aktivitas
            if ($teamName === self::UNASSIGNED_TEAM && $memberCount === 0) {
                continue;
            }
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

        foreach ($allBookings as $b) {
            $involvedTeamsInBooking = [];

            // A. Pemohon Utama
            $reqDept = $userDeptMap[(int) $b->user_id] ?? self::UNASSIGNED_TEAM;
            if (isset($teamBuckets[$reqDept])) {
                $teamBuckets[$reqDept]['as_requester']++;
                $teamBuckets[$reqDept]['total_activity']++;
                $involvedTeamsInBooking[$reqDept] = true;
            }

            // B. Anggota Tim (JSON participants, tidak menghitung ulang pemohon utama)
            if (is_array($b->participants)) {
                foreach ($b->participants as $participantId) {
                    $pid = (int) $participantId;
                    if ($pid === (int) $b->user_id) {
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

        $perTeam = collect($teamBuckets)
            ->sortByDesc('total_activity')
            ->values();

        // =========================================================================
        // 2. AGREGASI STATISTIK PER NAMA PEGAWAI
        // =========================================================================
        $participantCounts = [];
        foreach ($allBookings as $b) {
            if (is_array($b->participants)) {
                foreach ($b->participants as $participantId) {
                    $pid = (int) $participantId;
                    if ($pid !== (int) $b->user_id) {
                        $participantCounts[$pid] = ($participantCounts[$pid] ?? 0) + 1;
                    }
                }
            }
        }

        $targetUsers = $selectedDepartment
            ? $allUsers->filter(fn ($u) => ($userDeptMap[(int) $u->id] ?? self::UNASSIGNED_TEAM) === $selectedDepartment)
            : $allUsers;

        $perEmployee = $targetUsers->map(function (User $u) use ($allBookings, $participantCounts, $userDeptMap) {
            $uBookings = $allBookings->where('user_id', $u->id);
            $asRequester = $uBookings->count();
            $asParticipant = $participantCounts[$u->id] ?? 0;
            $completed = $uBookings->where('status', 'completed')->count();
            $canceled = $uBookings->whereIn('status', ['canceled', 'rejected'])->count();

            return [
                'id'             => $u->id,
                'name'           => $u->name,
                'nip'            => $u->nip ?? '-',
                'jabatan'        => $u->jabatan ?? '-',
                'department'     => $userDeptMap[(int) $u->id] ?? self::UNASSIGNED_TEAM,
                'as_requester'   => $asRequester,
                'as_participant' => $asParticipant,
                'total_activity' => $asRequester + $asParticipant,
                'completed'      => $completed,
                'canceled'       => $canceled,
            ];
        })->filter(fn ($row) => $row['total_activity'] > 0)
          ->sortByDesc('total_activity')
          ->values();

        // Tren Bulanan
        $period = CarbonPeriod::create($startDate->copy()->startOfMonth(), '1 month', $endDate->copy()->endOfMonth());
        $monthLabels = [];
        $monthlyTotal = [];
        $monthlyCompleted = [];
        $monthlyCanceled = [];

        foreach ($period as $dt) {
            $ym = $dt->format('Y-m');
            $monthLabels[] = $dt->translatedFormat('M Y');

            $inMonth = $bookings->filter(fn ($b) => Carbon::parse($b->start_date)->format('Y-m') === $ym);
            $monthlyTotal[] = $inMonth->count();
            $monthlyCompleted[] = $inMonth->where('status', 'completed')->count();
            $monthlyCanceled[] = $inMonth->whereIn('status', ['canceled', 'rejected'])->count();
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
                'month_labels'       => $monthLabels,
                'monthly_total'      => $monthlyTotal,
                'monthly_completed'  => $monthlyCompleted,
                'monthly_canceled'   => $monthlyCanceled,
                'top_emp_names'      => $top10Employees->pluck('name')->values(),
                'top_emp_requester'  => $top10Employees->pluck('as_requester')->values(),
                'top_emp_team'       => $top10Employees->pluck('as_participant')->values(),
                'team_labels'        => $perTeam->pluck('department')->values(),
                'team_requester'     => $perTeam->pluck('as_requester')->values(),
                'team_participant'   => $perTeam->pluck('as_participant')->values(),
            ],
            'teams' => $perTeam,
            'table' => $perEmployee,
        ];
    }
}
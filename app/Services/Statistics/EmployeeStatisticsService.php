<?php

namespace App\Services\Statistics;

use App\Models\Booking;
use App\Models\DraftBooking;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class EmployeeStatisticsService
{
    public function getStats(Carbon $startDate, Carbon $endDate): array
    {
        $bookings = Booking::with('user')
            ->whereBetween('start_date', [$startDate, $endDate])
            ->get();

        $drafts = DraftBooking::whereBetween('start_date', [$startDate, $endDate])->get();

        $totalBookings = $bookings->count();
        $completedCount = $bookings->where('status', 'completed')->count();
        $canceledRejectedCount = $bookings->whereIn('status', ['canceled', 'rejected'])->count();
        $cancelRate = $totalBookings > 0 ? round(($canceledRejectedCount / $totalBookings) * 100, 1) : 0;

        $convertedDrafts = $drafts->where('status', 'converted')->count();
        $draftConversionRate = $drafts->count() > 0 ? round(($convertedDrafts / $drafts->count()) * 100, 1) : 0;

        // Rata-rata waktu approval (jam) sejak pengajuan dibuat hingga disetujui Approver
        $approvedBookings = $bookings->whereNotNull('approved_at');
        $avgApprovalHours = $approvedBookings->count() > 0
            ? round($approvedBookings->avg(fn ($b) => Carbon::parse($b->created_at)->diffInMinutes(Carbon::parse($b->approved_at)) / 60), 1)
            : 0;

        // Rekap per Nama Pegawai (Sebagai Pemohon Utama + Sebagai Anggota Tim di JSON participants)
        $users = User::where('is_active', true)->orderBy('name')->get(['id', 'name', 'nip', 'jabatan', 'role']);
        $participantCounts = [];

        foreach ($bookings as $b) {
            if (is_array($b->participants)) {
                foreach ($b->participants as $participantId) {
                    $pid = (int) $participantId;
                    if ($pid !== (int) $b->user_id) {
                        $participantCounts[$pid] = ($participantCounts[$pid] ?? 0) + 1;
                    }
                }
            }
        }

        $perEmployee = $users->map(function (User $u) use ($bookings, $participantCounts) {
            $uBookings = $bookings->where('user_id', $u->id);
            $asRequester = $uBookings->count();
            $asParticipant = $participantCounts[$u->id] ?? 0;
            $completed = $uBookings->where('status', 'completed')->count();
            $canceled = $uBookings->whereIn('status', ['canceled', 'rejected'])->count();

            return [
                'id'             => $u->id,
                'name'           => $u->name,
                'nip'            => $u->nip ?? '-',
                'jabatan'        => $u->jabatan ?? '-',
                'as_requester'   => $asRequester,
                'as_participant' => $asParticipant,
                'total_activity' => $asRequester + $asParticipant,
                'completed'      => $completed,
                'canceled'       => $canceled,
            ];
        })->filter(fn ($row) => $row['total_activity'] > 0)
          ->sortByDesc('total_activity')
          ->values();

        // Tren Bulanan pada rentang tanggal terpilih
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

        // Top 10 Kota Tujuan & Proporsi Jenis Surat
        $topDestinations = $bookings->groupBy(fn ($b) => trim($b->destination))
            ->map(fn ($items, $dest) => ['destination' => $dest ?: 'Tidak Disebutkan', 'total' => $items->count()])
            ->sortByDesc('total')
            ->take(8)
            ->values();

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
                'letter_type_split' => [
                    'Surat Tugas' => $bookings->where('letter_type', 'surat_tugas')->count(),
                    'Nota Dinas'  => $bookings->where('letter_type', 'nota_dinas')->count(),
                ],
                'top_destinations' => $topDestinations,
            ],
            'table' => $perEmployee,
        ];
    }
}
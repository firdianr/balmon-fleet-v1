<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\DriverAttendance;
use App\Models\User;
use App\Services\WhatsAppService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class DriverCalendarController extends Controller
{
    private const ACTIVE_BOOKING_STATUSES = [
        'approved',
        'trip_started',
        'on_trip',
        'trip_completed',
        'returned',
        'checked',
        'completed',
    ];

    public function index()
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();
        $isAdmin     = in_array($currentUser->role, ['admin_app', 'admin_lap'], true);

        // 1. Ambil daftar seluruh driver
        $drivers = User::where('role', 'driver')->orderBy('name')->get();

        // 2. Ambil data penugasan dinas
        $bookingQuery = Booking::with(['user', 'vehicle', 'driver'])
            ->whereNotNull('driver_id')
            ->whereIn('status', self::ACTIVE_BOOKING_STATUSES);

        if ($currentUser->role === 'driver') {
            $bookingQuery->where('driver_id', $currentUser->id);
        }

        $events = $bookingQuery->get()->map(function ($b) {
            return [
                'id'               => $b->id,
                'type'             => 'booking',
                'driver_id'        => $b->driver_id,
                'driver_name'      => $b->driver->name ?? 'Driver',
                'driver_photo'     => $b->driver?->profile_photo,
                'driver_photo_url' => $b->driver?->profile_photo_url,
                'user_name'        => $b->user->name ?? '-',
                'department'       => $b->user->department ?? '-',
                'vehicle_name'     => $b->vehicle ? ($b->vehicle->brand . ' ' . $b->vehicle->model) : 'Armada Operasional',
                'plate_number'     => $b->vehicle->plate_number ?? '-',
                'destination'      => $b->destination,
                'purpose'          => $b->purpose,
                'status'           => $b->status,
                'start_date'       => $b->start_date->format('Y-m-d'),
                'end_date'         => $b->end_date->format('Y-m-d'),
            ];
        });

        // 3. Ambil data ketidakhadiran (Cuti, Sakit, Izin, Service, Non-Aktif)
        $attendanceQuery = DriverAttendance::with(['driver', 'creator', 'actionBy']);

        if ($currentUser->role === 'driver') {
            $attendanceQuery->where('user_id', $currentUser->id);
        }

        $attendances = $attendanceQuery->get()->map(function ($att) use ($currentUser, $isAdmin) {
            $canViewPrivate = $isAdmin || (int) $att->user_id === (int) $currentUser->id;

            return [
                'id'               => $att->id,
                'type'             => 'attendance',
                'driver_id'        => $att->user_id,
                'driver_name'      => $att->driver->name ?? 'Driver',
                'driver_photo'     => $att->driver?->profile_photo,
                'driver_photo_url' => $att->driver?->profile_photo_url,
                'status'           => $att->status,
                'process_status'   => $att->process_status,
                'attachment_url'   => ($canViewPrivate && $att->attachment_file) ? Storage::url($att->attachment_file) : null,
                'notes'            => $canViewPrivate ? ($att->notes ?? '-') : '-',
                'rejection_note'   => $canViewPrivate ? ($att->rejection_note ?? '-') : '-',
                'created_by_name'  => $att->creator->name ?? '-',
                'action_by_name'   => $att->actionBy->name ?? '-',
                'start_date'       => $att->start_date->format('Y-m-d'),
                'end_date'         => $att->end_date->format('Y-m-d'),
            ];
        });

        return view('calendar.drivers', compact('drivers', 'events', 'attendances', 'currentUser'));
    }

    public function storeAttendance(Request $request)
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();

        if (! in_array($currentUser->role, ['driver', 'admin_lap', 'admin_app'], true)) {
            abort(403, 'Akses ditolak.');
        }

        $isDriver = $currentUser->role === 'driver';

        $validated = $request->validate([
            'user_id' => $isDriver
                ? ['nullable']
                : ['required', Rule::exists('users', 'id')->where('role', 'driver')],
            'status'          => ['required', 'in:cuti,sakit,izin,service,non_active'],
            'start_date'      => ['required', 'date_format:Y-m-d'],
            'end_date'        => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'notes'           => ['nullable', 'string', 'max:500'],
            'attachment_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $targetDriverId = $isDriver ? $currentUser->id : (int) $validated['user_id'];
        $startDate      = Carbon::parse($validated['start_date'])->setTime(0, 1, 0);
        $endDate        = Carbon::parse($validated['end_date'])->setTime(23, 59, 59);

        $hasDuplicate = DriverAttendance::where('user_id', $targetDriverId)
            ->whereIn('process_status', ['pending', 'approved'])
            ->where('start_date', '<=', $endDate)
            ->where('end_date', '>=', $startDate)
            ->exists();

        if ($hasDuplicate) {
            return back()
                ->withInput()
                ->withErrors(['start_date' => 'Sudah terdapat pengajuan atau catatan ketidakhadiran yang tumpang tindih pada periode tersebut.']);
        }

        $processStatus = $isDriver ? 'pending' : 'approved';

        $filePath = null;
        if ($request->hasFile('attachment_file')) {
            $filePath = $request->file('attachment_file')->store('attendance_proofs', 'public');
        }

        try {
            $attendance = DriverAttendance::create([
                'user_id'         => $targetDriverId,
                'status'          => $validated['status'],
                'process_status'  => $processStatus,
                'attachment_file' => $filePath,
                'start_date'      => $startDate,
                'end_date'        => $endDate,
                'notes'           => $validated['notes'] ?? null,
                'created_by'      => $currentUser->id,
                'action_by'       => $isDriver ? null : $currentUser->id,
                'action_at'       => $isDriver ? null : now(),
            ]);
        } catch (\Throwable $e) {
            if ($filePath) {
                Storage::disk('public')->delete($filePath);
            }

            throw $e;
        }

        if ($isDriver) {
            $adminUsers = User::whereIn('role', ['admin_lap', 'admin_app'])
                ->where('is_active', true)
                ->whereNotNull('phone')
                ->get();

            $msg = "📩 *PENGAJUAN IZIN/CUTI DRIVER BARU*\n\n"
                . 'Driver *' . $currentUser->name . '* mengajukan ' . strtoupper($attendance->status) . ".\n"
                . '📅 Periode: ' . $attendance->start_date->format('d/m/Y') . ' s/d ' . $attendance->end_date->format('d/m/Y') . "\n"
                . '📝 Ket: ' . ($attendance->notes ?? '-') . "\n\n"
                . 'Mohon lakukan peninjauan dan persetujuan di Sistem Balmon Fleet.';

            foreach ($adminUsers as $admin) {
                try {
                    WhatsAppService::sendMessage($admin->phone, $msg);
                } catch (\Throwable $e) {
                    Log::error('Gagal mengirim WA pengajuan izin driver ke admin: ' . $e->getMessage());
                }
            }
        }

        $activeTripCount = Booking::where('driver_id', $targetDriverId)
            ->whereIn('status', ['waiting', 'approved', 'trip_started', 'on_trip'])
            ->where('start_date', '<=', $endDate)
            ->where('end_date', '>=', $startDate)
            ->count();

        $msgSuccess = $isDriver
            ? 'Pengajuan izin/cuti berhasil terkirim. Menunggu persetujuan Admin Lapangan.'
            : 'Ketidakhadiran driver berhasil dicatat dan disahkan.';

        if ($activeTripCount > 0) {
            $msgSuccess .= " Perhatian: Driver memiliki {$activeTripCount} penugasan aktif pada periode tersebut yang perlu ditinjau ulang.";
        }

        return back()->with('success', $msgSuccess);
    }

    public function updateAttendance(Request $request, $id)
    {
        $attendance = DriverAttendance::findOrFail($id);

        /** @var User $currentUser */
        $currentUser = Auth::user();

        if (! in_array($currentUser->role, ['driver', 'admin_lap', 'admin_app'], true)) {
            abort(403, 'Akses ditolak.');
        }

        if ($currentUser->role === 'driver') {
            if ((int) $attendance->user_id !== (int) $currentUser->id) {
                abort(403, 'Anda tidak memiliki akses untuk mengubah data ini.');
            }

            if ($attendance->process_status !== 'pending') {
                abort(403, 'Pengajuan yang sudah diproses tidak dapat diubah.');
            }
        }

        $validated = $request->validate([
            'status'          => ['required', 'in:cuti,sakit,izin,service,non_active'],
            'start_date'      => ['required', 'date'],
            'end_date'        => ['required', 'date', 'after_or_equal:start_date'],
            'notes'           => ['nullable', 'string', 'max:500'],
            'attachment_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $validated['start_date'] = Carbon::parse($validated['start_date'])->setTime(0, 1, 0);
        $validated['end_date']   = Carbon::parse($validated['end_date'])->setTime(23, 59, 59);

        $hasDuplicate = DriverAttendance::where('user_id', $attendance->user_id)
            ->where('id', '!=', $attendance->id)
            ->whereIn('process_status', ['pending', 'approved'])
            ->where('start_date', '<=', $validated['end_date'])
            ->where('end_date', '>=', $validated['start_date'])
            ->exists();

        if ($hasDuplicate) {
            return back()
                ->withInput()
                ->withErrors(['start_date' => 'Sudah terdapat pengajuan atau catatan ketidakhadiran lain yang tumpang tindih pada periode tersebut.']);
        }

        $newFilePath = null;
        $oldFilePath = null;

        if ($request->hasFile('attachment_file')) {
            $newFilePath                  = $request->file('attachment_file')->store('attendance_proofs', 'public');
            $oldFilePath                  = $attendance->attachment_file;
            $validated['attachment_file'] = $newFilePath;
        }

        try {
            $attendance->update($validated);
        } catch (\Throwable $e) {
            if ($newFilePath) {
                Storage::disk('public')->delete($newFilePath);
            }

            throw $e;
        }

        if ($oldFilePath && Storage::disk('public')->exists($oldFilePath)) {
            Storage::disk('public')->delete($oldFilePath);
        }

        return back()->with('success', 'Status ketidakhadiran driver berhasil diperbarui.');
    }

    public function approveAttendance(Request $request, $id)
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();

        if (! in_array($currentUser->role, ['admin_app', 'admin_lap'], true)) {
            abort(403, 'Akses ditolak. Hanya Admin yang dapat memproses pengajuan izin driver.');
        }

        $validated = $request->validate([
            'process_status' => ['required', 'in:approved,rejected'],
            'rejection_note' => ['nullable', 'required_if:process_status,rejected', 'string', 'max:500'],
        ]);

        $attendance = DB::transaction(function () use ($id, $validated, $currentUser) {
            $locked = DriverAttendance::whereKey($id)->lockForUpdate()->firstOrFail();

            if ($locked->process_status !== 'pending') {
                return null;
            }

            $locked->update([
                'process_status' => $validated['process_status'],
                'rejection_note' => $validated['process_status'] === 'rejected' ? $validated['rejection_note'] : null,
                'action_by'      => $currentUser->id,
                'action_at'      => now(),
            ]);

            return $locked;
        });

        if (! $attendance) {
            return back()->withErrors(['error' => 'Pengajuan izin driver ini sudah diproses sebelumnya.']);
        }

        $attendance->load('driver');

        if ($attendance->driver && ! empty($attendance->driver->phone)) {
            $statusText = $validated['process_status'] === 'approved' ? 'DISETUJUI ✅' : 'DITOLAK ❌';
            $msg = "📌 *STATUS PENGAJUAN IZIN/CUTI DRIVER*\n\n"
                . 'Halo *' . $attendance->driver->name . "*,\n"
                . 'Pengajuan ' . strtoupper($attendance->status) . ' Anda periode (' . $attendance->start_date->format('d/m/Y') . ') telah *' . $statusText . "* oleh Admin.\n";

            if ($validated['process_status'] === 'rejected') {
                $msg .= 'Alasan Penolakan: ' . $validated['rejection_note'];
            }

            try {
                WhatsAppService::sendMessage($attendance->driver->phone, $msg);
            } catch (\Throwable $e) {
                Log::error('Gagal mengirim WA status pengajuan izin ke driver: ' . $e->getMessage());
            }
        }

        return back()->with('success', 'Status pengajuan izin driver berhasil diproses.');
    }

    public function destroyAttendance($id)
    {
        $attendance = DriverAttendance::findOrFail($id);

        /** @var User $currentUser */
        $currentUser = Auth::user();

        if (! in_array($currentUser->role, ['driver', 'admin_lap', 'admin_app'], true)) {
            abort(403, 'Akses ditolak.');
        }

        if ($currentUser->role === 'driver') {
            if ((int) $attendance->user_id !== (int) $currentUser->id) {
                abort(403, 'Anda tidak memiliki akses untuk menghapus data ini.');
            }

            if ($attendance->process_status !== 'pending') {
                abort(403, 'Pengajuan yang sudah diproses tidak dapat dihapus oleh driver.');
            }
        }

        $attachmentPath = $attendance->attachment_file;
        $attendance->delete();

        if ($attachmentPath && Storage::disk('public')->exists($attachmentPath)) {
            Storage::disk('public')->delete($attachmentPath);
        }

        return back()->with('success', 'Status ketidakhadiran driver berhasil dibatalkan/dihapus.');
    }
}
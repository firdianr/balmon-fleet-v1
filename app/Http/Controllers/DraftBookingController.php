<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\DraftBooking;
use App\Models\DriverAttendance;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\WhatsAppService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DraftBookingController extends Controller
{
    private const ACTIVE_SCHEDULE_STATUSES = [
        'waiting',
        'approved',
        'trip_started',
        'on_trip',
        'trip_completed',
        'returned',
        'checked',
    ];

    private function sendWhatsAppSafe(?string $phone, string $message, string $context): void
    {
        if (empty($phone)) {
            return;
        }

        try {
            WhatsAppService::sendMessage($phone, $message);
        } catch (\Throwable $e) {
            Log::error("Gagal mengirim WA ({$context}): " . $e->getMessage());
        }
    }

    private function sendBulkWhatsAppSafe(array $phones, string $message, string $context): void
    {
        $filtered = array_values(array_filter($phones));
        if (empty($filtered)) {
            return;
        }

        try {
            WhatsAppService::sendBulkMessage($filtered, $message);
        } catch (\Throwable $e) {
            Log::error("Gagal mengirim WA massal ({$context}): " . $e->getMessage());
        }
    }

    /**
     * Menampilkan daftar draft permohonan armada (Layer 1).
     */
    public function index(Request $request)
    {
        /** @var User $user */
        $user = Auth::user();

        $baseQuery = DraftBooking::query()
            ->when(! in_array($user->role, ['admin_app', 'admin_lap', 'approver'], true), function ($query) use ($user) {
                $query->where(function ($q) use ($user) {
                    $q->where('user_id', $user->id)
                        ->orWhere('driver_id', $user->id);
                });
            });

        $statusCounts = [
            'all'       => (clone $baseQuery)->count(),
            'draft'     => (clone $baseQuery)->where('status', 'draft')->count(),
            'approved'  => (clone $baseQuery)->where('status', 'approved')->count(),
            'converted' => (clone $baseQuery)->where('status', 'converted')->count(),
            'rejected'  => (clone $baseQuery)->where('status', 'rejected')->count(),
        ];

        $statusFilter = (string) $request->query('status', 'all');
        $search       = Str::limit(trim((string) $request->query('search', '')), 100, '');
        $escapedSearch = addcslashes($search, '%_\\');

        $drafts = (clone $baseQuery)
            ->with(['user', 'vehicle', 'driver', 'reviewer', 'booking'])
            ->when(in_array($statusFilter, ['draft', 'approved', 'converted', 'rejected'], true), function ($query) use ($statusFilter) {
                $query->where('status', $statusFilter);
            })
            ->when($search !== '', function ($query) use ($escapedSearch) {
                $like = "%{$escapedSearch}%";
                $query->where(function ($q) use ($like) {
                    $q->whereHas('user', function ($uq) use ($like) {
                        $uq->where('name', 'like', $like)
                            ->orWhere('nip', 'like', $like);
                    })
                        ->orWhereHas('driver', function ($dq) use ($like) {
                            $dq->where('name', 'like', $like);
                        })
                        ->orWhereHas('vehicle', function ($vq) use ($like) {
                            $vq->where('brand', 'like', $like)
                                ->orWhere('model', 'like', $like)
                                ->orWhere('plate_number', 'like', $like);
                        });
                });
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();

        $vehicles = Vehicle::where('status', '!=', 'maintenance')
            ->orderBy('code', 'asc')
            ->get();

        $drivers = User::where('role', 'driver')
            ->where('is_active', true)
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'nip', 'phone', 'slug', 'role', 'profile_photo', 'updated_at']);

        $attendances = DriverAttendance::where('process_status', 'approved')
            ->where('end_date', '>=', Carbon::today())
            ->get(['id', 'user_id', 'start_date', 'end_date', 'status']);

        $activeBookings = Booking::whereIn('status', self::ACTIVE_SCHEDULE_STATUSES)
            ->whereNotNull('vehicle_id')
            ->select('id', 'vehicle_id', 'driver_id', 'start_date', 'end_date')
            ->get()
            ->map(function ($b) {
                return [
                    'id'         => $b->id,
                    'vehicle_id' => $b->vehicle_id,
                    'driver_id'  => $b->driver_id,
                    'start_date' => $b->start_date->format('Y-m-d H:i:s'),
                    'end_date'   => $b->end_date->format('Y-m-d H:i:s'),
                ];
            });

        return view('draft_bookings.index', compact(
            'drafts',
            'vehicles',
            'drivers',
            'attendances',
            'activeBookings',
            'statusCounts',
            'statusFilter',
            'search'
        ));
    }

    /**
     * Menampilkan formulir pengajuan draft permohonan baru.
     */
    public function create()
    {
        $vehicles = Vehicle::where('status', '!=', 'maintenance')
            ->orderBy('type', 'asc')
            ->orderBy('brand', 'asc')
            ->get();

        $drivers = User::where('role', 'driver')
            ->where('is_active', true)
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'nip', 'phone', 'slug', 'role', 'profile_photo', 'updated_at']);

        return view('draft_bookings.create', compact('vehicles', 'drivers'));
    }

    /**
     * Menyimpan data draft permohonan armada baru.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'start_date' => ['required', 'date', 'after_or_equal:today'],
            'end_date'   => ['required', 'date', 'after_or_equal:start_date'],
            'driver_id'  => ['nullable', Rule::exists('users', 'id')->where('role', 'driver')->where('is_active', true)],
            'drivetrain' => ['required', 'in:2wd,4wd'],
            'vehicle_id' => [
                'nullable',
                'required_if:drivetrain,4wd',
                Rule::exists('vehicles', 'id')->where(fn ($query) => $query->where('status', '!=', 'maintenance')),
            ],
        ], [
            'start_date.required'       => 'Waktu mulai peminjaman wajib diisi.',
            'start_date.after_or_equal' => 'Waktu mulai minimal hari ini.',
            'end_date.required'         => 'Waktu selesai peminjaman wajib diisi.',
            'end_date.after_or_equal'   => 'Waktu selesai tidak boleh sebelum waktu mulai.',
            'drivetrain.required'       => 'Pilih sistem penggerak roda (2WD / 4WD).',
            'vehicle_id.required_if'    => 'Silakan pilih unit kendaraan untuk kebutuhan 4WD.',
            'vehicle_id.exists'         => 'Unit kendaraan tidak valid atau sedang dalam perawatan.',
            'driver_id.exists'          => 'Driver tidak terdaftar atau sedang nonaktif.',
        ]);

        $vehicle = ! empty($validated['vehicle_id']) ? Vehicle::find($validated['vehicle_id']) : null;

        $validated['user_id']      = Auth::id();
        $validated['vehicle_type'] = $vehicle ? $vehicle->type : 'operational';
        $validated['status']       = 'draft';

        $draft = DraftBooking::create($validated);

        $adminPhones = User::where('role', 'admin_lap')
            ->where('is_active', true)
            ->pluck('phone')
            ->filter()
            ->toArray();

        if (! empty($adminPhones)) {
            $startDate   = Carbon::parse($draft->start_date)->format('d/m/Y H:i');
            $endDate     = Carbon::parse($draft->end_date)->format('d/m/Y H:i');
            $vehicleText = $vehicle ? "{$vehicle->brand} {$vehicle->model} ({$vehicle->plate_number})" : 'Akan Ditentukan Admin Lapangan';

            $msgAdmin = "📝 *PERMOHONAN BOOKING ARMADA BARU*\n\n"
                . 'Pemohon: ' . Auth::user()->name . "\n"
                . 'Penggerak Roda: ' . strtoupper($draft->drivetrain) . "\n"
                . "Unit Armada: {$vehicleText}\n"
                . "Jadwal: {$startDate} s.d. {$endDate}\n\n"
                . 'Mohon tinjau permohonan ini pada sistem Balmon Fleet.';

            $this->sendBulkWhatsAppSafe($adminPhones, $msgAdmin, 'store draft booking ke admin_lap');
        }

        return redirect()->route('draft-bookings.index')
            ->with('success', 'Permohonan draft armada berhasil diajukan! Menunggu peninjauan Admin Lapangan.');
    }

    /**
     * Menampilkan formulir edit draft permohonan.
     */
    public function edit(DraftBooking $draftBooking)
    {
        /** @var User $user */
        $user = Auth::user();

        if ((int) $draftBooking->user_id !== (int) $user->id && ! in_array($user->role, ['admin_app', 'admin_lap'], true)) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah draft permohonan ini.');
        }

        if (in_array($draftBooking->status, ['approved', 'converted'], true)) {
            return redirect()->route('draft-bookings.index')
                ->with('error', 'Draft yang sudah disetujui atau dikonversi tidak dapat diubah.');
        }

        $vehicles = Vehicle::where('status', '!=', 'maintenance')
            ->orderBy('type', 'asc')
            ->orderBy('brand', 'asc')
            ->get();

        $drivers = User::where('role', 'driver')
            ->where('is_active', true)
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'nip', 'phone', 'slug', 'role', 'profile_photo', 'updated_at']);

        return view('draft_bookings.edit', compact('draftBooking', 'vehicles', 'drivers'));
    }

    /**
     * Memperbarui data draft permohonan armada.
     */
    public function update(Request $request, DraftBooking $draftBooking)
    {
        /** @var User $user */
        $user = Auth::user();

        if ((int) $draftBooking->user_id !== (int) $user->id && ! in_array($user->role, ['admin_app', 'admin_lap'], true)) {
            abort(403, 'Anda tidak memiliki hak akses mengubah draft ini.');
        }

        if (in_array($draftBooking->status, ['approved', 'converted'], true)) {
            return redirect()->route('draft-bookings.index')
                ->with('error', 'Draft yang sudah disetujui atau dikonversi tidak dapat diubah.');
        }

        $validated = $request->validate([
            'start_date' => ['required', 'date', 'after_or_equal:today'],
            'end_date'   => ['required', 'date', 'after_or_equal:start_date'],
            'driver_id'  => ['nullable', Rule::exists('users', 'id')->where('role', 'driver')->where('is_active', true)],
            'drivetrain' => ['required', 'in:2wd,4wd'],
            'vehicle_id' => [
                'nullable',
                'required_if:drivetrain,4wd',
                Rule::exists('vehicles', 'id')->where(fn ($query) => $query->where('status', '!=', 'maintenance')),
            ],
        ], [
            'start_date.required'       => 'Waktu mulai peminjaman wajib diisi.',
            'start_date.after_or_equal' => 'Waktu mulai minimal hari ini.',
            'end_date.required'         => 'Waktu selesai peminjaman wajib diisi.',
            'end_date.after_or_equal'   => 'Waktu selesai tidak boleh sebelum waktu mulai.',
            'drivetrain.required'       => 'Pilih sistem penggerak roda (2WD / 4WD).',
            'vehicle_id.required_if'    => 'Silakan pilih unit kendaraan untuk kebutuhan 4WD.',
            'vehicle_id.exists'         => 'Unit kendaraan tidak valid atau sedang dalam perawatan.',
            'driver_id.exists'          => 'Driver tidak terdaftar atau sedang nonaktif.',
        ]);

        $vehicle = ! empty($validated['vehicle_id']) ? Vehicle::find($validated['vehicle_id']) : null;

        $validated['vehicle_id']   = $vehicle ? $vehicle->id : null;
        $validated['vehicle_type'] = $vehicle ? $vehicle->type : 'operational';

        if ($draftBooking->status === 'rejected') {
            $validated['status']      = 'draft';
            $validated['reviewed_by'] = null;
            $validated['reviewed_at'] = null;
        }

        $draftBooking->update($validated);

        return redirect()->route('draft-bookings.index')
            ->with('success', 'Data draft permohonan armada berhasil diperbarui.');
    }

    /**
     * Peninjauan / Persetujuan ketersediaan armada oleh Admin Lapangan.
     */
    public function review(Request $request, DraftBooking $draftBooking)
    {
        /** @var User $user */
        $user = Auth::user();

        if (! in_array($user->role, ['admin_app', 'admin_lap'], true)) {
            abort(403, 'Anda tidak memiliki akses peninjauan.');
        }

        if ($draftBooking->status !== 'draft') {
            return redirect()->route('draft-bookings.index')
                ->with('error', 'Hanya draft berstatus menunggu tinjauan yang dapat diproses.');
        }

        $validated = $request->validate([
            'action'     => ['required', 'in:approve,reject'],
            'vehicle_id' => ['nullable', 'required_if:action,approve', 'exists:vehicles,id'],
            'driver_id'  => ['nullable', 'exists:users,id'],
            'admin_note' => ['required_if:action,reject', 'nullable', 'string', 'max:500'],
        ], [
            'vehicle_id.required_if' => 'Silakan alokasikan unit kendaraan sebelum menyetujui.',
            'admin_note.required_if' => 'Alasan penolakan wajib diisi jika Anda menolak permohonan.',
        ]);

        if ($validated['action'] === 'approve') {
            [$reviewedDraft, $vehicle] = DB::transaction(function () use ($draftBooking, $validated, $user) {
                $lockedDraft = DraftBooking::whereKey($draftBooking->id)->lockForUpdate()->firstOrFail();

                if ($lockedDraft->status !== 'draft') {
                    throw ValidationException::withMessages([
                        'draft' => 'Draft ini sudah ditinjau oleh petugas lain.',
                    ]);
                }

                $vehicle = Vehicle::whereKey($validated['vehicle_id'])->lockForUpdate()->first();
                if (! $vehicle || $vehicle->status === 'maintenance') {
                    throw ValidationException::withMessages([
                        'vehicle_id' => 'Unit kendaraan yang dipilih sedang dalam perawatan atau tidak tersedia.',
                    ]);
                }

                $startDate = Carbon::parse($lockedDraft->start_date);
                $endDate   = Carbon::parse($lockedDraft->end_date);
                $endCheck  = $endDate->equalTo($startDate) ? $endDate->copy()->addSecond() : $endDate;

                $isVehicleConflict = Booking::where('vehicle_id', $vehicle->id)
                    ->whereIn('status', self::ACTIVE_SCHEDULE_STATUSES)
                    ->where('start_date', '<', $endCheck)
                    ->where('end_date', '>', $startDate)
                    ->lockForUpdate()
                    ->exists();

                if ($isVehicleConflict) {
                    throw ValidationException::withMessages([
                        'vehicle_id' => 'Unit kendaraan yang dipilih sudah terjadwal pada peminjaman lain di rentang waktu tersebut.',
                    ]);
                }

                if (! empty($validated['driver_id'])) {
                    $driver = User::find($validated['driver_id']);
                    if (! $driver || ! $driver->is_active || $driver->role !== 'driver') {
                        throw ValidationException::withMessages([
                            'driver_id' => 'Pengemudi yang dipilih tidak valid atau sedang nonaktif.',
                        ]);
                    }

                    $isDriverAbsent = DriverAttendance::where('user_id', $driver->id)
                        ->where('process_status', 'approved')
                        ->where('start_date', '<=', $endDate)
                        ->where('end_date', '>=', $startDate)
                        ->exists();

                    if ($isDriverAbsent) {
                        throw ValidationException::withMessages([
                            'driver_id' => 'Driver yang dipilih sedang cuti/izin/tidak hadir pada rentang jadwal tersebut.',
                        ]);
                    }

                    $isDriverConflict = Booking::where('driver_id', $driver->id)
                        ->whereIn('status', self::ACTIVE_SCHEDULE_STATUSES)
                        ->where('start_date', '<', $endCheck)
                        ->where('end_date', '>', $startDate)
                        ->lockForUpdate()
                        ->exists();

                    if ($isDriverConflict) {
                        throw ValidationException::withMessages([
                            'driver_id' => 'Driver yang dipilih sudah ditugaskan pada peminjaman lain di rentang waktu tersebut.',
                        ]);
                    }
                }

                $lockedDraft->update([
                    'status'       => 'approved',
                    'vehicle_id'   => $vehicle->id,
                    'vehicle_type' => $vehicle->type,
                    'driver_id'    => $validated['driver_id'] ?? null,
                    'admin_note'   => $validated['admin_note'] ?? null,
                    'reviewed_by'  => $user->id,
                    'reviewed_at'  => now(),
                ]);

                return [$lockedDraft, $vehicle];
            });

            $reviewedDraft->load(['user', 'driver']);

            $msg = 'Permohonan draft armada berhasil disetujui dan alokasi unit telah disimpan.';

            if (! empty($reviewedDraft->user?->phone)) {
                $driverName = $reviewedDraft->driver ? $reviewedDraft->driver->name : 'Lepas Kunci (Tanpa Driver)';

                $waMessagePemohon = "✅ *PERMOHONAN BOOKING ARMADA DISETUJUI*\n\n"
                    . 'Halo *' . $reviewedDraft->user->name . "*,\n"
                    . "Permohonan armada Anda melalui 'Booking' telah ditinjau dan **DISETUJUI** oleh Admin Lapangan (" . $user->name . ").\n\n"
                    . "📋 *Rincian Alokasi:*\n"
                    . '• Unit Armada: *' . $vehicle->brand . ' ' . $vehicle->model . ' (' . $vehicle->plate_number . ")*\n"
                    . '• Pengemudi: *' . $driverName . "*\n\n"
                    . 'Silakan lanjutkan ke tahap pengajuan **Peminjaman Dinas (Formal Booking)** melalui sistem Balmon Fleet.';

                $this->sendWhatsAppSafe($reviewedDraft->user->phone, $waMessagePemohon, 'review draft approve ke pemohon');
            }

            if ($reviewedDraft->driver_id && ! empty($reviewedDraft->driver?->phone)) {
                $startStr = Carbon::parse($reviewedDraft->start_date)->format('d/m/Y H:i');
                $endStr   = Carbon::parse($reviewedDraft->end_date)->format('d/m/Y H:i');

                $waMessageDriver = "🚘 *PENUGASAN BARU*\n\n"
                    . 'Halo *' . $reviewedDraft->driver->name . "*,\n"
                    . 'Anda telah ditunjuk oleh Admin Lapangan (' . $user->name . ") sebagai pengemudi untuk jadwal permohonan booking armada berikut:\n\n"
                    . "📋 *Rincian Penugasan:*\n"
                    . '• Pemohon: *' . ($reviewedDraft->user?->name ?? '-') . "*\n"
                    . '• Unit Armada: *' . $vehicle->brand . ' ' . $vehicle->model . ' (' . $vehicle->plate_number . ")*\n"
                    . "• Tanggal: *{$startStr} s.d. {$endStr}*\n\n"
                    . 'Mohon persiapkan diri dan pantau pembaruan status peminjaman selanjutnya di sistem Balmon Fleet.';

                $this->sendWhatsAppSafe($reviewedDraft->driver->phone, $waMessageDriver, 'review draft approve ke driver');
            }
        } else {
            $reviewedDraft = DB::transaction(function () use ($draftBooking, $validated, $user) {
                $lockedDraft = DraftBooking::whereKey($draftBooking->id)->lockForUpdate()->firstOrFail();

                if ($lockedDraft->status !== 'draft') {
                    throw ValidationException::withMessages([
                        'draft' => 'Draft ini sudah ditinjau oleh petugas lain.',
                    ]);
                }

                $lockedDraft->update([
                    'status'      => 'rejected',
                    'admin_note'  => $validated['admin_note'],
                    'reviewed_by' => $user->id,
                    'reviewed_at' => now(),
                ]);

                return $lockedDraft;
            });

            $reviewedDraft->load('user');
            $msg = 'Permohonan draft armada telah ditolak.';

            if (! empty($reviewedDraft->user?->phone)) {
                $waMessage = "❌ *PERMOHONAN BOOKING ARMADA DITOLAK*\n\n"
                    . 'Halo *' . $reviewedDraft->user->name . "*,\n"
                    . "Mohon maaf, permohonan armada Anda melalui 'Booking' telah **DITOLAK** oleh Admin Lapangan.\n\n"
                    . "📝 *Alasan Penolakan:*\n"
                    . '"' . $validated['admin_note'] . "\"\n\n"
                    . 'Silakan periksa kembali permohonan Anda atau hubungi Admin Lapangan untuk informasi lebih lanjut.';

                $this->sendWhatsAppSafe($reviewedDraft->user->phone, $waMessage, 'review draft reject ke pemohon');
            }
        }

        return redirect()->route('draft-bookings.index')->with('success', $msg);
    }

    /**
     * Menghapus draft permohonan armada.
     */
    public function destroy(DraftBooking $draftBooking)
    {
        /** @var User $user */
        $user = Auth::user();

        $isAdmin = in_array($user->role, ['admin_app', 'admin_lap'], true);
        if ((int) $draftBooking->user_id !== (int) $user->id && ! $isAdmin) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus draft ini.');
        }

        if ($draftBooking->status === 'converted') {
            return redirect()->route('draft-bookings.index')
                ->with('error', 'Draft yang telah dikonversi menjadi peminjaman resmi tidak dapat dihapus.');
        }

        if (! $isAdmin && $draftBooking->status === 'approved') {
            return redirect()->route('draft-bookings.index')
                ->with('error', 'Draft yang sudah disetujui hanya dapat dihapus oleh Admin Lapangan.');
        }

        $draftBooking->delete();

        return redirect()->route('draft-bookings.index')
            ->with('success', 'Draft permohonan armada berhasil dihapus.');
    }
}
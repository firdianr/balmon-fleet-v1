<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBookingRequest;
use App\Http\Requests\UpdateBookingRequest;
use App\Mail\BookingCompletedMail;
use App\Models\Booking;
use App\Models\BookingSignature;
use App\Models\DraftBooking;
use App\Models\DriverAttendance;
use App\Models\MasterChecklist;
use App\Models\TripChecklist;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleLog;
use App\Services\DocumentArchiveService;
use App\Services\WhatsAppService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    /**
     * Helper: Simpan PNG TTD baru ke private storage, hapus file lama, dan catat audit trail
     */
    private function savePrivateSignature(
        Request $request,
        Booking $booking,
        string $documentType,
        string $signerRole,
        string $base64Signature,
        ?int $userId = null
    ): BookingSignature {
        $existing = BookingSignature::where('booking_id', $booking->id)
            ->where('document_type', $documentType)
            ->where('signer_role', $signerRole)
            ->first();

        // Hapus file PNG lama jika ada (baik di disk local maupun sisa disk public)
        if ($existing && $existing->signature_path) {
            if (Storage::disk('local')->exists($existing->signature_path)) {
                Storage::disk('local')->delete($existing->signature_path);
            }
            if (Storage::disk('public')->exists($existing->signature_path)) {
                Storage::disk('public')->delete($existing->signature_path);
            }
        }

        // Dekode Base64 PNG
        @list(, $fileData) = explode(';', $base64Signature);
        @list(, $fileData) = explode(',', $fileData);
        $decodedImage = base64_decode($fileData);

        $fileName = 'signatures/' . $booking->id . '/' . $documentType . '_' . $signerRole . '_' . Str::random(12) . '.png';
        Storage::disk('local')->put($fileName, $decodedImage);

        return BookingSignature::updateOrCreate(
            [
                'booking_id'    => $booking->id,
                'document_type' => $documentType,
                'signer_role'   => $signerRole,
            ],
            [
                'user_id'        => $userId ?? Auth::id(),
                'signature_path' => $fileName,
                'signed_at'      => now(),
                'ip_address'     => $request->ip(),
                'user_agent'     => Str::limit((string) $request->userAgent(), 500),
            ]
        );
    }

    public function index()
    {
        /** @var User $user */
        $user = Auth::user();

        // 1. Query Data Peminjaman
        $bookings = Booking::with(['user', 'vehicle.checklists', 'driver', 'log', 'checklists'])
            ->when(!in_array($user->role, ['admin_app', 'admin_lap', 'approver']), function ($query) use ($user) {
                $query->where(function ($q) use ($user) {
                    $q->where('user_id', $user->id)
                    ->orWhere('driver_id', $user->id)
                    ->orWhereJsonContains('participants', (string) $user->id)
                    ->orWhereJsonContains('participants', (int) $user->id);
                });
            })
            ->latest()
            ->paginate(10);

        // 2. Data Master Driver & Pegawai Non-Driver
        $primaryDrivers = User::where('role', 'driver')
            ->orderBy('name', 'asc')
            ->get(['id', 'name','phone', 'slug', 'role', 'profile_photo', 'updated_at']);

        $nonDrivers = User::where('role', '!=', 'driver')
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'phone', 'slug', 'role', 'profile_photo', 'updated_at']);

        $availableDrivers = $primaryDrivers->concat($nonDrivers)->map(function ($d) {
            return [
                'id'                => $d->id,
                'name'              => $d->name,
                'phone'             => $d->phone,
                'role'              => $d->role,
                'profile_photo'     => $d->profile_photo,
                'profile_photo_url' => $d->profile_photo_url,
            ];
        });

        // 3. Data Master Kendaraan Non-Maintenance
        $availableVehicles = Vehicle::where('status', '!=', 'maintenance')
            ->orderBy('code', 'asc')
            ->get(['id', 'brand', 'model', 'type', 'drivetrain', 'plate_number', 'code', 'photo', 'capacity']);

        // 4. Data Master Checklist Aktif (JSON Snapshot)
        $masterChecklists = MasterChecklist::active()
            ->get(['id', 'name', 'category', 'sort_order'])
            ->toArray();

        // 5. Dataset Jadwal Booking Aktif (Untuk Filter Realtime Alpine.js)
        $activeBookings = Booking::whereIn('status', ['waiting', 'approved', 'trip_started', 'on_trip', 'trip_completed', 'returned', 'checked'])
            ->whereNotNull('vehicle_id')
            ->select('id', 'vehicle_id', 'driver_id', 'start_date', 'end_date')
            ->get()
            ->map(function ($b) {
                return [
                    'id'         => $b->id,
                    'vehicle_id' => $b->vehicle_id,
                    'driver_id'  => $b->driver_id,
                    'start_date' => $b->start_date->toIso8601String(),
                    'end_date'   => $b->end_date->toIso8601String(),
                ];
            });

        // 5.5 Dataset Ketidakhadiran Driver (Approved) sesuai rentang booking di halaman ini
        $minBookingStart = $bookings->getCollection()->min('start_date');
        $maxBookingEnd   = $bookings->getCollection()->max('end_date');

        $attendances = DriverAttendance::where('process_status', 'approved')
            ->when($minBookingStart && $maxBookingEnd, function ($query) use ($minBookingStart, $maxBookingEnd) {
                $query->where('end_date', '>=', Carbon::parse($minBookingStart)->startOfDay())
                      ->where('start_date', '<=', Carbon::parse($maxBookingEnd)->endOfDay());
            }, function ($query) {
                $query->where('end_date', '>=', Carbon::today());
            })
            ->get(['id', 'user_id', 'start_date', 'end_date', 'status'])
            ->map(function ($att) {
                return [
                    'id'         => $att->id,
                    'driver_id'  => $att->user_id,
                    'start_date' => $att->start_date->toIso8601String(),
                    'end_date'   => $att->end_date->toIso8601String(),
                    'status'     => $att->status,
                ];
            });

        // 6. Flag Reassign Armada Maintenance
        $today = now()->startOfDay();

        $bookings->getCollection()->transform(function ($booking) use ($today) {
            $booking->needs_reassign = in_array($booking->status, ['waiting', 'approved'])
                && ($booking->vehicle?->status === 'maintenance')
                && ($booking->start_date >= $today);

            return $booking;
        });

        return view('bookings.index', compact(
            'bookings', 
            'availableVehicles', 
            'availableDrivers', 
            'primaryDrivers',
            'nonDrivers',
            'activeBookings',
            'attendances', // Pass data ketidakhadiran ke View
            'masterChecklists'
        ));
    }

    public function create()
    {
        $users = User::whereIn('role', ['admin_lap', 'pegawai', 'driver', 'admin_app', 'approver'])
            ->where('is_active', true)
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'nip', 'jabatan', 'role']);

        $monitoringVehicles = Vehicle::where('type', 'monitoring')
            ->where('status', '!=', 'maintenance')
            ->orderBy('code', 'asc')
            ->get();

        $operationalVehicles = Vehicle::where('type', 'operational')
            ->where('status', '!=', 'maintenance')
            ->orderBy('code', 'asc')
            ->get();

        return view('bookings.create', compact('users', 'monitoringVehicles', 'operationalVehicles'));
    }

    public function createFromDraft(DraftBooking $draftBooking)
    {
        // Pastikan draft berstatus approved
        if ($draftBooking->status !== 'approved') {
            return redirect()->route('draft-bookings.index')
                ->with('error', 'Draft permohonan harus disetujui terlebih dahulu sebelum dilanjutkan.');
        }

        $draftBooking->load(['user', 'vehicle', 'driver']);

        $users = User::whereIn('role', ['admin_lap', 'pegawai', 'driver', 'admin_app', 'approver'])
            ->where('is_active', true)
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'nip', 'jabatan', 'role']);

        return view('bookings.create_from_draft', compact('draftBooking', 'users'));
    }

    public function parseDocument(Request $request)
    {
        $request->validate([
            'document'      => 'required|file|mimes:pdf|max:5120',
            'document_type' => 'nullable|in:surat_tugas,nota_dinas',
        ]);

        $filePath = null;

        try {
            $file     = $request->file('document');
            $filePath = $file->store('temp_letters', 'local');

            $pdfBase64 = base64_encode(file_get_contents($file->getPathname()));

            $prompt = "Kamu adalah sistem ekstraktor dokumen resmi pemerintah. Analisis dokumen dalam berkas PDF ini dan ekstrak datanya ke format JSON murni.

            Data yang harus diekstrak:
            1. letter_type: Jenis dokumen resmi berdasarkan judul/kop surat. Isi hanya dengan salah satu nilai berikut: \"nota_dinas\" (jika dokumen berjudul Nota Dinas) atau \"surat_tugas\" (jika dokumen berjudul Surat Tugas / Surat Perintah Tugas).
            2. letter_number: Nomor dokumen (Nomor Surat Tugas atau Nomor Nota Dinas) lengkap.
            3. destination: Tempat/Lokasi/Tujuan pelaksanaan kegiatan.
            4. purpose: Maksud/Hal/Keperluan agenda kegiatan.
            5. start_date: Tanggal/waktu mulai pelaksanaan (format YYYY-MM-DD HH:mm:ss atau YYYY-MM-DD).
            6. end_date: Tanggal/waktu selesai pelaksanaan (format YYYY-MM-DD HH:mm:ss atau YYYY-MM-DD).
            7. nips: Array berisi daftar NIP (18 digit angka) dari pegawai yang ditugaskan/tercantum.";

            $apiKey = config('services.gemini.api_key');
            $model  = config('services.gemini.model', 'gemini-flash-latest');

            $response = Http::timeout(60)
                ->retry(2, 1000)
                ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}", [
                    'contents' => [
                        [
                            'parts' => [
                                ['text' => $prompt],
                                [
                                    'inline_data' => [
                                        'mime_type' => 'application/pdf',
                                        'data'      => $pdfBase64
                                    ]
                                ]
                            ]
                        ]
                    ],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                    ]
                ]);

            if ($response->failed()) {
                throw new \Exception('Gagal terhubung ke AI Service: ' . $response->body());
            }

            $responseData = $response->json();
            $aiRawText = $responseData['candidates'][0]['content']['parts'][0]['text'] ?? '{}';
            $aiResult = json_decode($aiRawText, true) ?? [];

            // Normalisasi hasil deteksi letter_type dari AI
            $rawType = strtolower(trim($aiResult['letter_type'] ?? ''));
            if (in_array($rawType, ['surat_tugas', 'nota_dinas'], true)) {
                $detectedLetterType = $rawType;
            } elseif (str_contains($rawType, 'nota')) {
                $detectedLetterType = 'nota_dinas';
            } else {
                $detectedLetterType = $request->input('document_type', 'surat_tugas');
            }

            $matchedUserIds = [];
            if (!empty($aiResult['nips']) && is_array($aiResult['nips'])) {
                $cleanedNips = array_map(fn($nip) => preg_replace('/[^0-9]/', '', $nip), $aiResult['nips']);
                $matchedUserIds = User::whereIn('nip', $cleanedNips)
                    ->pluck('id')
                    ->map(fn($id) => (string)$id)
                    ->toArray();
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'letter_type'   => $detectedLetterType,
                    'letter_number' => $aiResult['letter_number'] ?? '',
                    'letter_file'   => $filePath,
                    'destination'   => $aiResult['destination'] ?? '',
                    'purpose'       => $aiResult['purpose'] ?? '',
                    'start_date'    => $aiResult['start_date'] ?? null,
                    'end_date'      => $aiResult['end_date'] ?? null,
                    'user_ids'      => array_values($matchedUserIds),
                ]
            ]);

        } catch (\Exception $e) {
            if ($filePath && Storage::disk('local')->exists($filePath)) {
                Storage::disk('local')->delete($filePath);
            }

            return response()->json([
                'success' => false,
                'message' => 'Gagal membaca dokumen via AI: ' . $e->getMessage()
            ], 422);
        }
    }

    private function generateUniqueSlug(string $letterNumber, ?int $ignoreBookingId = null): string
    {
        $formattedNumber = str_replace('/', '-', $letterNumber);
        $baseSlug = Str::slug($formattedNumber);
        
        $slug = $baseSlug;
        $count = 1;

        while (
            Booking::where('letter_slug', $slug)
                ->when($ignoreBookingId, function ($query) use ($ignoreBookingId) {
                    return $query->where('id', '!=', $ignoreBookingId);
                })
                ->exists()
        ) {
            $slug = "{$baseSlug}-{$count}";
            $count++;
        }

        return $slug;
    }

    public function store(StoreBookingRequest $request)
    {
        $validated = $request->validated();
        $tempFilePath = null;

        if ($request->hasFile('letter_file')) {
            if ($request->filled('letter_file_temp')) {
                $oldTemp = (string) $request->input('letter_file_temp');
                if (str_starts_with($oldTemp, 'temp_letters/') && !str_contains($oldTemp, '..') && Storage::disk('local')->exists($oldTemp)) {
                    Storage::disk('local')->delete($oldTemp);
                }
            }
            $tempFilePath = $request->file('letter_file')->store('temp_letters', 'local');
        } elseif ($request->filled('letter_file_temp')) {
            $candidate = (string) $request->input('letter_file_temp');
            if (str_starts_with($candidate, 'temp_letters/') && !str_contains($candidate, '..') && Storage::disk('local')->exists($candidate)) {
                $tempFilePath = $candidate;
            }
        }

        $validated['letter_type'] = $request->input('letter_type', 'surat_tugas');

        if (isset($validated['participants']) && is_array($validated['participants'])) {
            $validated['participants'] = array_values(array_filter($validated['participants']));
        } else {
            $validated['participants'] = [];
        }

        if ($validated['vehicle_type'] === 'operational') {
            $validated['vehicle_id'] = null;
        }

        // Cek bentrok alokasi kendaraan
        if (!empty($validated['vehicle_id'])) {
            $isVehicleOverlapped = Booking::where('vehicle_id', $validated['vehicle_id'])
                ->whereIn('status', ['waiting', 'approved', 'on_trip', 'returned', 'checked'])
                ->where(function ($query) use ($validated) {
                    $query->where('start_date', '<', $validated['end_date'])
                        ->where('end_date', '>', $validated['start_date']);
                })
                ->exists();

            if ($isVehicleOverlapped) {
                return back()
                    ->withInput($request->except('letter_file') + ['letter_file_temp' => $tempFilePath])
                    ->withErrors([
                        'vehicle_id' => 'Mobil yang dipilih sudah memiliki jadwal peminjaman yang disetujui pada rentang waktu tersebut.'
                    ]);
            }
        }

        // Cek bentrok jadwal personel
        $allPersonnelIds = array_merge([Auth::id()], $validated['participants']);
        $userOverlap = Booking::whereIn('status', ['waiting', 'approved', 'on_trip', 'returned', 'checked'])
            ->where(function ($query) use ($validated) {
                $query->where('start_date', '<', $validated['end_date'])
                    ->where('end_date', '>', $validated['start_date']);
            })
            ->where(function ($query) use ($allPersonnelIds) {
                $query->whereIn('user_id', $allPersonnelIds);
                foreach ($allPersonnelIds as $personnelId) {
                    $query->orWhereJsonContains('participants', (string) $personnelId)
                        ->orWhereJsonContains('participants', (int) $personnelId);
                }
            })
            ->first();

        if ($userOverlap) {
            return back()
                ->withInput($request->except('letter_file') + ['letter_file_temp' => $tempFilePath])
                ->withErrors([
                    'participants' => 'Anda atau salah satu anggota tim yang dipilih sudah memiliki jadwal perjalanan dinas lain pada rentang waktu ini.'
                ]);
        }

        if (!$request->filled('signature')) {
            return back()
                ->withInput($request->except('letter_file') + ['letter_file_temp' => $tempFilePath])
                ->withErrors([
                    'signature' => 'Tanda tangan pemohon wajib dibubuhkan sebelum mengirimkan permohonan.'
                ]);
        }

        // Pindahkan file dari temp_letters/ ke folder permanen letters/ setelah semua validasi lolos
        if ($tempFilePath && Storage::disk('local')->exists($tempFilePath)) {
            $finalPath = 'letters/' . basename($tempFilePath);
            Storage::disk('local')->move($tempFilePath, $finalPath);
            $validated['letter_file'] = $finalPath;
        }

        $validated['letter_slug'] = $this->generateUniqueSlug($validated['letter_number']);
        $validated['user_id']     = Auth::id();
        $validated['status']      = 'pending';

        $booking = DB::transaction(function () use ($validated, $request) {
            $booking = Booking::create($validated);

            // Simpan TTD Pemohon ke private storage
            $this->savePrivateSignature(
                $request,
                $booking,
                'formulir_peminjaman',
                'pemohon',
                $request->input('signature'),
                Auth::id()
            );

            return $booking;
        });

        // Finalisasi & Enkripsi PDF Formulir Permohonan ke private storage
        DocumentArchiveService::archiveDocument($booking, 'formulir_peminjaman');

        // Kirim Notifikasi WhatsApp
        $adminPhones = User::where('role', 'admin_lap')->pluck('phone')->filter()->toArray();
        if (!empty($adminPhones)) {
            $startDateStr = \Carbon\Carbon::parse($booking->start_date)->format('d/m/Y H:i');
            $endDateStr   = \Carbon\Carbon::parse($booking->end_date)->format('d/m/Y H:i');
            $docLabel     = $booking->letter_type === 'nota_dinas' ? 'Nota Dinas' : 'Surat Tugas';

            $msgAdmin = "📩 *PERMOHONAN PEMINJAMAN BARU*\n\n"
                . "No. {$docLabel}: {$booking->letter_number}\n"
                . "Pemohon: " . Auth::user()->name . "\n"
                . "Tipe Armada: " . strtoupper($booking->vehicle_type) . "\n"
                . "Tujuan: {$booking->destination}\n"
                . "Jadwal: {$startDateStr} s.d. {$endDateStr}\n\n"
                . "Mohon lakukan alokasi armada dan driver via aplikasi Balmon-Fleet.";

            WhatsAppService::sendBulkMessage($adminPhones, $msgAdmin);
        }

        return redirect()->route('bookings.index')
            ->with('success', 'Pengajuan permohonan peminjaman armada berhasil dikirim.');
    }

    public function storeFromDraft(StoreBookingRequest $request, DraftBooking $draftBooking)
    {
        $validated = $request->validated();
        $tempFilePath = null;

        if ($request->hasFile('letter_file')) {
            if ($request->filled('letter_file_temp')) {
                $oldTemp = (string) $request->input('letter_file_temp');
                if (str_starts_with($oldTemp, 'temp_letters/') && !str_contains($oldTemp, '..') && Storage::disk('local')->exists($oldTemp)) {
                    Storage::disk('local')->delete($oldTemp);
                }
            }
            $tempFilePath = $request->file('letter_file')->store('temp_letters', 'local');
        } elseif ($request->filled('letter_file_temp')) {
            $candidate = (string) $request->input('letter_file_temp');
            if (str_starts_with($candidate, 'temp_letters/') && !str_contains($candidate, '..') && Storage::disk('local')->exists($candidate)) {
                $tempFilePath = $candidate;
            }
        }

        $validated['participants'] = isset($validated['participants']) && is_array($validated['participants'])
            ? array_values(array_filter($validated['participants']))
            : [];

        if (!$request->filled('signature')) {
            return back()
                ->withInput($request->except('letter_file') + ['letter_file_temp' => $tempFilePath])
                ->withErrors([
                    'signature' => 'Tanda tangan pemohon wajib dibubuhkan sebelum mengonversi permohonan.'
                ]);
        }

        // Pindahkan file dari temp_letters/ ke folder permanen letters/
        if ($tempFilePath && Storage::disk('local')->exists($tempFilePath)) {
            $finalPath = 'letters/' . basename($tempFilePath);
            Storage::disk('local')->move($tempFilePath, $finalPath);
            $validated['letter_file'] = $finalPath;
        }

        $validated['draft_booking_id'] = $draftBooking->id;
        $validated['letter_type']      = $request->input('letter_type', 'surat_tugas');
        $validated['vehicle_id']       = $draftBooking->vehicle_id;
        $validated['driver_id']        = $draftBooking->driver_id;
        $validated['vehicle_type']     = $draftBooking->vehicle ? $draftBooking->vehicle->type : 'operational';
        $validated['letter_slug']      = $this->generateUniqueSlug($validated['letter_number']);
        $validated['user_id']          = $draftBooking->user_id;
        $validated['status']           = 'pending';

        $booking = DB::transaction(function () use ($validated, $draftBooking, $request) {
            $booking = Booking::create($validated);
            $draftBooking->update(['status' => 'converted']);

            // Simpan TTD Pemohon ke private storage
            $this->savePrivateSignature(
                $request,
                $booking,
                'formulir_peminjaman',
                'pemohon',
                $request->input('signature'),
                Auth::id()
            );

            return $booking;
        });

        // Finalisasi & Enkripsi PDF Formulir Permohonan ke private storage
        DocumentArchiveService::archiveDocument($booking, 'formulir_peminjaman');

        // Kirim Notifikasi WhatsApp
        $adminPhones = User::where('role', 'admin_lap')->pluck('phone')->filter()->toArray();
        if (!empty($adminPhones)) {
            $startDateStr  = \Carbon\Carbon::parse($booking->start_date)->format('d/m/Y H:i');
            $endDateStr    = \Carbon\Carbon::parse($booking->end_date)->format('d/m/Y H:i');
            $docLabel      = $booking->letter_type === 'nota_dinas' ? 'Nota Dinas' : 'Surat Tugas';
            $applicantName = $draftBooking->user->name ?? Auth::user()->name;

            $msgAdmin = "📋 *PERMOHONAN PEMINJAMAN BARU*\n\n"
                . "No. {$docLabel}: {$booking->letter_number}\n"
                . "Pemohon: {$applicantName}\n"
                . "Tujuan: {$booking->destination}\n"
                . "Jadwal: {$startDateStr} s.d. {$endDateStr}\n\n"
                . "Permohonan peminjaman baru telah masuk. Mohon Tinjau dan lakukan alokasi armada & driver via aplikasi Balmon-Fleet.";

            WhatsAppService::sendBulkMessage($adminPhones, $msgAdmin);
        }

        return redirect()->route('bookings.index')
            ->with('success', 'Permohonan peminjaman resmi berhasil dibuat dari Draft.');
    }

    public function show(Booking $booking)
    {
        // 1. Eager load relasi lengkap untuk detail, timeline audit, & modal operasional
        $booking->load([
            'user',
            'vehicle.checklists',
            'driver',
            'allocator',
            'approver',
            'returnChecker',
            'returnApprover',
            'rejector',
            'canceler',
            'log',
            'signatures.user',
            'checklists' => function ($query) {
                $query->orderBy('created_at', 'desc');
            }
        ]);

        // Ambil checklist spesifik yang terikat dengan log aktif
        $logId = $booking->log?->id;

        $startChecklist = $booking->checklists
            ->where('type', 'start')
            ->when($logId, fn($c) => $c->where('vehicle_log_id', $logId))
            ->first() ?? $booking->checklists->where('type', 'start')->last();

        $endChecklist = $booking->checklists
            ->where('type', 'end')
            ->when($logId, fn($c) => $c->where('vehicle_log_id', $logId))
            ->first() ?? $booking->checklists->where('type', 'end')->last();

        // 2. Data Master Driver & Pegawai Non-Driver (termasuk kolom profile_photo)
        $primaryDrivers = User::where('role', 'driver')
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'slug', 'role', 'phone', 'department', 'profile_photo', 'updated_at']);

        $nonDrivers = User::where('role', '!=', 'driver')
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'slug', 'role', 'phone', 'department', 'profile_photo', 'updated_at']);

        $allUsersById = $primaryDrivers->concat($nonDrivers)->keyBy('id');

        $availableDrivers = $primaryDrivers->concat($nonDrivers)->map(function ($d) {
            return [
                'id'                => $d->id,
                'name'              => $d->name,
                'role'              => $d->role,
                'phone'             => $d->phone,
                'profile_photo'     => $d->profile_photo,
                'profile_photo_url' => $d->profile_photo_url,
            ];
        });

        // Data lengkap anggota tim (participants) beserta foto profil untuk card & modal
        $participantIds = collect(is_array($booking->participants)
            ? $booking->participants
            : (json_decode((string) $booking->participants, true) ?? []))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        $participantsUsers = $participantIds
            ->map(fn ($id) => $allUsersById->get($id))
            ->filter()
            ->values();

        $booking->setAttribute('participants_users', $participantsUsers->map(fn ($u) => [
            'id'                => $u->id,
            'name'              => $u->name,
            'role'              => $u->role,
            'phone'             => $u->phone,
            'department'        => $u->department,
            'profile_photo'     => $u->profile_photo,
            'profile_photo_url' => $u->profile_photo_url,
        ])->values());

        // 3. Susun Riwayat Aktivitas & Timestamps Tiap Tahapan
        $timelineEvents = $this->buildBookingTimeline($booking, $startChecklist, $endChecklist, $allUsersById);

        // 4. Data Master Kendaraan Non-Maintenance
        $availableVehicles = Vehicle::where('status', '!=', 'maintenance')
            ->orderBy('code', 'asc')
            ->get(['id', 'brand', 'model', 'type', 'drivetrain', 'capacity', 'plate_number', 'code', 'photo']);

        // 5. Data Master Checklist Aktif (JSON Snapshot)
        $masterChecklists = MasterChecklist::active()
            ->get(['id', 'name', 'category', 'sort_order'])
            ->toArray();

        // 6. Dataset Jadwal Booking Aktif (Kecuali booking yang sedang dibuka)
        $activeBookings = Booking::whereIn('status', [
                'waiting',
                'approved',
                'trip_started',
                'on_trip',
                'trip_completed',
                'returned',
                'checked'
            ])
            ->where('id', '!=', $booking->id)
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

        // 7. Dataset Ketidakhadiran Driver (Terbuka/Aktif & Approved)
        $attendances = DriverAttendance::where('process_status', 'approved')
            ->where('end_date', '>=', Carbon::today())
            ->get(['id', 'user_id', 'start_date', 'end_date', 'status'])
            ->map(function ($att) {
                return [
                    'id'         => $att->id,
                    'driver_id'  => $att->user_id,
                    'start_date' => $att->start_date->format('Y-m-d H:i:s'),
                    'end_date'   => $att->end_date->format('Y-m-d H:i:s'),
                    'status'     => $att->status,
                ];
            });

        return view('bookings.show', compact(
            'booking',
            'startChecklist',
            'endChecklist',
            'participantsUsers',
            'timelineEvents',
            'availableVehicles',
            'availableDrivers',
            'primaryDrivers',
            'nonDrivers',
            'activeBookings',
            'attendances',
            'masterChecklists'
        ));
    }

    /**
     * Helper: Menyusun daftar tahapan kronologis (timestamps, pelaku, dan catatan tiap peran)
     */
    private function buildBookingTimeline(Booking $booking, $startChecklist, $endChecklist, $usersById): array
    {
        $log           = $booking->log;
        $rawCondNotes  = $log?->condition_notes;
        $condNotes     = is_array($rawCondNotes) ? $rawCondNotes : (json_decode((string) $rawCondNotes, true) ?? []);

        $sigFormPemohon  = $booking->getSignature('formulir_peminjaman', 'pemohon');
        $sigBastDepPem   = $booking->getSignature('bast_peminjaman', 'pemohon');
        $sigFormRetPem   = $booking->getSignature('formulir_pengembalian', 'pemohon')
                        ?? $booking->getSignature('bast_pengembalian', 'pemohon');

        $startLogCreator = $startChecklist?->created_by ? ($usersById->get($startChecklist->created_by)?->name ?? null) : null;
        $endLogCreator   = $endChecklist?->created_by ? ($usersById->get($endChecklist->created_by)?->name ?? null) : null;

        $isTerminalStopped = in_array($booking->status, ['rejected', 'canceled'], true);

        $stages = [
            [
                'key'         => 'submitted',
                'title'       => 'Pengajuan Permohonan',
                'role_label'  => 'Pemohon',
                'actor'       => $booking->user?->name ?? '-',
                'timestamp'   => $sigFormPemohon?->signed_at ?? $booking->created_at,
                'note'        => $booking->vehicle_requirements,
                'note_label'  => 'Kebutuhan Armada',
                'meta'        => null,
                'is_done'     => true,
                'wait_status' => null,
            ],
            [
                'key'         => 'allocated',
                'title'       => 'Alokasi Armada & Driver',
                'role_label'  => 'Admin Lapangan',
                'actor'       => $booking->allocator?->name,
                'timestamp'   => $booking->allocated_at,
                'note'        => ($booking->status === 'rejected' && !$booking->allocated_at) ? null : $booking->admin_note,
                'note_label'  => 'Catatan Admin Lapangan',
                'meta'        => $booking->vehicle ? ($booking->vehicle->brand . ' ' . $booking->vehicle->model . ' (' . $booking->vehicle->plate_number . ')') : null,
                'is_done'     => !is_null($booking->allocated_at),
                'wait_status' => 'pending',
            ],
            [
                'key'         => 'approved',
                'title'       => 'Persetujuan Peminjaman',
                'role_label'  => 'Pejabat Penyetuju',
                'actor'       => $booking->approver?->name,
                'timestamp'   => $booking->approved_at,
                'note'        => ($booking->status === 'rejected' && !$booking->approved_at) ? null : $booking->approver_note,
                'note_label'  => 'Catatan Approver',
                'meta'        => null,
                'is_done'     => !is_null($booking->approved_at),
                'wait_status' => 'waiting',
            ],
            [
                'key'         => 'trip_started',
                'title'       => 'Log & Checklist Keberangkatan',
                'role_label'  => 'Driver / Petugas',
                'actor'       => $startLogCreator ?? $booking->driver?->name ?? $booking->user?->name,
                'timestamp'   => $log?->checked_out_at ?? $startChecklist?->created_at,
                'note'        => $condNotes['start'] ?? $startChecklist?->notes,
                'note_label'  => 'Catatan Kondisi Awal',
                'meta'        => $log?->start_fuel_level ? ('BBM Awal: ' . $log->start_fuel_level) : null,
                'is_done'     => !is_null($log?->checked_out_at) || !is_null($startChecklist),
                'wait_status' => 'approved',
            ],
            [
                'key'         => 'on_trip',
                'title'       => 'TTD Serah Terima Keberangkatan',
                'role_label'  => 'Pemohon',
                'actor'       => $sigBastDepPem?->user?->name ?? $booking->user?->name,
                'timestamp'   => $sigBastDepPem?->signed_at,
                'note'        => null,
                'note_label'  => null,
                'meta'        => null,
                'is_done'     => !is_null($sigBastDepPem?->signed_at) || in_array($booking->status, ['on_trip', 'trip_completed', 'returned', 'checked', 'completed'], true),
                'wait_status' => 'trip_started',
            ],
            [
                'key'         => 'trip_completed',
                'title'       => 'Log & Checklist Kepulangan',
                'role_label'  => 'Driver / Petugas',
                'actor'       => $endLogCreator ?? $booking->driver?->name ?? $booking->user?->name,
                'timestamp'   => $log?->checked_in_at ?? $endChecklist?->created_at,
                'note'        => $condNotes['end'] ?? $endChecklist?->notes,
                'note_label'  => 'Catatan Kondisi Kepulangan',
                'meta'        => $log?->end_fuel_level ? ('BBM Akhir: ' . $log->end_fuel_level) : null,
                'is_done'     => !is_null($log?->checked_in_at) || !is_null($endChecklist),
                'wait_status' => 'on_trip',
            ],
            [
                'key'         => 'returned',
                'title'       => 'TTD Serah Terima Pengembalian',
                'role_label'  => 'Pemohon',
                'actor'       => $sigFormRetPem?->user?->name ?? $booking->user?->name,
                'timestamp'   => $sigFormRetPem?->signed_at,
                'note'        => null,
                'note_label'  => null,
                'meta'        => $booking->return_letter_number ? ('No. ST Susulan: ' . $booking->return_letter_number) : null,
                'is_done'     => !is_null($sigFormRetPem?->signed_at) || in_array($booking->status, ['returned', 'checked', 'completed'], true),
                'wait_status' => 'trip_completed',
            ],
            [
                'key'         => 'checked',
                'title'       => 'Verifikasi Fisik Kepulangan',
                'role_label'  => 'Admin Lapangan',
                'actor'       => $booking->returnChecker?->name,
                'timestamp'   => $booking->returned_checked_at,
                'note'        => $log?->admin_verification_notes,
                'note_label'  => 'Catatan Verifikasi Fisik',
                'meta'        => null,
                'is_done'     => !is_null($booking->returned_checked_at),
                'wait_status' => 'returned',
            ],
            [
                'key'         => 'completed',
                'title'       => 'Pengesahan Akhir BAST Pengembalian',
                'role_label'  => 'Pejabat Penyetuju',
                'actor'       => $booking->returnApprover?->name,
                'timestamp'   => $booking->returned_approved_at,
                'note'        => $booking->return_approver_note,
                'note_label'  => 'Catatan Pengesahan Akhir',
                'meta'        => null,
                'is_done'     => !is_null($booking->returned_approved_at),
                'wait_status' => 'checked',
            ],
        ];

        $events = [];
        foreach ($stages as $stage) {
            if ($isTerminalStopped && !$stage['is_done']) {
                continue;
            }

            $state = 'upcoming';
            if ($stage['is_done']) {
                $state = 'done';
            } elseif ($booking->status === $stage['wait_status']) {
                $state = 'current';
            }

            $events[] = [
                'title'      => $stage['title'],
                'role_label' => $stage['role_label'],
                'actor'      => $stage['actor'],
                'timestamp'  => $stage['timestamp'],
                'note'       => $stage['note'],
                'note_label' => $stage['note_label'],
                'meta'       => $stage['meta'],
                'state'      => $state,
            ];
        }

        // Tambahkan node akhir jika permohonan DITOLAK atau DIBATALKAN
        if ($booking->status === 'rejected') {
            $rejectReason = $booking->approver_note ?: $booking->admin_note;
            $rejectRole   = $booking->rejector?->role === 'approver'
                ? 'Pejabat Penyetuju'
                : ($booking->rejector ? 'Admin Lapangan' : ($booking->allocated_at ? 'Pejabat Penyetuju' : 'Admin Lapangan'));

            $events[] = [
                'title'      => 'Permohonan Ditolak',
                'role_label' => $rejectRole,
                'actor'      => $booking->rejector?->name ?? '-',
                'timestamp'  => $booking->rejected_at ?? $booking->updated_at,
                'note'       => $rejectReason,
                'note_label' => 'Alasan Penolakan',
                'meta'       => null,
                'state'      => 'rejected',
            ];
        } elseif ($booking->status === 'canceled') {
            $events[] = [
                'title'      => 'Peminjaman Dibatalkan',
                'role_label' => $booking->canceler?->role === 'pegawai' ? 'Pemohon' : 'Pengelola / Pemohon',
                'actor'      => $booking->canceler?->name ?? $booking->user?->name ?? '-',
                'timestamp'  => $booking->canceled_at ?? $booking->updated_at,
                'note'       => $booking->cancel_reason,
                'note_label' => 'Alasan Pembatalan',
                'meta'       => null,
                'state'      => 'canceled',
            ];
        }

        return $events;
    }

    /**
     * TAHAP 1: ALOKASI OLEH ADMIN LAPANGAN (pending -> waiting)
     */
    public function processReview(Request $request, Booking $booking)
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();

        if (!in_array($currentUser->role, ['admin_app', 'admin_lap'])) {
            abort(403, 'Akses ditolak. Hanya Admin Lapangan yang dapat melakukan alokasi.');
        }

        $request->validate([
            'action'     => 'required|in:approve,reject',
            'vehicle_id' => 'required_if:action,approve|nullable|exists:vehicles,id',
            'driver_id'  => 'required_if:action,approve|nullable|exists:users,id',
            'admin_note' => 'required_if:action,reject|nullable|string|max:500',
            'signature'  => 'required_if:action,approve|nullable|string',
        ], [
            'vehicle_id.required_if' => 'Unit armada wajib dipilih saat melakukan alokasi.',
            'driver_id.required_if'  => 'Driver / pengemudi wajib dipilih (dari driver resmi atau anggota tim).',
            'admin_note.required_if' => 'Alasan penolakan wajib diisi.',
            'signature.required_if'  => 'Tanda tangan pengesahan Admin Lapangan wajib dibubuhkan.',
        ]);

        if ($request->action === 'approve') {
            $startDate = $booking->start_date;
            $endDate   = $booking->end_date;

            // Validasi: Jika bukan role 'driver', wajib berasal dari pemohon atau anggota tim (participants)
            $selectedDriver = User::findOrFail($request->driver_id);

            if ($selectedDriver->role !== 'driver') {
                $allowedMemberIds = collect($booking->participants ?? [])
                    ->map(fn($id) => (int) $id)
                    ->push((int) $booking->user_id)
                    ->unique()
                    ->all();

                if (!in_array((int) $selectedDriver->id, $allowedMemberIds, true)) {
                    throw ValidationException::withMessages([
                        'driver_id' => 'Pengemudi non-driver hanya dapat dipilih dari pemohon atau anggota tim pada permohonan ini.'
                    ]);
                }
            }

            // Cek Ketidakhadiran Driver (Cuti / Izin / Sakit yang disetujui)
            $isDriverAbsent = DriverAttendance::where('user_id', $request->driver_id)
                ->where('process_status', 'approved')
                ->where('start_date', '<=', $endDate)
                ->where('end_date', '>=', $startDate)
                ->exists();

            if ($isDriverAbsent) {
                throw ValidationException::withMessages([
                    'driver_id' => 'Pengemudi yang dipilih sedang tidak hadir / cuti pada rentang jadwal tersebut.'
                ]);
            }

            // Cek Bentrok Armada & Driver pada Booking lain
            $overlappingQuery = Booking::where('id', '!=', $booking->id)
                ->whereIn('status', ['waiting', 'approved', 'on_trip', 'returned', 'checked'])
                ->where(function ($query) use ($startDate, $endDate) {
                    $query->whereBetween('start_date', [$startDate, $endDate])
                        ->orWhereBetween('end_date', [$startDate, $endDate])
                        ->orWhere(function ($q) use ($startDate, $endDate) {
                            $q->where('start_date', '<=', $startDate)
                              ->where('end_date', '>=', $endDate);
                        });
                });

            if ($request->filled('vehicle_id')) {
                $isVehicleConflict = (clone $overlappingQuery)
                    ->where('vehicle_id', $request->vehicle_id)
                    ->exists();

                if ($isVehicleConflict) {
                    throw ValidationException::withMessages([
                        'vehicle_id' => 'Unit armada yang dipilih sudah dialokasikan pada tugas lain di rentang waktu tersebut.'
                    ]);
                }
            }

            $isDriverConflict = (clone $overlappingQuery)
                ->where('driver_id', $request->driver_id)
                ->exists();

            if ($isDriverConflict) {
                throw ValidationException::withMessages([
                    'driver_id' => 'Driver yang dipilih sudah ditugaskan pada perjalanan lain di rentang waktu tersebut.'
                ]);
            }

            DB::transaction(function () use ($booking, $request, $currentUser) {
                $booking->update([
                    'status'       => 'waiting',
                    'vehicle_id'   => $request->vehicle_id,
                    'driver_id'    => $request->driver_id,
                    'admin_note'   => $request->admin_note,
                    'allocated_by' => $currentUser->id,
                    'allocated_at' => now(),
                ]);

                // Simpan TTD baru Admin Lapangan ke private storage & hapus TTD lama
                $this->savePrivateSignature(
                    $request,
                    $booking,
                    'bast_peminjaman',
                    'admin_lap',
                    $request->input('signature'),
                    $currentUser->id
                );
            });

            $booking->load(['user', 'vehicle', 'driver']);

            $vehicleName = $booking->vehicle 
                ? $booking->vehicle->brand . ' ' . $booking->vehicle->model . ' (' . $booking->vehicle->plate_number . ')' 
                : '-';
                
            $driverName = $booking->driver
                ? $booking->driver->name . ($booking->driver->role !== 'driver' ? ' (Anggota Tim)' : '')
                : '-';

            $approverPhones = User::where('role', 'approver')->pluck('phone')->filter()->toArray();
            if (!empty($approverPhones)) {
                $msgApprover = "📋 *PERMOHONAN MENUNGGU PERSETUJUAN (ALOKASI SELESAI)*\n\n"
                    . "No. Surat: *" . $booking->letter_number . "*\n"
                    . "Pemohon: *" . ($booking->user->name ?? '-') . "*\n"
                    . "Armada: *" . $vehicleName . "*\n"
                    . "Driver: *" . $driverName . "*\n\n"
                    . "Mohon periksa dan berikan persetujuan pada aplikasi Balmon-Fleet.";

                WhatsAppService::sendBulkMessage($approverPhones, $msgApprover);
            }

            return back()->with('success', 'Armada & Driver berhasil dialokasikan. Permohonan kini menunggu persetujuan Atasan/Approver.');

        } else {
            $booking->update([
                'status'      => 'rejected',
                'admin_note'  => $request->admin_note,
                'rejected_by' => $currentUser->id,
                'rejected_at' => now(),
            ]);

            if (!empty($booking->user?->phone)) {
                $msgReject = "❌ *PERMOHONAN PEMINJAMAN DITOLAK*\n\n"
                    . "Halo *" . $booking->user->name . "*,\n"
                    . "Mohon maaf, permohonan peminjaman armada Anda dengan nomor surat *" . $booking->letter_number . "* tidak dapat disetujui.\n\n"
                    . "📝 *Alasan Penolakan:* " . $request->admin_note;

                WhatsAppService::sendMessage($booking->user->phone, $msgReject);
            }

            return back()->with('success', 'Permohonan peminjaman armada telah ditolak.');
        }
    }

    /**
     * TAHAP 2 & TAHAP 6: PERSETUJUAN OLEH APPROVER (waiting -> approved & checked -> completed)
     */
    public function processApproverReview(Request $request, Booking $booking)
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();

        if (!in_array($currentUser->role, ['approver', 'admin_app'])) {
            abort(403, 'Akses ditolak. Anda tidak memiliki wewenang Pejabat/Approver.');
        }

        $validated = $request->validate([
            'action'     => ['required', 'in:approve,reject'],
            'admin_note' => ['required_if:action,reject', 'nullable', 'string', 'max:500'],
            'signature'  => ['required_if:action,approve', 'nullable', 'string'],
        ], [
            'signature.required_if' => 'Tanda tangan pengesahan Approver wajib dibubuhkan.',
        ]);

        $action = $validated['action'];
        $note   = $validated['admin_note'] ?? null;

        if ($action === 'reject') {
            $booking->update([
                'status'        => 'rejected',
                'approver_note' => $note,
                'rejected_by'   => $currentUser->id,
                'rejected_at'   => now(),
            ]);

            if (!empty($booking->user?->phone)) {
                $msg = "❌ *PERMOHONAN PEMINJAMAN DITOLAK*\n\n"
                    . "Halo *" . $booking->user->name . "*,\n"
                    . "Permohonan dengan No. Surat *" . $booking->letter_number . "* telah ditolak oleh Pejabat Berwenang.\n"
                    . "📝 *Alasan:* " . ($note ?? '-');

                WhatsAppService::sendMessage($booking->user->phone, $msg);
            }

            return back()->with('success', 'Permohonan telah ditolak.');
        }

        $targetDocType = ($booking->status === 'waiting') ? 'bast_peminjaman' : 'bast_pengembalian';

        // TAHAP 2: PERSETUJUAN KEBERANGKATAN (waiting -> approved) - Masih Draft BAST Peminjaman (menunggu TTD Pemohon)
        if ($booking->status === 'waiting') {
            DB::transaction(function () use ($booking, $request, $currentUser, $note, $targetDocType) {
                $booking->update([
                    'status'        => 'approved',
                    'approved_by'   => $currentUser->id,
                    'approved_at'   => now(),
                    'approver_note' => $note ?? $booking->approver_note,
                ]);

                $this->savePrivateSignature(
                    $request,
                    $booking,
                    $targetDocType,
                    'approver',
                    $request->input('signature'),
                    $currentUser->id
                );
            });

            $booking->load(['user', 'vehicle', 'driver']);

            $vehicleName = $booking->vehicle 
                ? $booking->vehicle->brand . ' ' . $booking->vehicle->model . ' (' . $booking->vehicle->plate_number . ')' 
                : '-';

            if (!empty($booking->user?->phone)) {
                $msgApplicant = "✅ *PERMOHONAN PEMINJAMAN DISETUJUI*\n\n"
                    . "Halo *" . $booking->user->name . "*,\n"
                    . "Permohonan armada Anda (" . $booking->letter_number . ") telah *DISETUJUI/APPROVED* oleh Pejabat Berwenang.\n\n"
                    . "🚘 *Armada:* " . $vehicleName . "\n"
                    . "👤 *Driver:* " . ($booking->driver?->name ?? 'Lepas Kunci') . "\n\n"
                    . "Selamat bertugas!";

                WhatsAppService::sendMessage($booking->user->phone, $msgApplicant);
            }

            if ($booking->driver && !empty($booking->driver->phone)) {
                $msgDriver = "🚖 *PENUGASAN DRIVER DISETUJUI*\n\n"
                    . "Halo *" . $booking->driver->name . "*,\n"
                    . "Penugasan driver untuk permohonan *" . $booking->letter_number . "* ke *" . $booking->destination . "* telah disetujui.\n"
                    . "Mohon bersiap sesuai jadwal.";

                WhatsAppService::sendMessage($booking->driver->phone, $msgDriver);
            }

            return back()->with('success', 'Permohonan berhasil disetujui. Armada siap digunakan.');
        }

        // TAHAP 6: PENGESAHAN AKHIR BAST PENGEMBALIAN (checked -> completed) - Semua 3 TTD Lengkap!
        if ($booking->status === 'checked') {
            DB::transaction(function () use ($booking, $request, $currentUser, $note, $targetDocType) {
                $booking->update([
                    'status'               => 'completed',
                    'returned_approved_by' => $currentUser->id,
                    'returned_approved_at' => now(),
                    'return_approver_note' => $note ?? $booking->return_approver_note,
                ]);

                $this->savePrivateSignature(
                    $request,
                    $booking,
                    $targetDocType,
                    'approver',
                    $request->input('signature'),
                    $currentUser->id
                );
            });

            // Finalisasi & Enkripsi PDF BAST Pengembalian ke private storage
            DocumentArchiveService::archiveDocument($booking, 'bast_pengembalian');

            $booking->load(['user', 'vehicle', 'driver', 'log']);

            if (!empty($booking->user?->phone)) {
                $msg = "🎉 *BAST PENGEMBALIAN DISAHKAN*\n\n"
                    . "Halo *" . $booking->user->name . "*,\n"
                    . "Berita Acara Serah Terima (BAST) pengembalian kendaraan dinas (" . $booking->letter_number . ") telah disahkan oleh Pejabat Berwenang.\n\n"
                    . "Seluruh alur peminjaman telah SELESAI. Terima kasih!";

                WhatsAppService::sendMessage($booking->user->phone, $msg);
            }

            try {
                $targetUsers = collect();

                if ($booking->user && !empty($booking->user->email)) {
                    $targetUsers->push([
                        'email' => $booking->user->email,
                        'name'  => $booking->user->name
                    ]);
                }

                if ($booking->driver && !empty($booking->driver->email)) {
                    $targetUsers->push([
                        'email' => $booking->driver->email,
                        'name'  => $booking->driver->name
                    ]);
                }

                // $adminAppUsers = User::whereIn('role', ['admin_app', 'admin_lap'])
                //     ->whereNotNull('email')
                //     ->get(['email', 'name']);

                // foreach ($adminAppUsers as $admin) {
                //     $targetUsers->push([
                //         'email' => $admin->email,
                //         'name'  => $admin->name
                //     ]);
                // }

                $uniqueRecipients = $targetUsers->unique('email');

                foreach ($uniqueRecipients as $recipient) {
                    // 1. Lewati jika format email tidak valid agar tidak memutus loop
                    if (!filter_var($recipient['email'], FILTER_VALIDATE_EMAIL)) {
                        Log::warning("Melewati pengiriman email karena format tidak valid: {$recipient['email']}");
                        continue;
                    }

                    // 2. Bungkus try-catch per penerima agar 1 gagal tidak menghambat yang lain
                    try {
                        Mail::to($recipient['email'])->queue(
                            new BookingCompletedMail($booking, $recipient['name'])
                        );
                    } catch (\Throwable $e) {
                        Log::error("Gagal memasukkan antrean email ke {$recipient['email']}: " . $e->getMessage());
                    }
                }
            } catch (\Throwable $e) {
                dump($e->getMessage());
                Log::error('Gagal mengirim email BookingCompletedMail: ' . $e->getMessage());
            }

            return back()->with('success', 'BAST Pengembalian disahkan. Seluruh alur selesai dan email dokumen telah dikirim.');
        }

        return back()->withErrors(['error' => 'Status permohonan tidak valid untuk disetujui.']);
    }

    /**
     * TAHAP 3A: DRIVER/PEMOHON ISI LOG KEBERANGKATAN (approved -> trip_started)
     */
    public function startTrip(Request $request, Booking $booking)
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();

        $isAdmin  = in_array($currentUser->role, ['admin_app', 'admin_lap']);
        $isDriver = $booking->driver_id === $currentUser->id;
        $isOwner  = $booking->user_id === $currentUser->id;

        if (!$isAdmin && !$isDriver && !$isOwner) {
            abort(403, 'Akses ditolak.');
        }

        if ($booking->status !== 'approved') {
            return back()->withErrors(['error' => 'Perjalanan belum disetujui oleh Atasan atau sudah berjalan.']);
        }

        $validated = $request->validate([
            'start_fuel_level'   => ['required', 'string', 'max:20'],
            'start_photo'        => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'items'              => ['required', 'string'],
            'has_incident'       => ['nullable', 'string'],
            'notes'              => ['required_if:has_incident,true', 'nullable', 'string'],
            'condition_photos'   => ['required_if:has_incident,true', 'array', 'min:1', 'max:5'],
            'condition_photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $items = json_decode($validated['items'], true);
        if (!is_array($items)) {
            return back()->withInput()->withErrors(['items' => 'Format data checklist tidak valid.']);
        }

        if ($request->hasFile('start_photo')) {
            $validated['start_photo'] = $request->file('start_photo')->store('vehicle_logs/starts', 'public');
        }

        $uploadedConditionPhotos = [];
        if ($request->hasFile('condition_photos')) {
            foreach ($request->file('condition_photos') as $photo) {
                if ($photo->isValid()) {
                    $uploadedConditionPhotos[] = $photo->store('vehicle_logs/incidents', 'public');
                }
            }
        }

        DB::transaction(function () use ($booking, $validated, $currentUser, $items, $uploadedConditionPhotos) {
            // Ubah status ke trip_started
            $booking->update([
                'status' => 'trip_started',
            ]);

            $notesPayload = [
                'start' => $validated['notes'] ?? null,
                'end'   => null,
            ];

            $photosPayload = [
                'start' => $uploadedConditionPhotos,
                'end'   => [],
            ];

            $log = VehicleLog::create([
                'booking_id'       => $booking->id,
                'vehicle_id'       => $booking->vehicle_id,
                'checked_out_at'   => now(),
                'start_fuel_level' => $validated['start_fuel_level'],
                'start_photo'      => $validated['start_photo'] ?? null,
                'condition_notes'  => $notesPayload,
                'condition_photos' => $photosPayload,
            ]);

            TripChecklist::create([
                'booking_id'     => $booking->id,
                'vehicle_id'     => $booking->vehicle_id,
                'vehicle_log_id' => $log->id,
                'type'           => 'start',
                'items'          => $items,
                'notes'          => $validated['notes'] ?? null,
                'created_by'     => $currentUser->id,
            ]);
        });

        if ($currentUser->id !== $booking->user_id && !empty($booking->user?->phone)) 
        {
            $msgPemohon = "✍️ *PERMINTAAN TANDA TANGAN KEBERANGKATAN*\n\n"
                . "Halo *" . $booking->user->name . "*,\n"
                . "Log keberangkatan armada untuk No. Surat *" . $booking->letter_number . "* telah diisi oleh Driver (" . $currentUser->name . ").\n\n"
                . "Mohon lakukan penandatanganan pengesahan BAST Peminjaman melalui aplikasi Balmon-Fleet.";

            WhatsAppService::sendMessage($booking->user->phone, $msgPemohon);
        }

        return back()->with('success', 'Data keberangkatan berhasil disimpan. Menunggu penandatanganan pemohon.');
    }

    /**
     * TAHAP 3B: PEMOHON TANDA TANGAN KEBERANGKATAN (trip_started -> on_trip)
     */
    public function signDeparture(Request $request, Booking $booking)
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();

        $isAdmin = in_array($currentUser->role, ['admin_app', 'admin_lap']);
        $isOwner = $booking->user_id === $currentUser->id;

        if (!$isOwner && !$isAdmin) {
            abort(403, 'Hanya pemohon yang dapat menandatangani dokumen keberangkatan ini.');
        }

        if ($booking->status !== 'trip_started') {
            return back()->withErrors(['error' => 'Status perjalanan tidak valid untuk ditandatangani.']);
        }

        $request->validate([
            'signature' => ['required', 'string'],
        ], [
            'signature.required' => 'Tanda tangan pemohon wajib dibubuhkan.',
        ]);

        DB::transaction(function () use ($booking, $request, $currentUser) {
            $this->savePrivateSignature(
                $request,
                $booking,
                'bast_peminjaman',
                'pemohon',
                $request->input('signature'),
                $currentUser->id
            );

            $booking->update([
                'status' => 'on_trip',
            ]);
        });

        // Finalisasi & Enkripsi PDF BAST Peminjaman ke private storage
        DocumentArchiveService::archiveDocument($booking, 'bast_peminjaman');

        return back()->with('success', 'Tanda tangan keberangkatan berhasil disimpan. Perjalanan dinas resmi dimulai.');
    }

    /**
     * Helper: Evaluasi hasil checklist (array objek {name, is_checked} maupun key => bool)
     */
    private function analyzeChecklistItems(array $items): array
    {
        $failedItems = [];
        $passedItems = [];

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            $name      = (string) ($item['name'] ?? 'Item');
            $isChecked = filter_var($item['is_checked'] ?? false, FILTER_VALIDATE_BOOLEAN);

            if ($isChecked) {
                $passedItems[] = $name;
            } else {
                $failedItems[] = $name;
            }
        }

        return [
            'all_passed'   => count($items) > 0 && count($failedItems) === 0,
            'failed_items' => $failedItems,
            'passed_items' => $passedItems,
        ];
    }

    /**
     * Complete Trip: Pengisian Log Kepulangan oleh Driver/Admin (Tanpa TTD)
     */
    public function completeTrip(Request $request, Booking $booking)
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();

        // 1. Hitung apakah perjalanan multi-day (>= 1 hari)
        $startDate = \Carbon\Carbon::parse($booking->start_date);
        $endDate   = \Carbon\Carbon::parse($booking->end_date);
        $isMultiDay = $startDate->diffInDays($endDate) >= 1;

        // 2. Validasi Input (Mengikuti pola startTrip: items berupa JSON string)
        $validated = $request->validate([
            'end_fuel_level'     => ['required', 'string', 'max:20'],
            'end_photo'          => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'is_washed'          => [$isMultiDay ? 'accepted' : 'nullable', 'boolean'],
            'wash_receipt_photo' => [$isMultiDay ? 'required' : 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'items'              => ['required', 'string'], // JSON String dari modal
            'has_incident'       => ['nullable', 'string'],
            'condition_notes'    => ['required_if:has_incident,true', 'nullable', 'string'],
            'condition_photos'   => ['required_if:has_incident,true', 'array', 'min:1', 'max:5'],
            'condition_photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'end_fuel_level.required'     => 'Kapasitas BBM akhir wajib dipilih.',
            'end_photo.required'          => 'Foto BBM pengembalian wajib diunggah.',
            'is_washed.accepted'          => 'Kendaraan wajib dicuci terlebih dahulu untuk perjalanan multi-hari.',
            'wash_receipt_photo.required' => 'Foto nota / bukti cuci mobil wajib diunggah.',
            'condition_notes.required_if' => 'Catatan kerusakan / insiden wajib diisi jika ada kendala.',
            'condition_photos.required_if'=> 'Foto bukti kerusakan wajib diunggah jika ada kendala.',
        ]);

        // 3. Decode JSON Items
        $items = json_decode($validated['items'], true);
        if (!is_array($items)) {
            return back()->withInput()->withErrors(['items' => 'Format data checklist tidak valid.']);
        }

        $log = $booking->log;
        if (!$log) {
            return back()->with('error', 'Log kendaraan tidak ditemukan.');
        }

        // 4. Upload File Foto BBM Akhir & Bukti Cuci
        $endPhotoPath = null;
        if ($request->hasFile('end_photo')) {
            $endPhotoPath = $request->file('end_photo')->store('vehicle_logs/ends', 'public');
        }

        $washReceiptPath = null;
        if ($request->hasFile('wash_receipt_photo')) {
            $washReceiptPath = $request->file('wash_receipt_photo')->store('wash_receipts', 'public');
        }

        // 5. Upload Foto Kerusakan/Insiden Kepulangan (jika ada)
        $uploadedEndConditionPhotos = [];
        if ($request->hasFile('condition_photos')) {
            foreach ($request->file('condition_photos') as $photo) {
                if ($photo->isValid()) {
                    $uploadedEndConditionPhotos[] = $photo->store('vehicle_logs/incidents', 'public');
                }
            }
        }

        // ------------------------------------------------------------------
        // LOGIKA BARU: CEK APAPUN CHECKLIST YANG BERNILAI FALSE ATAU ADA INSIDEN
        // ------------------------------------------------------------------
        $hasFailedChecklist = false;
        foreach ($items as $key => $value) {
            // Cek jika bernilai boolean false, integer 0, atau string 'false'/'0'
            if ($value === false || $value === 0 || $value === 'false' || $value === '0') {
                $hasFailedChecklist = true;
                break;
            }
        }

        // Jika ada insiden dilaporkan atau ada item checklist bernilai false
        $checklistEval      = $this->analyzeChecklistItems($items);
        $hasFailedChecklist = !$checklistEval['all_passed'];
        $isVehicleDamaged   = $hasFailedChecklist || filter_var($request->input('has_incident'), FILTER_VALIDATE_BOOLEAN);

        // 6. Jalankan DB Transaction
        DB::transaction(function () use ($request, $booking, $log, $validated, $currentUser, $items, $endPhotoPath, $washReceiptPath, $uploadedEndConditionPhotos, $isVehicleDamaged) {
            
            // A. Update payload condition_notes & condition_photos pada VehicleLog
            $notesPayload = is_array($log->condition_notes) 
                ? $log->condition_notes 
                : json_decode($log->condition_notes ?? '{}', true);
            $notesPayload['end'] = $validated['condition_notes'] ?? null;

            $photosPayload = is_array($log->condition_photos) 
                ? $log->condition_photos 
                : json_decode($log->condition_photos ?? '{}', true);
            $photosPayload['end'] = $uploadedEndConditionPhotos;

            $log->update([
                'checked_in_at'    => now(),
                'end_fuel_level'   => $validated['end_fuel_level'],
                'end_photo'        => $endPhotoPath ?? $log->end_photo,
                'condition_notes'  => $notesPayload,
                'condition_photos' => $photosPayload,
            ]);

            // B. Simpan / Update TripChecklist Kepulangan (type = 'end')
            TripChecklist::updateOrCreate([
                'booking_id'     => $booking->id,
                'vehicle_log_id' => $log->id,
                'type'           => 'end',
            ], [
                'vehicle_id'         => $booking->vehicle_id,
                'user_id'            => $currentUser->id,
                'is_washed'          => $request->boolean('is_washed'),
                'wash_receipt_photo' => $washReceiptPath ?? null,
                'items'              => $items,
                'notes'              => $validated['condition_notes'] ?? null,
                'created_by'         => $currentUser->id,
            ]);

            // C. Update Status Booking ke 'trip_completed'
            $booking->update(['status' => 'trip_completed']);

            // D. UPDATE STATUS KENDARAAN KE 'maintenance' JIKA ADA CHECKLIST FALSE / INSIDEN
            if ($isVehicleDamaged && $booking->vehicle) {
                $booking->vehicle->update([
                    'status' => 'maintenance'
                ]);
            }
        });

        // 7. Kirim Notifikasi WA ke Pemohon (Sesuaikan pesan jika kendaraan butuh maintenance)
        if (!empty($booking->user?->phone)) {
            $waMessage = "🏁 *LOG KEPULANGAN DIISI*\n\n"
                . "Halo *" . $booking->user->name . "*,\n"
                . "Driver/Petugas telah selesai mengisi log pengembalian untuk kendaraan *" . ($booking->vehicle?->brand ?? '') . " " . ($booking->vehicle?->model ?? '') . "*.\n\n";

            if ($isVehicleDamaged) {
                $waMessage .= "⚠️ *Catatan:* Terdapat item checklist/kondisi yang butuh perbaikan. Status kendaraan otomatis dialihkan ke *MAINTENANCE*.\n\n";
            }

            $waMessage .= "Silakan masuk ke aplikasi Balmon-Fleet untuk memeriksa hasil pemeriksaan fisik dan membubuhkan **Tanda Tangan Pengembalian Armada**.";

            try {
                WhatsAppService::sendMessage($booking->user->phone, $waMessage);
            } catch (\Exception $e) {
                Log::error("Gagal mengirim WA ke Pemohon: " . $e->getMessage());
            }
        }

        $successMessage = 'Log kepulangan berhasil disimpan. Menunggu TTD pengembalian dari pemohon.';
        if ($isVehicleDamaged) {
            $successMessage .= ' Status kendaraan otomatis diubah menjadi Maintenance karena terdapat kendala fisik/kerusakan.';
        }

        return back()->with('success', $successMessage);
    }

    /**
     * Sign Return: Pengesahan & TTD Pengembalian oleh Pemohon
     */
    public function signReturn(Request $request, Booking $booking)
    {
        $isNotaDinas = $booking->letter_type === 'nota_dinas';

        $request->validate([
            'signature'            => ['required', 'string'],
            'return_letter_number' => [$isNotaDinas ? 'required' : 'nullable', 'string', 'max:100'],
            'return_letter_file'   => [$isNotaDinas ? 'required' : 'nullable', 'file', 'mimes:pdf', 'max:5120'],
        ], [
            'signature.required'            => 'Tanda tangan pemohon wajib dibubuhkan.',
            'return_letter_number.required' => 'Nomor Surat Tugas wajib diisi untuk permohonan berbasis Nota Dinas.',
            'return_letter_file.required'   => 'File Surat Tugas (PDF) wajib diunggah untuk permohonan berbasis Nota Dinas.',
            'return_letter_file.mimes'      => 'File Surat Tugas harus berformat PDF.',
        ]);

        $returnLetterPath = null;
        if ($request->hasFile('return_letter_file')) {
            if ($booking->return_letter_file) {
                if (Storage::disk('local')->exists($booking->return_letter_file)) {
                    Storage::disk('local')->delete($booking->return_letter_file);
                }
                if (Storage::disk('public')->exists($booking->return_letter_file)) {
                    Storage::disk('public')->delete($booking->return_letter_file);
                }
            }
            $returnLetterPath = $request->file('return_letter_file')->store('return_letters', 'local');
        }

        DB::transaction(function () use ($booking, $request, $returnLetterPath) {
            foreach (['formulir_pengembalian', 'bast_pengembalian'] as $docType) {
                $this->savePrivateSignature(
                    $request,
                    $booking,
                    $docType,
                    'pemohon',
                    $request->input('signature'),
                    Auth::id()
                );
            }

            $bookingUpdateData = [
                'status' => 'returned',
            ];

            if ($request->filled('return_letter_number')) {
                $bookingUpdateData['return_letter_number'] = $request->input('return_letter_number');
            }

            if ($returnLetterPath) {
                $bookingUpdateData['return_letter_file'] = $returnLetterPath;
            }

            $booking->update($bookingUpdateData);
        });

        // Finalisasi & Enkripsi PDF Formulir Pengembalian ke private storage
        DocumentArchiveService::archiveDocument($booking, 'formulir_pengembalian');

        // Kirim Notifikasi WA ke Seluruh Admin Lapangan
        $adminUsers = User::whereIn('role', ['admin_lap'])
            ->whereNotNull('phone')
            ->get();

        if ($adminUsers->isNotEmpty()) {
            $pemohonName = Auth::user()->name;
            $vehicleName = ($booking->vehicle?->brand ?? '') . ' ' . ($booking->vehicle?->model ?? '') . ' (' . ($booking->vehicle?->plate_number ?? '') . ')';

            $waMessageAdmin = "📥 *PENGEMBALIAN ARMADA*\n\n"
                . "Halo,\n"
                . "Pemohon *" . $pemohonName . "* telah selesai menandatangani **Formulir & BAST Pengembalian Armada**.\n\n"
                . "📋 *Rincian Peminjaman:*\n"
                . "• No Surat: *" . $booking->letter_number . "*\n"
                . "• Unit Armada: *" . $vehicleName . "*\n"
                . "• Tujuan: *" . $booking->destination . "*\n"
                . "• Tanggal Mulai: *" . $booking->start_date->format('d M Y H:i') . "*\n"
                . "• Tanggal Selesai: *" . $booking->end_date->format('d M Y H:i') . "*\n"
                . "Silakan lakukan peninjauan fisik dan verifikasi pengembalian armada di aplikasi Balmon-Fleet.";

            foreach ($adminUsers as $admin) {
                try {
                    WhatsAppService::sendMessage($admin->phone, $waMessageAdmin);
                } catch (\Exception $e) {
                    Log::error("Gagal mengirim WA ke Admin: " . $e->getMessage());
                }
            }
        }

        return back()->with('success', 'Pengembalian kendaraan dan dokumen berhasil disahkan.');
    }

    /**
     * TAHAP 5: ADMIN LAPANGAN VERIFIKASI FISIK KEPULANGAN (returned -> checked)
     */
    public function verifyReturn(Request $request, Booking $booking)
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();

        if (!in_array($currentUser->role, ['admin_app', 'admin_lap'])) {
            abort(403, 'Akses ditolak. Hanya Admin Lapangan yang dapat meninjau kepulangan.');
        }

        if ($booking->status !== 'returned') {
            return back()->withErrors(['error' => 'Status permohonan harus "returned" untuk ditinjau.']);
        }

        $validated = $request->validate([
            'signature'                => ['required', 'string'],
            'items'                    => ['required', 'string'],
            'is_washed'                => ['nullable', 'boolean'],
            'admin_verification_notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'signature.required' => 'Tanda tangan verifikasi Admin Lapangan wajib dibubuhkan.',
        ]);

        $adminItems = json_decode($validated['items'], true);
        if (!is_array($adminItems) || empty($adminItems)) {
            return back()->withInput()->withErrors(['items' => 'Format atau isi data checklist tidak valid.']);
        }

        // 1. Evaluasi item checklist hasil verifikasi Admin Lapangan
        $adminEval          = $this->analyzeChecklistItems($adminItems);
        $hasFailedChecklist = !$adminEval['all_passed'];

        // 2. Ambil data checklist 'end' sebelumnya & catatan eksisting dari trip_checklists.notes
        $existingEndChecklist = $booking->checklists()->where('type', 'end')->first();
        $driverItems          = is_array($existingEndChecklist?->items) ? $existingEndChecklist->items : [];
        $driverEval           = $this->analyzeChecklistItems($driverItems);

        $logNotes = [];
        if ($booking->log && !empty($booking->log->condition_notes)) {
            $logNotes = is_array($booking->log->condition_notes)
                ? $booking->log->condition_notes
                : (json_decode($booking->log->condition_notes, true) ?? []);
        }

        $existingNote = trim((string) ($existingEndChecklist?->notes ?? ($logNotes['end'] ?? '')));
        $adminNote    = trim((string) ($validated['admin_verification_notes'] ?? ''));

        // Wajib isi catatan jika ada item is_checked = false dan belum ada catatan dari driver maupun admin
        if ($hasFailedChecklist && $existingNote === '' && $adminNote === '') {
            throw ValidationException::withMessages([
                'admin_verification_notes' => 'Catatan verifikasi wajib diisi karena terdapat item checklist bermasalah (' . implode(', ', $adminEval['failed_items']) . ').',
            ]);
        }

        // 3. Tentukan status akhir kendaraan: maintenance jika ada is_checked = false, available jika semua true
        $isVehicleDamaged    = $hasFailedChecklist;
        $targetVehicleStatus = $isVehicleDamaged ? 'maintenance' : 'available';

        // Susun catatan audit selisih antara Complete Trip vs Verify Return
        $verificationNotes = $adminNote;
        if ($driverEval['all_passed'] && !$adminEval['all_passed']) {
            $diffNote = '[Temuan Verifikasi Admin] Item bermasalah: ' . implode(', ', $adminEval['failed_items']) . '.';
            $verificationNotes = trim($verificationNotes . ' ' . $diffNote);
        } elseif (!$driverEval['all_passed'] && $adminEval['all_passed']) {
            $diffNote = '[Koreksi Verifikasi Admin] Seluruh item dinyatakan lengkap/baik saat pemeriksaan fisik.';
            $verificationNotes = trim($verificationNotes . ' ' . $diffNote);
        }

        DB::transaction(function () use (
            $booking,
            $currentUser,
            $request,
            $adminItems,
            $existingEndChecklist,
            $existingNote,
            $logNotes,
            $verificationNotes,
            $isVehicleDamaged,
            $targetVehicleStatus
        ) {
            // 1. Simpan TTD Admin Lapangan
            $this->savePrivateSignature(
                $request,
                $booking,
                'bast_pengembalian',
                'admin_lap',
                $request->input('signature'),
                $currentUser->id
            );

            // 2. Update status booking ke CHECKED
            $booking->update([
                'status'              => 'checked',
                'returned_checked_by' => $currentUser->id,
                'returned_checked_at' => now(),
            ]);

            // 3. Sinkronkan trip_checklists (kolom items, is_washed, dan notes)
            if ($isVehicleDamaged) {
                $finalNote = collect([$existingNote, $verificationNotes])
                    ->filter(fn ($text) => trim((string) $text) !== '')
                    ->unique()
                    ->implode(' | ');
            } else {
                $finalNote = $existingNote !== ''
                    ? $existingNote . ' (Sudah dikoreksi & dinyatakan layak oleh Admin Lapangan)'
                    : null;
            }

            $checklistData = [
                'items'     => $adminItems,
                'is_washed' => $request->boolean('is_washed'),
                'notes'     => $finalNote ?: null,
            ];

            if ($existingEndChecklist) {
                $existingEndChecklist->update($checklistData);
            } else {
                TripChecklist::create(array_merge($checklistData, [
                    'booking_id'     => $booking->id,
                    'vehicle_id'     => $booking->vehicle_id,
                    'vehicle_log_id' => $booking->log?->id,
                    'type'           => 'end',
                    'created_by'     => $currentUser->id,
                ]));
            }

            // 4. Sinkronkan vehicle_logs
            if ($booking->log) {
                $logNotes['end'] = $isVehicleDamaged ? ($finalNote ?: null) : null;

                $booking->log->update([
                    'is_verified_by_admin'     => true,
                    'admin_verification_notes' => $verificationNotes ?: null,
                    'condition_notes'          => $logNotes,
                ]);
            }

            // 5. Update status kendaraan di tabel vehicles
            if ($booking->vehicle) {
                $booking->vehicle->update([
                    'status' => $targetVehicleStatus,
                ]);
            }
        });

        // 6. Cek jadwal booking berikutnya jika kendaraan masuk maintenance
        $affectedUpcomingCount = 0;
        if ($isVehicleDamaged && $booking->vehicle_id) {
            $affectedUpcomingCount = Booking::where('vehicle_id', $booking->vehicle_id)
                ->where('id', '!=', $booking->id)
                ->whereIn('status', ['waiting', 'approved'])
                ->where('end_date', '>=', now())
                ->count();
        }

        // 7. Kirim Notifikasi WA ke Approver
        $approverPhones = User::where('role', 'approver')->pluck('phone')->filter()->toArray();
        if (!empty($approverPhones)) {
            $statusLabel = $isVehicleDamaged
                ? 'BUTUH MAINTENANCE (' . implode(', ', $adminEval['failed_items']) . ')'
                : 'LULUS / LAYAK PAKAI (AVAILABLE)';

            $msgApprover = "🏁 *PEMERIKSAAN PENGEMBALIAN ARMADA SELESAI*\n\n"
                . "No. Surat: *" . $booking->letter_number . "*\n"
                . "Pemohon: *" . ($booking->user->name ?? '-') . "*\n\n"
                . "Pemeriksaan fisik oleh Admin Lapangan telah SELESAI.\n"
                . "Status Fisik Kendaraan: *" . $statusLabel . "*\n\n"
                . "Mohon periksa BAST Pengembalian dan berikan pengesahan akhir.";

            try {
                WhatsAppService::sendBulkMessage($approverPhones, $msgApprover);
            } catch (\Exception $e) {
                Log::error("Gagal mengirim WA ke Approver: " . $e->getMessage());
            }
        }

        $successMsg = 'Hasil verifikasi fisik dan tanda tangan berhasil disesuaikan.';
        if ($isVehicleDamaged) {
            $successMsg .= ' Status kendaraan diset ke Maintenance (' . implode(', ', $adminEval['failed_items']) . ').';
            if ($affectedUpcomingCount > 0) {
                $successMsg .= " Perhatian: Terdapat {$affectedUpcomingCount} jadwal peminjaman berikutnya yang menggunakan unit ini dan perlu dialihkan (reassign).";
            }
        } else {
            $successMsg .= ' Seluruh checklist terverifikasi baik dan status kendaraan diset ke Available.';
        }

        return back()->with('success', $successMsg);
    }

    public function edit(Booking $booking)
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();

        if (!in_array($booking->status, ['pending', 'rejected'])) {
            return redirect()->route('bookings.index')
                ->withErrors(['error' => 'Permohonan ini sudah diproses dan tidak dapat diubah lagi.']);
        }

        $isAdmin = in_array($currentUser->role, ['admin_app', 'admin_lap']);
        $isOwner = $booking->user_id === $currentUser->id;

        if (!$isOwner && !$isAdmin) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah permohonan ini.');
        }

        $vehicles = Vehicle::where('status', '!=', 'maintenance')->where('type', 'monitoring')->get();
        $users = User::whereIn('role', ['admin_lap', 'pegawai', 'driver', 'admin_app', 'approver'])
            ->where('is_active', true)
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'nip', 'jabatan', 'role']);

        return view('bookings.edit', compact('booking', 'vehicles', 'users'));
    }

    public function update(UpdateBookingRequest $request, Booking $booking)
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();

        if (!in_array($booking->status, ['pending', 'rejected'])) {
            return redirect()->route('bookings.index')
                ->withErrors(['error' => 'Permohonan yang sudah diproses atau disetujui tidak dapat diubah lagi.']);
        }

        $isAdmin = in_array($currentUser->role, ['admin_app', 'admin_lap']);
        $isOwner = $booking->user_id === $currentUser->id;

        if (!$isOwner && !$isAdmin) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah permohonan ini.');
        }

        $validated = $request->validated();
        unset($validated['signature']);

        // Perbarui jenis dokumen (surat_tugas / nota_dinas)
        $validated['letter_type'] = $request->input('letter_type', $booking->letter_type);

        $validated['participants'] = isset($validated['participants']) 
            ? array_values(array_filter($validated['participants'])) 
            : [];

        if ($validated['vehicle_type'] === 'operational') {
            if ($booking->draft_booking_id && $booking->draftBooking) {
                $validated['vehicle_id'] = $booking->draftBooking->vehicle_id;
            } else {
                $validated['vehicle_id'] = null;
            }
        }

        if (!empty($validated['vehicle_id'])) {
            $isVehicleOverlapped = Booking::where('vehicle_id', $validated['vehicle_id'])
                ->where('id', '!=', $booking->id)
                ->whereIn('status', ['waiting', 'approved', 'on_trip', 'returned', 'checked'])
                ->where(function ($query) use ($validated) {
                    $query->where('start_date', '<', $validated['end_date'])
                        ->where('end_date', '>', $validated['start_date']);
                })
                ->exists();

            if ($isVehicleOverlapped) {
                return back()->withInput()->withErrors([
                    'vehicle_id' => 'Mobil ini sudah memiliki jadwal peminjaman yang disetujui pada jam/tanggal tersebut.'
                ]);
            }
        }

        $allPersonnelIds = array_merge([$booking->user_id], $validated['participants']);

        $userOverlap = Booking::where('id', '!=', $booking->id)
            ->whereIn('status', ['waiting', 'approved', 'on_trip', 'returned', 'checked'])
            ->where(function ($query) use ($validated) {
                $query->where('start_date', '<', $validated['end_date'])
                    ->where('end_date', '>', $validated['start_date']);
            })
            ->where(function ($query) use ($allPersonnelIds) {
                $query->whereIn('user_id', $allPersonnelIds);

                foreach ($allPersonnelIds as $personnelId) {
                    $query->orWhereJsonContains('participants', (string) $personnelId)
                        ->orWhereJsonContains('participants', (int) $personnelId);
                }
            })
            ->first();

        if ($userOverlap) {
            return back()->withInput()->withErrors([
                'participants' => 'Pemohon atau salah satu anggota tim yang dipilih sudah memiliki jadwal perjalanan dinas lain yang disetujui pada rentang waktu ini.'
            ]);
        }

        if ($request->hasFile('letter_file')) {
            if ($booking->letter_file) {
                if (Storage::disk('local')->exists($booking->letter_file)) {
                    Storage::disk('local')->delete($booking->letter_file);
                }
                if (Storage::disk('public')->exists($booking->letter_file)) {
                    Storage::disk('public')->delete($booking->letter_file);
                }
            }
            $validated['letter_file'] = $request->file('letter_file')->store('letters', 'local');
        }

        if ($booking->letter_number !== $validated['letter_number']) {
            $validated['letter_slug'] = $this->generateUniqueSlug($validated['letter_number'], $booking->id);
        }

        if ($booking->status === 'rejected') {
            $validated['status']      = 'pending';
            $validated['rejected_by'] = null;
            $validated['rejected_at'] = null;
        }

        DB::transaction(function () use ($booking, $validated, $request, $currentUser) {
            $booking->update($validated);

            // Perbarui PNG tanda tangan Pemohon di private storage & hapus TTD lama
            $this->savePrivateSignature(
                $request,
                $booking,
                'formulir_peminjaman',
                'pemohon',
                $request->input('signature'),
                $currentUser->id
            );
        });

        // Regenerasi & enkripsi ulang PDF Formulir Permohonan ke versi terbaru
        DocumentArchiveService::archiveDocument($booking, 'formulir_peminjaman');

        // Jika arsip BAST Peminjaman sudah pernah terbentuk, perbarui juga ke data terbaru
        if (\App\Models\BookingDocument::where('booking_id', $booking->id)
            ->where('document_type', 'bast_peminjaman')
            ->exists()
        ) {
            DocumentArchiveService::archiveDocument($booking, 'bast_peminjaman');
        }

        // Kirim Notifikasi WhatsApp ke Admin Lapangan bahwa permohonan telah diperbaiki
        $adminPhones = User::where('role', 'admin_lap')->pluck('phone')->filter()->toArray();
        if (!empty($adminPhones)) {
            $booking->load(['user', 'vehicle']);

            $startDateStr = \Carbon\Carbon::parse($booking->start_date)->format('d/m/Y H:i');
            $endDateStr   = \Carbon\Carbon::parse($booking->end_date)->format('d/m/Y H:i');
            $docLabel     = $booking->letter_type === 'nota_dinas' ? 'Nota Dinas' : 'Surat Tugas';
            $armadaInfo   = strtoupper($booking->vehicle_type);

            if ($booking->vehicle_type === 'monitoring' && $booking->vehicle) {
                $armadaInfo .= " ({$booking->vehicle->brand} {$booking->vehicle->model} - {$booking->vehicle->plate_number})";
            }

            $updatedByLine = $currentUser->id !== $booking->user_id
                ? "Diperbarui oleh: {$currentUser->name}\n"
                : '';

            $msgAdmin = "✏️ *PERBAIKAN PERMOHONAN PEMINJAMAN*\n\n"
                . "No. {$docLabel}: {$booking->letter_number}\n"
                . "Pemohon: " . ($booking->user->name ?? '-') . "\n"
                . $updatedByLine
                . "Tipe Armada: {$armadaInfo}\n"
                . "Tujuan: {$booking->destination}\n"
                . "Jadwal: {$startDateStr} s.d. {$endDateStr}\n\n"
                . "Data permohonan peminjaman telah diperbaiki. Mohon tinjau kembali dan lakukan alokasi armada & driver via aplikasi Balmon-Fleet.";

            try {
                WhatsAppService::sendBulkMessage($adminPhones, $msgAdmin);
            } catch (\Throwable $e) {
                Log::error('Gagal mengirim WA perbaikan permohonan ke Admin Lapangan: ' . $e->getMessage());
            }
        }

        return redirect()->route('bookings.index')
            ->with('success', 'Permohonan peminjaman, tanda tangan, dan dokumen arsip berhasil diperbarui.');
    }

    public function cancelBooking(Request $request, Booking $booking)
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();

        if ($booking->user_id !== $currentUser->id && !in_array($currentUser->role, ['admin_app', 'admin_lap'])) {
            abort(403, 'Anda tidak memiliki hak akses untuk membatalkan pengajuan ini.');
        }

        if ($booking->status !== 'pending') {
            return back()->withErrors(['error' => 'Permohonan yang sudah diproses tidak dapat dibatalkan langsung oleh pemohon.']);
        }

        $booking->update([
            'status'        => 'canceled',
            'cancel_reason' => $request->input('cancel_reason') ?: 'Dibatalkan oleh pemohon sebelum diproses.',
            'canceled_by'   => $currentUser->id,
            'canceled_at'   => now(),
        ]);

        if (!empty($booking->user?->phone)) {
            $msg = "🚫 *PEMBATALAN PENGAJUAN PEMINJAMAN*\n\n"
                . "Halo *" . $booking->user->name . "*,\n"
                . "Pengajuan peminjaman armada Anda dengan nomor surat *" . $booking->letter_number . "* telah dibatalkan.";

            WhatsAppService::sendMessage($booking->user->phone, $msg);
        }

        return back()->with('success', 'Pengajuan peminjaman berhasil dibatalkan.');
    }

    public function cancelApproval(Request $request, Booking $booking)
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();

        if (!in_array($currentUser->role, ['admin_app', 'admin_lap', 'approver'])) {
            abort(403, 'Akses ditolak.');
        }

        if (!in_array($booking->status, ['waiting', 'approved'])) {
            return back()->withErrors(['error' => 'Hanya permohonan berstatus "waiting" atau "approved" yang dapat dibatalkan.']);
        }

        $request->validate([
            'cancel_reason' => ['required', 'string', 'max:500'],
        ], [
            'cancel_reason.required' => 'Alasan pembatalan persetujuan wajib diisi.',
        ]);

        $booking->load(['user', 'vehicle', 'driver']);

        $driverUser = $booking->driver;

        $booking->update([
            'status'        => 'canceled',
            'vehicle_id'    => null,
            'driver_id'     => null,
            'cancel_reason' => $request->cancel_reason,
            'canceled_by'   => $currentUser->id,
            'canceled_at'   => now(),
        ]);

        if (!empty($booking->user?->phone)) {
            $msgApplicant = "⚠️ *PERSETUJUAN PEMINJAMAN DIBATALKAN*\n\n"
                . "Halo *" . $booking->user->name . "*,\n"
                . "Persetujuan peminjaman armada dengan nomor surat *" . $booking->letter_number . "* telah dibatalkan.\n\n"
                . "📝 *Alasan Pembatalan:* " . $request->cancel_reason;

            WhatsAppService::sendMessage($booking->user->phone, $msgApplicant);
        }

        if ($driverUser && !empty($driverUser->phone)) {
            $msgDriver = "ℹ️ *PEMBATALAN TUGAS DRIVER*\n\n"
                . "Halo *" . $driverUser->name . "*,\n"
                . "Penugasan driver untuk perjalanan dinas ke *" . $booking->destination . "* (" . $booking->letter_number . ") telah dibatalkan.";

            WhatsAppService::sendMessage($driverUser->phone, $msgDriver);
        }

        return back()->with('success', 'Persetujuan peminjaman berhasil dibatalkan dan alokasi armada/driver telah dilepaskan.');
    }
}
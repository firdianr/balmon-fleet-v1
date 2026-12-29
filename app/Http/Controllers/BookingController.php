<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBookingRequest;
use App\Http\Requests\UpdateBookingRequest;
use App\Mail\BookingCompletedMail;
use App\Models\Booking;
use App\Models\BookingDocument;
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
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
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
    private const ACTIVE_SCHEDULE_STATUSES = [
        'waiting',
        'approved',
        'trip_started',
        'on_trip',
        'trip_completed',
        'returned',
        'checked',
    ];

    private const MAX_SIGNATURE_BYTES = 1048576; // 1 MB

    /**
     * Helper: Otorisasi akses baca detail peminjaman
     */
    private function authorizeBookingAccess(Booking $booking): void
    {
        /** @var User|null $user */
        $user = Auth::user();

        if (! $user) {
            abort(401);
        }

        if (in_array($user->role, ['admin_app', 'admin_lap', 'approver'], true)) {
            return;
        }

        $participants = is_array($booking->participants)
            ? $booking->participants
            : (json_decode((string) $booking->participants, true) ?? []);

        $isParticipant = in_array($user->id, $participants, true)
            || in_array((string) $user->id, $participants, true);

        $isAuthorizedUser = (int) $booking->user_id === (int) $user->id
            || ($booking->driver_id && (int) $booking->driver_id === (int) $user->id)
            || $isParticipant;

        if (! $isAuthorizedUser) {
            abort(403, 'Anda tidak memiliki hak akses terhadap data peminjaman ini.');
        }
    }

    /**
     * Helper: Validasi & dekode string Data URI PNG tanda tangan menjadi binary PNG
     *
     * @throws ValidationException
     */
    private function decodeAndValidateSignature(string $base64Signature): string
    {
        $prefix = 'data:image/png;base64,';
        if (! str_starts_with($base64Signature, $prefix)) {
            throw ValidationException::withMessages([
                'signature' => 'Format tanda tangan harus berupa gambar PNG yang valid.',
            ]);
        }

        $encoded = substr($base64Signature, strlen($prefix));
        $decoded = base64_decode($encoded, true);

        if ($decoded === false || $decoded === '' || strlen($decoded) > self::MAX_SIGNATURE_BYTES) {
            throw ValidationException::withMessages([
                'signature' => 'Data tanda tangan tidak valid atau melebihi batas ukuran 1 MB.',
            ]);
        }

        $imageInfo = @getimagesizefromstring($decoded);
        if ($imageInfo === false || ($imageInfo[2] ?? null) !== IMAGETYPE_PNG) {
            throw ValidationException::withMessages([
                'signature' => 'Berkas tanda tangan bukan gambar PNG yang sah.',
            ]);
        }

        return $decoded;
    }

    /**
     * Helper: Simpan binary PNG TTD baru ke private storage & kembalikan path lama (jika ada) untuk dihapus setelah commit
     */
    private function persistPrivateSignatureBinary(
        Request $request,
        Booking $booking,
        string $documentType,
        string $signerRole,
        string $decodedImage,
        ?int $userId = null
    ): ?string {
        $existing = BookingSignature::where('booking_id', $booking->id)
            ->where('document_type', $documentType)
            ->where('signer_role', $signerRole)
            ->first();

        $oldPath = $existing?->signature_path;
        $fileName = 'signatures/' . $booking->id . '/' . $documentType . '_' . $signerRole . '_' . Str::random(12) . '.png';

        Storage::disk('local')->put($fileName, $decodedImage);

        try {
            BookingSignature::updateOrCreate(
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
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($fileName);
            throw $e;
        }

        return ($oldPath && $oldPath !== $fileName) ? $oldPath : null;
    }

    /**
     * Helper: Hapus file lama dari disk local maupun sisa disk public secara aman
     */
    private function deleteStoredFile(?string $path): void
    {
        if (! $path || str_contains($path, '..')) {
            return;
        }

        if (Storage::disk('local')->exists($path)) {
            Storage::disk('local')->delete($path);
        }
        if (Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    /**
     * Helper: Resolusi & penyimpanan sementara berkas surat PDF
     */
    private function resolveTempLetterPath(Request $request): ?string
    {
        if ($request->hasFile('letter_file')) {
            if ($request->filled('letter_file_temp')) {
                $oldTemp = (string) $request->input('letter_file_temp');
                if (str_starts_with($oldTemp, 'temp_letters/') && ! str_contains($oldTemp, '..') && Storage::disk('local')->exists($oldTemp)) {
                    Storage::disk('local')->delete($oldTemp);
                }
            }

            return $request->file('letter_file')->store('temp_letters', 'local');
        }

        if ($request->filled('letter_file_temp')) {
            $candidate = (string) $request->input('letter_file_temp');
            if (str_starts_with($candidate, 'temp_letters/') && ! str_contains($candidate, '..') && Storage::disk('local')->exists($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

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

    public function index()
    {
        /** @var User $user */
        $user = Auth::user();

        // 1. Query Data Peminjaman
        $bookings = Booking::with(['user', 'vehicle.checklists', 'driver', 'log', 'checklists'])
            ->when(! in_array($user->role, ['admin_app', 'admin_lap', 'approver'], true), function ($query) use ($user) {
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
            ->get(['id', 'name', 'phone', 'slug', 'role', 'profile_photo', 'updated_at']);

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
        $activeBookings = Booking::whereIn('status', self::ACTIVE_SCHEDULE_STATUSES)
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
            $booking->needs_reassign = in_array($booking->status, ['waiting', 'approved'], true)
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
            'attendances',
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
        /** @var User $currentUser */
        $currentUser = Auth::user();

        if ((int) $draftBooking->user_id !== (int) $currentUser->id && ! in_array($currentUser->role, ['admin_app', 'admin_lap'], true)) {
            abort(403, 'Anda tidak memiliki hak akses untuk melanjutkan draft permohonan ini.');
        }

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

        $apiKey = (string) config('services.gemini.api_key');
        if ($apiKey === '') {
            Log::error('Gemini API key belum dikonfigurasi pada services.gemini.api_key.');

            return response()->json([
                'success' => false,
                'message' => 'Layanan ekstraksi dokumen AI belum tersedia. Silakan isi data secara manual.',
            ], 503);
        }

        $filePath = null;

        try {
            $file     = $request->file('document');
            $filePath = $file->store('temp_letters', 'local');

            $pdfBinary = file_get_contents($file->getPathname());
            if ($pdfBinary === false) {
                throw new \RuntimeException('Gagal membaca isi berkas PDF sementara.');
            }

            $pdfBase64 = base64_encode($pdfBinary);

            $prompt = "Kamu adalah sistem ekstraktor dokumen resmi pemerintah. Analisis dokumen dalam berkas PDF ini dan ekstrak datanya ke format JSON murni.

            Data yang harus diekstrak:
            1. letter_type: Jenis dokumen resmi berdasarkan judul/kop surat. Isi hanya dengan salah satu nilai berikut: \"nota_dinas\" (jika dokumen berjudul Nota Dinas) atau \"surat_tugas\" (jika dokumen berjudul Surat Tugas / Surat Perintah Tugas).
            2. letter_number: Nomor dokumen (Nomor Surat Tugas atau Nomor Nota Dinas) lengkap.
            3. destination: Tempat/Lokasi/Tujuan pelaksanaan kegiatan.
            4. purpose: Maksud/Hal/Keperluan agenda kegiatan.
            5. start_date: Tanggal/waktu mulai pelaksanaan (format YYYY-MM-DD HH:mm:ss atau YYYY-MM-DD).
            6. end_date: Tanggal/waktu selesai pelaksanaan (format YYYY-MM-DD HH:mm:ss atau YYYY-MM-DD).
            7. nips: Array berisi daftar NIP (18 digit angka) dari pegawai yang ditugaskan/tercantum.";

            $model = (string) config('services.gemini.model', 'gemini-flash-latest');

            $response = Http::timeout(60)
                ->withHeaders([
                    'x-goog-api-key' => $apiKey,
                ])
                ->retry(2, 1000, function (\Throwable $exception) {
                    if ($exception instanceof ConnectionException) {
                        return true;
                    }

                    if ($exception instanceof RequestException) {
                        return $exception->response->serverError();
                    }

                    return false;
                }, throw: false)
                ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                    'contents' => [
                        [
                            'parts' => [
                                ['text' => $prompt],
                                [
                                    'inline_data' => [
                                        'mime_type' => 'application/pdf',
                                        'data'      => $pdfBase64,
                                    ],
                                ],
                            ],
                        ],
                    ],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                    ],
                ]);

            if ($response->failed()) {
                Log::error('Gagal terhubung ke Gemini AI Service.', [
                    'status' => $response->status(),
                    'body'   => Str::limit($response->body(), 1000),
                ]);

                if ($filePath && Storage::disk('local')->exists($filePath)) {
                    Storage::disk('local')->delete($filePath);
                }

                return response()->json([
                    'success' => false,
                    'message' => 'Gagal memproses dokumen melalui layanan AI. Silakan coba lagi atau isi formulir secara manual.',
                ], 422);
            }

            $responseData = $response->json();
            $aiRawText    = $responseData['candidates'][0]['content']['parts'][0]['text'] ?? '{}';
            $aiResult     = json_decode((string) $aiRawText, true);

            if (! is_array($aiResult)) {
                $aiResult = [];
            }

            // Normalisasi hasil deteksi letter_type dari AI
            $rawType = strtolower(trim((string) ($aiResult['letter_type'] ?? '')));
            if (in_array($rawType, ['surat_tugas', 'nota_dinas'], true)) {
                $detectedLetterType = $rawType;
            } elseif (str_contains($rawType, 'nota')) {
                $detectedLetterType = 'nota_dinas';
            } else {
                $detectedLetterType = (string) $request->input('document_type', 'surat_tugas');
            }

            $matchedUserIds = [];
            if (! empty($aiResult['nips']) && is_array($aiResult['nips'])) {
                $cleanedNips = array_values(array_filter(array_map(function ($nip) {
                    if (! is_string($nip) && ! is_int($nip)) {
                        return '';
                    }

                    return (string) preg_replace('/[^0-9]/', '', (string) $nip);
                }, $aiResult['nips'])));

                if (! empty($cleanedNips)) {
                    $matchedUserIds = User::whereIn('nip', $cleanedNips)
                        ->where('is_active', true)
                        ->pluck('id')
                        ->map(fn ($id) => (string) $id)
                        ->toArray();
                }
            }

            return response()->json([
                'success' => true,
                'data'    => [
                    'letter_type'   => $detectedLetterType,
                    'letter_number' => (string) ($aiResult['letter_number'] ?? ''),
                    'letter_file'   => $filePath,
                    'destination'   => (string) ($aiResult['destination'] ?? ''),
                    'purpose'       => (string) ($aiResult['purpose'] ?? ''),
                    'start_date'    => $aiResult['start_date'] ?? null,
                    'end_date'      => $aiResult['end_date'] ?? null,
                    'user_ids'      => array_values($matchedUserIds),
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('Exception saat parseDocument via AI: ' . $e->getMessage());

            if ($filePath && Storage::disk('local')->exists($filePath)) {
                Storage::disk('local')->delete($filePath);
            }

            return response()->json([
                'success' => false,
                'message' => 'Gagal membaca dokumen via AI. Pastikan berkas PDF tidak rusak atau isi data secara manual.',
            ], 422);
        }
    }

    private function generateUniqueSlug(string $letterNumber, ?int $ignoreBookingId = null): string
    {
        $formattedNumber = str_replace('/', '-', $letterNumber);
        $baseSlug        = Str::slug($formattedNumber) ?: 'booking';

        $slug  = $baseSlug;
        $count = 1;

        while (
            Booking::where('letter_slug', $slug)
                ->when($ignoreBookingId, fn ($query) => $query->where('id', '!=', $ignoreBookingId))
                ->exists()
        ) {
            $slug = "{$baseSlug}-{$count}";
            $count++;
        }

        return $slug;
    }

    public function store(StoreBookingRequest $request)
    {
        $validated    = $request->validated();
        $tempFilePath = $this->resolveTempLetterPath($request);

        $validated['letter_type'] = $validated['letter_type'] ?? 'surat_tugas';
        $validated['participants'] = isset($validated['participants']) && is_array($validated['participants'])
            ? array_values(array_unique(array_filter($validated['participants'])))
            : [];

        if ($validated['vehicle_type'] === 'operational') {
            $validated['vehicle_id'] = null;
        }

        if (! $request->filled('signature')) {
            return back()
                ->withInput($request->except('letter_file') + ['letter_file_temp' => $tempFilePath])
                ->withErrors([
                    'signature' => 'Tanda tangan pemohon wajib dibubuhkan sebelum mengirimkan permohonan.',
                ]);
        }

        try {
            $signatureBinary = $this->decodeAndValidateSignature((string) $request->input('signature'));
        } catch (ValidationException $e) {
            return back()
                ->withInput($request->except('letter_file') + ['letter_file_temp' => $tempFilePath])
                ->withErrors($e->errors());
        }

        $finalPath   = null;
        $movedToFinal = false;

        try {
            $booking = DB::transaction(function () use (
                $validated,
                $request,
                $tempFilePath,
                $signatureBinary,
                &$finalPath,
                &$movedToFinal
            ) {
                // Cek ketersediaan armada & bentrok alokasi di dalam transaksi
                if (! empty($validated['vehicle_id'])) {
                    $vehicle = Vehicle::whereKey($validated['vehicle_id'])->lockForUpdate()->first();
                    if (! $vehicle || $vehicle->status === 'maintenance') {
                        throw ValidationException::withMessages([
                            'vehicle_id' => 'Unit armada yang dipilih sedang dalam perawatan atau tidak tersedia.',
                        ]);
                    }

                    $isVehicleOverlapped = Booking::where('vehicle_id', $validated['vehicle_id'])
                        ->whereIn('status', self::ACTIVE_SCHEDULE_STATUSES)
                        ->where('start_date', '<', $validated['end_date'])
                        ->where('end_date', '>', $validated['start_date'])
                        ->lockForUpdate()
                        ->exists();

                    if ($isVehicleOverlapped) {
                        throw ValidationException::withMessages([
                            'vehicle_id' => 'Mobil yang dipilih sudah memiliki jadwal peminjaman yang disetujui pada rentang waktu tersebut.',
                        ]);
                    }
                }

                // Cek bentrok jadwal personel
                $allPersonnelIds = array_values(array_unique(array_merge([Auth::id()], $validated['participants'])));
                $userOverlap = Booking::whereIn('status', self::ACTIVE_SCHEDULE_STATUSES)
                    ->where('start_date', '<', $validated['end_date'])
                    ->where('end_date', '>', $validated['start_date'])
                    ->where(function ($query) use ($allPersonnelIds) {
                        $query->whereIn('user_id', $allPersonnelIds);
                        foreach ($allPersonnelIds as $personnelId) {
                            $query->orWhereJsonContains('participants', (string) $personnelId)
                                ->orWhereJsonContains('participants', (int) $personnelId);
                        }
                    })
                    ->lockForUpdate()
                    ->exists();

                if ($userOverlap) {
                    throw ValidationException::withMessages([
                        'participants' => 'Anda atau salah satu anggota tim yang dipilih sudah memiliki jadwal perjalanan dinas lain pada rentang waktu ini.',
                    ]);
                }

                if ($tempFilePath && Storage::disk('local')->exists($tempFilePath)) {
                    $finalPath = 'letters/' . basename($tempFilePath);
                    Storage::disk('local')->move($tempFilePath, $finalPath);
                    $movedToFinal             = true;
                    $validated['letter_file'] = $finalPath;
                }

                $validated['letter_slug'] = $this->generateUniqueSlug($validated['letter_number']);
                $validated['user_id']     = Auth::id();
                $validated['status']      = 'pending';

                $booking = Booking::create($validated);

                $this->persistPrivateSignatureBinary(
                    $request,
                    $booking,
                    'formulir_peminjaman',
                    'pemohon',
                    $signatureBinary,
                    Auth::id()
                );

                return $booking;
            });
        } catch (ValidationException $e) {
            if ($movedToFinal && $finalPath && $tempFilePath && Storage::disk('local')->exists($finalPath)) {
                Storage::disk('local')->move($finalPath, $tempFilePath);
            }

            return back()
                ->withInput($request->except('letter_file') + ['letter_file_temp' => $tempFilePath])
                ->withErrors($e->errors());
        } catch (\Throwable $e) {
            if ($movedToFinal && $finalPath && $tempFilePath && Storage::disk('local')->exists($finalPath)) {
                Storage::disk('local')->move($finalPath, $tempFilePath);
            }

            throw $e;
        }

        // Finalisasi & Enkripsi PDF Formulir Permohonan ke private storage
        DocumentArchiveService::archiveDocument($booking, 'formulir_peminjaman');

        // Kirim Notifikasi WhatsApp hanya ke Admin Lapangan aktif
        $adminPhones = User::where('role', 'admin_lap')
            ->where('is_active', true)
            ->pluck('phone')
            ->filter()
            ->toArray();

        if (! empty($adminPhones)) {
            $startDateStr = Carbon::parse($booking->start_date)->format('d/m/Y H:i');
            $endDateStr   = Carbon::parse($booking->end_date)->format('d/m/Y H:i');
            $docLabel     = $booking->letter_type === 'nota_dinas' ? 'Nota Dinas' : 'Surat Tugas';

            $msgAdmin = "📩 *PERMOHONAN PEMINJAMAN BARU*\n\n"
                . "No. {$docLabel}: {$booking->letter_number}\n"
                . 'Pemohon: ' . Auth::user()->name . "\n"
                . 'Tipe Armada: ' . strtoupper($booking->vehicle_type) . "\n"
                . "Tujuan: {$booking->destination}\n"
                . "Jadwal: {$startDateStr} s.d. {$endDateStr}\n\n"
                . 'Mohon lakukan alokasi armada dan driver via aplikasi Balmon-Fleet.';

            $this->sendBulkWhatsAppSafe($adminPhones, $msgAdmin, 'store booking ke admin_lap');
        }

        return redirect()->route('bookings.index')
            ->with('success', 'Pengajuan permohonan peminjaman armada berhasil dikirim.');
    }

    public function storeFromDraft(StoreBookingRequest $request, DraftBooking $draftBooking)
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();

        if ((int) $draftBooking->user_id !== (int) $currentUser->id && ! in_array($currentUser->role, ['admin_app', 'admin_lap'], true)) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengonversi draft permohonan ini.');
        }

        $validated    = $request->validated();
        $tempFilePath = $this->resolveTempLetterPath($request);

        $validated['participants'] = isset($validated['participants']) && is_array($validated['participants'])
            ? array_values(array_unique(array_filter($validated['participants'])))
            : [];

        if (! $request->filled('signature')) {
            return back()
                ->withInput($request->except('letter_file') + ['letter_file_temp' => $tempFilePath])
                ->withErrors([
                    'signature' => 'Tanda tangan pemohon wajib dibubuhkan sebelum mengonversi permohonan.',
                ]);
        }

        try {
            $signatureBinary = $this->decodeAndValidateSignature((string) $request->input('signature'));
        } catch (ValidationException $e) {
            return back()
                ->withInput($request->except('letter_file') + ['letter_file_temp' => $tempFilePath])
                ->withErrors($e->errors());
        }

        $finalPath    = null;
        $movedToFinal = false;

        try {
            $booking = DB::transaction(function () use (
                $validated,
                $draftBooking,
                $request,
                $currentUser,
                $tempFilePath,
                $signatureBinary,
                &$finalPath,
                &$movedToFinal
            ) {
                $lockedDraft = DraftBooking::whereKey($draftBooking->id)->lockForUpdate()->firstOrFail();

                if ($lockedDraft->status !== 'approved') {
                    throw ValidationException::withMessages([
                        'draft' => 'Draft permohonan harus berstatus disetujui (belum dikonversi) untuk dilanjutkan.',
                    ]);
                }

                if ($lockedDraft->vehicle_id) {
                    $vehicle = Vehicle::whereKey($lockedDraft->vehicle_id)->lockForUpdate()->first();
                    if (! $vehicle || $vehicle->status === 'maintenance') {
                        throw ValidationException::withMessages([
                            'vehicle_id' => 'Unit armada pada draft sedang dalam perawatan atau tidak tersedia. Hubungi Admin Lapangan.',
                        ]);
                    }

                    $isVehicleConflict = Booking::where('vehicle_id', $lockedDraft->vehicle_id)
                        ->whereIn('status', self::ACTIVE_SCHEDULE_STATUSES)
                        ->where('start_date', '<', $validated['end_date'])
                        ->where('end_date', '>', $validated['start_date'])
                        ->lockForUpdate()
                        ->exists();

                    if ($isVehicleConflict) {
                        throw ValidationException::withMessages([
                            'vehicle_id' => 'Unit armada pada draft sudah digunakan pada jadwal lain di rentang waktu ini.',
                        ]);
                    }
                }

                if ($lockedDraft->driver_id) {
                    $isDriverConflict = Booking::where('driver_id', $lockedDraft->driver_id)
                        ->whereIn('status', self::ACTIVE_SCHEDULE_STATUSES)
                        ->where('start_date', '<', $validated['end_date'])
                        ->where('end_date', '>', $validated['start_date'])
                        ->lockForUpdate()
                        ->exists();

                    if ($isDriverConflict) {
                        throw ValidationException::withMessages([
                            'driver_id' => 'Driver pada draft sudah ditugaskan pada jadwal lain di rentang waktu ini.',
                        ]);
                    }
                }

                $allPersonnelIds = array_values(array_unique(array_merge([$lockedDraft->user_id], $validated['participants'])));
                $userOverlap = Booking::whereIn('status', self::ACTIVE_SCHEDULE_STATUSES)
                    ->where('start_date', '<', $validated['end_date'])
                    ->where('end_date', '>', $validated['start_date'])
                    ->where(function ($query) use ($allPersonnelIds) {
                        $query->whereIn('user_id', $allPersonnelIds);
                        foreach ($allPersonnelIds as $personnelId) {
                            $query->orWhereJsonContains('participants', (string) $personnelId)
                                ->orWhereJsonContains('participants', (int) $personnelId);
                        }
                    })
                    ->lockForUpdate()
                    ->exists();

                if ($userOverlap) {
                    throw ValidationException::withMessages([
                        'participants' => 'Pemohon atau salah satu anggota tim sudah memiliki jadwal perjalanan dinas lain pada rentang waktu ini.',
                    ]);
                }

                if ($tempFilePath && Storage::disk('local')->exists($tempFilePath)) {
                    $finalPath = 'letters/' . basename($tempFilePath);
                    Storage::disk('local')->move($tempFilePath, $finalPath);
                    $movedToFinal             = true;
                    $validated['letter_file'] = $finalPath;
                }

                $validated['draft_booking_id'] = $lockedDraft->id;
                $validated['letter_type']      = $validated['letter_type'] ?? 'surat_tugas';
                $validated['vehicle_id']       = $lockedDraft->vehicle_id;
                $validated['driver_id']        = $lockedDraft->driver_id;
                $validated['vehicle_type']     = $lockedDraft->vehicle ? $lockedDraft->vehicle->type : 'operational';
                $validated['letter_slug']      = $this->generateUniqueSlug($validated['letter_number']);
                $validated['user_id']          = $lockedDraft->user_id;
                $validated['status']           = 'pending';

                $booking = Booking::create($validated);
                $lockedDraft->update(['status' => 'converted']);

                $this->persistPrivateSignatureBinary(
                    $request,
                    $booking,
                    'formulir_peminjaman',
                    'pemohon',
                    $signatureBinary,
                    $currentUser->id
                );

                return $booking;
            });
        } catch (ValidationException $e) {
            if ($movedToFinal && $finalPath && $tempFilePath && Storage::disk('local')->exists($finalPath)) {
                Storage::disk('local')->move($finalPath, $tempFilePath);
            }

            if (isset($e->errors()['draft'])) {
                return redirect()->route('draft-bookings.index')->with('error', $e->errors()['draft'][0]);
            }

            return back()
                ->withInput($request->except('letter_file') + ['letter_file_temp' => $tempFilePath])
                ->withErrors($e->errors());
        } catch (\Throwable $e) {
            if ($movedToFinal && $finalPath && $tempFilePath && Storage::disk('local')->exists($finalPath)) {
                Storage::disk('local')->move($finalPath, $tempFilePath);
            }

            throw $e;
        }

        // Finalisasi & Enkripsi PDF Formulir Permohonan ke private storage
        DocumentArchiveService::archiveDocument($booking, 'formulir_peminjaman');

        // Kirim Notifikasi WhatsApp hanya ke Admin Lapangan aktif
        $adminPhones = User::where('role', 'admin_lap')
            ->where('is_active', true)
            ->pluck('phone')
            ->filter()
            ->toArray();

        if (! empty($adminPhones)) {
            $startDateStr  = Carbon::parse($booking->start_date)->format('d/m/Y H:i');
            $endDateStr    = Carbon::parse($booking->end_date)->format('d/m/Y H:i');
            $docLabel      = $booking->letter_type === 'nota_dinas' ? 'Nota Dinas' : 'Surat Tugas';
            $applicantName = $booking->user?->name ?? $currentUser->name;

            $msgAdmin = "📋 *PERMOHONAN PEMINJAMAN BARU*\n\n"
                . "No. {$docLabel}: {$booking->letter_number}\n"
                . "Pemohon: {$applicantName}\n"
                . "Tujuan: {$booking->destination}\n"
                . "Jadwal: {$startDateStr} s.d. {$endDateStr}\n\n"
                . 'Permohonan peminjaman baru telah masuk. Mohon Tinjau dan lakukan alokasi armada & driver via aplikasi Balmon-Fleet.';

            $this->sendBulkWhatsAppSafe($adminPhones, $msgAdmin, 'storeFromDraft ke admin_lap');
        }

        return redirect()->route('bookings.index')
            ->with('success', 'Permohonan peminjaman resmi berhasil dibuat dari Draft.');
    }

    public function show(Booking $booking)
    {
        $this->authorizeBookingAccess($booking);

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
            },
        ]);

        // Ambil checklist spesifik yang terikat dengan log aktif
        $logId = $booking->log?->id;

        $startChecklist = $booking->checklists
            ->where('type', 'start')
            ->when($logId, fn ($c) => $c->where('vehicle_log_id', $logId))
            ->first() ?? $booking->checklists->where('type', 'start')->last();

        $endChecklist = $booking->checklists
            ->where('type', 'end')
            ->when($logId, fn ($c) => $c->where('vehicle_log_id', $logId))
            ->first() ?? $booking->checklists->where('type', 'end')->last();

        // 2. Data Master Driver & Pegawai Non-Driver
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
        $activeBookings = Booking::whereIn('status', self::ACTIVE_SCHEDULE_STATUSES)
            ->where('id', '!=', $booking->id)
            ->whereNotNull('vehicle_id')
            ->select('id', 'vehicle_id', 'driver_id', 'start_date', 'end_date')
            ->get()
            ->map(fn ($b) => [
                'id'         => $b->id,
                'vehicle_id' => $b->vehicle_id,
                'driver_id'  => $b->driver_id,
                'start_date' => $b->start_date->toIso8601String(),
                'end_date'   => $b->end_date->toIso8601String(),
            ]);

        // 7. Dataset Ketidakhadiran Driver (Terbuka/Aktif & Approved)
        $attendances = DriverAttendance::where('process_status', 'approved')
            ->where('end_date', '>=', $booking->start_date->copy()->startOfDay())
            ->where('start_date', '<=', $booking->end_date->copy()->endOfDay())
            ->get(['id', 'user_id', 'start_date', 'end_date', 'status'])
            ->map(fn ($att) => [
                'id'         => $att->id,
                'driver_id'  => $att->user_id,
                'start_date' => $att->start_date->toIso8601String(),
                'end_date'   => $att->end_date->toIso8601String(),
                'status'     => $att->status,
            ]);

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
        $log          = $booking->log;
        $rawCondNotes = $log?->condition_notes;
        $condNotes    = is_array($rawCondNotes) ? $rawCondNotes : (json_decode((string) $rawCondNotes, true) ?? []);

        $sigFormPemohon = $booking->getSignature('formulir_peminjaman', 'pemohon');
        $sigBastDepPem  = $booking->getSignature('bast_peminjaman', 'pemohon');
        $sigFormRetPem  = $booking->getSignature('formulir_pengembalian', 'pemohon')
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
                'note'        => ($booking->status === 'rejected' && ! $booking->allocated_at) ? null : $booking->admin_note,
                'note_label'  => 'Catatan Admin Lapangan',
                'meta'        => $booking->vehicle ? ($booking->vehicle->brand . ' ' . $booking->vehicle->model . ' (' . $booking->vehicle->plate_number . ')') : null,
                'is_done'     => ! is_null($booking->allocated_at),
                'wait_status' => 'pending',
            ],
            [
                'key'         => 'approved',
                'title'       => 'Persetujuan Peminjaman',
                'role_label'  => 'Pejabat Penyetuju',
                'actor'       => $booking->approver?->name,
                'timestamp'   => $booking->approved_at,
                'note'        => ($booking->status === 'rejected' && ! $booking->approved_at) ? null : $booking->approver_note,
                'note_label'  => 'Catatan Approver',
                'meta'        => null,
                'is_done'     => ! is_null($booking->approved_at),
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
                'is_done'     => ! is_null($log?->checked_out_at) || ! is_null($startChecklist),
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
                'is_done'     => ! is_null($sigBastDepPem?->signed_at) || in_array($booking->status, ['on_trip', 'trip_completed', 'returned', 'checked', 'completed'], true),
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
                'is_done'     => ! is_null($log?->checked_in_at) || ! is_null($endChecklist),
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
                'is_done'     => ! is_null($sigFormRetPem?->signed_at) || in_array($booking->status, ['returned', 'checked', 'completed'], true),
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
                'is_done'     => ! is_null($booking->returned_checked_at),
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
                'is_done'     => ! is_null($booking->returned_approved_at),
                'wait_status' => 'checked',
            ],
        ];

        $events = [];
        foreach ($stages as $stage) {
            if ($isTerminalStopped && ! $stage['is_done']) {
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

        if (! in_array($currentUser->role, ['admin_app', 'admin_lap'], true)) {
            abort(403, 'Akses ditolak. Hanya Admin Lapangan yang dapat melakukan alokasi.');
        }

        if ($booking->status !== 'pending') {
            return back()->withErrors(['error' => 'Hanya permohonan berstatus pending yang dapat ditinjau/dialokasikan.']);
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
            $signatureBinary  = $this->decodeAndValidateSignature((string) $request->input('signature'));
            $oldSignaturePath = null;

            $updatedBooking = DB::transaction(function () use ($booking, $request, $currentUser, $signatureBinary, &$oldSignaturePath) {
                $lockedBooking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

                if ($lockedBooking->status !== 'pending') {
                    throw ValidationException::withMessages([
                        'error' => 'Permohonan ini sudah diproses oleh petugas lain.',
                    ]);
                }

                $startDate = $lockedBooking->start_date;
                $endDate   = $lockedBooking->end_date;

                $selectedVehicle = Vehicle::whereKey($request->vehicle_id)->lockForUpdate()->first();
                if (! $selectedVehicle || $selectedVehicle->status === 'maintenance') {
                    throw ValidationException::withMessages([
                        'vehicle_id' => 'Unit armada yang dipilih sedang dalam perawatan atau tidak tersedia.',
                    ]);
                }

                // Validasi driver aktif & aturan non-driver
                $selectedDriver = User::findOrFail($request->driver_id);

                if (! $selectedDriver->is_active) {
                    throw ValidationException::withMessages([
                        'driver_id' => 'Akun pengemudi yang dipilih sedang nonaktif.',
                    ]);
                }

                if ($selectedDriver->role !== 'driver') {
                    $allowedMemberIds = collect($lockedBooking->participants ?? [])
                        ->map(fn ($id) => (int) $id)
                        ->push((int) $lockedBooking->user_id)
                        ->unique()
                        ->all();

                    if (! in_array((int) $selectedDriver->id, $allowedMemberIds, true)) {
                        throw ValidationException::withMessages([
                            'driver_id' => 'Pengemudi non-driver hanya dapat dipilih dari pemohon atau anggota tim pada permohonan ini.',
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
                        'driver_id' => 'Pengemudi yang dipilih sedang tidak hadir / cuti pada rentang jadwal tersebut.',
                    ]);
                }

                // Cek Bentrok Armada & Driver pada Booking aktif lain (strict interval overlap)
                $overlappingQuery = Booking::where('id', '!=', $lockedBooking->id)
                    ->whereIn('status', self::ACTIVE_SCHEDULE_STATUSES)
                    ->where('start_date', '<', $endDate)
                    ->where('end_date', '>', $startDate)
                    ->lockForUpdate();

                $isVehicleConflict = (clone $overlappingQuery)
                    ->where('vehicle_id', $request->vehicle_id)
                    ->exists();

                if ($isVehicleConflict) {
                    throw ValidationException::withMessages([
                        'vehicle_id' => 'Unit armada yang dipilih sudah dialokasikan pada tugas lain di rentang waktu tersebut.',
                    ]);
                }

                $isDriverConflict = (clone $overlappingQuery)
                    ->where('driver_id', $request->driver_id)
                    ->exists();

                if ($isDriverConflict) {
                    throw ValidationException::withMessages([
                        'driver_id' => 'Driver yang dipilih sudah ditugaskan pada perjalanan lain di rentang waktu tersebut.',
                    ]);
                }

                $lockedBooking->update([
                    'status'       => 'waiting',
                    'vehicle_id'   => $request->vehicle_id,
                    'driver_id'    => $request->driver_id,
                    'admin_note'   => $request->admin_note,
                    'allocated_by' => $currentUser->id,
                    'allocated_at' => now(),
                ]);

                $oldSignaturePath = $this->persistPrivateSignatureBinary(
                    $request,
                    $lockedBooking,
                    'bast_peminjaman',
                    'admin_lap',
                    $signatureBinary,
                    $currentUser->id
                );

                return $lockedBooking;
            });

            $this->deleteStoredFile($oldSignaturePath);

            $updatedBooking->load(['user', 'vehicle', 'driver']);

            $vehicleName = $updatedBooking->vehicle
                ? $updatedBooking->vehicle->brand . ' ' . $updatedBooking->vehicle->model . ' (' . $updatedBooking->vehicle->plate_number . ')'
                : '-';

            $driverName = $updatedBooking->driver
                ? $updatedBooking->driver->name . ($updatedBooking->driver->role !== 'driver' ? ' (Anggota Tim)' : '')
                : '-';

            $approverPhones = User::where('role', 'approver')
                ->where('is_active', true)
                ->pluck('phone')
                ->filter()
                ->toArray();

            if (! empty($approverPhones)) {
                $msgApprover = "📋 *PERMOHONAN MENUNGGU PERSETUJUAN (ALOKASI SELESAI)*\n\n"
                    . 'No. Surat: *' . $updatedBooking->letter_number . "*\n"
                    . 'Pemohon: *' . ($updatedBooking->user->name ?? '-') . "*\n"
                    . 'Armada: *' . $vehicleName . "*\n"
                    . 'Driver: *' . $driverName . "*\n\n"
                    . 'Mohon periksa dan berikan persetujuan pada aplikasi Balmon-Fleet.';

                $this->sendBulkWhatsAppSafe($approverPhones, $msgApprover, 'processReview approve ke approver');
            }

            return back()->with('success', 'Armada & Driver berhasil dialokasikan. Permohonan kini menunggu persetujuan Atasan/Approver.');
        }

        $rejectedBooking = DB::transaction(function () use ($booking, $request, $currentUser) {
            $lockedBooking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($lockedBooking->status !== 'pending') {
                throw ValidationException::withMessages([
                    'error' => 'Permohonan ini sudah diproses oleh petugas lain.',
                ]);
            }

            $lockedBooking->update([
                'status'      => 'rejected',
                'admin_note'  => $request->admin_note,
                'rejected_by' => $currentUser->id,
                'rejected_at' => now(),
            ]);

            return $lockedBooking;
        });

        if (! empty($rejectedBooking->user?->phone)) {
            $msgReject = "❌ *PERMOHONAN PEMINJAMAN DITOLAK*\n\n"
                . 'Halo *' . $rejectedBooking->user->name . "*,\n"
                . 'Mohon maaf, permohonan peminjaman armada Anda dengan nomor surat *' . $rejectedBooking->letter_number . "* tidak dapat disetujui.\n\n"
                . '📝 *Alasan Penolakan:* ' . $request->admin_note;

            $this->sendWhatsAppSafe($rejectedBooking->user->phone, $msgReject, 'processReview reject ke pemohon');
        }

        return back()->with('success', 'Permohonan peminjaman armada telah ditolak.');
    }

    /**
     * TAHAP 2 & TAHAP 6: PERSETUJUAN OLEH APPROVER (waiting -> approved & checked -> completed)
     */
    public function processApproverReview(Request $request, Booking $booking)
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();

        if (! in_array($currentUser->role, ['approver', 'admin_app'], true)) {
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
            $rejectedBooking = DB::transaction(function () use ($booking, $currentUser, $note) {
                $lockedBooking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

                if (! in_array($lockedBooking->status, ['waiting', 'checked'], true)) {
                    throw ValidationException::withMessages([
                        'error' => 'Status permohonan tidak valid untuk ditolak oleh Approver.',
                    ]);
                }

                $lockedBooking->update([
                    'status'        => 'rejected',
                    'approver_note' => $note,
                    'rejected_by'   => $currentUser->id,
                    'rejected_at'   => now(),
                ]);

                return $lockedBooking;
            });

            if (! empty($rejectedBooking->user?->phone)) {
                $msg = "❌ *PERMOHONAN PEMINJAMAN DITOLAK*\n\n"
                    . 'Halo *' . $rejectedBooking->user->name . "*,\n"
                    . 'Permohonan dengan No. Surat *' . $rejectedBooking->letter_number . "* telah ditolak oleh Pejabat Berwenang.\n"
                    . '📝 *Alasan:* ' . ($note ?? '-');

                $this->sendWhatsAppSafe($rejectedBooking->user->phone, $msg, 'processApproverReview reject ke pemohon');
            }

            return back()->with('success', 'Permohonan telah ditolak.');
        }

        $signatureBinary  = $this->decodeAndValidateSignature((string) $request->input('signature'));
        $oldSignaturePath = null;
        $processedStage   = null;

        $updatedBooking = DB::transaction(function () use (
            $booking,
            $request,
            $currentUser,
            $note,
            $signatureBinary,
            &$oldSignaturePath,
            &$processedStage
        ) {
            $lockedBooking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($lockedBooking->status === 'waiting') {
                $lockedBooking->update([
                    'status'        => 'approved',
                    'approved_by'   => $currentUser->id,
                    'approved_at'   => now(),
                    'approver_note' => $note ?? $lockedBooking->approver_note,
                ]);

                $oldSignaturePath = $this->persistPrivateSignatureBinary(
                    $request,
                    $lockedBooking,
                    'bast_peminjaman',
                    'approver',
                    $signatureBinary,
                    $currentUser->id
                );

                $processedStage = 'approved';

                return $lockedBooking;
            }

            if ($lockedBooking->status === 'checked') {
                $lockedBooking->update([
                    'status'               => 'completed',
                    'returned_approved_by' => $currentUser->id,
                    'returned_approved_at' => now(),
                    'return_approver_note' => $note ?? $lockedBooking->return_approver_note,
                ]);

                $oldSignaturePath = $this->persistPrivateSignatureBinary(
                    $request,
                    $lockedBooking,
                    'bast_pengembalian',
                    'approver',
                    $signatureBinary,
                    $currentUser->id
                );

                $processedStage = 'completed';

                return $lockedBooking;
            }

            return null;
        });

        if (! $updatedBooking) {
            return back()->withErrors(['error' => 'Status permohonan tidak valid untuk disetujui.']);
        }

        $this->deleteStoredFile($oldSignaturePath);

        if ($processedStage === 'approved') {
            $updatedBooking->load(['user', 'vehicle', 'driver']);

            $vehicleName = $updatedBooking->vehicle
                ? $updatedBooking->vehicle->brand . ' ' . $updatedBooking->vehicle->model . ' (' . $updatedBooking->vehicle->plate_number . ')'
                : '-';

            if (! empty($updatedBooking->user?->phone)) {
                $msgApplicant = "✅ *PERMOHONAN PEMINJAMAN DISETUJUI*\n\n"
                    . 'Halo *' . $updatedBooking->user->name . "*,\n"
                    . 'Permohonan armada Anda (' . $updatedBooking->letter_number . ") telah *DISETUJUI/APPROVED* oleh Pejabat Berwenang.\n\n"
                    . '🚘 *Armada:* ' . $vehicleName . "\n"
                    . '👤 *Driver:* ' . ($updatedBooking->driver?->name ?? 'Lepas Kunci') . "\n\n"
                    . 'Selamat bertugas!';

                $this->sendWhatsAppSafe($updatedBooking->user->phone, $msgApplicant, 'approver approve ke pemohon');
            }

            if ($updatedBooking->driver && ! empty($updatedBooking->driver->phone)) {
                $msgDriver = "🚖 *PENUGASAN DRIVER DISETUJUI*\n\n"
                    . 'Halo *' . $updatedBooking->driver->name . "*,\n"
                    . 'Penugasan driver untuk permohonan *' . $updatedBooking->letter_number . '* ke *' . $updatedBooking->destination . "* telah disetujui.\n"
                    . 'Mohon bersiap sesuai jadwal.';

                $this->sendWhatsAppSafe($updatedBooking->driver->phone, $msgDriver, 'approver approve ke driver');
            }

            return back()->with('success', 'Permohonan berhasil disetujui. Armada siap digunakan.');
        }

        // TAHAP 6: PENGESAHAN AKHIR BAST PENGEMBALIAN (checked -> completed)
        DocumentArchiveService::archiveDocument($updatedBooking, 'bast_pengembalian');

        $updatedBooking->load(['user', 'vehicle', 'driver', 'log']);

        if (! empty($updatedBooking->user?->phone)) {
            $msg = "🎉 *BAST PENGEMBALIAN DISAHKAN*\n\n"
                . 'Halo *' . $updatedBooking->user->name . "*,\n"
                . 'Berita Acara Serah Terima (BAST) pengembalian kendaraan dinas (' . $updatedBooking->letter_number . ") telah disahkan oleh Pejabat Berwenang.\n\n"
                . 'Seluruh alur peminjaman telah SELESAI. Terima kasih!';

            $this->sendWhatsAppSafe($updatedBooking->user->phone, $msg, 'approver completed ke pemohon');
        }

        try {
            $targetUsers = collect();

            if ($updatedBooking->user && ! empty($updatedBooking->user->email)) {
                $targetUsers->push([
                    'email' => $updatedBooking->user->email,
                    'name'  => $updatedBooking->user->name,
                ]);
            }

            if ($updatedBooking->driver && ! empty($updatedBooking->driver->email)) {
                $targetUsers->push([
                    'email' => $updatedBooking->driver->email,
                    'name'  => $updatedBooking->driver->name,
                ]);
            }

            $uniqueRecipients = $targetUsers->unique('email');

            foreach ($uniqueRecipients as $recipient) {
                if (! filter_var($recipient['email'], FILTER_VALIDATE_EMAIL)) {
                    Log::warning("Melewati pengiriman email karena format tidak valid: {$recipient['email']}");
                    continue;
                }

                try {
                    Mail::to($recipient['email'])->queue(
                        new BookingCompletedMail($updatedBooking, $recipient['name'])
                    );
                } catch (\Throwable $e) {
                    Log::error("Gagal memasukkan antrean email ke {$recipient['email']}: " . $e->getMessage());
                }
            }
        } catch (\Throwable $e) {
            Log::error('Gagal mengirim email BookingCompletedMail: ' . $e->getMessage());
        }

        return back()->with('success', 'BAST Pengembalian disahkan. Seluruh alur selesai dan email dokumen telah dikirim.');
    }

    /**
     * TAHAP 3A: DRIVER/PEMOHON ISI LOG KEBERANGKATAN (approved -> trip_started)
     */
    public function startTrip(Request $request, Booking $booking)
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();

        $isAdmin  = in_array($currentUser->role, ['admin_app', 'admin_lap'], true);
        $isDriver = $booking->driver_id && (int) $booking->driver_id === (int) $currentUser->id;
        $isOwner  = (int) $booking->user_id === (int) $currentUser->id;

        if (! $isAdmin && ! $isDriver && ! $isOwner) {
            abort(403, 'Akses ditolak.');
        }

        if ($booking->status !== 'approved') {
            return back()->withErrors(['error' => 'Perjalanan belum disetujui oleh Atasan atau sudah berjalan.']);
        }

        $validated = $request->validate([
            'start_fuel_level'   => ['required', 'string', 'max:20'],
            'start_photo'        => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'items'              => ['required', 'string', 'max:20000'],
            'has_incident'       => ['nullable', 'string'],
            'notes'              => ['required_if:has_incident,true', 'nullable', 'string', 'max:1000'],
            'condition_photos'   => ['required_if:has_incident,true', 'array', 'min:1', 'max:5'],
            'condition_photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $items = json_decode($validated['items'], true);
        if (! is_array($items)) {
            return back()->withInput()->withErrors(['items' => 'Format data checklist tidak valid.']);
        }

        $uploadedFiles = [];
        $startPhotoPath = null;
        if ($request->hasFile('start_photo')) {
            $startPhotoPath  = $request->file('start_photo')->store('vehicle_logs/starts', 'public');
            $uploadedFiles[] = $startPhotoPath;
        }

        $uploadedConditionPhotos = [];
        if ($request->hasFile('condition_photos')) {
            foreach ($request->file('condition_photos') as $photo) {
                if ($photo->isValid()) {
                    $path                      = $photo->store('vehicle_logs/incidents', 'public');
                    $uploadedConditionPhotos[] = $path;
                    $uploadedFiles[]           = $path;
                }
            }
        }

        try {
            DB::transaction(function () use ($booking, $validated, $currentUser, $items, $startPhotoPath, $uploadedConditionPhotos) {
                $lockedBooking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

                if ($lockedBooking->status !== 'approved') {
                    throw ValidationException::withMessages([
                        'error' => 'Perjalanan belum disetujui oleh Atasan atau sudah berjalan.',
                    ]);
                }

                $lockedBooking->update([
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
                    'booking_id'       => $lockedBooking->id,
                    'vehicle_id'       => $lockedBooking->vehicle_id,
                    'checked_out_at'   => now(),
                    'start_fuel_level' => $validated['start_fuel_level'],
                    'start_photo'      => $startPhotoPath,
                    'condition_notes'  => $notesPayload,
                    'condition_photos' => $photosPayload,
                ]);

                TripChecklist::create([
                    'booking_id'     => $lockedBooking->id,
                    'vehicle_id'     => $lockedBooking->vehicle_id,
                    'vehicle_log_id' => $log->id,
                    'type'           => 'start',
                    'items'          => $items,
                    'notes'          => $validated['notes'] ?? null,
                    'created_by'     => $currentUser->id,
                ]);
            });
        } catch (\Throwable $e) {
            foreach ($uploadedFiles as $path) {
                Storage::disk('public')->delete($path);
            }

            throw $e;
        }

        if ((int) $currentUser->id !== (int) $booking->user_id && ! empty($booking->user?->phone)) {
            $msgPemohon = "✍️ *PERMINTAAN TANDA TANGAN KEBERANGKATAN*\n\n"
                . 'Halo *' . $booking->user->name . "*,\n"
                . 'Log keberangkatan armada untuk No. Surat *' . $booking->letter_number . '* telah diisi oleh Driver (' . $currentUser->name . ").\n\n"
                . 'Mohon lakukan penandatanganan pengesahan BAST Peminjaman melalui aplikasi Balmon-Fleet.';

            $this->sendWhatsAppSafe($booking->user->phone, $msgPemohon, 'startTrip ke pemohon');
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

        $isAdmin = in_array($currentUser->role, ['admin_app', 'admin_lap'], true);
        $isOwner = (int) $booking->user_id === (int) $currentUser->id;

        if (! $isOwner && ! $isAdmin) {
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

        $signatureBinary  = $this->decodeAndValidateSignature((string) $request->input('signature'));
        $oldSignaturePath = null;

        $updatedBooking = DB::transaction(function () use ($booking, $request, $currentUser, $signatureBinary, &$oldSignaturePath) {
            $lockedBooking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($lockedBooking->status !== 'trip_started') {
                throw ValidationException::withMessages([
                    'error' => 'Status perjalanan tidak valid untuk ditandatangani.',
                ]);
            }

            $oldSignaturePath = $this->persistPrivateSignatureBinary(
                $request,
                $lockedBooking,
                'bast_peminjaman',
                'pemohon',
                $signatureBinary,
                $currentUser->id
            );

            $lockedBooking->update([
                'status' => 'on_trip',
            ]);

            return $lockedBooking;
        });

        $this->deleteStoredFile($oldSignaturePath);

        // Finalisasi & Enkripsi PDF BAST Peminjaman ke private storage
        DocumentArchiveService::archiveDocument($updatedBooking, 'bast_peminjaman');

        return back()->with('success', 'Tanda tangan keberangkatan berhasil disimpan. Perjalanan dinas resmi dimulai.');
    }

    /**
     * Helper: Evaluasi hasil checklist (array objek {name, is_checked})
     */
    private function analyzeChecklistItems(array $items): array
    {
        $failedItems = [];
        $passedItems = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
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
     * TAHAP 4A: Complete Trip - Pengisian Log Kepulangan oleh Driver/Pemohon/Admin (on_trip -> trip_completed)
     */
    public function completeTrip(Request $request, Booking $booking)
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();

        $isAdmin  = in_array($currentUser->role, ['admin_app', 'admin_lap'], true);
        $isDriver = $booking->driver_id && (int) $booking->driver_id === (int) $currentUser->id;
        $isOwner  = (int) $booking->user_id === (int) $currentUser->id;

        if (! $isAdmin && ! $isDriver && ! $isOwner) {
            abort(403, 'Akses ditolak. Anda tidak berhak mengisi log kepulangan untuk peminjaman ini.');
        }

        if ($booking->status !== 'on_trip') {
            return back()->withErrors(['error' => 'Log kepulangan hanya dapat diisi saat perjalanan berstatus berlangsung (on_trip).']);
        }

        $startDate  = Carbon::parse($booking->start_date);
        $endDate    = Carbon::parse($booking->end_date);
        $isMultiDay = $startDate->diffInDays($endDate) >= 1;

        $validated = $request->validate([
            'end_fuel_level'     => ['required', 'string', 'max:20'],
            'end_photo'          => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'is_washed'          => [$isMultiDay ? 'accepted' : 'nullable', 'boolean'],
            'wash_receipt_photo' => [$isMultiDay ? 'required' : 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'items'              => ['required', 'string', 'max:20000'],
            'has_incident'       => ['nullable', 'string'],
            'condition_notes'    => ['required_if:has_incident,true', 'nullable', 'string', 'max:1000'],
            'condition_photos'   => ['required_if:has_incident,true', 'array', 'min:1', 'max:5'],
            'condition_photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'end_fuel_level.required'      => 'Kapasitas BBM akhir wajib dipilih.',
            'end_photo.required'           => 'Foto BBM pengembalian wajib diunggah.',
            'is_washed.accepted'           => 'Kendaraan wajib dicuci terlebih dahulu untuk perjalanan multi-hari.',
            'wash_receipt_photo.required'  => 'Foto nota / bukti cuci mobil wajib diunggah.',
            'condition_notes.required_if'  => 'Catatan kerusakan / insiden wajib diisi jika ada kendala.',
            'condition_photos.required_if' => 'Foto bukti kerusakan wajib diunggah jika ada kendala.',
        ]);

        $items = json_decode($validated['items'], true);
        if (! is_array($items)) {
            return back()->withInput()->withErrors(['items' => 'Format data checklist tidak valid.']);
        }

        if (! $booking->log) {
            return back()->with('error', 'Log kendaraan tidak ditemukan.');
        }

        $uploadedFiles = [];

        $endPhotoPath = null;
        if ($request->hasFile('end_photo')) {
            $endPhotoPath    = $request->file('end_photo')->store('vehicle_logs/ends', 'public');
            $uploadedFiles[] = $endPhotoPath;
        }

        $washReceiptPath = null;
        if ($request->hasFile('wash_receipt_photo')) {
            $washReceiptPath = $request->file('wash_receipt_photo')->store('wash_receipts', 'public');
            $uploadedFiles[] = $washReceiptPath;
        }

        $uploadedEndConditionPhotos = [];
        if ($request->hasFile('condition_photos')) {
            foreach ($request->file('condition_photos') as $photo) {
                if ($photo->isValid()) {
                    $path                         = $photo->store('vehicle_logs/incidents', 'public');
                    $uploadedEndConditionPhotos[] = $path;
                    $uploadedFiles[]              = $path;
                }
            }
        }

        $checklistEval      = $this->analyzeChecklistItems($items);
        $hasFailedChecklist = ! $checklistEval['all_passed'];
        $isVehicleDamaged   = $hasFailedChecklist || filter_var($request->input('has_incident'), FILTER_VALIDATE_BOOLEAN);

        try {
            DB::transaction(function () use (
                $request,
                $booking,
                $validated,
                $currentUser,
                $items,
                $endPhotoPath,
                $washReceiptPath,
                $uploadedEndConditionPhotos,
                $isVehicleDamaged
            ) {
                $lockedBooking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

                if ($lockedBooking->status !== 'on_trip') {
                    throw ValidationException::withMessages([
                        'error' => 'Status perjalanan sudah berubah dan tidak dapat diperbarui.',
                    ]);
                }

                $log = VehicleLog::where('booking_id', $lockedBooking->id)->lockForUpdate()->firstOrFail();

                $notesPayload = is_array($log->condition_notes)
                    ? $log->condition_notes
                    : (json_decode((string) ($log->condition_notes ?? '{}'), true) ?? []);
                $notesPayload['end'] = $validated['condition_notes'] ?? null;

                $photosPayload = is_array($log->condition_photos)
                    ? $log->condition_photos
                    : (json_decode((string) ($log->condition_photos ?? '{}'), true) ?? []);
                $photosPayload['end'] = $uploadedEndConditionPhotos;

                $log->update([
                    'checked_in_at'    => now(),
                    'end_fuel_level'   => $validated['end_fuel_level'],
                    'end_photo'        => $endPhotoPath ?? $log->end_photo,
                    'condition_notes'  => $notesPayload,
                    'condition_photos' => $photosPayload,
                ]);

                TripChecklist::updateOrCreate([
                    'booking_id'     => $lockedBooking->id,
                    'vehicle_log_id' => $log->id,
                    'type'           => 'end',
                ], [
                    'vehicle_id'         => $lockedBooking->vehicle_id,
                    'user_id'            => $currentUser->id,
                    'is_washed'          => $request->boolean('is_washed'),
                    'wash_receipt_photo' => $washReceiptPath ?? null,
                    'items'              => $items,
                    'notes'              => $validated['condition_notes'] ?? null,
                    'created_by'         => $currentUser->id,
                ]);

                $lockedBooking->update(['status' => 'trip_completed']);

                if ($isVehicleDamaged && $lockedBooking->vehicle) {
                    $lockedBooking->vehicle->update([
                        'status' => 'maintenance',
                    ]);
                }
            });
        } catch (\Throwable $e) {
            foreach ($uploadedFiles as $path) {
                Storage::disk('public')->delete($path);
            }

            throw $e;
        }

        if (! empty($booking->user?->phone)) {
            $waMessage = "🏁 *LOG KEPULANGAN DIISI*\n\n"
                . 'Halo *' . $booking->user->name . "*,\n"
                . 'Driver/Petugas telah selesai mengisi log pengembalian untuk kendaraan *' . ($booking->vehicle?->brand ?? '') . ' ' . ($booking->vehicle?->model ?? '') . "*.\n\n";

            if ($isVehicleDamaged) {
                $waMessage .= "⚠️ *Catatan:* Terdapat item checklist/kondisi yang butuh perbaikan. Status kendaraan otomatis dialihkan ke *MAINTENANCE*.\n\n";
            }

            $waMessage .= 'Silakan masuk ke aplikasi Balmon-Fleet untuk memeriksa hasil pemeriksaan fisik dan membubuhkan **Tanda Tangan Pengembalian Armada**.';

            $this->sendWhatsAppSafe($booking->user->phone, $waMessage, 'completeTrip ke pemohon');
        }

        $successMessage = 'Log kepulangan berhasil disimpan. Menunggu TTD pengembalian dari pemohon.';
        if ($isVehicleDamaged) {
            $successMessage .= ' Status kendaraan otomatis diubah menjadi Maintenance karena terdapat kendala fisik/kerusakan.';
        }

        return back()->with('success', $successMessage);
    }

    /**
     * TAHAP 4B: Sign Return - Pengesahan & TTD Pengembalian oleh Pemohon (trip_completed -> returned)
     */
    public function signReturn(Request $request, Booking $booking)
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();

        $isAdmin = in_array($currentUser->role, ['admin_app', 'admin_lap'], true);
        $isOwner = (int) $booking->user_id === (int) $currentUser->id;

        if (! $isOwner && ! $isAdmin) {
            abort(403, 'Hanya pemohon yang dapat menandatangani dokumen pengembalian ini.');
        }

        if ($booking->status !== 'trip_completed') {
            return back()->withErrors(['error' => 'Dokumen pengembalian hanya dapat ditandatangani setelah log kepulangan diisi.']);
        }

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

        $signatureBinary     = $this->decodeAndValidateSignature((string) $request->input('signature'));
        $returnLetterPath    = null;
        $oldReturnLetterPath = null;
        $oldSignaturePaths   = [];

        if ($request->hasFile('return_letter_file')) {
            $returnLetterPath = $request->file('return_letter_file')->store('return_letters', 'local');
        }

        try {
            $updatedBooking = DB::transaction(function () use (
                $booking,
                $request,
                $currentUser,
                $signatureBinary,
                $returnLetterPath,
                &$oldReturnLetterPath,
                &$oldSignaturePaths
            ) {
                $lockedBooking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

                if ($lockedBooking->status !== 'trip_completed') {
                    throw ValidationException::withMessages([
                        'error' => 'Dokumen pengembalian hanya dapat ditandatangani setelah log kepulangan diisi.',
                    ]);
                }

                foreach (['formulir_pengembalian', 'bast_pengembalian'] as $docType) {
                    $oldPath = $this->persistPrivateSignatureBinary(
                        $request,
                        $lockedBooking,
                        $docType,
                        'pemohon',
                        $signatureBinary,
                        $currentUser->id
                    );
                    if ($oldPath) {
                        $oldSignaturePaths[] = $oldPath;
                    }
                }

                $bookingUpdateData = [
                    'status' => 'returned',
                ];

                if ($request->filled('return_letter_number')) {
                    $bookingUpdateData['return_letter_number'] = $request->input('return_letter_number');
                }

                if ($returnLetterPath) {
                    $oldReturnLetterPath                     = $lockedBooking->return_letter_file;
                    $bookingUpdateData['return_letter_file'] = $returnLetterPath;
                }

                $lockedBooking->update($bookingUpdateData);

                return $lockedBooking;
            });
        } catch (\Throwable $e) {
            if ($returnLetterPath) {
                Storage::disk('local')->delete($returnLetterPath);
            }

            throw $e;
        }

        foreach ($oldSignaturePaths as $path) {
            $this->deleteStoredFile($path);
        }
        $this->deleteStoredFile($oldReturnLetterPath);

        // Finalisasi & Enkripsi PDF Formulir Pengembalian ke private storage
        DocumentArchiveService::archiveDocument($updatedBooking, 'formulir_pengembalian');

        // Kirim Notifikasi WA ke Seluruh Admin Lapangan aktif
        $adminPhones = User::where('role', 'admin_lap')
            ->where('is_active', true)
            ->pluck('phone')
            ->filter()
            ->toArray();

        if (! empty($adminPhones)) {
            $pemohonName = $currentUser->name;
            $vehicleName = ($updatedBooking->vehicle?->brand ?? '') . ' ' . ($updatedBooking->vehicle?->model ?? '') . ' (' . ($updatedBooking->vehicle?->plate_number ?? '') . ')';

            $waMessageAdmin = "📥 *PENGEMBALIAN ARMADA*\n\n"
                . "Halo,\n"
                . 'Pemohon *' . $pemohonName . "* telah selesai menandatangani **Formulir & BAST Pengembalian Armada**.\n\n"
                . "📋 *Rincian Peminjaman:*\n"
                . '• No Surat: *' . $updatedBooking->letter_number . "*\n"
                . '• Unit Armada: *' . $vehicleName . "*\n"
                . '• Tujuan: *' . $updatedBooking->destination . "*\n"
                . '• Tanggal Mulai: *' . $updatedBooking->start_date->format('d M Y H:i') . "*\n"
                . '• Tanggal Selesai: *' . $updatedBooking->end_date->format('d M Y H:i') . "*\n"
                . 'Silakan lakukan peninjauan fisik dan verifikasi pengembalian armada di aplikasi Balmon-Fleet.';

            $this->sendBulkWhatsAppSafe($adminPhones, $waMessageAdmin, 'signReturn ke admin_lap');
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

        if (! in_array($currentUser->role, ['admin_app', 'admin_lap'], true)) {
            abort(403, 'Akses ditolak. Hanya Admin Lapangan yang dapat meninjau kepulangan.');
        }

        if ($booking->status !== 'returned') {
            return back()->withErrors(['error' => 'Status permohonan harus "returned" untuk ditinjau.']);
        }

        $validated = $request->validate([
            'signature'                => ['required', 'string'],
            'items'                    => ['required', 'string', 'max:20000'],
            'is_washed'                => ['nullable', 'boolean'],
            'admin_verification_notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'signature.required' => 'Tanda tangan verifikasi Admin Lapangan wajib dibubuhkan.',
        ]);

        $adminItems = json_decode($validated['items'], true);
        if (! is_array($adminItems) || empty($adminItems)) {
            return back()->withInput()->withErrors(['items' => 'Format atau isi data checklist tidak valid.']);
        }

        $signatureBinary    = $this->decodeAndValidateSignature((string) $request->input('signature'));
        $adminEval          = $this->analyzeChecklistItems($adminItems);
        $hasFailedChecklist = ! $adminEval['all_passed'];

        $existingEndChecklist = $booking->checklists()->where('type', 'end')->first();
        $driverItems          = is_array($existingEndChecklist?->items) ? $existingEndChecklist->items : [];
        $driverEval           = $this->analyzeChecklistItems($driverItems);

        $logNotes = [];
        if ($booking->log && ! empty($booking->log->condition_notes)) {
            $logNotes = is_array($booking->log->condition_notes)
                ? $booking->log->condition_notes
                : (json_decode((string) $booking->log->condition_notes, true) ?? []);
        }

        $existingNote = trim((string) ($existingEndChecklist?->notes ?? ($logNotes['end'] ?? '')));
        $adminNote    = trim((string) ($validated['admin_verification_notes'] ?? ''));

        if ($hasFailedChecklist && $existingNote === '' && $adminNote === '') {
            throw ValidationException::withMessages([
                'admin_verification_notes' => 'Catatan verifikasi wajib diisi karena terdapat item checklist bermasalah (' . implode(', ', $adminEval['failed_items']) . ').',
            ]);
        }

        $isVehicleDamaged    = $hasFailedChecklist;
        $targetVehicleStatus = $isVehicleDamaged ? 'maintenance' : 'available';

        $verificationNotes = $adminNote;
        if ($driverEval['all_passed'] && ! $adminEval['all_passed']) {
            $diffNote          = '[Temuan Verifikasi Admin] Item bermasalah: ' . implode(', ', $adminEval['failed_items']) . '.';
            $verificationNotes = trim($verificationNotes . ' ' . $diffNote);
        } elseif (! $driverEval['all_passed'] && $adminEval['all_passed']) {
            $diffNote          = '[Koreksi Verifikasi Admin] Seluruh item dinyatakan lengkap/baik saat pemeriksaan fisik.';
            $verificationNotes = trim($verificationNotes . ' ' . $diffNote);
        }

        $oldSignaturePath = null;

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
            $targetVehicleStatus,
            $signatureBinary,
            &$oldSignaturePath
        ) {
            $lockedBooking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($lockedBooking->status !== 'returned') {
                throw ValidationException::withMessages([
                    'error' => 'Status permohonan harus "returned" untuk ditinjau.',
                ]);
            }

            $oldSignaturePath = $this->persistPrivateSignatureBinary(
                $request,
                $lockedBooking,
                'bast_pengembalian',
                'admin_lap',
                $signatureBinary,
                $currentUser->id
            );

            $lockedBooking->update([
                'status'              => 'checked',
                'returned_checked_by' => $currentUser->id,
                'returned_checked_at' => now(),
            ]);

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
                    'booking_id'     => $lockedBooking->id,
                    'vehicle_id'     => $lockedBooking->vehicle_id,
                    'vehicle_log_id' => $lockedBooking->log?->id,
                    'type'           => 'end',
                    'created_by'     => $currentUser->id,
                ]));
            }

            if ($lockedBooking->log) {
                $logNotes['end'] = $isVehicleDamaged ? ($finalNote ?: null) : null;

                $lockedBooking->log->update([
                    'is_verified_by_admin'     => true,
                    'admin_verification_notes' => $verificationNotes ?: null,
                    'condition_notes'          => $logNotes,
                ]);
            }

            if ($lockedBooking->vehicle) {
                $lockedBooking->vehicle->update([
                    'status' => $targetVehicleStatus,
                ]);
            }
        });

        $this->deleteStoredFile($oldSignaturePath);

        $affectedUpcomingCount = 0;
        if ($isVehicleDamaged && $booking->vehicle_id) {
            $affectedUpcomingCount = Booking::where('vehicle_id', $booking->vehicle_id)
                ->where('id', '!=', $booking->id)
                ->whereIn('status', ['waiting', 'approved'])
                ->where('end_date', '>=', now())
                ->count();
        }

        $approverPhones = User::where('role', 'approver')
            ->where('is_active', true)
            ->pluck('phone')
            ->filter()
            ->toArray();

        if (! empty($approverPhones)) {
            $statusLabel = $isVehicleDamaged
                ? 'BUTUH MAINTENANCE (' . implode(', ', $adminEval['failed_items']) . ')'
                : 'LULUS / LAYAK PAKAI (AVAILABLE)';

            $msgApprover = "🏁 *PEMERIKSAAN PENGEMBALIAN ARMADA SELESAI*\n\n"
                . 'No. Surat: *' . $booking->letter_number . "*\n"
                . 'Pemohon: *' . ($booking->user->name ?? '-') . "*\n\n"
                . "Pemeriksaan fisik oleh Admin Lapangan telah SELESAI.\n"
                . 'Status Fisik Kendaraan: *' . $statusLabel . "*\n\n"
                . 'Mohon periksa BAST Pengembalian dan berikan pengesahan akhir.';

            $this->sendBulkWhatsAppSafe($approverPhones, $msgApprover, 'verifyReturn ke approver');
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

        if (! in_array($booking->status, ['pending', 'rejected'], true)) {
            return redirect()->route('bookings.index')
                ->withErrors(['error' => 'Permohonan ini sudah diproses dan tidak dapat diubah lagi.']);
        }

        $isAdmin = in_array($currentUser->role, ['admin_app', 'admin_lap'], true);
        $isOwner = (int) $booking->user_id === (int) $currentUser->id;

        if (! $isOwner && ! $isAdmin) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah permohonan ini.');
        }

        $vehicles = Vehicle::where('status', '!=', 'maintenance')->where('type', 'monitoring')->get();
        $users    = User::whereIn('role', ['admin_lap', 'pegawai', 'driver', 'admin_app', 'approver'])
            ->where('is_active', true)
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'nip', 'jabatan', 'role']);

        return view('bookings.edit', compact('booking', 'vehicles', 'users'));
    }

    public function update(UpdateBookingRequest $request, Booking $booking)
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();

        if (! in_array($booking->status, ['pending', 'rejected'], true)) {
            return redirect()->route('bookings.index')
                ->withErrors(['error' => 'Permohonan yang sudah diproses atau disetujui tidak dapat diubah lagi.']);
        }

        $isAdmin = in_array($currentUser->role, ['admin_app', 'admin_lap'], true);
        $isOwner = (int) $booking->user_id === (int) $currentUser->id;

        if (! $isOwner && ! $isAdmin) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah permohonan ini.');
        }

        $validated = $request->validated();
        unset($validated['signature']);

        $signatureBinary = null;
        if ($request->filled('signature')) {
            $signatureBinary = $this->decodeAndValidateSignature((string) $request->input('signature'));
        }

        $validated['letter_type']  = $validated['letter_type'] ?? $booking->letter_type;
        $validated['participants'] = isset($validated['participants']) && is_array($validated['participants'])
            ? array_values(array_unique(array_filter($validated['participants'])))
            : [];

        if ($validated['vehicle_type'] === 'operational') {
            if ($booking->draft_booking_id && $booking->draftBooking) {
                $validated['vehicle_id'] = $booking->draftBooking->vehicle_id;
            } else {
                $validated['vehicle_id'] = null;
            }
        }

        $newLetterFilePath = null;
        $oldLetterFilePath = null;
        $oldSignaturePath  = null;

        if ($request->hasFile('letter_file')) {
            $newLetterFilePath        = $request->file('letter_file')->store('letters', 'local');
            $validated['letter_file'] = $newLetterFilePath;
        }

        try {
            $updatedBooking = DB::transaction(function () use (
                $booking,
                $validated,
                $request,
                $currentUser,
                $signatureBinary,
                $newLetterFilePath,
                &$oldLetterFilePath,
                &$oldSignaturePath
            ) {
                $lockedBooking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

                if (! in_array($lockedBooking->status, ['pending', 'rejected'], true)) {
                    throw ValidationException::withMessages([
                        'error' => 'Permohonan yang sudah diproses atau disetujui tidak dapat diubah lagi.',
                    ]);
                }

                if (! empty($validated['vehicle_id'])) {
                    $vehicle = Vehicle::whereKey($validated['vehicle_id'])->lockForUpdate()->first();
                    if (! $vehicle || $vehicle->status === 'maintenance') {
                        throw ValidationException::withMessages([
                            'vehicle_id' => 'Unit armada yang dipilih sedang dalam perawatan atau tidak tersedia.',
                        ]);
                    }

                    $isVehicleOverlapped = Booking::where('vehicle_id', $validated['vehicle_id'])
                        ->where('id', '!=', $lockedBooking->id)
                        ->whereIn('status', self::ACTIVE_SCHEDULE_STATUSES)
                        ->where('start_date', '<', $validated['end_date'])
                        ->where('end_date', '>', $validated['start_date'])
                        ->lockForUpdate()
                        ->exists();

                    if ($isVehicleOverlapped) {
                        throw ValidationException::withMessages([
                            'vehicle_id' => 'Mobil ini sudah memiliki jadwal peminjaman yang disetujui pada jam/tanggal tersebut.',
                        ]);
                    }
                }

                $allPersonnelIds = array_values(array_unique(array_merge([$lockedBooking->user_id], $validated['participants'])));

                $userOverlap = Booking::where('id', '!=', $lockedBooking->id)
                    ->whereIn('status', self::ACTIVE_SCHEDULE_STATUSES)
                    ->where('start_date', '<', $validated['end_date'])
                    ->where('end_date', '>', $validated['start_date'])
                    ->where(function ($query) use ($allPersonnelIds) {
                        $query->whereIn('user_id', $allPersonnelIds);
                        foreach ($allPersonnelIds as $personnelId) {
                            $query->orWhereJsonContains('participants', (string) $personnelId)
                                ->orWhereJsonContains('participants', (int) $personnelId);
                        }
                    })
                    ->lockForUpdate()
                    ->exists();

                if ($userOverlap) {
                    throw ValidationException::withMessages([
                        'participants' => 'Pemohon atau salah satu anggota tim yang dipilih sudah memiliki jadwal perjalanan dinas lain yang disetujui pada rentang waktu ini.',
                    ]);
                }

                if ($newLetterFilePath) {
                    $oldLetterFilePath = $lockedBooking->letter_file;
                }

                if ($lockedBooking->letter_number !== $validated['letter_number']) {
                    $validated['letter_slug'] = $this->generateUniqueSlug($validated['letter_number'], $lockedBooking->id);
                }

                if ($lockedBooking->status === 'rejected') {
                    $validated['status']      = 'pending';
                    $validated['rejected_by'] = null;
                    $validated['rejected_at'] = null;
                }

                $lockedBooking->update($validated);

                if ($signatureBinary !== null) {
                    $oldSignaturePath = $this->persistPrivateSignatureBinary(
                        $request,
                        $lockedBooking,
                        'formulir_peminjaman',
                        'pemohon',
                        $signatureBinary,
                        $currentUser->id
                    );
                }

                return $lockedBooking;
            });
        } catch (\Throwable $e) {
            if ($newLetterFilePath) {
                Storage::disk('local')->delete($newLetterFilePath);
            }

            throw $e;
        }

        $this->deleteStoredFile($oldLetterFilePath);
        $this->deleteStoredFile($oldSignaturePath);

        DocumentArchiveService::archiveDocument($updatedBooking, 'formulir_peminjaman');

        if (BookingDocument::where('booking_id', $updatedBooking->id)
            ->where('document_type', 'bast_peminjaman')
            ->exists()
        ) {
            DocumentArchiveService::archiveDocument($updatedBooking, 'bast_peminjaman');
        }

        $adminPhones = User::where('role', 'admin_lap')
            ->where('is_active', true)
            ->pluck('phone')
            ->filter()
            ->toArray();

        if (! empty($adminPhones)) {
            $updatedBooking->load(['user', 'vehicle']);

            $startDateStr = Carbon::parse($updatedBooking->start_date)->format('d/m/Y H:i');
            $endDateStr   = Carbon::parse($updatedBooking->end_date)->format('d/m/Y H:i');
            $docLabel     = $updatedBooking->letter_type === 'nota_dinas' ? 'Nota Dinas' : 'Surat Tugas';
            $armadaInfo   = strtoupper($updatedBooking->vehicle_type);

            if ($updatedBooking->vehicle_type === 'monitoring' && $updatedBooking->vehicle) {
                $armadaInfo .= " ({$updatedBooking->vehicle->brand} {$updatedBooking->vehicle->model} - {$updatedBooking->vehicle->plate_number})";
            }

            $updatedByLine = (int) $currentUser->id !== (int) $updatedBooking->user_id
                ? "Diperbarui oleh: {$currentUser->name}\n"
                : '';

            $msgAdmin = "✏️ *PERBAIKAN PERMOHONAN PEMINJAMAN*\n\n"
                . "No. {$docLabel}: {$updatedBooking->letter_number}\n"
                . 'Pemohon: ' . ($updatedBooking->user->name ?? '-') . "\n"
                . $updatedByLine
                . "Tipe Armada: {$armadaInfo}\n"
                . "Tujuan: {$updatedBooking->destination}\n"
                . "Jadwal: {$startDateStr} s.d. {$endDateStr}\n\n"
                . 'Data permohonan peminjaman telah diperbaiki. Mohon tinjau kembali dan lakukan alokasi armada & driver via aplikasi Balmon-Fleet.';

            $this->sendBulkWhatsAppSafe($adminPhones, $msgAdmin, 'update booking ke admin_lap');
        }

        return redirect()->route('bookings.index')
            ->with('success', 'Permohonan peminjaman, tanda tangan, dan dokumen arsip berhasil diperbarui.');
    }

    public function cancelBooking(Request $request, Booking $booking)
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();

        if ((int) $booking->user_id !== (int) $currentUser->id && ! in_array($currentUser->role, ['admin_app', 'admin_lap'], true)) {
            abort(403, 'Anda tidak memiliki hak akses untuk membatalkan pengajuan ini.');
        }

        $validated = $request->validate([
            'cancel_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $canceledBooking = DB::transaction(function () use ($booking, $validated, $currentUser) {
            $lockedBooking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($lockedBooking->status !== 'pending') {
                throw ValidationException::withMessages([
                    'error' => 'Permohonan yang sudah diproses tidak dapat dibatalkan langsung oleh pemohon.',
                ]);
            }

            $lockedBooking->update([
                'status'        => 'canceled',
                'cancel_reason' => $validated['cancel_reason'] ?? 'Dibatalkan oleh pemohon sebelum diproses.',
                'canceled_by'   => $currentUser->id,
                'canceled_at'   => now(),
            ]);

            return $lockedBooking;
        });

        if (! empty($canceledBooking->user?->phone)) {
            $msg = "🚫 *PEMBATALAN PENGAJUAN PEMINJAMAN*\n\n"
                . 'Halo *' . $canceledBooking->user->name . "*,\n"
                . 'Pengajuan peminjaman armada Anda dengan nomor surat *' . $canceledBooking->letter_number . '* telah dibatalkan.';

            $this->sendWhatsAppSafe($canceledBooking->user->phone, $msg, 'cancelBooking ke pemohon');
        }

        return back()->with('success', 'Pengajuan peminjaman berhasil dibatalkan.');
    }

    public function cancelApproval(Request $request, Booking $booking)
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();

        if (! in_array($currentUser->role, ['admin_app', 'admin_lap', 'approver'], true)) {
            abort(403, 'Akses ditolak.');
        }

        $validated = $request->validate([
            'cancel_reason' => ['required', 'string', 'max:500'],
        ], [
            'cancel_reason.required' => 'Alasan pembatalan persetujuan wajib diisi.',
        ]);

        $driverUser = null;

        $canceledBooking = DB::transaction(function () use ($booking, $validated, $currentUser, &$driverUser) {
            $lockedBooking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if (! in_array($lockedBooking->status, ['waiting', 'approved'], true)) {
                throw ValidationException::withMessages([
                    'error' => 'Hanya permohonan berstatus "waiting" atau "approved" yang dapat dibatalkan.',
                ]);
            }

            $lockedBooking->load(['user', 'vehicle', 'driver']);
            $driverUser = $lockedBooking->driver;

            $lockedBooking->update([
                'status'        => 'canceled',
                'vehicle_id'    => null,
                'driver_id'     => null,
                'cancel_reason' => $validated['cancel_reason'],
                'canceled_by'   => $currentUser->id,
                'canceled_at'   => now(),
            ]);

            return $lockedBooking;
        });

        if (! empty($canceledBooking->user?->phone)) {
            $msgApplicant = "⚠️ *PERSETUJUAN PEMINJAMAN DIBATALKAN*\n\n"
                . 'Halo *' . $canceledBooking->user->name . "*,\n"
                . 'Persetujuan peminjaman armada dengan nomor surat *' . $canceledBooking->letter_number . "* telah dibatalkan.\n\n"
                . '📝 *Alasan Pembatalan:* ' . $validated['cancel_reason'];

            $this->sendWhatsAppSafe($canceledBooking->user->phone, $msgApplicant, 'cancelApproval ke pemohon');
        }

        if ($driverUser && ! empty($driverUser->phone)) {
            $msgDriver = "ℹ️ *PEMBATALAN TUGAS DRIVER*\n\n"
                . 'Halo *' . $driverUser->name . "*,\n"
                . 'Penugasan driver untuk perjalanan dinas ke *' . $canceledBooking->destination . '* (' . $canceledBooking->letter_number . ') telah dibatalkan.';

            $this->sendWhatsAppSafe($driverUser->phone, $msgDriver, 'cancelApproval ke driver');
        }

        return back()->with('success', 'Persetujuan peminjaman berhasil dibatalkan dan alokasi armada/driver telah dilepaskan.');
    }
}
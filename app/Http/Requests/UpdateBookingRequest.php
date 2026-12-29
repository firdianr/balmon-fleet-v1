<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesSignature;
use App\Models\Booking;
use Carbon\Carbon;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBookingRequest extends FormRequest
{
    use ValidatesSignature;

    public function authorize(): bool
    {
        $user    = $this->user();
        $booking = $this->route('booking');

        if (!$user || !$booking instanceof Booking) {
            return false;
        }

        $isOwner = (int) $booking->user_id === (int) $user->id;
        $isAdmin = in_array($user->role, ['admin_app', 'admin_lap'], true);

        return $isOwner || $isAdmin;
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeParticipants();
    }

    public function rules(): array
    {
        $booking   = $this->route('booking');
        $bookingId = $booking instanceof Booking ? $booking->id : null;

        return [
            'letter_type'   => ['required', 'in:surat_tugas,nota_dinas'],
            'letter_number' => [
                'required',
                'string',
                'max:100',
                Rule::unique('bookings', 'letter_number')
                    ->ignore($bookingId)
                    ->where(fn ($query) => $query->whereNotIn('status', ['canceled', 'rejected'])),
            ],
            'vehicle_type'         => ['required', 'in:operational,monitoring'],
            'vehicle_id'           => ['required_if:vehicle_type,monitoring', 'nullable', 'exists:vehicles,id'],
            'vehicle_requirements' => ['nullable', 'string'],
            'start_date'           => [
                'required',
                'date',
                function (string $attribute, mixed $value, Closure $fail) use ($booking) {
                    if (!$booking instanceof Booking) {
                        return;
                    }
                    try {
                        $newStart = Carbon::parse((string) $value);
                        $oldStart = Carbon::parse($booking->start_date);
                    } catch (\Throwable) {
                        return; // Format salah ditangani oleh aturan 'date'
                    }

                    if ($newStart->format('Y-m-d H:i') !== $oldStart->format('Y-m-d H:i') && $newStart->lte(now())) {
                        $fail('Waktu mulai yang baru tidak boleh sudah terlewat.');
                    }
                },
            ],
            'end_date'             => ['required', 'date', 'after:start_date'],
            'destination'          => ['required', 'string', 'max:255'],
            'purpose'              => ['required', 'string'],
            'participants'         => ['nullable', 'array'],
            'participants.*'       => [
                'integer',
                'distinct',
                Rule::exists('users', 'id')->where('is_active', true),
            ],
            'letter_file'          => ['nullable', 'file', 'mimes:pdf', 'max:5120'],
            'booking_type'         => ['nullable', 'string', 'in:single_day,multi_day'],
            'signature'            => ['required', 'string', $this->signatureRule()],
        ];
    }

    public function messages(): array
    {
        return [
            'letter_number.required'  => 'Nomor Surat Tugas wajib diisi.',
            'letter_number.unique'    => 'Nomor Surat Tugas ini sudah terdaftar pada peminjaman lain.',
            'vehicle_type.required'   => 'Jenis kendaraan dinas wajib dipilih.',
            'vehicle_type.in'         => 'Jenis kendaraan dinas tidak valid.',
            'vehicle_id.required_if'  => 'Untuk armada monitoring, Anda wajib memilih unit kendaraan.',
            'vehicle_id.exists'       => 'Kendaraan yang dipilih tidak valid.',
            'start_date.required'     => 'Waktu mulai perjalanan dinas wajib diisi.',
            'start_date.date'         => 'Format waktu mulai tidak valid.',
            'end_date.required'       => 'Waktu selesai perjalanan dinas wajib diisi.',
            'end_date.date'           => 'Format waktu selesai tidak valid.',
            'end_date.after'          => 'Waktu selesai harus setelah waktu mulai.',
            'destination.required'    => 'Tujuan perjalanan dinas wajib diisi.',
            'purpose.required'        => 'Maksud / keperluan perjalanan dinas wajib diisi.',
            'participants.*.integer'  => 'Data anggota tim tidak valid.',
            'participants.*.distinct' => 'Terdapat anggota tim yang dipilih lebih dari satu kali.',
            'participants.*.exists'   => 'Anggota tim tidak ditemukan atau akun sedang nonaktif.',
            'letter_file.file'        => 'Berkas Surat Tugas harus berupa dokumen file.',
            'letter_file.mimes'       => 'File Surat Tugas harus berupa file berformat PDF.',
            'letter_file.max'         => 'Ukuran file Surat Tugas tidak boleh lebih dari 5MB.',
            'signature.required'      => 'Tanda tangan pemohon wajib dibubuhkan sebelum menyimpan perubahan permohonan.',
        ];
    }
}
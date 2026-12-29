<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesSignature;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class StoreBookingRequest extends FormRequest
{
    use ValidatesSignature;

    public function authorize(): bool
    {
        return Auth::check();
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeParticipants();
    }

    public function rules(): array
    {
        return [
            'letter_type'   => ['required', 'in:surat_tugas,nota_dinas'],
            'letter_number' => [
                'required',
                'string',
                'max:100',
                Rule::unique('bookings', 'letter_number')->where(
                    fn ($query) => $query->whereNotIn('status', ['canceled', 'rejected'])
                ),
            ],
            'vehicle_type'         => ['required', 'in:operational,monitoring'],
            'vehicle_id'           => ['required_if:vehicle_type,monitoring', 'nullable', 'exists:vehicles,id'],
            'vehicle_requirements' => ['nullable', 'string'],
            'start_date'           => ['required', 'date', 'after:now'],
            'end_date'             => ['required', 'date', 'after:start_date'],
            'destination'          => ['required', 'string', 'max:255'],
            'purpose'              => ['required', 'string'],
            'participants'         => ['nullable', 'array'],
            'participants.*'       => [
                'integer',
                'distinct',
                Rule::exists('users', 'id')->where('is_active', true),
            ],
            'letter_file'          => ['required_without:letter_file_temp', 'nullable', 'file', 'mimes:pdf', 'max:5120'],
            'letter_file_temp'     => [
                'nullable',
                'string',
                function (string $attribute, mixed $value, Closure $fail) {
                    if (!empty($value) && !$this->hasFile('letter_file')) {
                        $path = (string) $value;
                        if (!str_starts_with($path, 'temp_letters/') || str_contains($path, '..') || !Storage::disk('local')->exists($path)) {
                            $fail('Sesi berkas PDF sementara telah kedaluwarsa atau tidak valid. Silakan unggah ulang dokumen.');
                        }
                    }
                },
            ],
            'booking_type'         => ['nullable', 'string', 'in:single_day,multi_day'],
            'signature'            => ['required', 'string', $this->signatureRule()],
        ];
    }

    public function messages(): array
    {
        return [
            'letter_number.required'       => 'Nomor Surat Tugas wajib diisi.',
            'letter_number.unique'         => 'Nomor Surat Tugas ini sudah terdaftar pada peminjaman lain.',
            'vehicle_type.required'        => 'Jenis kendaraan dinas wajib dipilih.',
            'vehicle_type.in'              => 'Jenis kendaraan dinas tidak valid.',
            'vehicle_id.required_if'       => 'Untuk armada monitoring, Anda wajib memilih unit kendaraan.',
            'vehicle_id.exists'            => 'Kendaraan yang dipilih tidak valid.',
            'start_date.required'          => 'Waktu mulai perjalanan dinas wajib diisi.',
            'start_date.date'              => 'Format waktu mulai tidak valid.',
            'start_date.after'             => 'Waktu mulai sudah terlewat.',
            'end_date.required'            => 'Waktu selesai perjalanan dinas wajib diisi.',
            'end_date.date'                => 'Format waktu selesai tidak valid.',
            'end_date.after'               => 'Waktu selesai harus setelah waktu mulai.',
            'destination.required'         => 'Tujuan perjalanan dinas wajib diisi.',
            'purpose.required'             => 'Maksud / keperluan perjalanan dinas wajib diisi.',
            'participants.*.integer'       => 'Data anggota tim tidak valid.',
            'participants.*.distinct'      => 'Terdapat anggota tim yang dipilih lebih dari satu kali.',
            'participants.*.exists'        => 'Anggota tim tidak ditemukan atau akun sedang nonaktif.',
            'letter_file.required_without' => 'Berkas Surat Tugas (PDF) wajib diunggah.',
            'letter_file.file'             => 'Berkas Surat Tugas harus berupa dokumen file.',
            'letter_file.mimes'            => 'File Surat Tugas harus berupa file berformat PDF.',
            'letter_file.max'              => 'Ukuran file Surat Tugas tidak boleh lebih dari 5MB.',
            'signature.required'           => 'Tanda tangan pemohon wajib dibubuhkan sebelum mengirimkan permohonan.',
        ];
    }
}
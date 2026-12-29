<?php

namespace App\Http\Requests\Admin\Concerns;

use Illuminate\Validation\Rule;

trait HasUserValidationRules
{
    /**
     * Aturan validasi inti user (dipakai ulang di FormRequest & importer Excel/CSV).
     */
    protected function userBaseRules(
        ?int $ignoreUserId = null,
        bool $requirePassword = false,
        bool $roleRequired = true
    ): array {
        return [
            'name'          => ['required', 'string', 'max:255'],
            'nip'           => ['nullable', 'string', 'max:20', Rule::unique('users', 'nip')->ignore($ignoreUserId)],
            'email'         => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($ignoreUserId)],
            'password'      => [$requirePassword ? 'required' : 'nullable', 'string', 'min:8'],
            'role'          => [$roleRequired ? 'required' : 'nullable', 'in:admin_app,admin_lap,pegawai,approver,driver'],
            'is_active'     => ['nullable', 'boolean'],
            'phone'         => ['nullable', 'string', 'max:20'],
            'pangkat'       => ['nullable', 'string', 'max:100'],
            'jabatan'       => ['nullable', 'string', 'max:100'],
            'department'    => ['nullable', 'string', 'max:200'],
            'profile_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_photo'  => ['nullable', 'boolean'],
        ];
    }

    protected function userValidationMessages(): array
    {
        return [
            'name.required'       => 'Nama lengkap wajib diisi.',
            'nip.unique'          => 'NIP yang Anda masukkan sudah terdaftar pada akun lain.',
            'email.required'      => 'Alamat Email Dinas wajib diisi.',
            'email.email'         => 'Format alamat Email Dinas tidak valid.',
            'email.unique'        => 'Alamat Email Dinas yang Anda masukkan sudah terdaftar.',
            'password.required'   => 'Password wajib diisi.',
            'password.min'        => 'Password minimal 8 karakter.',
            'role.required'       => 'Role / Hak Akses wajib dipilih.',
            'role.in'             => 'Role / Hak Akses yang dipilih tidak valid.',
            'profile_photo.image' => 'Berkas foto profil harus berupa gambar.',
            'profile_photo.mimes' => 'Format foto profil harus JPG, JPEG, PNG, atau WEBP.',
            'profile_photo.max'   => 'Ukuran foto profil maksimal 2 MB.',
        ];
    }

    protected function normalizeNip(mixed $value): ?string
    {
        $digits = preg_replace('/[^0-9]/', '', ltrim((string) $value, "'\" "));
        return $digits !== '' ? $digits : null;
    }

    protected function normalizePhone(mixed $value): ?string
    {
        $digits = preg_replace('/[^0-9]/', '', ltrim((string) $value, "'\" "));
        if ($digits === '') {
            return null;
        }
        return str_starts_with($digits, '0') ? '62' . substr($digits, 1) : $digits;
    }
}
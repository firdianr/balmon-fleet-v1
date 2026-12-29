<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\HasUserValidationRules;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateUserRequest extends FormRequest
{
    use HasUserValidationRules;

    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdminApp();
    }

    protected function prepareForValidation(): void
    {
        $merged = [];

        if ($this->has('email')) {
            $merged['email'] = $this->filled('email')
                ? strtolower(trim((string) $this->input('email')))
                : $this->input('email');
        }

        if ($this->has('nip')) {
            $merged['nip'] = $this->normalizeNip($this->input('nip'));
        }

        if ($this->has('phone')) {
            $merged['phone'] = $this->normalizePhone($this->input('phone'));
        }

        if (!empty($merged)) {
            $this->merge($merged);
        }
    }

    public function rules(): array
    {
        $targetUser = $this->route('user');
        $targetId   = $targetUser instanceof User ? $targetUser->id : null;
        $isSelf     = $targetId !== null && (int) $this->user()?->id === (int) $targetId;

        return $this->userBaseRules(
            ignoreUserId: $targetId,
            requirePassword: false,
            roleRequired: !$isSelf
        );
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $targetUser = $this->route('user');
            if (!$targetUser instanceof User || (int) $this->user()?->id !== (int) $targetUser->id) {
                return;
            }

            if ($this->filled('role') && $this->input('role') !== $targetUser->role) {
                $validator->errors()->add('role', 'Anda tidak dapat mengubah Role / Hak Akses akun Anda sendiri.');
            }

            if ($this->has('is_active') && !$this->boolean('is_active')) {
                $validator->errors()->add('is_active', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
            }
        });
    }

    public function messages(): array
    {
        return $this->userValidationMessages();
    }
}
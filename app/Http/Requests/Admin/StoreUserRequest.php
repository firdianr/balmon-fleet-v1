<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\HasUserValidationRules;
use Illuminate\Foundation\Http\FormRequest;

class StoreUserRequest extends FormRequest
{
    use HasUserValidationRules;

    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdminApp();
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => $this->filled('email') ? strtolower(trim((string) $this->input('email'))) : $this->input('email'),
            'nip'   => $this->normalizeNip($this->input('nip')),
            'phone' => $this->normalizePhone($this->input('phone')),
        ]);
    }

    public function rules(): array
    {
        return $this->userBaseRules(
            ignoreUserId: null,
            requirePassword: true,
            roleRequired: true
        );
    }

    public function messages(): array
    {
        return $this->userValidationMessages();
    }
}
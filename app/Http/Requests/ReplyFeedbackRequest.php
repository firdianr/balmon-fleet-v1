<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReplyFeedbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdminApp();
    }

    public function rules(): array
    {
        return [
            'status'      => ['required', 'in:new,in_review,resolved,closed'],
            'admin_reply' => ['nullable', 'string', 'max:3000'],
        ];
    }

    public function messages(): array
    {
        return [
            'status.required' => 'Status tindak lanjut wajib dipilih.',
            'status.in'       => 'Status tindak lanjut tidak valid.',
            'admin_reply.max' => 'Tanggapan admin maksimal 3000 karakter.',
        ];
    }
}
<?php

namespace App\Http\Requests;

use App\Models\Feedback;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;

class UpdateFeedbackRequest extends FormRequest
{
    protected $errorBag = 'feedbackEdit';

    public function authorize(): bool
    {
        $user     = $this->user();
        $feedback = $this->route('feedback');

        return $user !== null
            && $feedback instanceof Feedback
            && (int) $feedback->user_id === (int) $user->id
            && $feedback->status === 'new'
            && is_null($feedback->replied_at);
    }

    protected function failedAuthorization(): void
    {
        throw new AuthorizationException('Feedback yang sudah ditinjau atau ditanggapi tidak dapat diubah.');
    }

    public function rules(): array
    {
        return [
            'rating'            => ['required', 'integer', 'min:1', 'max:5'],
            'category'          => ['required', 'in:bug,suggestion,ui_ux,praise'],
            'subject'           => ['nullable', 'string', 'max:150'],
            'message'           => ['required', 'string', 'min:5', 'max:3000'],
            'screenshot'        => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'remove_screenshot' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'rating.required'  => 'Silakan pilih rating bintang terlebih dahulu.',
            'message.required' => 'Uraian masukan atau saran wajib diisi.',
            'message.min'      => 'Uraian masukan minimal 5 karakter.',
            'screenshot.image' => 'Lampiran harus berupa gambar (JPG, PNG, atau WEBP).',
            'screenshot.max'   => 'Ukuran gambar maksimal 3 MB.',
        ];
    }
}
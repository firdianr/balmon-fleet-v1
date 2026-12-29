<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

class StoreFeedbackRequest extends FormRequest
{
    protected $errorBag = 'feedback';

    public function authorize(): bool
    {
        return Auth::check();
    }

    public function rules(): array
    {
        return [
            'rating'     => ['required', 'integer', 'min:1', 'max:5'],
            'category'   => ['required', 'in:bug,suggestion,ui_ux,praise'],
            'subject'    => ['nullable', 'string', 'max:150'],
            'message'    => ['required', 'string', 'min:5', 'max:3000'],
            'page_url'   => [
                'nullable',
                'string',
                'max:500',
                function (string $attribute, mixed $value, Closure $fail) {
                    if (!is_string($value) || trim($value) === '') {
                        return;
                    }
                    $trimmed = trim($value);
                    $scheme  = strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));
                    if (!filter_var($trimmed, FILTER_VALIDATE_URL) || !in_array($scheme, ['http', 'https'], true)) {
                        $fail('URL halaman harus menggunakan format yang valid dengan skema http atau https.');
                    }
                },
            ],
            'screenshot' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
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
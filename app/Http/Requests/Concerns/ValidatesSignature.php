<?php

namespace App\Http\Requests\Concerns;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * @mixin FormRequest
 */
trait ValidatesSignature
{
    /**
     * Validasi format data URI PNG Base64, batas ukuran 2 MB, dan magic bytes PNG.
     */
    protected function signatureRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (!is_string($value) || !preg_match('/^data:image\/png;base64,[A-Za-z0-9+\/=]+$/', $value)) {
                $fail('Format tanda tangan digital tidak valid (wajib PNG Base64).');
                return;
            }

            $raw = base64_decode(substr($value, strlen('data:image/png;base64,')), true);
            if ($raw === false || $raw === '' || strlen($raw) > 2 * 1024 * 1024) {
                $fail('Data tanda tangan rusak atau melebihi batas ukuran 2 MB.');
                return;
            }

            if (!str_starts_with($raw, "\x89PNG\r\n\x1a\n")) {
                $fail('Berkas tanda tangan bukan gambar PNG yang valid.');
            }
        };
    }

    /**
     * Bersihkan elemen kosong dan cast ID peserta ke integer agar aturan distinct akurat.
     */
    protected function normalizeParticipants(): void
    {
        if (!$this->has('participants') || !is_array($this->input('participants'))) {
            return;
        }

        $normalized = [];
        foreach ($this->input('participants') as $participantId) {
            if ($participantId === null || $participantId === '') {
                continue;
            }
            $normalized[] = is_numeric($participantId) ? (int) $participantId : $participantId;
        }

        $this->merge(['participants' => array_values($normalized)]);
    }
}
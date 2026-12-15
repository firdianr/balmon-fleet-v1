<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Feedback extends Model
{
    protected $table = 'feedbacks';

    protected $fillable = [
        'user_id',
        'category',
        'rating',
        'subject',
        'message',
        'page_url',
        'device_info',
        'screenshot_path',
        'status',
        'admin_reply',
        'replied_by',
        'replied_at',
        'user_seen_reply_at',
    ];

    protected function casts(): array
    {
        return [
            'rating'             => 'integer',
            'replied_at'         => 'datetime',
            'user_seen_reply_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function replier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'replied_by');
    }

    public function getCategoryMetaAttribute(): array
    {
        return match ($this->category) {
            'bug'        => ['label' => 'Lapor Bug / Error', 'badge' => 'bg-rose-100 text-rose-800 border-rose-200'],
            'ui_ux'      => ['label' => 'Kemudahan Tampilan', 'badge' => 'bg-purple-100 text-purple-800 border-purple-200'],
            'praise'     => ['label' => 'Apresiasi & Penilaian', 'badge' => 'bg-emerald-100 text-emerald-800 border-emerald-200'],
            default      => ['label' => 'Saran & Ide Fitur', 'badge' => 'bg-sky-100 text-sky-800 border-sky-200'],
        };
    }

    public function getStatusMetaAttribute(): array
    {
        return match ($this->status) {
            'in_review' => ['label' => 'Sedang Diproses', 'badge' => 'bg-indigo-100 text-indigo-800 border-indigo-200'],
            'resolved'  => ['label' => 'Selesai / Diperbaiki', 'badge' => 'bg-emerald-100 text-emerald-800 border-emerald-200'],
            'closed'    => ['label' => 'Ditutup / Catatan', 'badge' => 'bg-slate-100 text-slate-700 border-slate-200'],
            default     => ['label' => 'Baru', 'badge' => 'bg-amber-100 text-amber-800 border-amber-200'],
        };
    }
}
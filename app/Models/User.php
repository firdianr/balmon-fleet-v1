<?php

namespace App\Models;

// Dinonaktifkan sementara karena akun dibuat/dikelola oleh Admin (internal dinas)
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

#[Fillable(['name', 'slug', 'email', 'nip', 'password', 'role', 'is_active', 'phone', 'pangkat', 'jabatan', 'department', 'profile_photo'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $appends = ['profile_photo_url'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
            'is_active'         => 'boolean',
        ];
    }

    // ==========================================
    // HELPER METHODS UNTUK ROLE-BASED ACCESS CONTROL (RBAC)
    // ==========================================

    public function isAdminApp(): bool
    {
        return $this->role === 'admin_app';
    }

    public function isAdminLap(): bool
    {
        return $this->role === 'admin_lap';
    }

    public function isApprover(): bool
    {
        return $this->role === 'approver';
    }

    public function isDriver(): bool
    {
        return $this->role === 'driver';
    }

    public function isPegawai(): bool
    {
        return $this->role === 'pegawai';
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, ['admin_app', 'admin_lap'], true);
    }

    // ==========================================
    // RELASI DATABASE
    // ==========================================

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'user_id');
    }

    public function approvedBookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'approved_by');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(DriverAttendance::class, 'user_id');
    }

    public function feedbacks(): HasMany
    {
        return $this->hasMany(Feedback::class, 'user_id');
    }

    // ==========================================
    // SLUG & ROUTE KEY LOGIC
    // ==========================================

    private static function generateUniqueSlug(string $name, $ignoreId = null): string
    {
        $cleanName = str_replace(['.', ','], '', $name);
        $baseSlug  = Str::slug($cleanName) ?: 'user';

        $slug  = $baseSlug;
        $count = 1;

        while (static::where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = "{$baseSlug}-{$count}";
            $count++;
        }

        return $slug;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    protected static function booted(): void
    {
        static::creating(function ($user) {
            $user->slug = static::generateUniqueSlug((string) $user->name);
        });

        static::updating(function ($user) {
            if ($user->isDirty('name')) {
                $user->slug = static::generateUniqueSlug((string) $user->name, $user->id);
            }
        });
    }

    /**
     * URL foto profil pengguna (fallback SVG inisial lokal agar tidak mengirim nama ke pihak ketiga).
     */
    public function getProfilePhotoUrlAttribute(): string
    {
        if (
            $this->slug
            && $this->profile_photo
            && ! str_contains($this->profile_photo, '..')
            && Storage::disk('local')->exists($this->profile_photo)
        ) {
            return route('users.photo', [
                'user' => $this->slug,
                'v'    => $this->updated_at?->timestamp,
            ]);
        }

        $initials = collect(explode(' ', trim((string) $this->name)))
            ->filter()
            ->take(2)
            ->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))
            ->implode('') ?: 'U';

        $safeInitials = htmlspecialchars($initials, ENT_QUOTES | ENT_XML1, 'UTF-8');

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 128 128" width="128" height="128">'
            . '<rect width="128" height="128" fill="#DBEAFE"/>'
            . '<text x="50%" y="54%" dominant-baseline="middle" text-anchor="middle" '
            . 'font-family="Arial, sans-serif" font-size="48" font-weight="700" fill="#1D4ED8">'
            . $safeInitials
            . '</text></svg>';

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    public function isActive(): bool
    {
        return (bool) $this->is_active;
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
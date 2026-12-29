<?php

namespace App\Models;

use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class VehicleLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'booking_id',
        'vehicle_id',
        'checked_out_at',
        'start_km',
        'start_fuel_level',
        'start_photo',
        'checked_in_at',
        'end_km',
        'end_fuel_level',
        'end_photo',
        'distance_traveled',
        'condition_notes',
        'condition_photos',
        'is_verified_by_admin',
        'admin_verification_notes',
    ];

    protected function casts(): array
    {
        return [
            'checked_out_at'       => 'datetime',
            'checked_in_at'        => 'datetime',
            'start_km'             => 'integer',
            'end_km'               => 'integer',
            'distance_traveled'    => 'integer',
            'condition_notes'      => 'array',
            'condition_photos'     => 'array',
            'is_verified_by_admin' => 'boolean',
        ];
    }

    protected function serializeDate(DateTimeInterface $date): string
    {
        return Carbon::instance($date)
            ->setTimezone(config('app.timezone'))
            ->toIso8601String();
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'booking_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id');
    }

    // Accessor kalkulasi jarak tempuh otomatis (fallback ke kolom DB bila KM tidak diisi)
    public function getDistanceTraveledAttribute(?int $value): ?int
    {
        if ($this->start_km !== null &&$this->end_km !== null) {
            return $this->end_km >=$this->start_km
                ? $this->end_km -$this->start_km
                : null;
        }

        return $value;
    }

    public function checklists(): HasMany
    {
        return $this->hasMany(TripChecklist::class, 'vehicle_log_id');
    }

    public function startChecklist(): HasOne
    {
        return $this->hasOne(TripChecklist::class, 'vehicle_log_id')->where('type', 'start');
    }

    public function endChecklist(): HasOne
    {
        return $this->hasOne(TripChecklist::class, 'vehicle_log_id')->where('type', 'end');
    }
}
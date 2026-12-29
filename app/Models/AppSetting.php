<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class AppSetting extends Model
{
    protected $fillable = ['key', 'value'];

    /**
     * Cache in-memory per siklus request agar tidak membaca ulang cache store.
     *
     * @var array<string, array{found: bool, value: mixed}>
     */
    protected static array $memo = [];

    protected function casts(): array
    {
        return [
            'value' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saved(function (self $setting): void {
            if ($setting->wasChanged('key') && $originalKey =$setting->getOriginal('key')) {
                static::forgetCache((string) $originalKey);
            }

            static::forgetCache($setting->key);
        });

        static::deleted(function (self $setting): void {
            static::forgetCache($setting->key);
        });
    }

    public static function getValue(string $key, mixed$default = null): mixed
    {
        if (array_key_exists($key, static::$memo)) {
            return static::$memo[$key]['found'] ? static::$memo[$key]['value'] :$default;
        }

        try {
            $entry = Cache::rememberForever("app_setting:{$key}", function () use ($key): array {
                $record = static::query()->where('key',$key)->first();

                return [
                    'found' => $record !== null,
                    'value' => $record?->value,
                ];
            });

            static::$memo[$key] =$entry;

            return $entry['found'] ? $entry['value'] :$default;
        } catch (\Throwable $e) {
            Log::warning("Gagal membaca AppSetting '{$key}'.", [
                'error' => $e->getMessage(),
            ]);

            return $default;
        }
    }

    public static function setValue(string $key, mixed$value): void
    {
        static::updateOrCreate(
            ['key' => $key],
            ['value' => $value]
        );

        static::forgetCache($key);
    }

    public static function forgetCache(string $key): void
    {
        unset(static::$memo[$key]);
        Cache::forget("app_setting:{$key}");
    }

    /**
     * Dipanggil pada setUp/beforeEach tes (atau long-running worker) agar state tidak bocor.
     */
    public static function flushMemo(): void
    {
        static::$memo = [];
    }
}
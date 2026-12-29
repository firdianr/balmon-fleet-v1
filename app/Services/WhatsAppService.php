<?php

namespace App\Services;

use App\Jobs\SendWhatsAppJob;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class WhatsAppService
{
    private static function timeout(): int
    {
        return max(1, (int) (config('services.wa_gateway.timeout') ?: 10));
    }

    private static function session(): string
    {
        return (string) (config('services.wa_gateway.session') ?: 'default');
    }

    private static function baseUrl(): string
    {
        $host = rtrim((string) config('services.wa_gateway.host', 'http://localhost'), '/');
        $port = trim((string) config('services.wa_gateway.port', '3000'));

        if ($port !== '' && !preg_match('/:\d+$/', $host)) {
            return "{$host}:{$port}";
        }

        return $host;
    }

    private static function client(?int $timeout = null): PendingRequest
    {
        $resolvedTimeout = $timeout ?? self::timeout();
        $apiKey = config('services.wa_gateway.api_key');

        $client = Http::connectTimeout(min(5, $resolvedTimeout))
            ->timeout($resolvedTimeout);

        return $apiKey ? $client->withHeaders(['X-Api-Key' => $apiKey]) : $client;
    }

    private static function formatChatId(string $phone): ?string
    {
        $cleanPhone = preg_replace('/[^0-9]/', '', $phone);

        if (empty($cleanPhone) || strlen($cleanPhone) < 8) {
            return null;
        }

        if (str_starts_with($cleanPhone, '0')) {
            $cleanPhone = '62' . substr($cleanPhone, 1);
        }

        return "{$cleanPhone}@c.us";
    }

    public static function sendMessage(string|array $phone, string $message): bool
    {
        if (empty($phone)) {
            return false;
        }

        $phones = is_array($phone) ? $phone : [$phone];
        $uniquePhones = [];

        foreach ($phones as $targetPhone) {
            if (!is_string($targetPhone) && !is_numeric($targetPhone)) {
                continue;
            }

            $trimmed = trim((string) $targetPhone);
            if ($trimmed !== '') {
                $uniquePhones[$trimmed] = true;
            }
        }

        $dispatched = 0;
        foreach (array_keys($uniquePhones) as $targetPhone) {
            SendWhatsAppJob::dispatch($targetPhone, $message)
                ->delay(now()->addSeconds($dispatched * 2));
            $dispatched++;
        }

        return $dispatched > 0;
    }

    public static function sendBulkMessage(array $phones, string $message): void
    {
        self::sendMessage($phones, $message);
    }

    public static function ensureSessionWorking(): bool
    {
        $baseUrl = self::baseUrl();
        $session = self::session();

        try {
            $statusRes = self::client(min(5, self::timeout()))
                ->get("{$baseUrl}/api/sessions/{$session}");

            if (!$statusRes->successful()) {
                Log::warning("WAHA cek sesi '{$session}' gagal (HTTP {$statusRes->status()}).");
                return false;
            }

            $status = $statusRes->json('status');

            if ($status === 'WORKING') {
                return true;
            }

            if (in_array($status, ['FAILED', 'STOPPED'], true)) {
                Log::info("WAHA sesi '{$session}' berstatus {$status}. Memicu auto-restart...");
                $restartRes = self::client()->post("{$baseUrl}/api/sessions/{$session}/restart");

                if (!$restartRes->successful()) {
                    Log::warning("WAHA auto-restart '{$session}' gagal (HTTP {$restartRes->status()}).");
                }
            }

            return false;
        } catch (Throwable $e) {
            Log::warning("WAHA cek sesi '{$session}' gagal koneksi: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Hasil: 'sent' | 'retry' | 'failed' (permanen, tidak perlu diulang)
     */
    public static function deliver(string $phone, string $message): string
    {
        $chatId = self::formatChatId($phone);
        if (!$chatId) {
            Log::warning("WhatsAppService melewati nomor tidak valid: '{$phone}'.");
            return 'failed';
        }

        if (!self::ensureSessionWorking()) {
            return 'retry';
        }

        $baseUrl = self::baseUrl();
        $session = self::session();

        try {
            $response = self::client()->post("{$baseUrl}/api/sendText", [
                'session' => $session,
                'chatId'  => $chatId,
                'text'    => $message,
            ]);

            if ($response->successful()) {
                return 'sent';
            }

            Log::warning("WhatsAppService gagal kirim ke {$chatId} (HTTP {$response->status()}): " . $response->body());

            // Kesalahan autentikasi/otorisasi API Key tidak akan pulih lewat retry otomatis
            if (in_array($response->status(), [401, 403], true)) {
                return 'failed';
            }

            return 'retry';
        } catch (Throwable $e) {
            Log::error("WhatsAppService Exception ({$chatId}): " . $e->getMessage());
            return 'retry';
        }
    }

    /**
     * Wrapper kompatibilitas lama
     */
    public static function sendDirect(string $phone, string $message): bool
    {
        return self::deliver($phone, $message) === 'sent';
    }
}
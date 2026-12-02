<?php

namespace App\Services;

use App\Jobs\SendWhatsAppJob;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppService
{
    /**
     * Siapkan HTTP Client dengan header X-Api-Key
     */
    private static function client(int $timeout = 10): PendingRequest
    {
        $apiKey = config('services.wa_gateway.api_key');
        $client = Http::timeout($timeout);

        return $apiKey ? $client->withHeaders(['X-Api-Key' => $apiKey]) : $client;
    }

    /**
     * Format nomor telepon lokal (08xxx / +628xxx) menjadi chatId standar WAHA (628xxx@c.us)
     */
    private static function formatChatId(string $phone): ?string
    {
        $cleanPhone = preg_replace('/[^0-9]/', '', $phone);

        if (empty($cleanPhone)) {
            return null;
        }

        if (str_starts_with($cleanPhone, '0')) {
            $cleanPhone = '62' . substr($cleanPhone, 1);
        }

        return "{$cleanPhone}@c.us";
    }

    /**
     * Masukkan pesan WhatsApp ke antrean background Laravel (Tahan offline / auto-retry)
     */
    public static function sendMessage(string|array $phone, string $message): bool
    {
        if (empty($phone)) {
            return false;
        }

        $phones = is_array($phone) ? $phone : [$phone];

        foreach ($phones as $index => $targetPhone) {
            if (!is_string($targetPhone) && !is_numeric($targetPhone)) {
                continue;
            }

            SendWhatsAppJob::dispatch((string) $targetPhone, $message)
                ->delay(now()->addSeconds($index * 2));
        }

        return true;
    }

    /**
     * Kirim pesan massal ke banyak nomor sekaligus
     */
    public static function sendBulkMessage(array $phones, string $message): void
    {
        self::sendMessage($phones, $message);
    }

    /**
     * Cek kesehatan sesi WAHA dan pulihkan otomatis jika statusnya FAILED / STOPPED
     */
    public static function ensureSessionWorking(): bool
    {
        $host    = rtrim(config('services.wa_gateway.host', 'http://localhost'), '/');
        $port    = config('services.wa_gateway.port', '3000');
        $session = config('services.wa_gateway.session', 'balmon-fleet');

        try {
            $statusRes = self::client(5)->get("{$host}:{$port}/api/sessions/{$session}");

            if (!$statusRes->successful()) {
                return false;
            }

            $status = $statusRes->json('status');

            if ($status === 'WORKING') {
                return true;
            }

            if (in_array($status, ['FAILED', 'STOPPED'])) {
                Log::info("WAHA sesi '{$session}' berstatus {$status}. Memicu auto-restart...");
                self::client(10)->post("{$host}:{$port}/api/sessions/{$session}/restart");
            }

            return false;
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Eksekusi pengiriman HTTP langsung ke API WAHA (dipanggil oleh SendWhatsAppJob)
     */
    public static function sendDirect(string $phone, string $message): bool
    {
        $chatId = self::formatChatId($phone);
        if (!$chatId) {
            return true;
        }

        if (!self::ensureSessionWorking()) {
            return false;
        }

        $host    = rtrim(config('services.wa_gateway.host', 'http://localhost'), '/');
        $port    = config('services.wa_gateway.port', '3000');
        $session = config('services.wa_gateway.session', 'balmon-fleet');

        try {
            $response = self::client(10)->post("{$host}:{$port}/api/sendText", [
                'session' => $session,
                'chatId'  => $chatId,
                'text'    => $message,
            ]);

            if ($response->successful()) {
                return true;
            }

            Log::warning("WhatsAppService gagal kirim ke {$chatId} (HTTP {$response->status()}): " . $response->body());
            return false;
        } catch (\Exception $e) {
            Log::error("WhatsAppService Exception ({$chatId}): " . $e->getMessage());
            return false;
        }
    }
}
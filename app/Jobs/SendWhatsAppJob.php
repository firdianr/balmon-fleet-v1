<?php

namespace App\Jobs;

use App\Services\WhatsAppService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendWhatsAppJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Coba ulang hingga 60 kali (bertahan ±1 jam jika koneksi internet / WAHA terputus)
     */
    public int $tries = 60;

    /**
     * Jeda bertahap (detik): percobaan ke-1 tunggu 15d, ke-2 tunggu 30d, seterusnya tiap 60d
     */
    public array $backoff = [15, 30, 60];

    public function __construct(
        public string $phone,
        public string $message
    ) {}

    public function handle(): void
    {
        $success = WhatsAppService::sendDirect($this->phone, $this->message);

        if (!$success) {
            throw new \RuntimeException("WA Gateway offline / gagal mengirim ke {$this->phone}, menjadwalkan ulang...");
        }
    }

    /**
     * Tangani kegagalan permanen setelah seluruh percobaan habis
     */
    public function failed(\Throwable $exception): void
    {
        Log::error("Antrean SendWhatsAppJob gagal permanen untuk nomor {$this->phone}: " . $exception->getMessage());
    }
}
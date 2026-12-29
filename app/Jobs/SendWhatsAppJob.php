<?php

namespace App\Jobs;

use App\Services\WhatsAppService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class SendWhatsAppJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 60;
    public int $timeout = 30;
    public array $backoff = [15, 30, 60];

    public function __construct(
        public string $phone,
        public string $message
    ) {}

    public function handle(): void
    {
        $result = WhatsAppService::deliver($this->phone, $this->message);

        if ($result === 'sent') {
            return;
        }

        if ($result === 'failed') {
            $this->fail(new RuntimeException("Pengiriman WA ke {$this->phone} dibatalkan (nomor tidak valid atau error konfigurasi permanen)."));
            return;
        }

        if ($this->attempts() >= $this->tries) {
            $this->fail(new RuntimeException("WA Gateway offline / gagal mengirim ke {$this->phone} setelah {$this->tries} percobaan."));
            return;
        }

        $delay = $this->backoff[min($this->attempts() - 1, count($this->backoff) - 1)] ?? 60;

        if ($this->attempts() === 1 || $this->attempts() % 10 === 0) {
            Log::warning("WA Gateway belum siap untuk {$this->phone} (percobaan {$this->attempts()}/{$this->tries}), dijadwalkan ulang dalam {$delay}d.");
        }

        $this->release($delay);
    }

    public function failed(Throwable $exception): void
    {
        Log::error('Antrean SendWhatsAppJob gagal permanen.', [
            'phone' => $this->phone,
            'error' => $exception->getMessage(),
        ]);
    }
}
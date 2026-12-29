<?php

namespace App\Mail;

use App\Models\Booking;
use App\Models\BookingDocument;
use App\Services\DocumentArchiveService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class BookingCompletedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 2;
    public int $backoff = 10;
    public bool $deleteWhenMissingModels = true;

    public Booking $booking;
    public string $recipientName;

    private const REQUIRED_RELATIONS = [
        'user', 'vehicle', 'driver', 'allocator', 'approver',
        'returnChecker', 'returnApprover', 'log', 'signatures.user',
        'startChecklist', 'endChecklist',
    ];

    public function __construct(Booking $booking, string $recipientName)
    {
        $this->booking = $booking;
        $this->recipientName = $recipientName;
    }

    private function ensureBookingRelations(): void
    {
        $this->booking->loadMissing(self::REQUIRED_RELATIONS);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Peminjaman Armada Selesai & Dokumen Laporan - ' . $this->booking->letter_number,
        );
    }

    public function content(): Content
    {
        // Wajib dipanggil di sini karena SerializesModels membuang relasi saat diserialisasi ke queue
        $this->ensureBookingRelations();

        return new Content(
            view: 'emails.booking-completed',
        );
    }

    public function attachments(): array
    {
        $this->ensureBookingRelations();

        $booking = $this->booking;
        $slug    = $booking->letter_slug;

        $docMap = [
            'formulir_peminjaman'   => "1_Formulir_Permohonan_{$slug}.pdf",
            'bast_peminjaman'       => "2_BAST_Peminjaman_{$slug}.pdf",
            'formulir_pengembalian' => "3_Formulir_Pengembalian_{$slug}.pdf",
            'bast_pengembalian'     => "4_BAST_Pengembalian_{$slug}.pdf",
        ];

        $archivedDocs = BookingDocument::where('booking_id', $booking->id)
            ->get()
            ->keyBy('document_type');

        $attachments = [];

        foreach ($docMap as $docType => $filename) {
            $archived = $archivedDocs->get($docType);

            if ($archived) {
                $pdfBytes = DocumentArchiveService::getVerifiedDecryptedPdf($archived);
            } else {
                Log::warning('Lampiran BookingCompletedMail menggunakan fallback render PDF tanpa arsip.', [
                    'booking_id'    => $booking->id,
                    'document_type' => $docType,
                ]);

                $viewName = DocumentArchiveService::getViewName($docType);
                $pdfBytes = Pdf::loadView($viewName, ['booking' => $booking, 'auditMeta' => null])
                    ->setPaper('a4', 'portrait')
                    ->output();
            }

            $attachments[] = Attachment::fromData(fn () => $pdfBytes, $filename)
                ->withMime('application/pdf');
        }

        return $attachments;
    }

    public function failed(Throwable $exception): void
    {
        Log::error('Antrean BookingCompletedMail gagal permanen.', [
            'booking_id'    => $this->booking->id,
            'letter_number' => $this->booking->letter_number,
            'error'         => $exception->getMessage(),
        ]);
    }
}
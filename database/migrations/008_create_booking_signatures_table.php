<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_signatures', function (Blueprint $table) {
            $table->id();

            // Relasi Ke Booking & User
            $table->foreignId('booking_id')->constrained('bookings')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();

            // Membedakan 4 Dokumen & 3 Peran Penandatangan
            $table->string('document_type', 50)->comment('formulir_peminjaman, bast_peminjaman, formulir_pengembalian, bast_pengembalian');
            $table->string('signer_role', 20)->comment('pemohon, admin_lap, approver');

            // Data Coretan TTD (Path ke File)
            $table->string('signature_path');

            // Waktu Penandatanganan & Audit Trail (wajib diisi eksplisit dari now() di PHP)
            $table->timestamp('signed_at');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();

            // Mencegah duplikasi TTD untuk peran & jenis dokumen yang sama pada 1 booking
            $table->unique(['booking_id', 'document_type', 'signer_role'], 'unique_booking_doc_signature');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_signatures');
    }
};
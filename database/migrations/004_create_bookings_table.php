<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();

            // Relasi ke Draft Request (Layer 1)
            $table->foreignId('draft_booking_id')->nullable()->unique()->constrained('draft_bookings')->nullOnDelete();

            // Berkas & Nomor Dokumen Awal
            $table->string('letter_type', 20)->default('surat_tugas')->comment('surat_tugas, nota_dinas');
            $table->string('letter_number', 100);
            $table->string('letter_slug', 150)->unique();
            $table->string('letter_file'); // Path PDF Dokumen Awal (Surat Tugas / Nota Dinas)

            // Berkas Susulan Pengembalian (Wajib jika letter_type = nota_dinas)
            $table->string('return_letter_number', 100)->nullable();
            $table->string('return_letter_file')->nullable(); // PDF Surat Tugas Susulan saat pengembalian
            
            // Nomor Berita Acara Serah Terima (BAST)
            $table->string('bast_peminjaman', 100)->nullable(); 
            $table->string('bast_pengembalian', 100)->nullable(); 

            // Pemohon, Unit Armada, & Driver
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles')->restrictOnDelete();
            $table->string('vehicle_type', 20)->default('operational')->comment('operational, monitoring');
            $table->text('vehicle_requirements')->nullable();
            $table->foreignId('driver_id')->nullable()->constrained('users')->nullOnDelete();

            // Detail Jadwal & Perjalanan
            $table->dateTime('start_date');
            $table->dateTime('end_date');
            $table->string('destination');
            $table->text('purpose');
            $table->json('participants')->nullable(); 
            $table->string('status', 30)->default('pending')->comment('pending, waiting, approved, rejected, trip_started, on_trip, trip_completed, returned, checked, completed, canceled');
            $table->text('admin_note')->nullable();
            $table->text('approver_note')->nullable();
            $table->text('return_approver_note')->nullable();
            $table->text('cancel_reason')->nullable();

            // Audit Trail Alur Verifikasi
            $table->foreignId('allocated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('allocated_at')->nullable();

            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();

            $table->foreignId('returned_checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('returned_checked_at')->nullable();

            $table->foreignId('returned_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('returned_approved_at')->nullable();

            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable();

            $table->foreignId('canceled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('canceled_at')->nullable();

            $table->timestamps();

            $table->index(['status', 'start_date', 'end_date'], 'idx_bookings_schedule');
            $table->index(['vehicle_id', 'status', 'start_date', 'end_date'], 'idx_bookings_vehicle_schedule');
            $table->index(['driver_id', 'status', 'start_date', 'end_date'], 'idx_bookings_driver_schedule');
            $table->index('letter_number', 'idx_bookings_letter_number');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};

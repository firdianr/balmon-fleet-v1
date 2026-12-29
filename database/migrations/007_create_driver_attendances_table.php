<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('driver_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('cuti')->comment('cuti, sakit, izin, service, non_active');

            // Kolom Alur Persetujuan (Approval Workflow)
            $table->string('process_status', 20)->default('pending')->comment('pending, approved, rejected');
            $table->string('attachment_file')->nullable(); // File Bukti Cuti / Surat Dokter (PDF/JPG)
            
            $table->datetime('start_date');
            $table->datetime('end_date');
            $table->text('notes')->nullable();
            
            // Log Pembuat & Pengesah
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('action_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('action_at')->nullable();
            $table->text('rejection_note')->nullable();

            $table->timestamps();

            $table->index(['process_status', 'end_date'], 'idx_driver_attendances_active');
            $table->index(['user_id', 'process_status', 'start_date', 'end_date'], 'idx_driver_attendances_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_attendances');
    }
};
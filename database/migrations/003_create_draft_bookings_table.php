<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('draft_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();

            // Tipe & Alokasi Armada/Driver
            $table->string('vehicle_type', 20)->comment('operational, monitoring');
            $table->string('drivetrain', 10)->default('2wd')->comment('2wd, 4wd');
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles')->nullOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained('users')->nullOnDelete();
            
            // Detail Perjalanan Informal
            $table->dateTime('start_date');
            $table->dateTime('end_date');
            
            // Status Layer 1
            // draft: diajukan pegawai | approved: disetujui admin lap | rejected: ditolak | converted: sudah di-upload surat tugas & masuk ke booking resmi
            $table->string('status', 20)->default('draft')->comment('draft, approved, rejected, converted');
            $table->text('admin_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();

            $table->timestamps();

            $table->index(['status', 'start_date', 'end_date'], 'idx_draft_bookings_schedule');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('draft_bookings');
    }
};
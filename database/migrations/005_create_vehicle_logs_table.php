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
        Schema::create('vehicle_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained('bookings')->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->restrictOnDelete();

            // Check-Out Data (Keberangkatan)
            $table->dateTime('checked_out_at');
            $table->unsignedInteger('start_km')->nullable();
            $table->string('start_fuel_level', 20)->nullable(); // Sisa BBM saat Check-Out
            $table->string('start_photo')->nullable();

            // Check-In Data (Pengembalian)
            $table->dateTime('checked_in_at')->nullable();
            $table->unsignedInteger('end_km')->nullable();
            $table->string('end_fuel_level', 20)->nullable(); // Sisa BBM saat Check-In
            $table->string('end_photo')->nullable();
            $table->unsignedInteger('distance_traveled')->nullable();
            $table->json('condition_notes')->nullable();
            $table->json('condition_photos')->nullable();
            $table->boolean('is_verified_by_admin')->default(false);
            $table->text('admin_verification_notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('vehicle_logs');
    }
};

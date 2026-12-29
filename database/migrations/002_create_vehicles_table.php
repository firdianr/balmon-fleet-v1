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
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->string('plate_number', 20)->unique();
            $table->string('slug', 150)->unique();
            $table->string('brand', 100);
            $table->string('model', 100);
            $table->string('code', 100);
            $table->string('type', 20)->default('operational')->comment('operational, monitoring');
            $table->string('drivetrain', 10)->default('2wd')->comment('2wd, 4wd');
            $table->unsignedInteger('capacity');
            $table->string('fuel_type', 50);
            $table->string('status', 20)->default('available')->comment('available, borrowed, maintenance');
            $table->string('photo')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'type'], 'idx_vehicles_status_type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('vehicles');
    }
};

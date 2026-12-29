<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feedbacks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('category', 30)->default('suggestion'); // bug, suggestion, ui_ux, praise
            $table->unsignedTinyInteger('rating'); // 1 - 5
            $table->string('subject', 150)->nullable();
            $table->text('message');
            $table->string('page_url', 500)->nullable();
            $table->string('device_info', 255)->nullable();
            $table->string('screenshot_path')->nullable();
            $table->string('status', 20)->default('new'); // new, in_review, resolved, closed
            $table->text('admin_reply')->nullable();
            $table->foreignId('replied_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('replied_at')->nullable();
            $table->timestamp('user_seen_reply_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'user_seen_reply_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feedbacks');
    }
};
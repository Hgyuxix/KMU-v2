<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_log_data_master', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kelurahan_id')
                ->constrained('kelurahans')
                ->restrictOnDelete();
            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->json('perubahan');
            $table->timestamps();

            $table->index(['kelurahan_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_log_data_master');
    }
};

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
        Schema::create('pencabutan_surats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('penerbitan_surat_id')
                ->constrained('penerbitan_surats')
                ->cascadeOnDelete();
            $table->foreignId('diajukan_oleh')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->text('alasan');
            $table->timestamp('diajukan_at');
            $table->string('status')->default('menunggu_konfirmasi'); // menunggu_konfirmasi | salah | tidak_salah
            $table->foreignId('dikonfirmasi_oleh')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('dikonfirmasi_at')->nullable();
            $table->text('catatan_konfirmasi')->nullable();
            $table->string('status_sebelumnya')->nullable();
            $table->timestamps();

            $table->index(['penerbitan_surat_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pencabutan_surats');
    }
};
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registrasi_surats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('permohonan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('kelurahan_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('tahun');
            $table->unsignedInteger('nomor_urut');
            $table->string('nomor_registrasi');
            $table->date('tanggal_registrasi');
            $table->foreignId('diregistrasi_oleh')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['kelurahan_id', 'tahun', 'nomor_urut']);
            $table->unique('permohonan_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registrasi_surats');
    }
};

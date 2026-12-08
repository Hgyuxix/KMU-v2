<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registrasi_buku_counters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kelurahan_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('tahun');
            $table->unsignedInteger('nilai_terakhir')->default(0);
            $table->timestamps();

            $table->unique(['kelurahan_id', 'tahun']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registrasi_buku_counters');
    }
};

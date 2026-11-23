<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pejabat_kecamatan', function (Blueprint $table) {
            $table->id();
            $table->string('nama_camat')->nullable();
            $table->string('nip_camat')->nullable();
            $table->timestamps();
        });

        // Satu baris tetap — cakupan V3 cuma 1 kecamatan.
        \DB::table('pejabat_kecamatan')->insert([
            'nama_camat' => null,
            'nip_camat' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('pejabat_kecamatan');
    }
};

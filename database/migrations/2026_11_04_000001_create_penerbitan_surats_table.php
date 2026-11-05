<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('penerbitan_surats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('permohonan_id')
                ->constrained('permohonans')
                ->cascadeOnDelete();
            $table->string('nomor_surat')->nullable();
            $table->string('verification_token', 32)->nullable()->unique();
            $table->date('tanggal_terbit')->nullable();
            $table->string('status')->default('aktif'); // aktif | suspend | dicabut | digantikan
            $table->foreignId('digantikan_oleh_id')
                ->nullable()
                ->constrained('penerbitan_surats')
                ->nullOnDelete();
            $table->foreignId('pengganti_dari_id')
                ->nullable()
                ->constrained('penerbitan_surats')
                ->nullOnDelete();
            $table->boolean('is_tte')->default(false);
            $table->foreignId('diterbitkan_oleh')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();

            $table->index(['permohonan_id', 'status']);
        });

        // Backfill: create penerbitan_surats for existing permohonans that already
        // have a nomor_surat, preserving the existing verifikasi_token.
        DB::table('permohonans')
            ->whereNotNull('nomor_surat')
            ->where('nomor_surat', '<>', '')
            ->orderBy('id')
            ->chunkById(100, function ($permohonans) {
                foreach ($permohonans as $permohonan) {
                    $token = $permohonan->verifikasi_token ?? Str::random(24);
                    DB::table('penerbitan_surats')->insertOrIgnore([
                        'permohonan_id' => $permohonan->id,
                        'nomor_surat' => $permohonan->nomor_surat,
                        'verification_token' => $token,
                        'tanggal_terbit' => $permohonan->diproses_at ?? $permohonan->created_at,
                        'status' => 'aktif',
                        'is_tte' => false,
                        'diterbitkan_oleh' => $permohonan->dibuat_oleh,
                        'created_at' => $permohonan->created_at,
                        'updated_at' => $permohonan->updated_at,
                    ]);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('penerbitan_surats');
    }
};
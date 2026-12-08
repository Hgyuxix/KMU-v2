<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kelurahans', function (Blueprint $table) {
            $table->string('kode_registrasi')->nullable()->after('kode_wilayah');
        });

        foreach ([
            'Kramat Utara' => 'KRU',
            'Kramat Selatan' => 'KRS',
            'Wates' => 'WTS',
            'Potrobangsan' => 'PTR',
            'Kedungsari' => 'KDG',
        ] as $nama => $kode) {
            DB::table('kelurahans')
                ->where('nama', $nama)
                ->update(['kode_registrasi' => $kode]);
        }
    }

    public function down(): void
    {
        Schema::table('kelurahans', function (Blueprint $table) {
            $table->dropColumn('kode_registrasi');
        });
    }
};

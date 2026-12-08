<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pejabat_kecamatan', function (Blueprint $table) {
            $table->text('nik_camat')->nullable()->after('nip_camat');
        });
    }

    public function down(): void
    {
        Schema::table('pejabat_kecamatan', function (Blueprint $table) {
            $table->dropColumn('nik_camat');
        });
    }
};

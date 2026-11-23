<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE audit_log_data_master MODIFY kelurahan_id BIGINT UNSIGNED NULL');
            return;
        }

        DB::statement('PRAGMA foreign_keys=OFF');

        Schema::rename(
            'audit_log_data_master',
            'audit_log_data_master_old'
        );

        Schema::table('audit_log_data_master_old', function (Blueprint $table) {
            $table->dropIndex('audit_log_data_master_kelurahan_id_created_at_index');
        });

        Schema::create('audit_log_data_master', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kelurahan_id')
                ->nullable()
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

        DB::statement('
            INSERT INTO audit_log_data_master (id, kelurahan_id, user_id, perubahan, created_at, updated_at)
            SELECT id, kelurahan_id, user_id, perubahan, created_at, updated_at
            FROM audit_log_data_master_old
        ');

        Schema::dropIfExists('audit_log_data_master_old');

        DB::statement('PRAGMA foreign_keys=ON');
    }

    public function down(): void
    {
        //
    }
};

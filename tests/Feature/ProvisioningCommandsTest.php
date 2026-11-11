<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProvisioningCommandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_command_creates_active_admin_with_hashed_password(): void
    {
        $password = 'a-secure-password';

        $this->artisan('kmu:buat-admin')
            ->expectsQuestion('Nama admin', 'Admin Utama')
            ->expectsQuestion('Email admin', 'admin@example.test')
            ->expectsQuestion('Password admin (minimal 12 karakter)', $password)
            ->expectsQuestion('Konfirmasi password admin', $password)
            ->expectsOutputToContain('Akun admin berhasil dibuat.')
            ->doesntExpectOutputToContain($password)
            ->assertExitCode(0);

        $admin = User::query()->where('email', 'admin@example.test')->firstOrFail();

        $this->assertSame(User::ROLE_ADMIN, $admin->role);
        $this->assertTrue($admin->is_active);
        $this->assertTrue($admin->isAdmin());
        $this->assertTrue(Hash::check($password, $admin->password));
    }

    public function test_admin_command_rejects_duplicate_email(): void
    {
        User::factory()->create(['email' => 'admin@example.test']);

        $this->artisan('kmu:buat-admin')
            ->expectsQuestion('Nama admin', 'Admin Kedua')
            ->expectsQuestion('Email admin', 'admin@example.test')
            ->expectsOutputToContain('Email sudah terdaftar.')
            ->assertExitCode(1);

        $this->assertSame(1, User::query()->count());
    }

    public function test_admin_command_rejects_short_password_without_echoing_it(): void
    {
        $password = 'short-pass';

        $this->artisan('kmu:buat-admin')
            ->expectsQuestion('Nama admin', 'Admin Utama')
            ->expectsQuestion('Email admin', 'admin@example.test')
            ->expectsQuestion('Password admin (minimal 12 karakter)', $password)
            ->expectsOutputToContain('Password harus minimal 12 karakter.')
            ->doesntExpectOutputToContain($password)
            ->assertExitCode(1);

        $this->assertDatabaseMissing('users', ['email' => 'admin@example.test']);
    }

    public function test_reference_data_import_preserves_ids_and_leaves_user_data_empty(): void
    {
        $directory = $this->writeReferenceFiles();

        try {
            $this->artisan('kmu:muat-data-referensi', ['--directory' => $directory])
                ->expectsOutputToContain('kelurahans: 1 baris')
                ->expectsOutputToContain('layanans: 1 baris')
                ->expectsOutputToContain('persyaratans: 1 baris')
                ->expectsOutputToContain('template_surats: 1 baris')
                ->assertExitCode(0);

            $this->assertDatabaseHas('kelurahans', ['id' => 3, 'nama' => 'Kelurahan Contoh']);
            $this->assertDatabaseHas('layanans', ['id' => 7, 'nama' => 'Layanan Contoh']);
            $this->assertDatabaseHas('persyaratans', ['id' => 12, 'layanan_id' => 7]);
            $this->assertDatabaseHas('template_surats', ['id' => 15, 'layanan_id' => 7]);
            $this->assertSame(0, User::query()->count());
            $this->assertDatabaseCount('permohonans', 0);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_reference_data_import_rejects_non_empty_reference_tables(): void
    {
        $directory = $this->writeReferenceFiles();
        \DB::table('kelurahans')->insert([
            'id' => 3,
            'nama' => 'Sudah Ada',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            $this->artisan('kmu:muat-data-referensi', ['--directory' => $directory])
                ->expectsOutputToContain('keempat tabel harus kosong')
                ->assertExitCode(1);

            $this->assertSame(1, \DB::table('kelurahans')->count());
            $this->assertSame(0, \DB::table('layanans')->count());
            $this->assertSame(0, User::query()->count());
            $this->assertDatabaseCount('permohonans', 0);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_reference_data_import_rolls_back_every_table_on_failure(): void
    {
        $directory = $this->writeReferenceFiles();
        $templatePath = $directory.DIRECTORY_SEPARATOR.'template_surats.json';
        $templates = json_decode(file_get_contents($templatePath), true, 512, JSON_THROW_ON_ERROR);
        $templates[0]['layanan_id'] = 999;
        file_put_contents($templatePath, json_encode($templates, JSON_THROW_ON_ERROR));

        try {
            try {
                $this->artisan('kmu:muat-data-referensi', ['--directory' => $directory])->run();
                $this->fail('Import with an invalid foreign key must fail.');
            } catch (QueryException) {
                $this->assertSame(0, \DB::table('kelurahans')->count());
                $this->assertSame(0, \DB::table('layanans')->count());
                $this->assertSame(0, \DB::table('persyaratans')->count());
                $this->assertSame(0, \DB::table('template_surats')->count());
            }
        } finally {
            File::deleteDirectory($directory);
        }
    }

    private function writeReferenceFiles(): string
    {
        $directory = sys_get_temp_dir()
            .DIRECTORY_SEPARATOR
            .'kmu-reference-'
            .bin2hex(random_bytes(8));

        File::makeDirectory($directory, 0700, true);

        $tables = [
            'kelurahans' => [[
                'id' => 3,
                'nama' => 'Kelurahan Contoh',
                'kode_wilayah' => '00.00.00.0003',
                'created_at' => '2026-01-01 00:00:00',
                'updated_at' => '2026-01-01 00:00:00',
                'nama_lurah' => null,
                'nip_lurah' => null,
                'nama_sekretaris' => null,
                'nip_sekretaris' => null,
            ]],
            'layanans' => [[
                'id' => 7,
                'nama' => 'Layanan Contoh',
                'deskripsi' => null,
                'tte' => 0,
                'aktif' => 1,
                'created_at' => '2026-01-01 00:00:00',
                'updated_at' => '2026-01-01 00:00:00',
                'alur_tte' => 'lurah_saja',
            ]],
            'persyaratans' => [[
                'id' => 12,
                'layanan_id' => 7,
                'nama' => 'Persyaratan Contoh',
                'wajib' => 1,
                'created_at' => '2026-01-01 00:00:00',
                'updated_at' => '2026-01-01 00:00:00',
                'tipe_file' => 'pdf',
                'maks_size' => 5120,
                'butuh_ttd_warga' => 0,
                'jumlah_file' => 1,
                'multiple' => 0,
                'aktif' => 1,
            ]],
            'template_surats' => [[
                'id' => 15,
                'layanan_id' => 7,
                'judul' => 'Template Contoh',
                'isi_template' => 'Isi {{nama}}',
                'aktif' => 1,
                'created_at' => '2026-01-01 00:00:00',
                'updated_at' => '2026-01-01 00:00:00',
            ]],
        ];

        foreach ($tables as $table => $rows) {
            file_put_contents(
                $directory.DIRECTORY_SEPARATOR.$table.'.json',
                json_encode($rows, JSON_THROW_ON_ERROR)
            );
        }

        return $directory;
    }
}

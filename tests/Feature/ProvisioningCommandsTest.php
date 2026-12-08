<?php

namespace Tests\Feature;

use App\Models\DokumenPersyaratan;
use App\Models\Kelurahan;
use App\Models\Layanan;
use App\Models\Permohonan;
use App\Models\Persyaratan;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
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

    public function test_real_reference_import_populates_registration_codes_for_all_kelurahans(): void
    {
        $this->artisan('kmu:muat-data-referensi')
            ->expectsOutputToContain('kelurahans: 5 baris')
            ->assertExitCode(0);

        $this->assertSame(
            ['KRU', 'KRS', 'WTS', 'PTR', 'KDG'],
            Kelurahan::query()->orderBy('id')->pluck('kode_registrasi')->all()
        );
    }

    public function test_real_reference_import_provisions_exact_signature_gates_and_routes_service_two_through_them(): void
    {
        Storage::fake('local');

        config([
            'app.nik_encryption_key' => base64_encode(str_repeat('k', 32)),
        ]);

        // Import seluruh data referensi.
        $this->artisan('kmu:muat-data-referensi')
            ->expectsOutputToContain('persyaratans: 151 baris')
            ->assertExitCode(0);

        // Data referensi lama berjumlah 148 baris.
        // Tiga persyaratan TTD warga baru menjadikan total 151.
        $this->assertDatabaseCount('persyaratans', 151);

        foreach (Layanan::query()->get() as $layanan) {
            $expectedCount = in_array(
                (int) $layanan->id,
                [2, 7, 10, 14],
                true
            ) ? 1 : 0;

            $this->assertSame(
                $expectedCount,
                Persyaratan::query()
                    ->where('layanan_id', $layanan->id)
                    ->where('aktif', true)
                    ->where('butuh_ttd_warga', true)
                    ->count(),
                "Unexpected active citizen-signature requirement count for service {$layanan->id}."
            );
        }

        $this->assertDatabaseHas('persyaratans', [
            'id' => 113,
            'layanan_id' => 7,
            'butuh_ttd_warga' => true,
        ]);

        foreach ([2 => 149, 10 => 150, 14 => 151] as $serviceId => $requirementId) {
            $this->assertDatabaseHas('persyaratans', [
                'id' => $requirementId,
                'layanan_id' => $serviceId,
                'nama' => 'Surat bertanda tangan dan bermaterai (hasil scan)',
                'wajib' => true,
                'tipe_file' => 'pdf,jpg,jpeg,png',
                'maks_size' => 5120,
                'butuh_ttd_warga' => true,
                'jumlah_file' => 1,
                'multiple' => false,
                'aktif' => true,
            ]);
        }

        // Siapkan layanan dan persyaratan layanan nomor 2.
        $layanan = Layanan::query()->findOrFail(2);

        $signatureRequirement = Persyaratan::query()
            ->where('layanan_id', 2)
            ->where('aktif', true)
            ->where('butuh_ttd_warga', true)
            ->sole();

        $regularRequirements = Persyaratan::query()
            ->where('layanan_id', 2)
            ->where('aktif', true)
            ->where('wajib', true)
            ->where('butuh_ttd_warga', false)
            ->get();

        $kelurahan = Kelurahan::query()->firstOrFail();

        $fo = User::factory()->create([
            'role' => 'fo',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);

        // Isi seluruh field surat berdasarkan konfigurasi layanan.
        $dataSurat = [];

        foreach (config('surat.2') as $key => $field) {
            $dataSurat[$key] = ($field['type'] ?? 'text') === 'select'
                ? $field['options'][0]
                : 'Nilai '.$key;
        }

        // Unggah seluruh persyaratan reguler.
        $files = [];

        foreach ($regularRequirements as $requirement) {
            $files[$requirement->id] = UploadedFile::fake()->createWithContent(
                'persyaratan-'.$requirement->id.'.pdf',
                "%PDF-1.4\n%%EOF"
            );
        }

        // FO membuat pengajuan.
        $response = $this->actingAs($fo)
            ->post(route('permohonan.store', $layanan), [
                'nama_lengkap' => 'Pemohon Referensi',
                'tanggal_lahir' => '1990-01-01',
                'nik' => '3371010101900001',
                'rt' => '01',
                'rw' => '02',
                'data_surat' => $dataSurat,
                'persyaratan' => $files,
            ]);

        $permohonan = Permohonan::query()
            ->where('layanan_id', 2)
            ->sole();

        $response->assertRedirect(
            route('kelurahan.pengajuan.detail', $permohonan)
        );

        $this->assertSame(
            'fo_ttd_warga',
            $permohonan->fresh()->current_stage
        );

        // Upload hanya menyimpan hasil tanda tangan warga.
        $this->actingAs($fo)
            ->post(route('kelurahan.pengajuan.ttd-warga.upload', $permohonan), [
                'ttd_warga' => [
                    $signatureRequirement->id => UploadedFile::fake()->createWithContent(
                        'surat-bertanda-tangan.pdf',
                        "%PDF-1.4\n%%EOF"
                    ),
                ],
            ])
            ->assertRedirect(route('kelurahan.pengajuan.detail', $permohonan))
            ->assertSessionHasNoErrors();

        $this->assertSame(
            'fo_ttd_warga',
            $permohonan->fresh()->current_stage
        );

        $signatureDocument = DokumenPersyaratan::query()
            ->where('permohonan_id', $permohonan->id)
            ->where('persyaratan_id', $signatureRequirement->id)
            ->sole();

        $this->assertDatabaseMissing('document_reviews', [
            'dokumen_persyaratan_id' => $signatureDocument->id,
        ]);

        // FO secara eksplisit mengirim pengajuan ke tahap review Kasi.
        $this->actingAs($fo)
            ->patch(route('workflow.submit', $permohonan))
            ->assertRedirect(route('kelurahan.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame(
            'kasi_pemerintahan_review',
            $permohonan->fresh()->current_stage
        );

        // Review dokumen TTD dibuat saat submit berhasil.
        $this->assertDatabaseHas('document_reviews', [
            'dokumen_persyaratan_id' => $signatureDocument->id,
            'stage' => 'kasi_pemerintahan_review',
            'status' => 'belum_dicek',
        ]);

        // Kasi belum boleh menyetujui sebelum dokumen TTD dinilai sesuai.
        $kasi = User::factory()->create([
            'role' => 'kasi_pemerintahan',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);

        $this->actingAs($kasi)
            ->from(route('workflow.show', $permohonan))
            ->patch(route('workflow.approve', $permohonan))
            ->assertRedirect(route('workflow.show', $permohonan))
            ->assertSessionHasErrors('dokumen');

        $this->assertSame(
            'kasi_pemerintahan_review',
            $permohonan->fresh()->current_stage
        );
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

<?php

namespace Tests\Feature;

use App\Models\Kelurahan;
use App\Models\Layanan;
use App\Models\PenerbitanSurat;
use App\Models\Permohonan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PenerbitanSuratTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_backfill_creates_penerbitan_surat_with_preserved_token(): void
    {
        $kelurahan = Kelurahan::create(['nama' => 'Kelurahan Penerbitan']);
        $layanan = Layanan::create([
            'nama' => 'Layanan Penerbitan',
            'aktif' => true,
            'alur_tte' => 'lurah_saja',
        ]);

        $now = now();
        $permohonanId = DB::table('permohonans')->insertGetId([
            'layanan_id' => $layanan->id,
            'kelurahan_id' => $kelurahan->id,
            'nama_lengkap' => 'Warga Penerbitan',
            'tanggal_lahir' => '1990-01-01',
            'nik' => 'NIK-PENERBITAN-TEST',
            'rt' => '01',
            'rw' => '02',
            'status' => 'selesai',
            'current_stage' => 'selesai',
            'nomor_surat' => '470/0001/KMU/2026',
            'verifikasi_token' => str_repeat('p', 24),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $permohonan = Permohonan::query()->findOrFail($permohonanId);

        $originalToken = $permohonan->verifikasi_token;

        $this->assertNotNull($originalToken);

        $migration = require database_path('migrations/2026_11_04_000001_create_penerbitan_surats_table.php');
        $migration->down();
        $migration->up();

        $penerbitan = PenerbitanSurat::where('permohonan_id', $permohonan->id)->first();

        $this->assertNotNull($penerbitan);
        $this->assertSame($originalToken, $penerbitan->verification_token);
        $this->assertSame($permohonan->nomor_surat, $penerbitan->nomor_surat);
        $this->assertSame('aktif', $penerbitan->status);
        $this->assertSame($permohonan->id, $penerbitan->permohonan_id);
    }

    public function test_one_permohonan_can_have_multiple_penerbitan_surats(): void
    {
        $kelurahan = Kelurahan::create(['nama' => 'Kelurahan Penerbitan']);
        $layanan = Layanan::create([
            'nama' => 'Layanan Penerbitan',
            'aktif' => true,
            'alur_tte' => 'lurah_saja',
        ]);

        $permohonan = Permohonan::create([
            'layanan_id' => $layanan->id,
            'kelurahan_id' => $kelurahan->id,
            'nama_lengkap' => 'Warga Penerbitan',
            'tanggal_lahir' => '1990-01-01',
            'nik' => 'NIK-PENERBITAN-TEST-2',
            'rt' => '01',
            'rw' => '02',
            'data_surat' => ['alamat' => 'Alamat Test'],
            'status' => 'selesai',
            'current_stage' => 'selesai',
        ]);

        $p1 = PenerbitanSurat::create([
            'permohonan_id' => $permohonan->id,
            'nomor_surat' => '470/0002/KMU/2026',
            'verification_token' => 'token-penerbitan-1',
            'status' => 'aktif',
            'is_tte' => false,
        ]);

        $p2 = PenerbitanSurat::create([
            'permohonan_id' => $permohonan->id,
            'nomor_surat' => '470/0003/KMU/2026',
            'verification_token' => 'token-penerbitan-2',
            'status' => 'suspend',
            'is_tte' => false,
        ]);

        $this->assertCount(2, $permohonan->penerbitanSurats);
        $this->assertSame('aktif', $p1->fresh()->status);
        $this->assertSame('suspend', $p2->fresh()->status);
    }

    public function test_penerbitan_surat_belongs_to_permohonan(): void
    {
        $kelurahan = Kelurahan::create(['nama' => 'Kelurahan Penerbitan']);
        $layanan = Layanan::create([
            'nama' => 'Layanan Penerbitan',
            'aktif' => true,
            'alur_tte' => 'lurah_saja',
        ]);

        $permohonan = Permohonan::create([
            'layanan_id' => $layanan->id,
            'kelurahan_id' => $kelurahan->id,
            'nama_lengkap' => 'Warga Penerbitan',
            'tanggal_lahir' => '1990-01-01',
            'nik' => 'NIK-PENERBITAN-TEST-3',
            'rt' => '01',
            'rw' => '02',
            'data_surat' => ['alamat' => 'Alamat Test'],
            'status' => 'selesai',
            'current_stage' => 'selesai',
        ]);

        $penerbitan = PenerbitanSurat::create([
            'permohonan_id' => $permohonan->id,
            'nomor_surat' => '470/0004/KMU/2026',
            'verification_token' => 'token-relasi-test',
            'status' => 'aktif',
            'is_tte' => false,
        ]);

        $this->assertSame($permohonan->id, $penerbitan->fresh()->permohonan->id);
        $this->assertSame('Warga Penerbitan', $penerbitan->fresh()->permohonan->nama_lengkap);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Layanan;
use App\Models\Persyaratan;
use Database\Seeders\PersyaratanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CitizenSignatureRequirementMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_transition_migration_is_idempotent_and_uses_business_names(): void
    {
        $services = $this->createSignatureServices();
        $legacy = Persyaratan::create([
            'layanan_id' => $services['Surat Pernyataan Belum Menikah']->id,
            'nama' => 'Surat Pengantar Cerai ditandatangani pemohon (hasil scan)',
            'wajib' => true,
            'butuh_ttd_warga' => false,
            'tipe_file' => 'pdf',
            'maks_size' => 1024,
            'jumlah_file' => 1,
            'multiple' => false,
            'aktif' => true,
        ]);

        $migration = require database_path(
            'migrations/2026_12_03_000000_sync_citizen_signature_requirements.php'
        );
        $migration->up();
        $migration->up();

        $this->assertSame(4, Persyaratan::query()
            ->where('aktif', true)
            ->where('butuh_ttd_warga', true)
            ->count());
        $this->assertSame($legacy->id, Persyaratan::query()
            ->where('layanan_id', $services['Surat Pernyataan Belum Menikah']->id)
            ->where('nama', 'Surat bertanda tangan dan bermaterai (hasil scan)')
            ->value('id'));
        $this->assertSame(1, Persyaratan::query()
            ->where('layanan_id', $services['Surat Pernyataan Belum Menikah']->id)
            ->where('aktif', true)
            ->where('butuh_ttd_warga', true)
            ->count());
    }

    public function test_repeated_seeder_keeps_one_active_signature_requirement_per_service(): void
    {
        $services = $this->createSignatureServices();

        $this->seed(PersyaratanSeeder::class);
        $this->seed(PersyaratanSeeder::class);

        foreach ($services as $layanan) {
            $this->assertSame(1, Persyaratan::query()
                ->where('layanan_id', $layanan->id)
                ->where('aktif', true)
                ->where('butuh_ttd_warga', true)
                ->count());
        }
    }

    private function createSignatureServices(): array
    {
        return collect([
            'Surat Pernyataan Belum Menikah',
            'Surat Keterangan Penghasilan Orang Tua',
            'Surat Keterangan Beda Nama (Satu Orang yang Sama)',
            'Surat Keterangan Ahli Waris',
        ])->mapWithKeys(fn (string $name) => [$name => Layanan::create([
            'nama' => $name,
            'aktif' => true,
            'alur_tte' => 'lurah_saja',
        ])])->all();
    }
}

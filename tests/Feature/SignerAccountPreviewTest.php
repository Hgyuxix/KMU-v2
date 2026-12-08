<?php

namespace Tests\Feature;

use App\Models\Kelurahan;
use App\Models\Layanan;
use App\Models\PejabatKecamatan;
use App\Models\Permohonan;
use App\Models\TemplateSurat;
use App\Models\User;
use App\Services\NikEncryptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SignerAccountPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_open_official_master_data_page(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);

        Kelurahan::create([
            'nama' => 'Kelurahan Admin Pejabat',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.kelurahan.pejabat.index'))
            ->assertOk()
            ->assertSee('Data Pejabat')
            ->assertSee('Nama Camat')
            ->assertSee('NIP Camat')
            ->assertSee('Nama Lurah')
            ->assertSee('NIP Lurah')
            ->assertSee('Simpan Data Camat')
            ->assertSee('Simpan Data Lurah');

        $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk();
    }

    public function test_lurah_and_camat_are_printed_from_official_master_data(): void
    {
        [$fo, $permohonan, $kelurahan] = $this->createPreviewFixture(
            'fo_finalisasi',
            'lurah_dan_camat'
        );

        $lurahNip = str_repeat('1', 18);
        $camatNip = str_repeat('2', 18);

        $kelurahan->update([
            'nama_lurah' => 'Lurah Master Data',
            'nip_lurah' => $lurahNip,
        ]);

        PejabatKecamatan::singleton()->update([
            'nama_camat' => 'Camat Master Data',
            'nip_camat' => $camatNip,
        ]);

        // Akun lama tidak boleh menjadi sumber data penandatangan.
        User::factory()->create([
            'role' => 'lurah',
            'name' => 'Lurah Akun Lama',
            'kelurahan_id' => $kelurahan->id,
            'nip' => str_repeat('8', 18),
            'is_active' => true,
        ]);

        User::factory()->create([
            'role' => 'camat',
            'name' => 'Camat Akun Lama',
            'nip' => str_repeat('7', 18),
            'is_active' => true,
        ]);

        $response = $this->actingAs($fo)
            ->get(route('permohonan.preview', $permohonan))
            ->assertOk()
            ->assertSee('Lurah Master Data')
            ->assertSee('Camat Master Data')
            ->assertDontSee('Lurah Akun Lama')
            ->assertDontSee('Camat Akun Lama');

        $html = $response->getContent();

        $this->assertStringContainsString(
            $lurahNip,
            $html,
            'Lurah NIP should come from kelurahans master data.'
        );

        $this->assertStringContainsString(
            $camatNip,
            $html,
            'Camat NIP should come from pejabat_kecamatan master data.'
        );

        $this->assertStringNotContainsString(str_repeat('8', 18), $html);
        $this->assertStringNotContainsString(str_repeat('7', 18), $html);
    }

    public function test_lurah_data_is_resolved_from_application_kelurahan_only(): void
    {
        [$fo, $permohonan, $kelurahan] = $this->createPreviewFixture(
            'fo_finalisasi',
            'lurah_saja'
        );

        $kelurahan->update([
            'nama_lurah' => 'Lurah Kelurahan Pemohon',
            'nip_lurah' => str_repeat('3', 18),
        ]);

        $otherKelurahan = Kelurahan::create([
            'nama' => 'Kelurahan Lain',
            'nama_lurah' => 'Lurah Kelurahan Lain',
            'nip_lurah' => str_repeat('4', 18),
        ]);

        $response = $this->actingAs($fo)
            ->get(route('permohonan.preview', $permohonan))
            ->assertOk()
            ->assertSee('Lurah Kelurahan Pemohon')
            ->assertDontSee('Lurah Kelurahan Lain');

        $this->assertStringContainsString(
            str_repeat('3', 18),
            $response->getContent()
        );

        $this->assertStringNotContainsString(
            str_repeat('4', 18),
            $response->getContent()
        );
    }

    public function test_final_print_rejects_missing_lurah_name_or_nip(): void
    {
        [$fo, $permohonan, $kelurahan] = $this->createPreviewFixture(
            'fo_finalisasi',
            'lurah_saja'
        );

        // Nama Lurah belum diisi.
        $this->actingAs($fo)
            ->get(route('permohonan.preview', $permohonan))
            ->assertUnprocessable()
            ->assertSee('nama Lurah kelurahan ini belum diisi');

        // Nama ada, tetapi NIP belum diisi.
        $kelurahan->update([
            'nama_lurah' => 'Lurah Uji',
        ]);

        $this->actingAs($fo)
            ->get(route('permohonan.preview', $permohonan))
            ->assertUnprocessable()
            ->assertSee('NIP Lurah kelurahan ini belum diisi');

        // Nama dan NIP lengkap.
        $kelurahan->update([
            'nip_lurah' => str_repeat('5', 18),
        ]);

        $this->actingAs($fo)
            ->get(route('permohonan.preview', $permohonan))
            ->assertOk()
            ->assertSee('Lurah Uji');
    }

    public function test_final_print_rejects_missing_camat_name_or_nip(): void
    {
        [$fo, $permohonan, $kelurahan] = $this->createPreviewFixture(
            'fo_finalisasi',
            'lurah_dan_camat'
        );

        $kelurahan->update([
            'nama_lurah' => 'Lurah Lengkap',
            'nip_lurah' => str_repeat('6', 18),
        ]);

        $pejabat = PejabatKecamatan::singleton();

        // Nama Camat belum diisi.
        $this->actingAs($fo)
            ->get(route('permohonan.preview', $permohonan))
            ->assertUnprocessable()
            ->assertSee('nama Camat belum diisi');

        // Nama ada, tetapi NIP belum diisi.
        $pejabat->update([
            'nama_camat' => 'Camat Uji',
        ]);

        $this->actingAs($fo)
            ->get(route('permohonan.preview', $permohonan))
            ->assertUnprocessable()
            ->assertSee('NIP Camat belum diisi');

        // Nama dan NIP lengkap.
        $pejabat->update([
            'nip_camat' => str_repeat('9', 18),
        ]);

        $this->actingAs($fo)
            ->get(route('permohonan.preview', $permohonan))
            ->assertOk()
            ->assertSee('Camat Uji');
    }

    public function test_draft_preview_remains_available_without_official_master_data(): void
    {
        [$fo, $permohonan] = $this->createPreviewFixture(
            'fo_ttd_warga'
        );

        $this->actingAs($fo)
            ->get(route('permohonan.preview', $permohonan))
            ->assertOk()
            ->assertViewIs('permohonan.preview')
            ->assertSee('DRAFT: surat ini belum ditandatangani dan bukan dokumen resmi.')
            ->assertDontSee('Data penandatangan belum lengkap');
    }

    private function createPreviewFixture(
        string $stage,
        string $alurTte = 'lurah_saja'
    ): array {
        $kelurahan = Kelurahan::create([
            'nama' => 'Kelurahan Preview R14',
        ]);

        $fo = User::factory()->create([
            'role' => 'fo',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);

        $layanan = Layanan::create([
            'nama' => 'Surat Penandatangan Master Data',
            'aktif' => true,
            'alur_tte' => $alurTte,
        ]);

        $template = "Surat untuk {{ nama_lengkap }}\n"
            . "LURAH {{ nama_kelurahan }}\n"
            . "{{ nama_lurah }}\n"
            . "NIP. {{ nip_lurah }}";

        if ($alurTte === 'lurah_dan_camat') {
            $template .= "\n{{ nama_pejabat }}\n{{ nip_pejabat }}";
        }

        TemplateSurat::create([
            'layanan_id' => $layanan->id,
            'judul' => 'Surat Uji',
            'isi_template' => $template,
            'aktif' => true,
        ]);

        $permohonan = Permohonan::create([
            'layanan_id' => $layanan->id,
            'kelurahan_id' => $kelurahan->id,
            'nama_lengkap' => 'Warga Uji',
            'tanggal_lahir' => '1995-05-05',
            'nik' => app(NikEncryptionService::class)->encrypt(
                '3371010101800001'
            ),
            'rt' => '01',
            'rw' => '02',
            'status' => 'diajukan',
            'current_stage' => $stage,
            'nomor_surat' => null,
        ]);

        if ($stage === 'fo_finalisasi') {
            app(\App\Services\NomorSuratService::class)
                ->alokasi($permohonan);
        }

        return [$fo, $permohonan, $kelurahan];
    }

    public function test_admin_can_set_nik_lurah_for_the_first_time(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $kelurahan = Kelurahan::create([
            'nama' => 'Kelurahan NIK Test',
            'nama_lurah' => 'Lurah Awal',
            'nip_lurah' => str_repeat('1', 18),
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.kelurahan.pejabat.update', $kelurahan), [
                'pejabat' => [
                    $kelurahan->id => [
                        'nama_lurah' => 'Lurah Awal',
                        'nip_lurah' => str_repeat('1', 18),
                        'nik_lurah' => '3371010101800099',
                    ],
                ],
            ])
            ->assertRedirect(route('admin.kelurahan.pejabat.index'));

        $kelurahan->refresh();

        $this->assertNotNull($kelurahan->nik_lurah);
        $this->assertNotSame('3371010101800099', $kelurahan->nik_lurah);
        $this->assertSame(
            '3371010101800099',
            app(NikEncryptionService::class)->decrypt($kelurahan->nik_lurah)
        );
    }

    public function test_leaving_nik_lurah_blank_does_not_erase_existing_value(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $kelurahan = Kelurahan::create([
            'nama' => 'Kelurahan NIK Test 2',
            'nama_lurah' => 'Lurah Awal',
            'nip_lurah' => str_repeat('2', 18),
            'nik_lurah' => app(NikEncryptionService::class)->encrypt('3371010101800001'),
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.kelurahan.pejabat.update', $kelurahan), [
                'pejabat' => [
                    $kelurahan->id => [
                        'nama_lurah' => 'Lurah Awal Diperbarui',
                        'nip_lurah' => str_repeat('2', 18),
                        'nik_lurah' => '',
                    ],
                ],
            ])
            ->assertRedirect(route('admin.kelurahan.pejabat.index'));

        $kelurahan->refresh();

        $this->assertSame('Lurah Awal Diperbarui', $kelurahan->nama_lurah);
        $this->assertSame(
            '3371010101800001',
            app(NikEncryptionService::class)->decrypt($kelurahan->nik_lurah)
        );
    }

    public function test_nik_lurah_must_be_sixteen_digits(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $kelurahan = Kelurahan::create([
            'nama' => 'Kelurahan NIK Invalid',
            'nama_lurah' => 'Lurah Awal',
            'nip_lurah' => str_repeat('3', 18),
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.kelurahan.pejabat.update', $kelurahan), [
                'pejabat' => [
                    $kelurahan->id => [
                        'nama_lurah' => 'Lurah Awal',
                        'nip_lurah' => str_repeat('3', 18),
                        'nik_lurah' => '12345',
                    ],
                ],
            ])
            ->assertSessionHasErrors('pejabat.' . $kelurahan->id . '.nik_lurah');

        $this->assertNull($kelurahan->fresh()->nik_lurah);
    }

    public function test_admin_can_set_and_update_nik_camat(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin)
            ->patch(route('admin.kelurahan.pejabat.update-camat'), [
                'nama_camat' => 'Camat Awal',
                'nip_camat' => str_repeat('4', 18),
                'nik_camat' => '3371010101800088',
            ])
            ->assertRedirect(route('admin.kelurahan.pejabat.index'));

        $pejabat = PejabatKecamatan::singleton()->fresh();

        $this->assertNotSame('3371010101800088', $pejabat->nik_camat);
        $this->assertSame(
            '3371010101800088',
            app(NikEncryptionService::class)->decrypt($pejabat->nik_camat)
        );
    }

    public function test_leaving_nik_camat_blank_does_not_erase_existing_value(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        PejabatKecamatan::singleton()->update([
            'nama_camat' => 'Camat Lama',
            'nip_camat' => str_repeat('5', 18),
            'nik_camat' => app(NikEncryptionService::class)->encrypt('3371010101800002'),
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.kelurahan.pejabat.update-camat'), [
                'nama_camat' => 'Camat Lama Diperbarui',
                'nip_camat' => str_repeat('5', 18),
                'nik_camat' => '',
            ])
            ->assertRedirect(route('admin.kelurahan.pejabat.index'));

        $pejabat = PejabatKecamatan::singleton()->fresh();

        $this->assertSame('Camat Lama Diperbarui', $pejabat->nama_camat);
        $this->assertSame(
            '3371010101800002',
            app(NikEncryptionService::class)->decrypt($pejabat->nik_camat)
        );
    }

    public function test_admin_master_data_page_never_prints_raw_nik_value(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $kelurahan = Kelurahan::create([
            'nama' => 'Kelurahan NIK Display',
            'nama_lurah' => 'Lurah Tampil',
            'nip_lurah' => str_repeat('6', 18),
            'nik_lurah' => app(NikEncryptionService::class)->encrypt('3371010101800003'),
        ]);

        PejabatKecamatan::singleton()->update([
            'nama_camat' => 'Camat Tampil',
            'nip_camat' => str_repeat('7', 18),
            'nik_camat' => app(NikEncryptionService::class)->encrypt('3371010101800004'),
        ]);

        $html = $this->actingAs($admin)
            ->get(route('admin.kelurahan.pejabat.index'))
            ->assertOk()
            ->assertSee('Sudah diisi — isi ulang untuk mengganti')
            ->getContent();

        $this->assertStringNotContainsString('3371010101800003', $html);
        $this->assertStringNotContainsString('3371010101800004', $html);
        $this->assertStringNotContainsString($kelurahan->fresh()->nik_lurah, $html);
    }

}

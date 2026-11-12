<?php

namespace Tests\Feature;

use App\Models\Kelurahan;
use App\Models\Layanan;
use App\Models\Permohonan;
use App\Models\TemplateSurat;
use App\Models\User;
use App\Services\NikEncryptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegacyServiceTenNoKkGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_service_ten_without_kk_cannot_print_final_or_pass_kasi_approval(): void
    {
        [$kelurahan, $fo, $kasi, $layanan] = $this->createContext(10);
        $finalization = $this->createPermohonan(
            $layanan,
            $kelurahan,
            'fo_finalisasi'
        );
        $finalization->update([
            'nomor_surat' => '470/0010/KMU/2026',
        ]);

        $this->actingAs($fo)
            ->get(route('permohonan.preview', $finalization))
            ->assertStatus(422)
            ->assertSee(Permohonan::NOMOR_KK_REQUIRED_MESSAGE);

        $underReview = $this->createPermohonan(
            $layanan,
            $kelurahan,
            'kasi_pemerintahan_review'
        );

        $this->actingAs($kasi)
            ->from(route('workflow.show', $underReview))
            ->patch(route('workflow.approve', $underReview))
            ->assertRedirect(route('workflow.show', $underReview))
            ->assertSessionHasErrors([
                'no_kk' => Permohonan::NOMOR_KK_REQUIRED_MESSAGE,
            ]);

        $this->assertSame(
            'kasi_pemerintahan_review',
            $underReview->fresh()->current_stage
        );
        $this->assertSame('diajukan', $underReview->fresh()->status);
    }

    public function test_service_ten_with_kk_passes_guards_and_other_services_remain_unaffected(): void
    {
        [$kelurahan, $fo, $kasi, $layanan] = $this->createContext(10);
        $finalization = $this->createPermohonan(
            $layanan,
            $kelurahan,
            'fo_finalisasi'
        );
        $finalization->update([
            'no_kk' => '3371010101010010',
            'nomor_surat' => '470/0011/KMU/2026',
        ]);

        $this->actingAs($fo)
            ->get(route('permohonan.preview', $finalization))
            ->assertOk()
            ->assertSee('3371010101010010');

        $underReview = $this->createPermohonan(
            $layanan,
            $kelurahan,
            'kasi_pemerintahan_review'
        );
        $underReview->update(['no_kk' => '3371010101010010']);

        $this->actingAs($kasi)
            ->patch(route('workflow.approve', $underReview))
            ->assertRedirect(route('workflow.index'))
            ->assertSessionHasNoErrors();
        $this->assertSame('lurah_review', $underReview->fresh()->current_stage);

        [$otherKelurahan, $otherFo, $otherKasi, $otherLayanan] = $this->createContext(11);
        $otherFinalization = $this->createPermohonan(
            $otherLayanan,
            $otherKelurahan,
            'fo_finalisasi'
        );
        $otherFinalization->update([
            'nomor_surat' => '470/0012/KMU/2026',
        ]);

        $this->actingAs($otherFo)
            ->get(route('permohonan.preview', $otherFinalization))
            ->assertOk();

        $otherUnderReview = $this->createPermohonan(
            $otherLayanan,
            $otherKelurahan,
            'kasi_pemerintahan_review'
        );
        $this->actingAs($otherKasi)
            ->patch(route('workflow.approve', $otherUnderReview))
            ->assertRedirect(route('workflow.index'))
            ->assertSessionHasNoErrors();
        $this->assertSame('lurah_review', $otherUnderReview->fresh()->current_stage);
    }

    public function test_fo_can_complete_missing_kk_in_the_revision_flow(): void
    {
        [$kelurahan, $fo, $kasi, $layanan] = $this->createContext(10);
        $permohonan = $this->createPermohonan(
            $layanan,
            $kelurahan,
            'kasi_pemerintahan_review'
        );

        $this->actingAs($kasi)
            ->patch(route('workflow.revisi', $permohonan), [
                'catatan_revisi' => 'Lengkapi nomor KK.',
            ])
            ->assertRedirect(route('workflow.index'));

        $this->actingAs($fo)
            ->get(route('kelurahan.pengajuan.revisi', $permohonan))
            ->assertOk()
            ->assertSee('name="no_kk"', false)
            ->assertSee('required', false);

        $this->actingAs($fo)
            ->patch(route('kelurahan.pengajuan.revisi.update', $permohonan), [
                'nama_lengkap' => 'Warga Uji',
                'tanggal_lahir' => '1990-01-01',
                'nik' => '3371010101900010',
                'no_kk' => '3371010101010010',
                'rt' => '01',
                'rw' => '02',
                'data_surat' => $this->serviceTenData(),
            ])
            ->assertRedirect(route('kelurahan.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame('3371010101010010', $permohonan->fresh()->no_kk);
        $this->assertSame('kasi_pemerintahan_review', $permohonan->fresh()->current_stage);
    }

    private function createContext(int $serviceId): array
    {
        $kelurahan = Kelurahan::create([
            'nama' => 'Kelurahan KK ' . $serviceId,
        ]);
        $fo = User::factory()->create([
            'role' => 'fo',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);
        $kasi = User::factory()->create([
            'role' => 'kasi_pemerintahan',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);
        $layanan = new Layanan([
            'nama' => 'Layanan KK ' . $serviceId,
            'aktif' => true,
            'alur_tte' => 'lurah_dan_camat',
        ]);
        $layanan->id = $serviceId;
        $layanan->save();
        TemplateSurat::create([
            'layanan_id' => $layanan->id,
            'judul' => 'Template KK ' . $serviceId,
            'isi_template' => 'Nomor KK {{ nomor_kk }}',
            'aktif' => true,
        ]);

        return [$kelurahan, $fo, $kasi, $layanan];
    }

    private function createPermohonan(
        Layanan $layanan,
        Kelurahan $kelurahan,
        string $stage
    ): Permohonan {
        return Permohonan::create([
            'layanan_id' => $layanan->id,
            'kelurahan_id' => $kelurahan->id,
            'nama_lengkap' => 'Warga Uji',
            'tanggal_lahir' => '1990-01-01',
            'nik' => app(NikEncryptionService::class)->encrypt('3371010101900010'),
            'rt' => '01',
            'rw' => '02',
            'data_surat' => $this->serviceTenData(),
            'status' => 'diajukan',
            'current_stage' => $stage,
        ]);
    }

    private function serviceTenData(): array
    {
        return [
            'alamat' => 'Jalan Uji',
            'pekerjaan' => 'Wiraswasta',
            'nama_kk' => 'Warga Uji',
            'nama_lain' => '',
            'dokumen_perbedaan' => '',
            'nama_yang_benar' => 'Warga Uji',
            'nomor_dokumen_perbedaan' => '',
        ];
    }
}

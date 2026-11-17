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

class SignerAccountPreviewTest extends TestCase
{
    use RefreshDatabase;

    // Replaces R8 page-management tests because signer data now comes from accounts.
    public function test_admin_signer_page_route_is_removed(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->get('/admin/kelurahan/pejabat')
            ->assertNotFound();

        $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertDontSee('Data Pejabat Kelurahan');
    }

    public function test_lurah_and_camat_are_printed_from_active_accounts(): void
    {
        [$fo, $permohonan, $kelurahan] = $this->createPreviewFixture(
            'fo_finalisasi',
            'lurah_dan_camat'
        );
        $kelurahan->update([
            'nama_lurah' => 'Pejabat Lama',
            'nip_lurah' => str_repeat('8', 18),
        ]);
        $lurah = $this->createSigner('lurah', 'Lurah Dari Akun', $kelurahan->id);
        $camat = $this->createSigner('camat', 'Camat Dari Akun');

        $response = $this->actingAs($fo)
            ->get(route('permohonan.preview', $permohonan))
            ->assertOk()
            ->assertSee('Lurah Dari Akun')
            ->assertSee('Camat Dari Akun')
            ->assertDontSee('Pejabat Lama');

        $html = $response->getContent();
        $this->assertTrue(str_contains($html, $lurah->nip), 'Lurah NIP should be rendered from the account.');
        $this->assertTrue(str_contains($html, $camat->nip), 'Camat NIP should be rendered from the account.');
        $this->assertFalse(str_contains($html, str_repeat('8', 18)));
    }

    public function test_inactive_signer_accounts_are_ignored(): void
    {
        [$fo, $permohonan, $kelurahan] = $this->createPreviewFixture('fo_finalisasi');
        $this->createSigner('lurah', 'Lurah Nonaktif', $kelurahan->id, false);
        $this->createSigner('lurah', 'Lurah Aktif', $kelurahan->id);

        $this->actingAs($fo)
            ->get(route('permohonan.preview', $permohonan))
            ->assertOk()
            ->assertSee('Lurah Aktif')
            ->assertDontSee('Lurah Nonaktif');
    }

    public function test_final_print_rejects_missing_ambiguous_or_wrong_scope_lurah(): void
    {
        [$fo, $permohonan, $kelurahan] = $this->createPreviewFixture('fo_finalisasi');

        $this->actingAs($fo)
            ->get(route('permohonan.preview', $permohonan))
            ->assertUnprocessable()
            ->assertSee('akun Lurah aktif tidak ditemukan');

        $this->createSigner('lurah', 'Lurah Tanpa NIP', $kelurahan->id, true, null);
        $this->actingAs($fo)
            ->get(route('permohonan.preview', $permohonan))
            ->assertUnprocessable()
            ->assertSee('NIP akun Lurah aktif belum diisi');

        User::query()->where('role', 'lurah')->delete();
        $this->createSigner('lurah', 'Lurah Pertama', $kelurahan->id);
        $this->createSigner('lurah', 'Lurah Kedua', $kelurahan->id);
        $this->actingAs($fo)
            ->get(route('permohonan.preview', $permohonan))
            ->assertUnprocessable()
            ->assertSee('terdapat lebih dari satu akun Lurah aktif');

        User::query()->where('role', 'lurah')->delete();
        $otherKelurahan = Kelurahan::create(['nama' => 'Kelurahan Lain']);
        $this->createSigner('lurah', 'Lurah Kelurahan Lain', $otherKelurahan->id);
        $this->actingAs($fo)
            ->get(route('permohonan.preview', $permohonan))
            ->assertUnprocessable()
            ->assertSee('akun Lurah aktif tidak ditemukan');
    }

    public function test_final_print_rejects_camat_without_nip_or_with_multiple_active_accounts(): void
    {
        [$fo, $permohonan, $kelurahan] = $this->createPreviewFixture(
            'fo_finalisasi',
            'lurah_dan_camat'
        );
        $this->createSigner('lurah', 'Lurah Uji', $kelurahan->id);

        $this->actingAs($fo)
            ->get(route('permohonan.preview', $permohonan))
            ->assertUnprocessable()
            ->assertSee('akun Camat aktif tidak ditemukan');

        $this->createSigner('camat', 'Camat Tanpa NIP', null, true, null);

        $this->actingAs($fo)
            ->get(route('permohonan.preview', $permohonan))
            ->assertUnprocessable()
            ->assertSee('NIP akun Camat aktif belum diisi');

        User::query()->where('role', 'camat')->delete();
        $this->createSigner('camat', 'Camat Pertama');
        $this->createSigner('camat', 'Camat Kedua');

        $this->actingAs($fo)
            ->get(route('permohonan.preview', $permohonan))
            ->assertUnprocessable()
            ->assertSee('terdapat lebih dari satu akun Camat aktif');
    }

    public function test_inactive_camat_is_ignored_when_rendering_camat_signature(): void
    {
        [$fo, $permohonan] = $this->createPreviewFixture(
            'fo_finalisasi',
            'lurah_dan_camat'
        );
        $kelurahan = $permohonan->kelurahan;
        $this->createSigner('lurah', 'Lurah Aktif', $kelurahan->id);
        $this->createSigner('camat', 'Camat Nonaktif', null, false);
        $this->createSigner('camat', 'Camat Aktif');

        $this->actingAs($fo)
            ->get(route('permohonan.preview', $permohonan))
            ->assertOk()
            ->assertSee('Camat Aktif')
            ->assertDontSee('Camat Nonaktif');
    }

    public function test_draft_preview_remains_available_without_signer_accounts(): void
    {
        [$fo, $permohonan] = $this->createPreviewFixture('fo_ttd_warga');

        $this->actingAs($fo)
            ->get(route('permohonan.preview', $permohonan))
            ->assertOk()
            ->assertViewIs('permohonan.preview')
            ->assertSee('DRAFT: surat ini belum ditandatangani dan bukan dokumen resmi.')
            ->assertDontSee('Data penandatangan belum lengkap');
    }

    private function createPreviewFixture(string $stage, string $alurTte = 'lurah_saja'): array
    {
        $kelurahan = Kelurahan::create(['nama' => 'Kelurahan Preview R14']);
        $fo = User::factory()->create([
            'role' => 'fo',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);
        $layanan = Layanan::create([
            'nama' => 'Surat Penandatangan Akun',
            'aktif' => true,
            'alur_tte' => $alurTte,
        ]);
        $template = "Surat untuk {{ nama_lengkap }}\nLURAH {{ nama_kelurahan }}\n{{ nama_lurah }}\nNIP. {{ nip_lurah }}";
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
            'nik' => app(NikEncryptionService::class)->encrypt('3371010101800001'),
            'rt' => '01',
            'rw' => '02',
            'status' => 'diajukan',
            'current_stage' => $stage,
            'nomor_surat' => $stage === 'fo_finalisasi'
                ? '470/' . str_pad((string) (Permohonan::query()->count() + 1), 4, '0', STR_PAD_LEFT) . '/KMU/2026'
                : null,
        ]);

        return [$fo, $permohonan, $kelurahan];
    }

    private function createSigner(
        string $role,
        string $name,
        ?int $kelurahanId = null,
        bool $active = true,
        string|false|null $nip = false
    ): User {
        return User::factory()->create([
            'role' => $role,
            'name' => $name,
            'kelurahan_id' => $kelurahanId,
            'nip' => $nip === false ? str_repeat('9', 18) : $nip,
            'is_active' => $active,
        ]);
    }
}

<?php

namespace Tests\Feature;

use App\Models\AuditLogDataMaster;
use App\Models\Kelurahan;
use App\Models\Layanan;
use App\Models\Permohonan;
use App\Models\TemplateSurat;
use App\Models\User;
use App\Services\NikEncryptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KelurahanPejabatManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_update_lurah_data_and_audit_changed_values(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);
        $kelurahans = collect(range(1, 5))
            ->map(fn ($number) => Kelurahan::create([
                'nama' => 'Kelurahan ' . $number,
                'nama_lurah' => $number === 1 ? 'Nama Lama' : null,
                'nip_lurah' => $number === 1 ? '111111111111111111' : null,
                'nama_sekretaris' => 'Sekretaris Tetap',
                'nip_sekretaris' => '222222222222222222',
            ]));

        $this->actingAs($admin)
            ->get(route('admin.kelurahan.pejabat.index'))
            ->assertOk()
            ->assertSee('Data Pejabat Kelurahan')
            ->assertSee('Kelurahan 5');

        $this->actingAs($admin)
            ->patch(route('admin.kelurahan.pejabat.update', $kelurahans[0]), [
                'pejabat' => [
                    $kelurahans[0]->id => [
                        'nama_lurah' => '  Nama Baru  ',
                        'nip_lurah' => '333333333333333333',
                    ],
                ],
            ])
            ->assertRedirect(route('admin.kelurahan.pejabat.index'))
            ->assertSessionHas('success');

        $this->assertSame('Nama Baru', $kelurahans[0]->fresh()->nama_lurah);
        $this->assertSame('333333333333333333', $kelurahans[0]->fresh()->nip_lurah);
        $this->assertSame('Sekretaris Tetap', $kelurahans[0]->fresh()->nama_sekretaris);
        $this->assertSame('222222222222222222', $kelurahans[0]->fresh()->nip_sekretaris);

        $audit = AuditLogDataMaster::query()->firstOrFail();
        $this->assertSame($admin->id, $audit->user_id);
        $this->assertSame($kelurahans[0]->id, $audit->kelurahan_id);
        $this->assertSame([
            'nama_lurah' => [
                'sebelum' => 'Nama Lama',
                'sesudah' => 'Nama Baru',
            ],
            'nip_lurah' => [
                'sebelum' => '111111111111111111',
                'sesudah' => '333333333333333333',
            ],
        ], $audit->perubahan);
    }

    public function test_non_admin_cannot_manage_lurah_data(): void
    {
        $kelurahan = Kelurahan::create(['nama' => 'Kelurahan Uji']);
        $user = User::factory()->create([
            'role' => 'fo',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->get(route('admin.kelurahan.pejabat.index'))
            ->assertForbidden();

        $this->actingAs($user)
            ->patch(route('admin.kelurahan.pejabat.update', $kelurahan), [
                'pejabat' => [
                    $kelurahan->id => [
                        'nama_lurah' => 'Nama Baru',
                        'nip_lurah' => '123456789012345678',
                    ],
                ],
            ])
            ->assertForbidden();
    }

    public function test_nip_must_contain_exactly_eighteen_ascii_digits(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);
        $kelurahan = Kelurahan::create(['nama' => 'Kelurahan Validasi']);

        foreach ([
            '12345678901234567',
            '12345678901234567A',
            '１２３４５６７８９０１２３４５６７８',
        ] as $invalidNip) {
            $this->actingAs($admin)
                ->from(route('admin.kelurahan.pejabat.index'))
                ->patch(route('admin.kelurahan.pejabat.update', $kelurahan), [
                    'pejabat' => [
                        $kelurahan->id => [
                            'nama_lurah' => 'Nama Valid',
                            'nip_lurah' => $invalidNip,
                        ],
                    ],
                ])
                ->assertRedirect(route('admin.kelurahan.pejabat.index'))
                ->assertSessionHasErrors('pejabat.' . $kelurahan->id . '.nip_lurah');
        }

        foreach ([
            '',
            str_repeat('N', 256),
        ] as $invalidName) {
            $this->actingAs($admin)
                ->from(route('admin.kelurahan.pejabat.index'))
                ->patch(route('admin.kelurahan.pejabat.update', $kelurahan), [
                    'pejabat' => [
                        $kelurahan->id => [
                            'nama_lurah' => $invalidName,
                            'nip_lurah' => '123456789012345678',
                        ],
                    ],
                ])
                ->assertRedirect(route('admin.kelurahan.pejabat.index'))
                ->assertSessionHasErrors('pejabat.' . $kelurahan->id . '.nama_lurah');
        }

        $this->assertDatabaseCount('audit_log_data_master', 0);
    }

    public function test_finalization_print_is_rejected_if_lurah_signature_data_is_missing(): void
    {
        foreach ([
            ['nama_lurah' => null, 'nip_lurah' => '123456789012345678'],
            ['nama_lurah' => 'Nama Lurah Uji', 'nip_lurah' => null],
        ] as $missingField) {
            [$fo, $permohonan, $kelurahan] = $this->createPreviewFixture('fo_finalisasi');
            $kelurahan->update($missingField);

            $this->actingAs($fo)
                ->get(route('permohonan.preview', $permohonan))
                ->assertUnprocessable()
                ->assertSee('Data pejabat kelurahan belum diisi, hubungi admin');
        }
    }

    public function test_finalization_print_is_allowed_when_lurah_data_is_complete(): void
    {
        [$fo, $permohonan, $kelurahan] = $this->createPreviewFixture('fo_finalisasi');
        $kelurahan->update([
            'nama_lurah' => 'Nama Lurah Uji',
            'nip_lurah' => '123456789012345678',
        ]);

        $this->actingAs($fo)
            ->get(route('permohonan.preview', $permohonan))
            ->assertOk()
            ->assertSee('Cetak Surat')
            ->assertSee('Nama Lurah Uji')
            ->assertSee('123456789012345678')
            ->assertDontSee('[NAMA LURAH BELUM DIISI]')
            ->assertDontSee('[NIP LURAH BELUM DIISI]');
    }

    public function test_finalization_without_lurah_signature_placeholders_does_not_print_fallback_text(): void
    {
        [$fo, $permohonan] = $this->createPreviewFixture('fo_finalisasi');
        $permohonan->layanan->templateSurat->update([
            'isi_template' => 'Surat untuk {{ nama_lengkap }}',
        ]);

        $this->actingAs($fo)
            ->get(route('permohonan.preview', $permohonan))
            ->assertOk()
            ->assertSee('Cetak Surat')
            ->assertDontSee('[NAMA LURAH BELUM DIISI]')
            ->assertDontSee('[NIP LURAH BELUM DIISI]')
            ->assertDontSee('signer-lurah', false);
    }

    public function test_draft_preview_still_shows_its_draft_banner_when_lurah_data_is_missing(): void
    {
        [$fo, $permohonan] = $this->createPreviewFixture('fo_ttd_warga');

        $this->actingAs($fo)
            ->get(route('permohonan.preview', $permohonan))
            ->assertOk()
            ->assertViewIs('permohonan.preview')
            ->assertSee('DRAFT: surat ini belum ditandatangani dan bukan dokumen resmi.')
            ->assertDontSee('Data pejabat kelurahan belum diisi, hubungi admin');
    }

    private function createPreviewFixture(string $stage): array
    {
        $kelurahan = Kelurahan::create(['nama' => 'Kelurahan Preview']);
        $fo = User::factory()->create([
            'role' => 'fo',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);
        $layanan = Layanan::create([
            'nama' => 'Surat Bertanda Tangan Lurah',
            'aktif' => true,
            'alur_tte' => 'lurah_saja',
        ]);
        TemplateSurat::create([
            'layanan_id' => $layanan->id,
            'judul' => 'Surat Uji',
            'isi_template' => "Surat untuk {{ nama_lengkap }}\nLURAH {{ nama_kelurahan }}\n{{ nama_lurah }}\nNIP. {{ nip_lurah }}",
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
}

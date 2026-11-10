<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Kelurahan;
use App\Models\Layanan;
use App\Models\PenerbitanSurat;
use App\Models\Permohonan;
use App\Models\Persyaratan;
use App\Models\User;
use App\Services\ApprovalStageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class FinalRejectionWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function createPermohonan(string $stage = 'kasi_pemerintahan_review'): array
    {
        $kelurahan = Kelurahan::create(['nama' => 'Kelurahan Penolakan']);
        $layanan = Layanan::create([
            'nama' => 'Layanan Penolakan',
            'aktif' => true,
            'alur_tte' => 'lurah_saja',
        ]);
        $permohonan = Permohonan::create([
            'layanan_id' => $layanan->id,
            'kelurahan_id' => $kelurahan->id,
            'nama_lengkap' => 'Warga Uji',
            'tanggal_lahir' => '1990-01-01',
            'nik' => 'NIK-UJI',
            'rt' => '01',
            'rw' => '02',
            'status' => 'diajukan',
            'current_stage' => $stage,
            'catatan_revisi' => 'Catatan revisi tetap.',
        ]);

        return [$kelurahan, $layanan, $permohonan];
    }

    private function reviewer(string $role, Kelurahan $kelurahan): User
    {
        return User::factory()->create([
            'role' => $role,
            'kelurahan_id' => in_array($role, ['kasi_pemerintahan', 'lurah'], true)
                ? $kelurahan->id
                : null,
            'is_active' => true,
        ]);
    }

    private function fo(Kelurahan $kelurahan): User
    {
        return User::factory()->create([
            'role' => 'fo',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);
    }

    private function createPublication(Permohonan $permohonan): PenerbitanSurat
    {
        return PenerbitanSurat::create([
            'permohonan_id' => $permohonan->id,
            'nomor_surat' => '470/001/KMU/2026',
            'verification_token' => Str::random(24),
            'status' => 'aktif',
        ]);
    }

    public function test_each_active_reviewer_role_can_reject_only_at_its_stage_and_audit_is_complete(): void
    {
        $roleStages = [
            'kasi_pemerintahan' => 'kasi_pemerintahan_review',
            'lurah' => 'lurah_review',
            'kasi_umum' => 'kasi_umum_review',
            'sekcam' => 'sekcam_review',
            'camat' => 'camat_review',
        ];

        foreach ($roleStages as $role => $stage) {
            [$kelurahan, , $permohonan] = $this->createPermohonan($stage);
            $reviewer = $this->reviewer($role, $kelurahan);
            $permohonan->forceFill(['verifikasi_token' => 'legacy-token-without-publication'])
                ->saveQuietly();

            app(ApprovalStageService::class)->tolak(
                $reviewer,
                $permohonan,
                '  Dokumen tidak memenuhi ketentuan.  '
            );

            $rejected = $permohonan->fresh();
            $this->assertSame('ditolak', $rejected->status);
            $this->assertSame('selesai', $rejected->current_stage);
            $this->assertSame('Dokumen tidak memenuhi ketentuan.', $rejected->alasan_penolakan);
            $this->assertSame('Catatan revisi tetap.', $rejected->catatan_revisi);
            $this->assertNull($rejected->nomor_surat);
            $this->assertNull($rejected->verifikasi_token);
            $this->assertNull($rejected->selesai_oleh);
            $this->assertNull($rejected->selesai_at);
            $this->assertSame(0, $rejected->penerbitanSurats()->count());

            $audit = AuditLog::query()
                ->where('permohonan_id', $rejected->id)
                ->where('aksi', 'permohonan_ditolak')
                ->sole();
            $this->assertSame($reviewer->id, $audit->user_id);
            $this->assertSame($stage, $audit->stage);
            $this->assertSame('diajukan', $audit->status_sebelum);
            $this->assertSame('ditolak', $audit->status_sesudah);
            $this->assertSame('Dokumen tidak memenuhi ketentuan.', $audit->catatan);
            $this->assertNotNull($audit->created_at);
        }
    }

    public function test_reviewer_outside_active_stage_and_other_kelurahan_cannot_reject(): void
    {
        [$kelurahan, , $permohonan] = $this->createPermohonan();
        $wrongRole = $this->reviewer('lurah', $kelurahan);

        try {
            app(ApprovalStageService::class)->tolak($wrongRole, $permohonan, 'Alasan');
            $this->fail('Reviewer dari tahap lain seharusnya ditolak.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $otherKelurahan = Kelurahan::create(['nama' => 'Kelurahan Lain']);
        $outOfScopeReviewer = $this->reviewer('kasi_pemerintahan', $otherKelurahan);

        try {
            app(ApprovalStageService::class)->tolak($outOfScopeReviewer, $permohonan, 'Alasan');
            $this->fail('Reviewer dari kelurahan lain seharusnya ditolak.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $this->assertSame('diajukan', $permohonan->fresh()->status);
        $this->assertDatabaseMissing('audit_logs', [
            'permohonan_id' => $permohonan->id,
            'aksi' => 'permohonan_ditolak',
        ]);
    }

    public function test_rejection_requires_a_nonblank_reason(): void
    {
        [$kelurahan, , $permohonan] = $this->createPermohonan();
        $reviewer = $this->reviewer('kasi_pemerintahan', $kelurahan);

        try {
            app(ApprovalStageService::class)->tolak($reviewer, $permohonan, " \t ");
            $this->fail('Alasan kosong seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('alasan_penolakan', $exception->errors());
        }

        $this->assertSame('diajukan', $permohonan->fresh()->status);
    }

    public function test_rejection_is_denied_when_number_exists_even_without_publication(): void
    {
        [$kelurahan, , $permohonan] = $this->createPermohonan();
        $permohonan->forceFill(['nomor_surat' => '470/001/KMU/2026'])->saveQuietly();
        $reviewer = $this->reviewer('kasi_pemerintahan', $kelurahan);

        $this->expectException(ValidationException::class);
        app(ApprovalStageService::class)->tolak($reviewer, $permohonan, 'Alasan');
    }

    public function test_rejection_is_denied_when_revision_cleared_number_but_old_publication_remains(): void
    {
        [$kelurahan, , $permohonan] = $this->createPermohonan();
        $this->createPublication($permohonan);
        $permohonan->forceFill(['nomor_surat' => null])->saveQuietly();
        $reviewer = $this->reviewer('kasi_pemerintahan', $kelurahan);

        $this->assertNull($permohonan->fresh()->nomor_surat);
        $this->assertDatabaseHas('penerbitan_surats', ['permohonan_id' => $permohonan->id]);

        $this->expectException(ValidationException::class);
        app(ApprovalStageService::class)->tolak($reviewer, $permohonan, 'Alasan');
    }

    public function test_rejected_application_is_read_only_for_fo_and_denied_by_finalization_surfaces(): void
    {
        [$kelurahan, , $permohonan] = $this->createPermohonan();
        $reviewer = $this->reviewer('kasi_pemerintahan', $kelurahan);
        $fo = $this->fo($kelurahan);
        app(ApprovalStageService::class)->tolak($reviewer, $permohonan, 'Alasan final');

        $this->actingAs($fo)
            ->get(route('permohonan.preview', $permohonan))
            ->assertForbidden();

        $persyaratan = Persyaratan::create([
            'layanan_id' => $permohonan->layanan_id,
            'nama' => 'Surat Pernyataan',
            'wajib' => true,
            'butuh_ttd_warga' => true,
            'tipe_file' => 'pdf',
            'maks_size' => 2048,
        ]);
        $this->actingAs($fo)
            ->get(route('permohonan.statement.print', [$permohonan, $persyaratan]))
            ->assertForbidden();

        $this->actingAs($fo)
            ->get(route('kelurahan.pengajuan.revisi', $permohonan))
            ->assertForbidden();

        $this->actingAs($fo)
            ->patch(route('kelurahan.pengajuan.revisi.update', $permohonan))
            ->assertForbidden();

        $this->actingAs($fo)
            ->patch(route('workflow.submit', $permohonan))
            ->assertForbidden();

        $this->actingAs($fo)
            ->patch(route('workflow.finalize', $permohonan))
            ->assertForbidden();

        $this->actingAs($fo)
            ->post(route('kelurahan.pengajuan.arsip-surat.upload', $permohonan))
            ->assertForbidden();

        $this->actingAs($reviewer)
            ->patch(route('workflow.revisi', $permohonan), ['catatan_revisi' => 'Perbaiki'])
            ->assertForbidden();

        $this->actingAs($fo)
            ->get(route('kelurahan.pengajuan.ditolak', $permohonan))
            ->assertOk()
            ->assertSee('Ditolak')
            ->assertSee('Alasan final')
            ->assertDontSee('Perbaiki')
            ->assertDontSee('Kirim ulang');
    }

    public function test_rejected_detail_is_scoped_to_the_kelurahan_and_requires_rejected_status(): void
    {
        [$kelurahan, , $permohonan] = $this->createPermohonan();
        $fo = $this->fo($kelurahan);
        $permohonan->update([
            'status' => 'ditolak',
            'alasan_penolakan' => 'Alasan yang hanya boleh dilihat kelurahan pemilik.',
        ]);

        $otherKelurahan = Kelurahan::create(['nama' => 'Kelurahan Lain']);
        $otherFo = $this->fo($otherKelurahan);

        $this->actingAs($otherFo)
            ->get(route('kelurahan.pengajuan.ditolak', $permohonan))
            ->assertForbidden();

        $this->actingAs($fo)
            ->get(route('kelurahan.pengajuan.ditolak', $permohonan))
            ->assertOk()
            ->assertSee('Alasan yang hanya boleh dilihat kelurahan pemilik.');

        $permohonan->update(['status' => 'diajukan']);

        $this->actingAs($fo)
            ->get(route('kelurahan.pengajuan.ditolak', $permohonan))
            ->assertNotFound();
    }

    public function test_reviewer_rejection_route_validates_and_submits_to_workflow_service(): void
    {
        [$kelurahan, , $permohonan] = $this->createPermohonan();
        $reviewer = $this->reviewer('kasi_pemerintahan', $kelurahan);

        $this->actingAs($reviewer)
            ->get(route('workflow.show', $permohonan))
            ->assertOk()
            ->assertSee(route('workflow.reject', $permohonan))
            ->assertSee('name="alasan_penolakan"', false)
            ->assertSee('Tolak Permohonan');

        $this->actingAs($reviewer)
            ->patch(route('workflow.reject', $permohonan), ['alasan_penolakan' => '   '])
            ->assertSessionHasErrors('alasan_penolakan');

        $this->assertSame('diajukan', $permohonan->fresh()->status);

        $this->actingAs($reviewer)
            ->patch(route('workflow.reject', $permohonan), [
                'alasan_penolakan' => 'Alasan melalui route.',
            ])
            ->assertRedirect(route('workflow.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame('ditolak', $permohonan->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'permohonan_id' => $permohonan->id,
            'user_id' => $reviewer->id,
            'aksi' => 'permohonan_ditolak',
            'catatan' => 'Alasan melalui route.',
        ]);
    }

    public function test_rejected_application_is_excluded_from_completion_cards_and_can_be_filtered(): void
    {
        [$kelurahan, , $permohonan] = $this->createPermohonan();
        $reviewer = $this->reviewer('kasi_pemerintahan', $kelurahan);
        $fo = $this->fo($kelurahan);
        app(ApprovalStageService::class)->tolak($reviewer, $permohonan, 'Alasan dashboard');

        $this->actingAs($fo)
            ->get(route('kelurahan.index', ['status' => 'ditolak']))
            ->assertOk()
            ->assertSee('Ditolak')
            ->assertSee('Alasan dashboard')
            ->assertViewHas('stats', fn ($stats): bool => (int) $stats->disetujui === 0
                && (int) $stats->selesai === 0);

        $kecamatan = User::factory()->create([
            'role' => 'kecamatan',
            'is_active' => true,
        ]);

        $this->actingAs($kecamatan)
            ->get(route('dashboard', ['status' => 'ditolak']))
            ->assertOk()
            ->assertSee('Ditolak')
            ->assertViewHas('stats', fn ($stats): bool => (int) $stats->disetujui === 0
                && (int) $stats->selesai === 0)
            ->assertViewHas('permohonans', fn ($items): bool => $items->contains('id', $permohonan->id));
    }

    public function test_rejected_application_cannot_be_submitted_for_revocation(): void
    {
        [$kelurahan, , $permohonan] = $this->createPermohonan();
        $reviewer = $this->reviewer('kasi_pemerintahan', $kelurahan);
        $fo = $this->fo($kelurahan);
        app(ApprovalStageService::class)->tolak($reviewer, $permohonan, 'Alasan');
        $publication = $this->createPublication($permohonan);

        $this->actingAs($fo)
            ->post(route('kelurahan.pengajuan.pencabutan', $permohonan), [
                'alasan' => 'Tidak berlaku untuk permohonan ditolak.',
            ])
            ->assertForbidden();

        $this->assertSame('aktif', $publication->fresh()->status);

        $this->get(route('verifikasi.show', $publication->verification_token))
            ->assertNotFound();
    }
}

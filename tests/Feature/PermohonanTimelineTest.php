<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\DokumenPersyaratan;
use App\Models\Kelurahan;
use App\Models\Layanan;
use App\Models\Permohonan;
use App\Models\Persyaratan;
use App\Models\User;
use App\Services\PermohonanTimeline;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PermohonanTimelineTest extends TestCase
{
    use RefreshDatabase;

    private function kelurahan(string $name = 'Kelurahan Timeline'): Kelurahan
    {
        return Kelurahan::create(['nama' => $name]);
    }

    private function layanan(
        string $alurTte = 'tanpa_tte',
        ?Kelurahan $kelurahan = null
    ): Layanan {
        return Layanan::create([
            'nama' => 'Layanan Timeline ' . $alurTte . ' ' . uniqid(),
            'aktif' => true,
            'alur_tte' => $alurTte,
        ]);
    }

    private function permohonan(
        Layanan $layanan,
        ?Kelurahan $kelurahan = null,
        array $attributes = []
    ): Permohonan {
        return Permohonan::create(array_merge([
            'layanan_id' => $layanan->id,
            'kelurahan_id' => ($kelurahan ?? $this->kelurahan())->id,
            'nama_lengkap' => 'Warga Timeline',
            'tanggal_lahir' => '1990-01-01',
            'nik' => 'NIK-TIMELINE-' . uniqid(),
            'rt' => '01',
            'rw' => '02',
            'status' => 'diajukan',
            'current_stage' => 'fo_input',
        ], $attributes));
    }

    private function audit(
        Permohonan $permohonan,
        User $user,
        string $action,
        string $stage,
        string $note,
        \DateTimeInterface $at
    ): AuditLog {
        $audit = AuditLog::create([
            'permohonan_id' => $permohonan->id,
            'user_id' => $user->id,
            'aksi' => $action,
            'stage' => $stage,
            'status_sebelum' => $action === 'permohonan_ditolak' ? 'diajukan' : null,
            'status_sesudah' => $action === 'permohonan_ditolak' ? 'ditolak' : null,
            'catatan' => $note,
        ]);
        $audit->forceFill(['created_at' => $at, 'updated_at' => $at])->saveQuietly();

        return $audit;
    }

    public function test_timeline_contains_steps_for_each_tte_flow_and_only_required_citizen_signature(): void
    {
        $kelurahan = $this->kelurahan();
        $timeline = app(PermohonanTimeline::class);
        $expected = [
            'tanpa_tte' => [
                'Pengajuan FO',
                'Pemeriksaan Kasi Pemerintahan',
                'Selesai',
            ],
            'lurah_saja' => [
                'Pengajuan FO',
                'Pemeriksaan Kasi Pemerintahan',
                'Lurah (TTE)',
                'Finalisasi FO',
                'Selesai',
            ],
            'lurah_dan_camat' => [
                'Pengajuan FO',
                'TTD Warga',
                'Pemeriksaan Kasi Pemerintahan',
                'Lurah (TTE)',
                'Kasi Umum (teruskan)',
                'Sekcam (teruskan)',
                'Camat (TTE)',
                'Finalisasi FO',
                'Selesai',
            ],
        ];

        foreach ($expected as $flow => $labels) {
            $layanan = $this->layanan($flow, $kelurahan);
            if ($flow === 'lurah_dan_camat') {
                Persyaratan::create([
                    'layanan_id' => $layanan->id,
                    'nama' => 'Pernyataan bertanda tangan',
                    'wajib' => false,
                    'butuh_ttd_warga' => true,
                    'aktif' => true,
                ]);
            }

            $permohonan = $this->permohonan($layanan, $kelurahan);
            $this->assertSame(
                $labels,
                array_column($timeline->build($permohonan), 'label')
            );
        }
    }

    public function test_timeline_shows_revision_events_and_only_marks_approvals_newer_than_latest_revision_done(): void
    {
        $kelurahan = $this->kelurahan();
        $layanan = $this->layanan('lurah_dan_camat', $kelurahan);
        $reviewer = User::factory()->create([
            'role' => 'kasi_pemerintahan',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);
        $permohonan = $this->permohonan($layanan, $kelurahan, [
            'status' => 'revisi',
            'current_stage' => 'fo_input',
            'kasi_pemerintahan_oleh' => $reviewer->id,
            'kasi_pemerintahan_at' => now()->subDays(3),
        ]);
        $revisionAt = now()->subDay();
        $this->audit($permohonan, $reviewer, 'revisi_diminta', 'kasi_pemerintahan_review', 'Perbaiki dokumen.', $revisionAt);
        $resubmissionAt = now()->subHours(12);
        $this->audit($permohonan, $reviewer, 'kirim_ulang', 'kasi_pemerintahan_review', 'Pengajuan dikirim ulang.', $resubmissionAt);

        $timeline = app(PermohonanTimeline::class);
        $steps = $timeline->build($permohonan->fresh());
        $kasiStep = collect($steps)->firstWhere('key', 'kasi_pemerintahan_review');

        $this->assertSame('waiting', $kasiStep['state']);
        $this->assertContains('Revisi diminta', array_column($steps, 'label'));
        $this->assertContains('Perbaikan dikirim ulang', array_column($steps, 'label'));
        $this->assertSame('done', collect($steps)->firstWhere('key', 'fo_input')['state']);

        $permohonan->forceFill([
            'status' => 'diajukan',
            'current_stage' => 'lurah_review',
            'kasi_pemerintahan_at' => now()->subHours(6),
        ])->saveQuietly();
        $steps = $timeline->build($permohonan->fresh());
        $this->assertSame(
            'done',
            collect($steps)->firstWhere('key', 'kasi_pemerintahan_review')['state']
        );
    }

    public function test_rejected_timeline_is_a_red_terminal_event_not_a_completed_step(): void
    {
        $kelurahan = $this->kelurahan();
        $layanan = $this->layanan('lurah_saja', $kelurahan);
        $reviewer = User::factory()->create([
            'role' => 'lurah',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);
        $permohonan = $this->permohonan($layanan, $kelurahan, [
            'status' => 'ditolak',
            'current_stage' => 'selesai',
            'alasan_penolakan' => 'Berkas tidak sesuai.',
            'selesai_at' => now(),
        ]);
        $this->audit($permohonan, $reviewer, 'permohonan_ditolak', 'lurah_review', 'Berkas tidak sesuai.', now());

        $steps = app(PermohonanTimeline::class)->build($permohonan->fresh());
        $terminal = end($steps);

        $this->assertSame('rejected', $terminal['state']);
        $this->assertSame($reviewer->name, $terminal['actor']);
        $this->assertSame('Berkas tidak sesuai.', $terminal['details']);
        $this->assertSame('Lurah (TTE)', $terminal['stage']);
        $this->assertNotContains('Selesai', array_column($steps, 'label'));
        $this->assertNotContains('Lurah (TTE)', array_column($steps, 'label'));
    }

    public function test_reviewer_handled_filter_uses_role_column_and_kelurahan_scope(): void
    {
        $kelurahan = $this->kelurahan('Kelurahan Reviewer');
        $otherKelurahan = $this->kelurahan('Kelurahan Lain');
        $cases = [
            'kasi_pemerintahan' => 'kasi_pemerintahan_oleh',
            'lurah' => 'lurah_oleh',
            'kasi_umum' => 'kasi_umum_oleh',
            'sekcam' => 'sekcam_oleh',
            'camat' => 'camat_oleh',
        ];

        foreach ($cases as $role => $column) {
            $reviewer = User::factory()->create([
                'role' => $role,
                'kelurahan_id' => in_array($role, ['kasi_pemerintahan', 'lurah'], true)
                    ? $kelurahan->id
                    : null,
                'is_active' => true,
            ]);
            $layanan = $this->layanan('lurah_saja', $kelurahan);
            $target = $this->permohonan($layanan, $kelurahan, [
                'nama_lengkap' => 'Ditangani ' . $role,
                'status' => 'selesai',
                'current_stage' => 'selesai',
                $column => $reviewer->id,
            ]);
            $foreign = $this->permohonan($layanan, $otherKelurahan, [
                'nama_lengkap' => 'Lintas kelurahan ' . $role,
                'status' => 'selesai',
                'current_stage' => 'selesai',
                $column => $reviewer->id,
            ]);

            $response = $this->actingAs($reviewer)
                ->get(route('workflow.index', ['filter' => 'handled']));

            $response->assertOk()->assertSee($target->nama_lengkap);
            if (in_array($role, ['kasi_pemerintahan', 'lurah'], true)) {
                $response->assertDontSee($foreign->nama_lengkap);
            } else {
                $response->assertSee($foreign->nama_lengkap);
            }
        }
    }

    public function test_dashboard_tracker_list_does_not_issue_per_application_queries(): void
    {
        $kelurahan = $this->kelurahan();
        $layanan = $this->layanan('tanpa_tte', $kelurahan);
        $approver = User::factory()->create([
            'role' => 'kasi_pemerintahan',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);

        for ($index = 1; $index <= 25; $index++) {
            $this->permohonan($layanan, $kelurahan, [
                'nama_lengkap' => 'Pemohon ' . $index,
                'kasi_pemerintahan_oleh' => $approver->id,
                'kasi_pemerintahan_at' => now()->subDays($index),
                'current_stage' => 'selesai',
                'status' => 'selesai',
            ]);
        }

        $kecamatan = User::factory()->create([
            'role' => 'kecamatan',
            'is_active' => true,
        ]);
        $queryCount = 0;
        DB::listen(function (QueryExecuted $query) use (&$queryCount): void {
            $queryCount++;
        });

        $this->actingAs($kecamatan)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('25 data ditemukan.');

        $this->assertLessThanOrEqual(
            30,
            $queryCount,
            'Dashboard timeline list should eager-load relations rather than query per row.'
        );
    }

    public function test_fo_application_list_keeps_the_existing_kelurahan_scope(): void
    {
        $kelurahan = $this->kelurahan('Kelurahan FO');
        $otherKelurahan = $this->kelurahan('Kelurahan FO Lain');
        $fo = User::factory()->create([
            'role' => 'fo',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);
        $layanan = $this->layanan('tanpa_tte', $kelurahan);
        $own = $this->permohonan($layanan, $kelurahan, [
            'nama_lengkap' => 'Permohonan FO Sendiri',
        ]);
        $foreign = $this->permohonan($layanan, $otherKelurahan, [
            'nama_lengkap' => 'Permohonan Kelurahan Lain',
        ]);

        $this->actingAs($fo)
            ->get(route('kelurahan.index'))
            ->assertOk()
            ->assertSee($own->nama_lengkap)
            ->assertDontSee($foreign->nama_lengkap);

        $this->get(route('permohonan.preview', $foreign))->assertForbidden();
    }

    public function test_citizen_signature_step_uses_active_ttd_document_timestamp(): void
    {
        $kelurahan = $this->kelurahan();
        $layanan = $this->layanan('lurah_saja', $kelurahan);
        $requirement = Persyaratan::create([
            'layanan_id' => $layanan->id,
            'nama' => 'Pernyataan TTD',
            'wajib' => false,
            'butuh_ttd_warga' => true,
            'aktif' => true,
        ]);
        $permohonan = $this->permohonan($layanan, $kelurahan, [
            'current_stage' => 'kasi_pemerintahan_review',
        ]);
        $documentAt = now()->subHour();
        $document = DokumenPersyaratan::create([
            'permohonan_id' => $permohonan->id,
            'persyaratan_id' => $requirement->id,
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'file_path' => 'timeline/ttd-warga.pdf',
            'file_original_name' => 'ttd-warga.pdf',
            'jenis' => 'ttd_warga',
        ]);
        $document->forceFill([
            'created_at' => $documentAt,
            'updated_at' => $documentAt,
        ])->saveQuietly();

        $steps = app(PermohonanTimeline::class)->build($permohonan->fresh());
        $signature = collect($steps)->firstWhere('key', 'fo_ttd_warga');

        $this->assertSame('done', $signature['state']);
        $this->assertEquals($documentAt->timestamp, $signature['at']->timestamp);
    }

    public function test_fo_finalization_uses_archive_document_time_until_marked_complete(): void
    {
        $kelurahan = $this->kelurahan();
        $layanan = $this->layanan('lurah_saja', $kelurahan);
        $fo = User::factory()->create([
            'role' => 'fo',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);
        $requirement = Persyaratan::create([
            'layanan_id' => $layanan->id,
            'nama' => 'Arsip surat',
            'wajib' => false,
            'aktif' => true,
        ]);
        $permohonan = $this->permohonan($layanan, $kelurahan, [
            'current_stage' => 'fo_finalisasi',
        ]);
        $archiveAt = now()->subMinutes(20);
        $archive = DokumenPersyaratan::create([
            'permohonan_id' => $permohonan->id,
            'persyaratan_id' => $requirement->id,
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'file_path' => 'timeline/arsip-surat.pdf',
            'file_original_name' => 'arsip-surat.pdf',
            'jenis' => 'arsip_surat',
        ]);
        $archive->forceFill([
            'created_at' => $archiveAt,
            'updated_at' => $archiveAt,
        ])->saveQuietly();
        $this->audit($permohonan, $fo, 'arsip_surat_diunggah', 'fo_finalisasi', 'Arsip diunggah.', $archiveAt)
            ->forceFill(['dokumen_persyaratan_id' => $archive->id])
            ->saveQuietly();

        $finalization = collect(app(PermohonanTimeline::class)->build($permohonan->fresh()))
            ->firstWhere('key', 'fo_finalisasi');

        $this->assertSame('current', $finalization['state']);
        $this->assertSame($fo->name, $finalization['actor']);
        $this->assertEquals($archiveAt->timestamp, $finalization['at']->timestamp);
        $this->assertStringContainsString('Arsip diunggah', $finalization['details']);
    }
}

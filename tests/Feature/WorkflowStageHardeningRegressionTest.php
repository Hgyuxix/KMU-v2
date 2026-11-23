<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\DocumentReview;
use App\Models\DokumenPersyaratan;
use App\Models\Kelurahan;
use App\Models\Layanan;
use App\Models\Permohonan;
use App\Models\Persyaratan;
use App\Models\TemplateSurat;
use App\Models\User;
use App\Services\NikEncryptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class WorkflowStageHardeningRegressionTest extends TestCase
{
    use RefreshDatabase;

    private string $temporaryStorageRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->temporaryStorageRoot = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'kmu-workflow-regression-'
            . Str::uuid();

        Storage::set('local', Storage::build([
            'driver' => 'local',
            'root' => $this->temporaryStorageRoot,
        ]));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        if (isset($this->temporaryStorageRoot) && File::isDirectory($this->temporaryStorageRoot)) {
            File::deleteDirectory($this->temporaryStorageRoot);
        }

        parent::tearDown();
    }

    public function test_reviewer_queue_returns_the_expected_view_and_scoped_queue(): void
    {
        $kelurahanA = Kelurahan::create(['nama' => 'Kelurahan A']);
        $kelurahanB = Kelurahan::create(['nama' => 'Kelurahan B']);
        $reviewer = User::factory()->create([
            'role' => 'kasi_pemerintahan',
            'kelurahan_id' => $kelurahanA->id,
            'is_active' => true,
        ]);
        $layanan = Layanan::create([
            'nama' => 'Layanan Antrean',
            'aktif' => true,
            'alur_tte' => 'lurah_saja',
        ]);
        $queued = $this->createPermohonan($layanan, $kelurahanA, 'kasi_pemerintahan_review');
        $outOfScope = $this->createPermohonan($layanan, $kelurahanB, 'kasi_pemerintahan_review');

        $this->actingAs($reviewer)
            ->get(route('workflow.index'))
            ->assertOk()
            ->assertViewIs('workflow.index')
            ->assertViewHas('permohonans', function ($permohonans) use ($queued, $outOfScope): bool {
                return $permohonans->pluck('id')->all() === [$queued->id]
                    && !$permohonans->contains('id', $outOfScope->id);
            })
            ->assertViewHas('monitoring', null);
    }

    public function test_lurah_queue_keeps_the_no_tte_monitoring_list(): void
    {
        $kelurahanA = Kelurahan::create(['nama' => 'Kelurahan A']);
        $kelurahanB = Kelurahan::create(['nama' => 'Kelurahan B']);
        $lurah = User::factory()->create([
            'role' => 'lurah',
            'kelurahan_id' => $kelurahanA->id,
            'is_active' => true,
        ]);
        $noTte = Layanan::create([
            'nama' => 'Layanan Tanpa TTE',
            'aktif' => true,
            'alur_tte' => 'tanpa_tte',
        ]);
        $otherService = Layanan::create([
            'nama' => 'Layanan Lurah',
            'aktif' => true,
            'alur_tte' => 'lurah_saja',
        ]);

        $queueItem = $this->createPermohonan($otherService, $kelurahanA, 'lurah_review');
        $monitoringItem = $this->createPermohonan($noTte, $kelurahanA, 'selesai', 'selesai');
        $outOfScope = $this->createPermohonan($noTte, $kelurahanB, 'selesai', 'selesai');

        $this->actingAs($lurah)
            ->get(route('workflow.index'))
            ->assertOk()
            ->assertViewIs('workflow.index')
            ->assertViewHas('permohonans', fn ($items): bool => $items->contains('id', $queueItem->id))
            ->assertViewHas('monitoring', function ($items) use ($monitoringItem, $outOfScope): bool {
                return $items->pluck('id')->all() === [$monitoringItem->id]
                    && !$items->contains('id', $outOfScope->id);
            });
    }

    public function test_scoped_kecamatan_reviewer_cannot_preview_another_kelurahan(): void
    {
        $kelurahanA = Kelurahan::create(['nama' => 'Kelurahan A']);
        $kelurahanB = Kelurahan::create(['nama' => 'Kelurahan B']);
        $reviewer = User::factory()->create([
            'role' => 'sekcam',
            'kelurahan_id' => $kelurahanA->id,
            'is_active' => true,
        ]);
        $layanan = Layanan::create([
            'nama' => 'Layanan Preview',
            'aktif' => true,
            'alur_tte' => 'lurah_dan_camat',
        ]);
        $permohonan = $this->createPermohonan(
            $layanan,
            $kelurahanB,
            'sekcam_review'
        );

        $this->actingAs($reviewer)
            ->get(route('permohonan.preview', $permohonan))
            ->assertForbidden();
    }

    public function test_workflow_data_panel_shows_citizen_and_configured_service_fields(): void
    {
        $kelurahan = Kelurahan::create(['nama' => 'Kelurahan Panel']);
        $reviewer = User::factory()->create([
            'role' => 'kasi_pemerintahan',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);
        $cases = [
            [
                3,
                'Surat Keterangan Domisili',
                ['alamat_domisili' => 'Jalan Domisili 1', 'keperluan' => 'Administrasi'],
                ['Alamat Domisili', 'Jalan Domisili 1', 'Keperluan'],
            ],
            [
                10,
                'Surat Pernyataan Beda Nama',
                ['alamat' => 'Jalan Pemohon 2', 'nama_kk' => 'Nama pada KK', 'nama_lain' => 'Nama pembanding'],
                ['Data Pemohon (tambahan)', 'Alamat Pemohon', 'Dokumen KK', 'Nama sesuai KK', 'Nama pada Dokumen Pembanding Lain'],
            ],
            [
                14,
                'Surat Keterangan Ahli Waris',
                [
                    'nama_almarhum' => 'Almarhum Uji',
                    'jenis_kelamin_almarhum' => 'Laki-laki',
                    'tanggal_meninggal' => '2020-03-04',
                    'ahli_waris' => [
                        [
                            'nama' => 'Ahli Satu',
                            'jenis_kelamin' => 'Laki-laki',
                            'alamat' => 'Alamat Ahli',
                            'hubungan' => 'Anak Kandung',
                        ],
                        [
                            'nama' => 'Ahli Dua',
                            'jenis_kelamin' => 'Perempuan',
                            'alamat' => 'Alamat Ahli Dua',
                            'hubungan' => 'Istri',
                        ],
                    ],
                ],
                ['Data Almarhum / Almarhumah', 'Nama Almarhum / Almarhumah', 'Laki-laki', '04-03-2020', 'Data Ahli Waris', 'Hubungan dengan Almarhum / Almarhumah'],
            ],
        ];

        foreach ($cases as [$serviceId, $serviceName, $dataSurat, $expectedText]) {
            $layanan = Layanan::forceCreate([
                'id' => $serviceId,
                'nama' => $serviceName,
                'aktif' => true,
                'alur_tte' => 'lurah_saja',
            ]);
            $permohonan = $this->createPermohonan(
                $layanan,
                $kelurahan,
                'kasi_pemerintahan_review'
            );
            $permohonan->update([
                'nik' => app(NikEncryptionService::class)->encrypt('3371010101800001'),
                'no_kk' => '3371010101800002',
                'data_surat' => $dataSurat,
            ]);

            $response = $this->actingAs($reviewer)
                ->get(route('workflow.show', $permohonan))
                ->assertOk()
                ->assertSee('Data yang Diajukan')
                ->assertSee('NIK')
                ->assertSee('3371010101800001')
                ->assertSee('Nomor KK')
                ->assertSee('3371010101800002');

            foreach ($expectedText as $text) {
                $response->assertSee($text);
            }

            if ($serviceId === 14) {
                $response->assertSee('<table class="workflow-data-table">', false)
                    ->assertSee('Jumlah KTP yang dibutuhkan: 2')
                    ->assertSee('Ahli Satu')
                    ->assertSee('Anak Kandung');
            }
        }
    }

    public function test_workflow_data_panel_escapes_values_and_handles_empty_and_legacy_data(): void
    {
        $kelurahan = Kelurahan::create(['nama' => 'Kelurahan Panel Legacy']);
        $reviewer = User::factory()->create([
            'role' => 'kasi_pemerintahan',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);
        $layanan = Layanan::forceCreate([
            'id' => 3,
            'nama' => 'Surat Keterangan Domisili',
            'aktif' => true,
            'alur_tte' => 'lurah_saja',
        ]);
        $permohonan = $this->createPermohonan(
            $layanan,
            $kelurahan,
            'kasi_pemerintahan_review'
        );
        $permohonan->update([
            'nik' => app(NikEncryptionService::class)->encrypt('3371010101800001'),
            'data_surat' => [
                'alamat_domisili' => '<script>alert("x")</script>',
                'field_lama' => 'Nilai lama',
            ],
        ]);

        $this->actingAs($reviewer)
            ->get(route('workflow.show', $permohonan))
            ->assertOk()
            ->assertSee('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert("x")</script>', false)
            ->assertSee('Lainnya')
            ->assertSee('Field Lama')
            ->assertSee('Nilai lama');

        $permohonan->update(['data_surat' => null]);
        $this->actingAs($reviewer)
            ->get(route('workflow.show', $permohonan))
            ->assertOk()
            ->assertSee('Data yang Diajukan')
            ->assertDontSee('Lainnya');

        $layananAhliWaris = Layanan::forceCreate([
            'id' => 14,
            'nama' => 'Surat Keterangan Ahli Waris',
            'aktif' => true,
            'alur_tte' => 'lurah_saja',
        ]);
        $legacyPermohonan = $this->createPermohonan(
            $layananAhliWaris,
            $kelurahan,
            'kasi_pemerintahan_review'
        );
        $legacyPermohonan->update([
            'nik' => app(NikEncryptionService::class)->encrypt('3371010101800001'),
            'data_surat' => [
                'ahli_waris' => 'Ahli Lama | P | Jalan Lama | Istri',
                'field_lama' => 'Data historis',
            ],
        ]);

        $this->actingAs($reviewer)
            ->get(route('workflow.show', $legacyPermohonan))
            ->assertOk()
            ->assertSee('Ahli Lama')
            ->assertSee('Jalan Lama')
            ->assertSee('Jumlah KTP yang dibutuhkan: 1')
            ->assertSee('Data historis');
    }

    public function test_out_of_scope_reviewer_cannot_open_workflow_data_panel(): void
    {
        $kelurahanA = Kelurahan::create(['nama' => 'Kelurahan Scope A']);
        $kelurahanB = Kelurahan::create(['nama' => 'Kelurahan Scope B']);
        $reviewer = User::factory()->create([
            'role' => 'kasi_pemerintahan',
            'kelurahan_id' => $kelurahanA->id,
            'is_active' => true,
        ]);
        $layanan = Layanan::create([
            'nama' => 'Layanan Scope',
            'aktif' => true,
            'alur_tte' => 'lurah_saja',
        ]);
        $permohonan = $this->createPermohonan(
            $layanan,
            $kelurahanB,
            'kasi_pemerintahan_review'
        );

        $this->actingAs($reviewer)
            ->get(route('workflow.show', $permohonan))
            ->assertForbidden();
    }

    public function test_document_review_json_and_reloaded_page_show_the_latest_reviewer_and_time(): void
    {
        $kelurahan = Kelurahan::create(['nama' => 'Kelurahan Metadata Review']);
        $reviewer = User::factory()->create([
            'name' => 'Reviewer Metadata',
            'role' => 'kasi_pemerintahan',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);
        $layanan = Layanan::create([
            'nama' => 'Layanan Metadata Review',
            'aktif' => true,
            'alur_tte' => 'lurah_saja',
        ]);
        $persyaratan = Persyaratan::create([
            'layanan_id' => $layanan->id,
            'nama' => 'Identitas Metadata',
            'wajib' => true,
            'tipe_file' => 'pdf',
            'maks_size' => 2048,
        ]);
        $permohonan = $this->createPermohonan(
            $layanan,
            $kelurahan,
            'kasi_pemerintahan_review'
        );
        $permohonan->update([
            'nik' => app(NikEncryptionService::class)->encrypt('3371010101800001'),
        ]);
        $document = DokumenPersyaratan::create([
            'permohonan_id' => $permohonan->id,
            'persyaratan_id' => $persyaratan->id,
            'uuid' => (string) Str::uuid(),
            'file_path' => 'dokumen/test/metadata-review.pdf',
            'file_original_name' => 'metadata-review.pdf',
        ]);

        Carbon::setTestNow('2026-11-02 14:30:00');
        $firstReviewedAt = now(config('app.timezone'))->translatedFormat('d F Y H:i');
        $this->actingAs($reviewer)
            ->patchJson(route('workflow.document.status', $document->uuid), [
                'status' => 'sesuai',
            ])
            ->assertOk()
            ->assertJson([
                'status' => 'sesuai',
                'reviewer_name' => $reviewer->name,
                'reviewed_at' => $firstReviewedAt,
            ]);

        Carbon::setTestNow('2026-11-02 14:35:00');
        $latestReviewedAt = now(config('app.timezone'))->translatedFormat('d F Y H:i');
        $this->actingAs($reviewer)
            ->patchJson(route('workflow.document.status', $document->uuid), [
                'status' => 'tidak_sesuai',
            ])
            ->assertOk()
            ->assertJson([
                'status' => 'tidak_sesuai',
                'reviewer_name' => $reviewer->name,
                'reviewed_at' => $latestReviewedAt,
            ]);

        $this->actingAs($reviewer)
            ->get(route('workflow.show', $permohonan))
            ->assertOk()
            ->assertSee('Tidak sesuai')
            ->assertSee($reviewer->name)
            ->assertSee($latestReviewedAt)
            ->assertDontSee('Belum ditinjau')
            ->assertDontSee('Belum ada waktu pemeriksaan');
    }

    public function test_reviewer_outside_kelurahan_scope_cannot_update_document_review(): void
    {
        $kelurahanA = Kelurahan::create(['nama' => 'Kelurahan Metadata Scope A']);
        $kelurahanB = Kelurahan::create(['nama' => 'Kelurahan Metadata Scope B']);
        $reviewer = User::factory()->create([
            'role' => 'kasi_pemerintahan',
            'kelurahan_id' => $kelurahanA->id,
            'is_active' => true,
        ]);
        $layanan = Layanan::create([
            'nama' => 'Layanan Metadata Scope',
            'aktif' => true,
            'alur_tte' => 'lurah_saja',
        ]);
        $persyaratan = Persyaratan::create([
            'layanan_id' => $layanan->id,
            'nama' => 'Identitas Scope',
            'wajib' => true,
            'tipe_file' => 'pdf',
            'maks_size' => 2048,
        ]);
        $permohonan = $this->createPermohonan(
            $layanan,
            $kelurahanB,
            'kasi_pemerintahan_review'
        );
        $document = DokumenPersyaratan::create([
            'permohonan_id' => $permohonan->id,
            'persyaratan_id' => $persyaratan->id,
            'uuid' => (string) Str::uuid(),
            'file_path' => 'dokumen/test/metadata-scope.pdf',
            'file_original_name' => 'metadata-scope.pdf',
        ]);

        $this->actingAs($reviewer)
            ->patchJson(route('workflow.document.status', $document->uuid), [
                'status' => 'sesuai',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('document_reviews', [
            'dokumen_persyaratan_id' => $document->id,
            'stage' => 'kasi_pemerintahan_review',
        ]);
    }

    public function test_lurah_and_camat_can_approve_without_current_stage_document_reviews(): void
    {
        foreach ([
            [
                'role' => 'lurah',
                'stage' => 'lurah_review',
                'alur_tte' => 'lurah_saja',
                'next_stage' => 'fo_finalisasi',
                'kelurahan_id' => true,
            ],
            [
                'role' => 'camat',
                'stage' => 'camat_review',
                'alur_tte' => 'lurah_dan_camat',
                'next_stage' => 'fo_finalisasi',
                'kelurahan_id' => false,
            ],
        ] as $case) {
            $kelurahan = Kelurahan::create(['nama' => 'Kelurahan ' . $case['role']]);
            $reviewer = User::factory()->create([
                'role' => $case['role'],
                'kelurahan_id' => $case['kelurahan_id'] ? $kelurahan->id : null,
                'is_active' => true,
            ]);
            $layanan = Layanan::create([
                'nama' => 'Layanan ' . $case['role'],
                'aktif' => true,
                'alur_tte' => $case['alur_tte'],
            ]);
            $persyaratan = Persyaratan::create([
                'layanan_id' => $layanan->id,
                'nama' => 'Identitas Warga',
                'wajib' => true,
                'tipe_file' => 'pdf',
                'maks_size' => 2048,
            ]);
            $permohonan = $this->createPermohonan(
                $layanan,
                $kelurahan,
                $case['stage']
            );
            $document = DokumenPersyaratan::create([
                'permohonan_id' => $permohonan->id,
                'persyaratan_id' => $persyaratan->id,
                'uuid' => (string) Str::uuid(),
                'file_path' => 'dokumen/test/' . $case['role'] . '.pdf',
                'file_original_name' => $case['role'] . '.pdf',
            ]);

            $this->actingAs($reviewer)
                ->patch(route('workflow.approve', $permohonan))
                ->assertRedirect(route('workflow.index'))
                ->assertSessionHasNoErrors();

            $this->assertSame(
                $case['next_stage'],
                $permohonan->fresh()->current_stage
            );
            $this->assertNotEmpty($permohonan->fresh()->nomor_surat);
            $this->assertDatabaseMissing('document_reviews', [
                'dokumen_persyaratan_id' => $document->id,
                'stage' => $case['stage'],
            ]);
        }
    }

    public function test_kasi_umum_and_sekcam_can_continue_without_document_reviews(): void
    {
        foreach ([
            [
                'role' => 'kasi_umum',
                'stage' => 'kasi_umum_review',
                'next_stage' => 'sekcam_review',
                'audit_note' => 'Tahap berpindah dari Pemeriksaan Kasi Umum ke Pemeriksaan Sekcam.',
            ],
            [
                'role' => 'sekcam',
                'stage' => 'sekcam_review',
                'next_stage' => 'camat_review',
                'audit_note' => 'Tahap berpindah dari Pemeriksaan Sekcam ke Persetujuan Camat.',
            ],
        ] as $case) {
            $kelurahan = Kelurahan::create(['nama' => 'Kelurahan ' . $case['role']]);
            $reviewer = User::factory()->create([
                'role' => $case['role'],
                'kelurahan_id' => null,
                'is_active' => true,
            ]);
            $layanan = Layanan::create([
                'nama' => 'Layanan ' . $case['role'],
                'aktif' => true,
                'alur_tte' => 'lurah_dan_camat',
            ]);
            $persyaratan = Persyaratan::create([
                'layanan_id' => $layanan->id,
                'nama' => 'Identitas Warga',
                'wajib' => true,
                'tipe_file' => 'pdf',
                'maks_size' => 2048,
            ]);
            $permohonan = $this->createPermohonan(
                $layanan,
                $kelurahan,
                $case['stage']
            );
            $document = DokumenPersyaratan::create([
                'permohonan_id' => $permohonan->id,
                'persyaratan_id' => $persyaratan->id,
                'uuid' => (string) Str::uuid(),
                'file_path' => 'dokumen/test/' . $case['role'] . '.pdf',
                'file_original_name' => $case['role'] . '.pdf',
            ]);

            $this->actingAs($reviewer)
                ->get(route('workflow.show', $permohonan))
                ->assertOk()
                ->assertDontSee('id="decision-actions"', false)
                ->assertSee($case['role'] . '.pdf')
                ->assertSee('Pemeriksaan per dokumen dilakukan oleh Kasi Pemerintahan.');

            $this->actingAs($reviewer)
                ->patch(route('workflow.approve', $permohonan))
                ->assertRedirect(route('workflow.index'))
                ->assertSessionHasNoErrors();

            $this->assertSame($case['next_stage'], $permohonan->fresh()->current_stage);
            $this->assertDatabaseMissing('document_reviews', [
                'dokumen_persyaratan_id' => $document->id,
                'stage' => $case['stage'],
            ]);
            $this->assertDatabaseHas('audit_logs', [
                'permohonan_id' => $permohonan->id,
                'user_id' => $reviewer->id,
                'aksi' => 'tahap_diperbarui',
                'status_sebelum' => 'diajukan',
                'status_sesudah' => 'diajukan',
                'catatan' => $case['audit_note'],
            ]);
        }
    }

    public function test_only_kasi_pemerintahan_can_update_document_status(): void
    {
        foreach ([
            ['role' => 'lurah', 'stage' => 'lurah_review', 'kelurahan_id' => true],
            ['role' => 'kasi_umum', 'stage' => 'kasi_umum_review', 'kelurahan_id' => false],
            ['role' => 'sekcam', 'stage' => 'sekcam_review', 'kelurahan_id' => false],
            ['role' => 'camat', 'stage' => 'camat_review', 'kelurahan_id' => false],
            [
                'role' => 'kasi_pemerintahan',
                'stage' => 'kasi_umum_review',
                'kelurahan_id' => true,
            ],
        ] as $case) {
            $kelurahan = Kelurahan::create(['nama' => 'Kelurahan Status ' . $case['role']]);
            $reviewer = User::factory()->create([
                'role' => $case['role'],
                'kelurahan_id' => $case['kelurahan_id'] ? $kelurahan->id : null,
                'is_active' => true,
            ]);
            $kasi = User::factory()->create([
                'role' => 'kasi_pemerintahan',
                'kelurahan_id' => $kelurahan->id,
                'is_active' => true,
            ]);
            $layanan = Layanan::create([
                'nama' => 'Layanan Status ' . $case['role'],
                'aktif' => true,
                'alur_tte' => 'lurah_dan_camat',
            ]);
            $persyaratan = Persyaratan::create([
                'layanan_id' => $layanan->id,
                'nama' => 'Dokumen Status',
                'wajib' => true,
                'tipe_file' => 'pdf',
                'maks_size' => 2048,
            ]);
            $permohonan = $this->createPermohonan(
                $layanan,
                $kelurahan,
                $case['stage']
            );
            $document = DokumenPersyaratan::create([
                'permohonan_id' => $permohonan->id,
                'persyaratan_id' => $persyaratan->id,
                'uuid' => (string) Str::uuid(),
                'file_path' => 'dokumen/test/status-' . $case['role'] . '.pdf',
                'file_original_name' => 'status.pdf',
            ]);
            $kasiReview = $document->documentReviews()->create([
                'stage' => 'kasi_pemerintahan_review',
                'status' => 'sesuai',
                'reviewed_by' => $kasi->id,
                'reviewed_at' => now(),
            ]);

            $this->actingAs($reviewer)
                ->patchJson(route('workflow.document.status', $document->uuid), [
                    'status' => 'tidak_sesuai',
                ])
                ->assertForbidden();

            $this->assertDatabaseHas('document_reviews', [
                'id' => $kasiReview->id,
                'dokumen_persyaratan_id' => $document->id,
                'stage' => 'kasi_pemerintahan_review',
                'status' => 'sesuai',
                'reviewed_by' => $kasi->id,
            ]);
            $this->assertEquals(
                $kasiReview->reviewed_at,
                DocumentReview::findOrFail($kasiReview->id)->reviewed_at
            );
            $this->assertDatabaseMissing('document_reviews', [
                'dokumen_persyaratan_id' => $document->id,
                'stage' => $case['stage'],
            ]);
            $this->assertDatabaseMissing('audit_logs', [
                'dokumen_persyaratan_id' => $document->id,
                'aksi' => 'dokumen_status_diubah',
                'user_id' => $reviewer->id,
            ]);
        }
    }

    public function test_kasi_pemerintahan_can_update_document_status_and_record_audit(): void
    {
        $kelurahan = Kelurahan::create(['nama' => 'Kelurahan Kasi Status']);
        $kasi = User::factory()->create([
            'role' => 'kasi_pemerintahan',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);
        $layanan = Layanan::create([
            'nama' => 'Layanan Kasi Status',
            'aktif' => true,
            'alur_tte' => 'lurah_saja',
        ]);
        $persyaratan = Persyaratan::create([
            'layanan_id' => $layanan->id,
            'nama' => 'Dokumen Kasi',
            'wajib' => true,
            'tipe_file' => 'pdf',
            'maks_size' => 2048,
        ]);
        $permohonan = $this->createPermohonan(
            $layanan,
            $kelurahan,
            'kasi_pemerintahan_review'
        );
        $document = DokumenPersyaratan::create([
            'permohonan_id' => $permohonan->id,
            'persyaratan_id' => $persyaratan->id,
            'uuid' => (string) Str::uuid(),
            'file_path' => 'dokumen/test/kasi-status.pdf',
            'file_original_name' => 'kasi-status.pdf',
        ]);

        $this->actingAs($kasi)
            ->patchJson(route('workflow.document.status', $document->uuid), [
                'status' => 'sesuai',
            ])
            ->assertOk()
            ->assertJson(['status' => 'sesuai']);

        $this->assertDatabaseHas('document_reviews', [
            'dokumen_persyaratan_id' => $document->id,
            'stage' => 'kasi_pemerintahan_review',
            'status' => 'sesuai',
            'reviewed_by' => $kasi->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'permohonan_id' => $permohonan->id,
            'dokumen_persyaratan_id' => $document->id,
            'user_id' => $kasi->id,
            'aksi' => 'dokumen_status_diubah',
            'status_sebelum' => 'belum_dicek',
            'status_sesudah' => 'sesuai',
            'stage' => 'kasi_pemerintahan_review',
        ]);
    }

    public function test_tte_workflow_shows_previous_stage_verification_summary_and_preview_link(): void
    {
        foreach ([
            [
                'role' => 'lurah',
                'stage' => 'lurah_review',
                'previous_role' => 'kasi_pemerintahan',
                'previous_stage' => 'kasi_pemerintahan_review',
                'previous_prefix' => 'kasi_pemerintahan',
                'previous_label' => 'Kasi Pemerintahan',
                'alur_tte' => 'lurah_saja',
            ],
            [
                'role' => 'camat',
                'stage' => 'camat_review',
                'previous_role' => 'sekcam',
                'previous_stage' => 'sekcam_review',
                'previous_prefix' => 'sekcam',
                'previous_label' => 'Sekcam',
                'alur_tte' => 'lurah_dan_camat',
            ],
        ] as $case) {
            $kelurahan = Kelurahan::create(['nama' => 'Kelurahan Ringkasan ' . $case['role']]);
            $reviewer = User::factory()->create([
                'role' => $case['role'],
                'kelurahan_id' => $case['role'] === 'lurah' ? $kelurahan->id : null,
                'is_active' => true,
            ]);
            $previousReviewer = User::factory()->create([
                'name' => 'Pemeriksa ' . $case['previous_label'],
                'role' => $case['previous_role'],
                'kelurahan_id' => $kelurahan->id,
                'is_active' => true,
            ]);
            $layanan = Layanan::create([
                'nama' => 'Layanan Ringkasan ' . $case['role'],
                'aktif' => true,
                'alur_tte' => $case['alur_tte'],
            ]);
            TemplateSurat::create([
                'layanan_id' => $layanan->id,
                'judul' => 'Template Ringkasan',
                'isi_template' => 'Surat untuk {{ nama_lengkap }}',
                'aktif' => true,
            ]);
            $persyaratan = Persyaratan::create([
                'layanan_id' => $layanan->id,
                'nama' => 'Identitas Warga',
                'wajib' => true,
                'tipe_file' => 'pdf',
                'maks_size' => 2048,
            ]);
            $permohonan = $this->createPermohonan(
                $layanan,
                $kelurahan,
                $case['stage']
            );
            $permohonan->update([
                'nik' => app(NikEncryptionService::class)->encrypt('3371010101800001'),
                $case['previous_prefix'] . '_oleh' => $previousReviewer->id,
                $case['previous_prefix'] . '_at' => now()->setTime(10, 11),
            ]);

            foreach (['sesuai', 'tidak_sesuai'] as $index => $status) {
                $document = DokumenPersyaratan::create([
                    'permohonan_id' => $permohonan->id,
                    'persyaratan_id' => $persyaratan->id,
                    'uuid' => (string) Str::uuid(),
                    'file_path' => 'dokumen/test/' . $case['role'] . '-' . $index . '.pdf',
                    'file_original_name' => $case['role'] . '-' . $index . '.pdf',
                ]);
                $document->documentReviews()->create([
                    'stage' => $case['previous_stage'],
                    'status' => $status,
                    'reviewed_by' => $previousReviewer->id,
                    'reviewed_at' => now()->setTime(10, 11),
                ]);
            }

            $previewRoute = route('permohonan.preview', $permohonan);
            $this->actingAs($reviewer)
                ->get(route('workflow.show', $permohonan))
                ->assertOk()
                ->assertSee('Ringkasan Verifikasi')
                ->assertSee('Pemeriksa ' . $case['previous_label'])
                ->assertSee($case['previous_label'])
                ->assertSee('10:11')
                ->assertSee('1 dari 2 dokumen dinyatakan sesuai')
                ->assertDontSee('id="decision-actions"', false)
                ->assertSee('Kembalikan untuk revisi')
                ->assertSee($previewRoute, false);

            $this->actingAs($reviewer)
                ->get($previewRoute)
                ->assertOk()
                ->assertViewIs('permohonan.preview');
        }
    }

    public function test_authorized_workflow_reviewer_can_preview_same_kelurahan(): void
    {
        $kelurahan = Kelurahan::create(['nama' => 'Kelurahan Reviewer']);
        $reviewer = User::factory()->create([
            'role' => 'sekcam',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);
        $layanan = Layanan::create([
            'nama' => 'Layanan Preview',
            'aktif' => true,
            'alur_tte' => 'lurah_dan_camat',
        ]);
        TemplateSurat::create([
            'layanan_id' => $layanan->id,
            'judul' => 'Template Preview',
            'isi_template' => 'Surat untuk {{ nama_lengkap }}',
            'aktif' => true,
        ]);
        $permohonan = $this->createPermohonan(
            $layanan,
            $kelurahan,
            'sekcam_review'
        );
        $permohonan->update([
            'nik' => app(NikEncryptionService::class)->encrypt('3371010101800001'),
        ]);

        $this->actingAs($reviewer)
            ->get(route('permohonan.preview', $permohonan))
            ->assertOk()
            ->assertViewIs('permohonan.preview');
    }

    public function test_fo_can_print_finalization_letter_without_draft_banner_and_other_kelurahan_is_forbidden(): void
    {
        $kelurahan = Kelurahan::create(['nama' => 'Kelurahan Cetak']);
        $otherKelurahan = Kelurahan::create(['nama' => 'Kelurahan Lain']);
        $fo = User::factory()->create([
            'role' => 'fo',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);
        $otherFo = User::factory()->create([
            'role' => 'fo',
            'kelurahan_id' => $otherKelurahan->id,
            'is_active' => true,
        ]);
        $layanan = Layanan::create([
            'nama' => 'Layanan Finalisasi',
            'aktif' => true,
            'alur_tte' => 'lurah_saja',
        ]);
        TemplateSurat::create([
            'layanan_id' => $layanan->id,
            'judul' => 'Surat Finalisasi',
            'isi_template' => 'Surat untuk {{ nama_lengkap }}',
            'aktif' => true,
        ]);
        $permohonan = $this->createPermohonan(
            $layanan,
            $kelurahan,
            'fo_finalisasi'
        );
        $permohonan->update([
            'nomor_surat' => '470/0001/KMU/2026',
            'nik' => app(NikEncryptionService::class)->encrypt('3371010101800001'),
        ]);

        $this->assertSame('testing', app()->environment());

        $this->assertTrue(
            app()->runningInConsole(),
            'Aplikasi tidak mendeteksi proses CLI.'
        );

        $this->assertTrue(
            app()->runningUnitTests(),
            'Laravel tidak mendeteksi proses sebagai unit test.'
        );

        $this->actingAs($fo)
            ->get(route('permohonan.preview', $permohonan))
            ->assertOk()
            ->assertSee('Cetak Surat')
            ->assertDontSee('DRAFT: surat ini belum ditandatangani');

        $otherRequest = $this->actingAs($otherFo)
            ->get(route('permohonan.preview', $permohonan));
        $otherRequest->assertForbidden();
    }

    public function test_verification_shows_only_permitted_finalization_summary(): void
    {
        $kelurahan = Kelurahan::create(['nama' => 'Kelurahan Verifikasi']);
        $layanan = Layanan::create([
            'nama' => 'Layanan Verifikasi',
            'aktif' => true,
            'alur_tte' => 'lurah_saja',
        ]);
        $permohonan = $this->createPermohonan(
            $layanan,
            $kelurahan,
            'fo_finalisasi'
        );
        $permohonan->update([
            'nomor_surat' => '470/0022/KMU/2026',
            'nik' => app(NikEncryptionService::class)->encrypt('3371010101800001'),
            'lurah_at' => Carbon::parse('2026-03-12 10:30:00'),
            'data_surat' => ['alamat' => 'Alamat Pribadi Verifikasi'],
        ]);

        $this->assertNotEmpty($permohonan->verifikasi_token);
        $penerbitan = $permohonan->fresh()->penerbitanSurats()->firstOrFail();
        $this->get(route('verifikasi.show', $permohonan->verifikasi_token))
            ->assertOk()
            ->assertSee('470/0022/KMU/2026')
            ->assertSee('Layanan Verifikasi')
            ->assertSee('Tanggal Terbit')
            ->assertSee($penerbitan->tanggal_terbit->locale('id')->translatedFormat('d F Y'))
            ->assertSee('Instansi')
            ->assertSee('Kecamatan Magelang Utara')
            ->assertSee('Status Hukum')
            ->assertSee('aktif')
            ->assertSee('Sah')
            ->assertDontSee('Warga Uji')
            ->assertDontSee('3371010101800001')
            ->assertDontSee('Alamat Pribadi Verifikasi')
            ->assertDontSee('Kelurahan Verifikasi');
    }

    public function test_revision_clears_a_number_that_was_already_issued(): void
    {
        $kelurahan = Kelurahan::create(['nama' => 'Kelurahan Revisi Nomor']);
        $lurah = User::factory()->create([
            'role' => 'lurah',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);
        $layanan = Layanan::create([
            'nama' => 'Layanan Revisi Nomor',
            'aktif' => true,
            'alur_tte' => 'lurah_saja',
        ]);
        $permohonan = $this->createPermohonan(
            $layanan,
            $kelurahan,
            'lurah_review'
        );
        $permohonan->update(['nomor_surat' => '470/0003/KMU/2026']);

        $this->actingAs($lurah)
            ->patch(route('workflow.revisi', $permohonan), [
                'catatan_revisi' => 'Mohon koreksi data.',
            ])
            ->assertRedirect(route('workflow.index'));

        $this->assertNull($permohonan->fresh()->nomor_surat);
    }

    public function test_fo_can_upload_and_replace_private_finalization_archive(): void
    {
        [$fo, $layanan, $kelurahan, $persyaratan] = $this->createSignatureRequirement();
        $permohonan = $this->createPermohonan($layanan, $kelurahan, 'fo_finalisasi');
        $firstPdf = UploadedFile::fake()->createWithContent(
            'scan-pertama.pdf',
            "%PDF-1.4\n%%EOF"
        );

        $this->actingAs($fo)
            ->post(route('kelurahan.pengajuan.arsip-surat.upload', $permohonan), [
                'arsip_surat' => $firstPdf,
            ])
            ->assertRedirect(route('kelurahan.index'))
            ->assertSessionHasNoErrors();

        $firstArchive = $permohonan->dokumenPersyaratans()
            ->where('jenis', 'arsip_surat')
            ->sole();
        $this->assertSame('fo_finalisasi', $permohonan->fresh()->current_stage);

        $this->assertSame($persyaratan->id, $firstArchive->persyaratan_id);

        $this->assertTrue(Storage::disk('local')->exists($firstArchive->file_path));

        $this->assertDatabaseHas('audit_logs', [
            'permohonan_id' => $permohonan->id,
            'dokumen_persyaratan_id' => $firstArchive->id,
            'aksi' => 'arsip_surat_diunggah',
        ]);

        $this->actingAs($fo)
            ->get(route('kelurahan.pengajuan.detail', $permohonan))
            ->assertOk()
            ->assertSee('Cetak Surat')
            ->assertSee('Unggah Arsip')
            ->assertSee('Arsip saat ini: scan-pertama.pdf');

        $this->get(route('dokumen.file', $firstArchive->uuid))->assertOk();

        $secondPdf = UploadedFile::fake()->createWithContent(
            'scan-kedua.pdf',
            "%PDF-1.4\n%%EOF"
        );
        $this->post(route('kelurahan.pengajuan.arsip-surat.upload', $permohonan), [
            'arsip_surat' => $secondPdf,
        ])
            ->assertRedirect(route('kelurahan.index'))
            ->assertSessionHasNoErrors();

        $this->get(route('kelurahan.pengajuan.detail', $permohonan))
            ->assertOk()
            ->assertSee('Arsip saat ini: scan-kedua.pdf')
            ->assertDontSee('scan-pertama.pdf');

        $secondArchive = $permohonan->dokumenPersyaratans()
            ->where('jenis', 'arsip_surat')
            ->whereDoesntHave('dokumenPengganti')
            ->sole();
        $this->assertSame('fo_finalisasi', $permohonan->fresh()->current_stage);
        $this->assertSame($firstArchive->id, $secondArchive->menggantikan_id);
        $this->assertTrue(Storage::disk('local')->exists($firstArchive->file_path));
        $this->assertTrue(Storage::disk('local')->exists($secondArchive->file_path));

        $this->get(route('kelurahan.index'))
            ->assertOk();

        $this->get(route('dokumen.file', $secondArchive->uuid))->assertOk();

        $otherKelurahan = Kelurahan::create(['nama' => 'Kelurahan Tanpa Akses Arsip']);
        $otherFo = User::factory()->create([
            'role' => 'fo',
            'kelurahan_id' => $otherKelurahan->id,
            'is_active' => true,
        ]);
        $this->actingAs($otherFo)
            ->get(route('dokumen.file', $secondArchive->uuid))
            ->assertForbidden();
    }

    public function test_archive_upload_rejects_invalid_file_stage_and_other_kelurahan(): void
    {
        [$fo, $layanan, $kelurahan] = $this->createSignatureRequirement();
        $permohonan = $this->createPermohonan($layanan, $kelurahan, 'fo_finalisasi');

        $this->actingAs($fo)
            ->from(route('kelurahan.index'))
            ->post(route('kelurahan.pengajuan.arsip-surat.upload', $permohonan), [
                'arsip_surat' => UploadedFile::fake()->createWithContent(
                    'scan.txt',
                    'not an allowed file type'
                ),
            ])
            ->assertRedirect(route('kelurahan.index'))
            ->assertSessionHasErrors('arsip_surat');

        $permohonan->update(['current_stage' => 'lurah_review']);
        $this->post(route('kelurahan.pengajuan.arsip-surat.upload', $permohonan), [
            'arsip_surat' => UploadedFile::fake()->createWithContent(
                'scan.pdf',
                "%PDF-1.4\n%%EOF"
            ),
        ])->assertForbidden();

        $permohonan->update(['current_stage' => 'fo_finalisasi']);
        $otherKelurahan = Kelurahan::create(['nama' => 'Kelurahan Arsip Lain']);
        $otherFo = User::factory()->create([
            'role' => 'fo',
            'kelurahan_id' => $otherKelurahan->id,
            'is_active' => true,
        ]);
        $this->actingAs($otherFo)
            ->post(route('kelurahan.pengajuan.arsip-surat.upload', $permohonan), [
                'arsip_surat' => UploadedFile::fake()->createWithContent(
                    'scan.pdf',
                    "%PDF-1.4\n%%EOF"
                ),
            ])
            ->assertForbidden();
    }

    public function test_fo_can_finish_finalization_without_uploading_an_archive(): void
    {
        [$fo, $layanan, $kelurahan] = $this->createSignatureRequirement();
        $permohonan = $this->createPermohonan($layanan, $kelurahan, 'fo_finalisasi');
        $permohonan->update(['nomor_surat' => '470/0004/KMU/2026']);

        $this->actingAs($fo)
            ->patch(route('workflow.finalize', $permohonan))
            ->assertRedirect(route('kelurahan.index'));

        $this->assertSame('selesai', $permohonan->fresh()->status);
        $this->assertSame('selesai', $permohonan->fresh()->current_stage);
        $this->assertSame('470/0004/KMU/2026', $permohonan->fresh()->nomor_surat);
        $this->assertSame(0, $permohonan->dokumenPersyaratans()->count());
    }

    public function test_fo_can_manually_submit_valid_citizen_signature_after_upload(): void
    {
        [$fo, $layanan, $kelurahan, $persyaratan] = $this->createSignatureRequirement();

        $permohonan = $this->createPermohonan(
            $layanan,
            $kelurahan,
            'fo_ttd_warga'
        );

        $signedPdf = UploadedFile::fake()->createWithContent(
            'surat-pernyataan.pdf',
            "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF"
        );

        // CSRF tidak menjadi cakupan test workflow ini.
        $this->withoutMiddleware(
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class
        );

        // FO mengunggah hasil tanda tangan warga.
        $response = $this->actingAs($fo)
            ->post(route('kelurahan.pengajuan.ttd-warga.upload', $permohonan), [
                'ttd_warga' => [$persyaratan->id => $signedPdf],
            ]);

        $response->assertRedirect(
            route('kelurahan.pengajuan.ttd-warga', $permohonan)
        )->assertSessionHasNoErrors();

        // Upload tidak otomatis memajukan tahap.
        $this->assertSame(
            'fo_ttd_warga',
            $permohonan->fresh()->current_stage
        );

        $document = $permohonan->dokumenPersyaratans()->sole();

        $this->assertSame('ttd_warga', $document->jenis);
        $this->assertTrue(
            Storage::disk('local')->exists($document->file_path)
        );

        // Upload belum boleh membuat review.
        $this->assertDatabaseMissing('document_reviews', [
            'dokumen_persyaratan_id' => $document->id,
        ]);

        // FO secara eksplisit mengirim pengajuan ke Kasi.
        $this->actingAs($fo)
            ->patch(route('workflow.submit', $permohonan))
            ->assertRedirect(route('kelurahan.index'));

        $this->assertSame(
            'kasi_pemerintahan_review',
            $permohonan->fresh()->current_stage
        );

        // Review baru dibuat setelah FO menekan tombol kirim.
        $this->assertDatabaseHas('document_reviews', [
            'dokumen_persyaratan_id' => $document->id,
            'stage' => 'kasi_pemerintahan_review',
            'status' => 'belum_dicek',
        ]);
    }
    public function test_kasi_pemerintahan_must_mark_signature_sesuai_before_tte_stage(): void
    {
        // The per-document check remains required for Kasi; only Lurah and Camat TTE stages skip it.
        $kelurahan = Kelurahan::create(['nama' => 'Kelurahan Review TTD']);
        $reviewer = User::factory()->create([
            'role' => 'kasi_pemerintahan',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);
        $layanan = Layanan::create([
            'nama' => 'Layanan TTD Review',
            'aktif' => true,
            'alur_tte' => 'lurah_saja',
        ]);
        $persyaratan = Persyaratan::create([
            'layanan_id' => $layanan->id,
            'nama' => 'Surat Pernyataan',
            'wajib' => true,
            'butuh_ttd_warga' => true,
            'tipe_file' => 'pdf',
            'maks_size' => 2048,
        ]);
        $permohonan = $this->createPermohonan(
            $layanan,
            $kelurahan,
            'kasi_pemerintahan_review'
        );
        $document = DokumenPersyaratan::create([
            'permohonan_id' => $permohonan->id,
            'persyaratan_id' => $persyaratan->id,
            'uuid' => (string) Str::uuid(),
            'jenis' => 'ttd_warga',
            'file_path' => 'dokumen/test/surat-pernyataan.pdf',
            'file_original_name' => 'surat-pernyataan.pdf',
        ]);
        $review = $document->documentReviews()->create([
            'stage' => 'kasi_pemerintahan_review',
            'status' => 'belum_dicek',
        ]);
        $approveRoute = route('workflow.approve', $permohonan);

        $this->actingAs($reviewer)
            ->from(route('workflow.show', $permohonan))
            ->patch($approveRoute)
            ->assertRedirect(route('workflow.show', $permohonan))
            ->assertSessionHasErrors('dokumen');
        $this->assertSame('kasi_pemerintahan_review', $permohonan->fresh()->current_stage);

        $review->update([
            'status' => 'tidak_sesuai',
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
        ]);

        $this->actingAs($reviewer)
            ->from(route('workflow.show', $permohonan))
            ->patch($approveRoute)
            ->assertRedirect(route('workflow.show', $permohonan))
            ->assertSessionHasErrors('dokumen');
        $this->assertSame('kasi_pemerintahan_review', $permohonan->fresh()->current_stage);

        $review->update([
            'status' => 'sesuai',
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
        ]);

        $this->actingAs($reviewer)
            ->patch($approveRoute)
            ->assertRedirect(route('workflow.index'));
        $this->assertSame('lurah_review', $permohonan->fresh()->current_stage);
    }

    public function test_kasi_pemerintahan_must_mark_optional_signature_sesuai_before_tte_stage(): void
    {
        $kelurahan = Kelurahan::create(['nama' => 'Kelurahan Review TTD Opsional']);
        $reviewer = User::factory()->create([
            'role' => 'kasi_pemerintahan',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);
        $layanan = Layanan::create([
            'nama' => 'Layanan TTD Review Opsional',
            'aktif' => true,
            'alur_tte' => 'lurah_saja',
        ]);
        $persyaratan = Persyaratan::create([
            'layanan_id' => $layanan->id,
            'nama' => 'Surat Pernyataan Opsional',
            'wajib' => false,
            'butuh_ttd_warga' => true,
            'tipe_file' => 'pdf',
            'maks_size' => 2048,
        ]);
        $permohonan = $this->createPermohonan(
            $layanan,
            $kelurahan,
            'kasi_pemerintahan_review'
        );
        $document = DokumenPersyaratan::create([
            'permohonan_id' => $permohonan->id,
            'persyaratan_id' => $persyaratan->id,
            'uuid' => (string) Str::uuid(),
            'jenis' => 'ttd_warga',
            'file_path' => 'dokumen/test/surat-pernyataan-opsional.pdf',
            'file_original_name' => 'surat-pernyataan-opsional.pdf',
        ]);
        $review = $document->documentReviews()->create([
            'stage' => 'kasi_pemerintahan_review',
            'status' => 'belum_dicek',
        ]);
        $approveRoute = route('workflow.approve', $permohonan);

        $this->actingAs($reviewer)
            ->from(route('workflow.show', $permohonan))
            ->patch($approveRoute)
            ->assertRedirect(route('workflow.show', $permohonan))
            ->assertSessionHasErrors('dokumen');
        $this->assertSame('kasi_pemerintahan_review', $permohonan->fresh()->current_stage);

        $review->update([
            'status' => 'tidak_sesuai',
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
        ]);

        $this->actingAs($reviewer)
            ->from(route('workflow.show', $permohonan))
            ->patch($approveRoute)
            ->assertRedirect(route('workflow.show', $permohonan))
            ->assertSessionHasErrors('dokumen');
        $this->assertSame('kasi_pemerintahan_review', $permohonan->fresh()->current_stage);

        $review->update([
            'status' => 'sesuai',
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
        ]);

        $this->actingAs($reviewer)
            ->patch($approveRoute)
            ->assertRedirect(route('workflow.index'));
        $this->assertSame('lurah_review', $permohonan->fresh()->current_stage);
    }

    public function test_lurah_and_camat_tte_require_citizen_signature_reviewed_sesuai_by_kasi(): void
    {
        foreach ([
            [
                'role' => 'lurah',
                'stage' => 'lurah_review',
                'alur_tte' => 'lurah_saja',
                'kelurahan_id' => true,
            ],
            [
                'role' => 'camat',
                'stage' => 'camat_review',
                'alur_tte' => 'lurah_dan_camat',
                'kelurahan_id' => false,
            ],
        ] as $case) {
            $kelurahan = Kelurahan::create(['nama' => 'Kelurahan Gate ' . $case['role']]);
            $reviewer = User::factory()->create([
                'role' => $case['role'],
                'kelurahan_id' => $case['kelurahan_id'] ? $kelurahan->id : null,
                'is_active' => true,
            ]);
            $kasi = User::factory()->create([
                'role' => 'kasi_pemerintahan',
                'kelurahan_id' => $kelurahan->id,
                'is_active' => true,
            ]);

            foreach (['missing', 'belum_dicek', 'tidak_sesuai', 'sesuai'] as $signatureState) {
                $layanan = Layanan::create([
                    'nama' => 'Layanan Gate ' . $case['role'] . ' ' . $signatureState,
                    'aktif' => true,
                    'alur_tte' => $case['alur_tte'],
                ]);
                $persyaratan = Persyaratan::create([
                    'layanan_id' => $layanan->id,
                    'nama' => 'Surat Pernyataan',
                    'wajib' => false,
                    'butuh_ttd_warga' => true,
                    'tipe_file' => 'pdf',
                    'maks_size' => 2048,
                ]);
                $permohonan = $this->createPermohonan(
                    $layanan,
                    $kelurahan,
                    $case['stage']
                );

                if ($signatureState !== 'missing') {
                    $document = DokumenPersyaratan::create([
                        'permohonan_id' => $permohonan->id,
                        'persyaratan_id' => $persyaratan->id,
                        'uuid' => (string) Str::uuid(),
                        'jenis' => 'ttd_warga',
                        'file_path' => 'dokumen/test/' . $case['role'] . '-' . $signatureState . '.pdf',
                        'file_original_name' => 'surat-pernyataan.pdf',
                    ]);
                    $document->documentReviews()->create([
                        'stage' => 'kasi_pemerintahan_review',
                        'status' => $signatureState,
                        'reviewed_by' => $signatureState === 'belum_dicek' ? null : $kasi->id,
                        'reviewed_at' => $signatureState === 'belum_dicek' ? null : now(),
                    ]);
                }

                $response = $this->actingAs($reviewer)
                    ->from(route('workflow.show', $permohonan))
                    ->patch(route('workflow.approve', $permohonan));

                if ($signatureState === 'sesuai') {
                    $response->assertRedirect(route('workflow.index'))
                        ->assertSessionHasNoErrors();
                    $this->assertSame('fo_finalisasi', $permohonan->fresh()->current_stage);
                    continue;
                }

                $response->assertRedirect(route('workflow.show', $permohonan))
                    ->assertSessionHasErrors('dokumen');
                $this->assertSame($case['stage'], $permohonan->fresh()->current_stage);
                $this->assertSame('diajukan', $permohonan->fresh()->status);
                $this->assertNull($permohonan->fresh()->nomor_surat);
            }
        }
    }

    public function test_tte_gate_requires_a_signature_document_for_each_active_signature_requirement(): void
    {
        $kelurahan = Kelurahan::create(['nama' => 'Kelurahan Multi TTD']);
        $lurah = User::factory()->create([
            'role' => 'lurah',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);
        $kasi = User::factory()->create([
            'role' => 'kasi_pemerintahan',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);
        $layanan = Layanan::create([
            'nama' => 'Layanan Multi TTD',
            'aktif' => true,
            'alur_tte' => 'lurah_saja',
        ]);
        $signedRequirement = Persyaratan::create([
            'layanan_id' => $layanan->id,
            'nama' => 'Surat Pernyataan',
            'wajib' => false,
            'butuh_ttd_warga' => true,
            'tipe_file' => 'pdf',
            'maks_size' => 2048,
        ]);
        $missingRequirement = Persyaratan::create([
            'layanan_id' => $layanan->id,
            'nama' => 'Persetujuan Warga',
            'wajib' => false,
            'butuh_ttd_warga' => true,
            'tipe_file' => 'pdf',
            'maks_size' => 2048,
        ]);
        $permohonan = $this->createPermohonan($layanan, $kelurahan, 'lurah_review');
        $document = DokumenPersyaratan::create([
            'permohonan_id' => $permohonan->id,
            'persyaratan_id' => $signedRequirement->id,
            'uuid' => (string) Str::uuid(),
            'jenis' => 'ttd_warga',
            'file_path' => 'dokumen/test/multi-ttd.pdf',
            'file_original_name' => 'surat-pernyataan.pdf',
        ]);
        $document->documentReviews()->create([
            'stage' => 'kasi_pemerintahan_review',
            'status' => 'sesuai',
            'reviewed_by' => $kasi->id,
            'reviewed_at' => now(),
        ]);

        $this->actingAs($lurah)
            ->from(route('workflow.show', $permohonan))
            ->patch(route('workflow.approve', $permohonan))
            ->assertRedirect(route('workflow.show', $permohonan))
            ->assertSessionHasErrors([
                'dokumen' => "Dokumen tanda tangan warga untuk {$missingRequirement->nama} belum diunggah.",
            ]);

        $this->assertSame('lurah_review', $permohonan->fresh()->current_stage);
    }

    public function test_tte_gate_does_not_accept_a_superseded_signature_document(): void
    {
        $kelurahan = Kelurahan::create(['nama' => 'Kelurahan TTD Diganti']);
        $lurah = User::factory()->create([
            'role' => 'lurah',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);
        $kasi = User::factory()->create([
            'role' => 'kasi_pemerintahan',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);
        $layanan = Layanan::create([
            'nama' => 'Layanan TTD Diganti',
            'aktif' => true,
            'alur_tte' => 'lurah_saja',
        ]);
        $persyaratan = Persyaratan::create([
            'layanan_id' => $layanan->id,
            'nama' => 'Surat Pernyataan',
            'wajib' => false,
            'butuh_ttd_warga' => true,
            'tipe_file' => 'pdf',
            'maks_size' => 2048,
        ]);
        $permohonan = $this->createPermohonan($layanan, $kelurahan, 'lurah_review');
        $signedDocument = DokumenPersyaratan::create([
            'permohonan_id' => $permohonan->id,
            'persyaratan_id' => $persyaratan->id,
            'uuid' => (string) Str::uuid(),
            'jenis' => 'ttd_warga',
            'file_path' => 'dokumen/test/ttd-lama.pdf',
            'file_original_name' => 'ttd-lama.pdf',
        ]);
        $signedDocument->documentReviews()->create([
            'stage' => 'kasi_pemerintahan_review',
            'status' => 'sesuai',
            'reviewed_by' => $kasi->id,
            'reviewed_at' => now(),
        ]);
        DokumenPersyaratan::create([
            'permohonan_id' => $permohonan->id,
            'persyaratan_id' => $persyaratan->id,
            'uuid' => (string) Str::uuid(),
            'jenis' => 'awal',
            'menggantikan_id' => $signedDocument->id,
            'file_path' => 'dokumen/test/ttd-pengganti.pdf',
            'file_original_name' => 'ttd-pengganti.pdf',
        ]);

        $this->actingAs($lurah)
            ->from(route('workflow.show', $permohonan))
            ->patch(route('workflow.approve', $permohonan))
            ->assertRedirect(route('workflow.show', $permohonan))
            ->assertSessionHasErrors([
                'dokumen' => 'Dokumen tanda tangan warga untuk Surat Pernyataan belum diunggah.',
            ]);
        $this->assertSame('lurah_review', $permohonan->fresh()->current_stage);
    }

    public function test_tte_detail_disables_approval_and_explains_missing_citizen_signature(): void
    {
        [, $layanan, $kelurahan] = $this->createSignatureRequirement();
        $lurah = User::factory()->create([
            'role' => 'lurah',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);
        $permohonan = $this->createPermohonan($layanan, $kelurahan, 'lurah_review');

        $this->actingAs($lurah)
            ->get(route('workflow.show', $permohonan))
            ->assertOk()
            ->assertSee('id="open-tte-modal-btn" disabled', false)
            ->assertSee('Dokumen tanda tangan warga untuk Surat Pernyataan belum diunggah.');
    }

    public function test_no_tte_revision_resubmission_cannot_pass_kasi_without_signature_document(): void
    {
        $kelurahan = Kelurahan::create(['nama' => 'Kelurahan Revisi TTD']);
        $kasi = User::factory()->create([
            'role' => 'kasi_pemerintahan',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);
        $layanan = Layanan::create([
            'nama' => 'Layanan Revisi Tanpa TTE',
            'aktif' => true,
            'alur_tte' => 'tanpa_tte',
        ]);
        $persyaratan = Persyaratan::create([
            'layanan_id' => $layanan->id,
            'nama' => 'Surat Pernyataan',
            'wajib' => false,
            'butuh_ttd_warga' => true,
            'tipe_file' => 'pdf',
            'maks_size' => 2048,
        ]);
        $permohonan = $this->createPermohonan(
            $layanan,
            $kelurahan,
            'kasi_pemerintahan_review'
        );
        $revisionLog = AuditLog::create([
            'permohonan_id' => $permohonan->id,
            'user_id' => $kasi->id,
            'aksi' => 'revisi_diminta',
            'status_sebelum' => 'diajukan',
            'status_sesudah' => 'revisi',
            'catatan' => 'Perbaiki tanda tangan warga.',
        ]);
        $revisionLog->stage = 'kasi_pemerintahan_review';
        $revisionLog->save();

        $this->actingAs($kasi)
            ->from(route('workflow.show', $permohonan))
            ->patch(route('workflow.approve', $permohonan))
            ->assertRedirect(route('workflow.show', $permohonan))
            ->assertSessionHasErrors([
                'dokumen' => 'Dokumen wajib Surat Pernyataan minimal 1 file; saat ini 0 file aktif.',
            ]);
        $this->assertSame('kasi_pemerintahan_review', $permohonan->fresh()->current_stage);
        $this->assertSame('diajukan', $permohonan->fresh()->status);

        $document = DokumenPersyaratan::create([
            'permohonan_id' => $permohonan->id,
            'persyaratan_id' => $persyaratan->id,
            'uuid' => (string) Str::uuid(),
            'jenis' => 'ttd_warga',
            'file_path' => 'dokumen/test/revisi-ttd.pdf',
            'file_original_name' => 'surat-pernyataan.pdf',
        ]);
        $document->documentReviews()->create([
            'stage' => 'kasi_pemerintahan_review',
            'status' => 'sesuai',
            'reviewed_by' => $kasi->id,
            'reviewed_at' => now(),
        ]);

        $this->actingAs($kasi)
            ->patch(route('workflow.approve', $permohonan))
            ->assertRedirect(route('workflow.index'))
            ->assertSessionHasNoErrors();
        $this->assertSame('selesai', $permohonan->fresh()->current_stage);
    }

    private function createSignatureRequirement(): array
    {
        $kelurahan = Kelurahan::create(['nama' => 'Kelurahan FO TTD']);
        $fo = User::factory()->create([
            'role' => 'fo',
            'kelurahan_id' => $kelurahan->id,
            'is_active' => true,
        ]);
        $layanan = Layanan::create([
            'nama' => 'Layanan Butuh TTD',
            'aktif' => true,
            'alur_tte' => 'lurah_saja',
        ]);
        $persyaratan = Persyaratan::create([
            'layanan_id' => $layanan->id,
            'nama' => 'Surat Pernyataan',
            'wajib' => true,
            'butuh_ttd_warga' => true,
            'tipe_file' => 'pdf',
            'maks_size' => 2048,
        ]);

        return [$fo, $layanan, $kelurahan, $persyaratan];
    }

    private function createPermohonan(
        Layanan $layanan,
        Kelurahan $kelurahan,
        string $stage,
        string $status = 'diajukan'
    ): Permohonan {
        return Permohonan::create([
            'layanan_id' => $layanan->id,
            'kelurahan_id' => $kelurahan->id,
            'nama_lengkap' => 'Warga Uji',
            'tanggal_lahir' => '1995-05-05',
            'nik' => 'encrypted_nik_sample',
            'rt' => '01',
            'rw' => '02',
            'status' => $status,
            'current_stage' => $stage,
        ]);
    }
}

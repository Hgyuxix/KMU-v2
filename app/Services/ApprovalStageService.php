<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\DocumentReview;
use App\Models\DokumenPersyaratan;
use App\Models\Permohonan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApprovalStageService
{
    /** Jabatan reviewer dan tahap review yang menjadi kewenangannya. */
    private const ROLE_STAGE = [
        'kasi_pemerintahan' => 'kasi_pemerintahan_review',
        'lurah' => 'lurah_review',
        'kasi_umum' => 'kasi_umum_review',
        'sekcam' => 'sekcam_review',
        'camat' => 'camat_review',
    ];

    private const ROLE_APPROVER = [
        'kasi_pemerintahan' => 'kasi_pemerintahan_oleh',
        'lurah' => 'lurah_oleh',
        'kasi_umum' => 'kasi_umum_oleh',
        'sekcam' => 'sekcam_oleh',
        'camat' => 'camat_oleh',
    ];

    public function __construct(
        protected ?NomorSuratService $nomorSuratService = null
    ) {
        $this->nomorSuratService ??= app(NomorSuratService::class);
    }

    public function pendingFor(User $user, ?string $search = null)
    {
        $stage = self::ROLE_STAGE[$user->role] ?? null;
        abort_unless($stage !== null, 403);

        $query = Permohonan::query()
            ->with(array_merge(PermohonanTimeline::eagerLoads(), ['kelurahan']))
            ->where('status', 'diajukan')
            ->where('current_stage', $stage);

        // Role menentukan tahap; kelurahan_id membatasi cakupan akses.
        if ($user->kelurahan_id !== null) {
            $query->where('kelurahan_id', $user->kelurahan_id);
        } elseif (in_array($user->role, ['kasi_pemerintahan', 'lurah'], true)) {
            // Jabatan kelurahan wajib memiliki scope kelurahan.
            abort(403, 'Akun reviewer kelurahan belum memiliki cakupan kelurahan.');
        }

        return $this->applySearch($query, $search)
            ->latest()
            ->paginate(15)
            ->withQueryString();
    }

    public function handledBy(User $user, ?string $search = null)
    {
        $approverColumn = self::ROLE_APPROVER[$user->role] ?? null;
        abort_unless($approverColumn !== null, 403);

        $query = Permohonan::query()
            ->with(array_merge(PermohonanTimeline::eagerLoads(), ['kelurahan']))
            ->where($approverColumn, $user->id);

        if ($user->kelurahan_id !== null) {
            $query->where('kelurahan_id', $user->kelurahan_id);
        } elseif (in_array($user->role, ['kasi_pemerintahan', 'lurah'], true)) {
            abort(403, 'Akun reviewer kelurahan belum memiliki cakupan kelurahan.');
        }

        return $this->applySearch($query, $search)
            ->latest()
            ->paginate(15)
            ->withQueryString();
    }

    /** Pengajuan yang boleh dibuka oleh reviewer yang sedang aktif. */
    public function allFor(User $user, ?string $search = null)
    {
        $stage = self::ROLE_STAGE[$user->role] ?? null;
        $approverColumn = self::ROLE_APPROVER[$user->role] ?? null;
        abort_unless($stage !== null && $approverColumn !== null, 403);

        $query = Permohonan::query()
            ->with(array_merge(PermohonanTimeline::eagerLoads(), ['kelurahan']));

        $this->applyReviewerScope($query, $user);

        $query->where(function ($visible) use ($user, $stage, $approverColumn): void {
            $visible
                ->where(function ($pending) use ($stage): void {
                    $pending->where('status', 'diajukan')
                        ->where('current_stage', $stage);
                })
                ->orWhere($approverColumn, $user->id);

            if ($user->role === 'lurah') {
                $visible->orWhere(function ($monitoring): void {
                    $monitoring->whereIn('status', ['disetujui', 'selesai'])
                        ->whereHas('layanan', fn ($layanan) => $layanan->where('alur_tte', 'tanpa_tte'));
                });
            }
        });

        return $this->applySearch($query, $search)
            ->latest()
            ->paginate(15)
            ->withQueryString();
    }

    private function applyReviewerScope($query, User $user): void
    {
        if ($user->kelurahan_id !== null) {
            $query->where('kelurahan_id', $user->kelurahan_id);

            return;
        }

        if (in_array($user->role, ['kasi_pemerintahan', 'lurah'], true)) {
            abort(403, 'Akun reviewer kelurahan belum memiliki cakupan kelurahan.');
        }
    }

    private function applySearch($query, ?string $search)
    {
        $search = trim((string) $search);

        if ($search === '') {
            return $query;
        }

        $reference = ltrim(ltrim($search, '#'), '0');
        $reference = $reference === '' ? '0' : $reference;

        return $query->where(function ($matches) use ($search, $reference): void {
            $matches->where('id', 'like', '%' . $reference . '%')
                ->orWhere('nama_lengkap', 'like', '%' . $search . '%')
                ->orWhereHas('layanan', fn ($layanan) => $layanan->where('nama', 'like', '%' . $search . '%'));
        });
    }

    public function canAct(User $user, Permohonan $permohonan): bool
    {
        if (
            $permohonan->status !== 'diajukan' ||
            (self::ROLE_STAGE[$user->role] ?? null) !== $permohonan->current_stage
        ) {
            return false;
        }

        if (in_array($user->role, ['kasi_pemerintahan', 'lurah'], true)) {
            return $user->kelurahan_id !== null
                && (int) $user->kelurahan_id === (int) $permohonan->kelurahan_id;
        }

        return in_array($user->role, ['kasi_umum', 'sekcam', 'camat'], true)
            && ($user->kelurahan_id === null
                || (int) $user->kelurahan_id === (int) $permohonan->kelurahan_id);
    }

    public function canView(User $user, Permohonan $permohonan): bool
    {
        $isKelurahanRole = in_array($user->role, ['kasi_pemerintahan', 'lurah'], true);
        $isKecamatanRole = in_array($user->role, ['kasi_umum', 'sekcam', 'camat'], true);

        if (!$isKelurahanRole && !$isKecamatanRole) {
            return false;
        }

        if ($user->kelurahan_id !== null
            && (int) $user->kelurahan_id !== (int) $permohonan->kelurahan_id) {
            return false;
        }

        if ($isKelurahanRole && $user->kelurahan_id === null) {
            return false;
        }

        $canAct = $this->canAct($user, $permohonan);

        $canViewCompletedWithoutTte =
            $user->role === 'lurah' &&
            $permohonan->layanan?->alur_tte === 'tanpa_tte' &&
            in_array($permohonan->status, ['disetujui', 'selesai'], true);

        $approvalField = match ($user->role) {
            'kasi_pemerintahan' => 'kasi_pemerintahan_oleh',
            'lurah' => 'lurah_oleh',
            'kasi_umum' => 'kasi_umum_oleh',
            'sekcam' => 'sekcam_oleh',
            'camat' => 'camat_oleh',
            default => null,
        };

        $isPreviousApprover = $approvalField !== null
            && (int) $permohonan->{$approvalField} === (int) $user->id;

        return $canAct || $canViewCompletedWithoutTte || $isPreviousApprover;
    }

    public function submitToReview(User $user, Permohonan $permohonan): void
    {
        DB::transaction(function () use ($user, $permohonan): void {
            $locked = Permohonan::query()
                ->lockForUpdate()
                ->findOrFail($permohonan->id);

            abort_unless(
                $user->role === 'fo' &&
                (int) $user->kelurahan_id === (int) $locked->kelurahan_id &&
                $locked->status === 'diajukan' &&
                $locked->current_stage === 'fo_input',
                403
            );

            $locked->load([
                'layanan.persyaratans',
                'dokumenPersyaratans',
            ]);

            abort_unless(
                !$locked->layanan->requiresTtdWarga(),
                403,
                'Layanan ini wajib melalui tahap tanda tangan pemohon.'
            );

            $this->assertRequiredDocumentsReady(
                $locked,
                requireReviewed: false
            );

            $locked->update([
                'current_stage' => 'kasi_pemerintahan_review',
            ]);

            $this->ensureStageReviews(
                $locked,
                'kasi_pemerintahan_review'
            );
        });
    }

    public function canSubmitTtdWarga(
        User $user,
        Permohonan $permohonan
    ): bool {
        if (
            $user->role !== 'fo'
            || $user->kelurahan_id === null
            || (int) $user->kelurahan_id !== (int) $permohonan->kelurahan_id
            || $permohonan->status !== 'diajukan'
            || $permohonan->current_stage !== 'fo_ttd_warga'
        ) {
            return false;
        }

        $permohonan->loadMissing([
            'layanan.persyaratans',
            'dokumenPersyaratans',
        ]);

        if (!$permohonan->layanan->requiresTtdWarga()) {
            return false;
        }

        try {
            $this->assertRequiredDocumentsReady(
                $permohonan,
                requireReviewed: false
            );

            return true;
        } catch (ValidationException) {
            return false;
        }
    }

    public function submitTtdWargaToReview(User $user, Permohonan $permohonan): void
    {
        DB::transaction(function () use ($user, $permohonan): void {
            $locked = Permohonan::query()
                ->lockForUpdate()
                ->findOrFail($permohonan->id);

            abort_unless(
                $user->role === 'fo' &&
                (int) $user->kelurahan_id === (int) $locked->kelurahan_id &&
                $locked->status === 'diajukan' &&
                $locked->current_stage === 'fo_ttd_warga',
                403
            );

            $locked->load([
                'layanan.persyaratans',
                'dokumenPersyaratans',
            ]);

            abort_unless(
                $locked->layanan->requiresTtdWarga(),
                403,
                'Layanan ini tidak memerlukan tahap tanda tangan pemohon.'
            );

            $this->assertRequiredDocumentsReady(
                $locked,
                requireReviewed: false
            );

            $locked->update([
                'current_stage' => 'kasi_pemerintahan_review',
            ]);

            $this->ensureStageReviews(
                $locked,
                'kasi_pemerintahan_review'
            );
        });
    }

    public function approve(User $user, Permohonan $permohonan): void
    {
        abort_unless($this->canAct($user, $permohonan), 403);

        DB::transaction(function () use ($user, $permohonan): void {
            $locked = Permohonan::query()->lockForUpdate()->findOrFail($permohonan->id);
            abort_unless($this->canAct($user, $locked), 403);
            $locked->load(['layanan.persyaratans', 'dokumenPersyaratans']);
            $stage = $locked->current_stage;

            if (
                (int) $locked->layanan_id === 10
                && $stage === 'kasi_pemerintahan_review'
                && blank($locked->no_kk)
            ) {
                throw ValidationException::withMessages([
                    'no_kk' => Permohonan::NOMOR_KK_REQUIRED_MESSAGE,
                ]);
            }

            $this->assertRequiredDocumentsReady(
                $locked,
                requireReviewed: $stage === DocumentReview::STAGE_KASI_PEMERINTAHAN
            );
            if (in_array($stage, ['lurah_review', 'camat_review'], true)) {
                $this->assertTtdWargaReady($locked);
            }

            $trackingPrefix = match ($stage) {
                'kasi_pemerintahan_review' => 'kasi_pemerintahan',
                'lurah_review' => 'lurah',
                'kasi_umum_review' => 'kasi_umum',
                'sekcam_review' => 'sekcam',
                'camat_review' => 'camat',
                default => abort(409, 'Tahap persetujuan tidak dikenali.'),
            };

            $nextStage = $locked->layanan->alur_tte === 'tanpa_tte'
                && $stage === 'kasi_pemerintahan_review'
                    ? 'selesai'
                    : match ($stage) {
                        'kasi_pemerintahan_review' => 'lurah_review',
                        'lurah_review' => $locked->layanan->alur_tte === 'lurah_dan_camat'
                            ? 'kasi_umum_review'
                            : 'fo_finalisasi',
                        'kasi_umum_review' => 'sekcam_review',
                        'sekcam_review' => 'camat_review',
                        'camat_review' => 'fo_finalisasi',
                    };

            $stageUpdate = [
                $trackingPrefix . '_oleh' => $user->id,
                $trackingPrefix . '_at' => now(),
                'current_stage' => $nextStage,
            ];

            if ($nextStage === 'fo_finalisasi') {
                $stageUpdate['nomor_surat'] = $this->nomorSuratService->alokasi($locked);
            }

            $locked->update($stageUpdate);

            if ($nextStage === 'selesai') {
                $locked->update([
                    'status' => 'selesai',
                    'current_stage' => 'selesai',
                    'nomor_surat' => $this->nomorSuratService->alokasi($locked),
                    'selesai_oleh' => $user->id,
                    'selesai_at' => now(),
                    'diproses_oleh' => $locked->diproses_oleh ?? $user->id,
                    'diproses_at' => $locked->diproses_at ?? now(),
                ]);
            }

            if (in_array($nextStage, [
                'kasi_pemerintahan_review',
                'lurah_review',
                'kasi_umum_review',
                'sekcam_review',
                'camat_review',
            ], true)) {
                $this->ensureStageReviews($locked, $nextStage);
            }
        });
    }

    public function requestRevision(User $user, Permohonan $permohonan, string $note): void
    {
        abort_unless($this->canAct($user, $permohonan), 403);

        DB::transaction(function () use ($user, $permohonan, $note): void {
            $locked = Permohonan::query()->lockForUpdate()->findOrFail($permohonan->id);
            abort_unless($this->canAct($user, $locked), 403);
            $statusBefore = $locked->status;
            // Simpan tahap sebelum current_stage dikembalikan ke FO.
            $requestingStage = $locked->current_stage;

            $locked->update([
                'status' => 'revisi',
                'current_stage' => 'fo_input',
                'catatan_revisi' => $note,
                'diproses_oleh' => null,
                'diproses_at' => null,
                'selesai_oleh' => null,
                'selesai_at' => null,
                'nomor_surat' => null,
            ]);

            // Assign properti satu per satu agar kolom stage tetap tersimpan
            // meskipun belum dimasukkan ke $fillable model AuditLog.
            $auditLog = new AuditLog();
            $auditLog->permohonan_id = $locked->id;
            $auditLog->user_id = $user->id;
            $auditLog->aksi = 'revisi_diminta';
            $auditLog->status_sebelum = $statusBefore;
            $auditLog->status_sesudah = 'revisi';
            $auditLog->catatan = $note;
            $auditLog->stage = $requestingStage;
            $auditLog->save();
        });
    }

    public function tolak(User $user, Permohonan $permohonan, string $alasan): void
    {
        abort_unless($this->canAct($user, $permohonan), 403);

        $alasan = trim($alasan);

        if ($alasan === '') {
            throw ValidationException::withMessages([
                'alasan_penolakan' => 'Alasan penolakan wajib diisi.',
            ]);
        }

        DB::transaction(function () use ($user, $permohonan, $alasan): void {
            $locked = Permohonan::query()->lockForUpdate()->findOrFail($permohonan->id);
            abort_unless($this->canAct($user, $locked), 403);

            if (filled($locked->nomor_surat)) {
                throw ValidationException::withMessages([
                    'alasan_penolakan' => 'Permohonan yang sudah bernomor tidak dapat ditolak; gunakan jalur pencabutan.',
                ]);
            }

            if ($locked->penerbitanSurats()->exists()) {
                throw ValidationException::withMessages([
                    'alasan_penolakan' => 'Permohonan yang sudah memiliki penerbitan tidak dapat ditolak; gunakan jalur pencabutan.',
                ]);
            }

            $statusBefore = $locked->status;
            $rejectingStage = $locked->current_stage;
            $locked->forceFill([
                'status' => 'ditolak',
                'current_stage' => 'selesai',
                'alasan_penolakan' => $alasan,
                'verifikasi_token' => null,
            ])->save();

            $auditLog = new AuditLog();
            $auditLog->permohonan_id = $locked->id;
            $auditLog->user_id = $user->id;
            $auditLog->aksi = 'permohonan_ditolak';
            $auditLog->status_sebelum = $statusBefore;
            $auditLog->status_sesudah = 'ditolak';
            $auditLog->stage = $rejectingStage;
            $auditLog->catatan = $alasan;
            $auditLog->save();
        });
    }

    public function canComplete(User $user, Permohonan $permohonan): bool
    {
        return $user->role === 'fo'
            && (int) $user->kelurahan_id === (int) $permohonan->kelurahan_id
            && $permohonan->status === 'diajukan'
            && $permohonan->current_stage === 'fo_finalisasi';
    }

    public function markComplete(
        User $user,
        Permohonan $permohonan,
        ?Carbon $tanggalRegistrasi = null
    ): void
    {
        abort_unless($this->canComplete($user, $permohonan), 403);

        DB::transaction(function () use ($user, $permohonan, $tanggalRegistrasi): void {
            $locked = Permohonan::query()->lockForUpdate()->findOrFail($permohonan->id);
            abort_unless($this->canComplete($user, $locked), 403);

            $requiresRegistrasi = in_array(
                (int) $locked->layanan_id,
                [1, 4, 5, 6, 7, 11],
                true
            );

            abort_if(
                $requiresRegistrasi && !$tanggalRegistrasi,
                422,
                'Tanggal registrasi wajib diisi untuk layanan ini.'
            );

            if ($requiresRegistrasi && $tanggalRegistrasi) {
                app(RegistrasiSuratService::class)->alokasi(
                    $locked,
                    $tanggalRegistrasi,
                    $user->id
                );
            }

            $locked->update([
                'status' => 'selesai',
                'current_stage' => 'selesai',
                'nomor_surat' => $this->nomorSuratService->alokasi($locked),
                'selesai_oleh' => $user->id,
                'selesai_at' => now(),
            ]);
        });
    }

    public function ensureStageReviews(Permohonan $permohonan, string $stage): void
    {
        if ($stage !== DocumentReview::STAGE_KASI_PEMERINTAHAN) {
            return;
        }

        $permohonan->loadMissing('dokumenPersyaratans');
        $activeDocuments = $this->activeDocuments($permohonan->dokumenPersyaratans);

        foreach ($activeDocuments as $document) {
            DocumentReview::firstOrCreate(
                [
                    'dokumen_persyaratan_id' => $document->id,
                    'stage' => $stage,
                ],
                ['status' => 'belum_dicek']
            );
        }
    }

    public function assertTtdWargaReady(Permohonan $permohonan): void
    {
        $permohonan->loadMissing([
            'layanan.persyaratans',
            'dokumenPersyaratans.documentReviews',
        ]);
        $activeDocuments = $this->activeDocuments($permohonan->dokumenPersyaratans);

        foreach ($permohonan->layanan->ttdWargaPersyaratans() as $persyaratan) {
            $signature = $activeDocuments->first(
                fn (DokumenPersyaratan $document) =>
                    (int) $document->persyaratan_id === (int) $persyaratan->id
                    && $document->jenis === 'ttd_warga'
            );

            if (!$signature) {
                throw ValidationException::withMessages([
                    'dokumen' => "Dokumen tanda tangan warga untuk {$persyaratan->nama} belum diunggah.",
                ]);
            }

            $kasiReview = $signature->documentReviews
                ->firstWhere('stage', DocumentReview::STAGE_KASI_PEMERINTAHAN);

            if ($kasiReview?->status !== DocumentReview::STATUS_SESUAI) {
                throw ValidationException::withMessages([
                    'dokumen' => "Dokumen tanda tangan warga untuk {$persyaratan->nama} belum dinyatakan sesuai oleh Kasi Pemerintahan.",
                ]);
            }
        }
    }

    /** Ambil hanya versi aktif; dokumen yang sudah digantikan tetap menjadi riwayat. */
    private function activeDocuments(Collection $documents): Collection
    {
        $supersededIds = $documents->pluck('menggantikan_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->all();

        return $documents->reject(
            fn (DokumenPersyaratan $document) => in_array((int) $document->id, $supersededIds, true)
        )->values();
    }

    private function assertRequiredDocumentsReady(
        Permohonan $permohonan,
        bool $requireReviewed = true
    ): void {
        $permohonan->loadMissing(['layanan.persyaratans', 'dokumenPersyaratans']);
        $activeDocuments = $this->activeDocuments($permohonan->dokumenPersyaratans);

        foreach (
            $permohonan->layanan->persyaratans
                ->where('aktif', true) as $persyaratan
        ) {
            $signatureRequiredAtStage = ($persyaratan->butuh_ttd_warga ?? false)
                && in_array($permohonan->current_stage, [
                    'fo_ttd_warga',
                    'kasi_pemerintahan_review',
                ], true);
            if (!$persyaratan->wajib && !$signatureRequiredAtStage) {
                continue;
            }

            $documents = $activeDocuments
                ->where('persyaratan_id', $persyaratan->id)
                ->values();

            $minimum = $persyaratan->wajib
                ? max(1, (int) ($persyaratan->jumlah_file ?? 1))
                : 1;
            if ($documents->count() < $minimum) {
                throw ValidationException::withMessages([
                    'dokumen' => "Dokumen wajib {$persyaratan->nama} minimal {$minimum} file; saat ini {$documents->count()} file aktif.",
                ]);
            }

            $hasCitizenSignature = $documents->contains(
                fn (DokumenPersyaratan $document) => $document->jenis === 'ttd_warga'
            );

            if (($persyaratan->butuh_ttd_warga ?? false) && !$hasCitizenSignature) {
                throw ValidationException::withMessages([
                    'dokumen' => "Dokumen bertanda tangan basah untuk {$persyaratan->nama} belum diunggah.",
                ]);
            }

            if ($requireReviewed) {
                $allReviewed = $documents->every(
                    fn (DokumenPersyaratan $document) => $document->documentReviews()
                        ->where('stage', $permohonan->current_stage)
                        ->where('status', 'sesuai')
                        ->exists()
                );

                if (!$allReviewed) {
                    throw ValidationException::withMessages([
                        'dokumen' => "Semua dokumen aktif untuk persyaratan {$persyaratan->nama} harus dinyatakan sesuai pada tahap ini.",
                    ]);
                }
            }
        }
    }
}

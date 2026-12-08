<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Layanan;
use App\Models\PencabutanSurat;
use App\Models\PenerbitanSurat;
use App\Models\Permohonan;
use App\Models\Persyaratan;
use App\Services\ApprovalStageService;
use App\Services\NikEncryptionService;
use App\Services\PencabutanSuratService;
use App\Services\PermohonanDocumentService;
use App\Services\PermohonanService;
use App\Services\PermohonanTimeline;
use App\Services\SuratGenerator;
use App\Services\SignerAccountResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Throwable;

class PermohonanController extends Controller
{
    public function index(Request $request, PermohonanTimeline $timeline, ApprovalStageService $workflow)
    {
        abort_unless(
            $request->user()->isKelurahan()
                && $request->user()->kelurahan_id !== null,
            403
        );

        $query = Permohonan::with(array_merge(
            PermohonanTimeline::eagerLoads(),
            [
                'penerbitanSurats' => fn ($query) => $query
                    ->where('status', 'aktif')
                    ->latest('id'),
            ]
        ))
            ->where(
                'kelurahan_id',
                $request->user()->kelurahan_id
            )
            ->latest();

        if ($request->filled('status')) {
            $query->where(
                'status',
                $request->input('status')
            );
        }

        $permohonans = $query->paginate(10)->withQueryString();

        $permohonans->getCollection()->loadMissing([
            'layanan.persyaratans',
            'dokumenPersyaratans',
        ]);

        foreach ($permohonans as $item) {
            $item->setAttribute(
                'can_submit_ttd_warga',
                $workflow->canSubmitTtdWarga(
                    $request->user(),
                    $item
                )
            );
        }

        $timeline->attachTo($permohonans);

        $kelurahanId =
            $request->user()->kelurahan_id;

        $stats = Permohonan::selectRaw("
            COUNT(CASE WHEN status = 'diajukan' THEN 1 END) as diajukan,
            COUNT(CASE WHEN status = 'revisi' THEN 1 END) as revisi,
            COUNT(CASE WHEN status = 'disetujui' THEN 1 END) as disetujui,
            COUNT(CASE WHEN status = 'selesai' THEN 1 END) as selesai
        ")
            ->where('kelurahan_id', $kelurahanId)
            ->first();

        return view(
            'kelurahan.index',
            compact('permohonans', 'stats')
        );
    }

    public function showRejected(
        Request $request,
        Permohonan $permohonan,
        PermohonanTimeline $timeline
    )
    {
        $user = $request->user();

        abort_unless(
            $user->isKelurahan()
                && $user->kelurahan_id !== null
                && (int) $permohonan->kelurahan_id
                    === (int) $user->kelurahan_id,
            403
        );
        abort_unless($permohonan->status === 'ditolak', 404);

        $permohonan->load(array_merge(PermohonanTimeline::eagerLoads(), ['kelurahan']));
        $timeline->attachTo([$permohonan]);

        return view('kelurahan.pengajuan-ditolak', compact('permohonan'));
    }

    public function create(Request $request, Layanan $layanan)
    {
        abort_if(!$layanan->aktif, 404);

        $layanan->load([
            'persyaratans' => fn ($query) => $query->where('aktif', true),
        ]);

        $fields = config(
            'surat.' . $layanan->id,
            []
        );

        $ocrKtpPersyaratans = $layanan->persyaratans
            ->filter(fn ($persyaratan) =>
                !$persyaratan->butuh_ttd_warga
                && str_contains(strtolower($persyaratan->nama), 'ktp')
            )
            ->sortBy('id')
            ->values();

        // OCR selalu mengisi persyaratan KTP pertama menurut urutan katalog.
        // Ini menghindari FO mengunggah foto yang sama dua kali saat submit.
        $ocrKtpAutoTarget = $ocrKtpPersyaratans->first();

        return view(
            'permohonan.create',
            compact('layanan', 'fields', 'ocrKtpPersyaratans', 'ocrKtpAutoTarget')
        );
    }

    public function store(
        Request $request,
        Layanan $layanan,
        PermohonanService $service,
        NikEncryptionService $nikEncryptionService,
        ApprovalStageService $workflow
        ) {
        abort_if(!$layanan->aktif, 404);

        abort_unless(
            $request->user()->kelurahan_id,
            403,
            'Akun ini belum terhubung ke kelurahan mana pun.'
        );

        $permohonan = $service->store(
            $request,
            $layanan,
            $nikEncryptionService
        );

        $layanan->load([
            'persyaratans' => fn ($query) => $query->where('aktif', true),
        ]);

        if ($layanan->requiresTtdWarga()) {
            $permohonan->update([
                'current_stage' => 'fo_ttd_warga',
            ]);

            return redirect()
                ->route('kelurahan.pengajuan.detail', $permohonan)
                ->with(
                    'success',
                    'Dokumen tanda tangan warga berhasil diunggah. Periksa detail pengajuan untuk melanjutkan ke Kasi Pemerintahan.'
                );
        }

        $workflow->submitToReview(
            $request->user(),
            $permohonan
        );

        return redirect()
            ->route('kelurahan.index')
            ->with(
                'success',
                'Permohonan berhasil dikirim ke Kasi Pemerintahan untuk diperiksa.'
            );
    }

    public function ttdWarga(
        Request $request,
        Permohonan $permohonan,
        PermohonanTimeline $timeline
        ) {
        abort_unless(
            $request->user()->role === 'fo' &&
            $request->user()->kelurahan_id !== null &&
            $request->user()->kelurahan_id === $permohonan->kelurahan_id &&
            $permohonan->current_stage === 'fo_ttd_warga',
            403
        );

        $permohonan->load(array_merge(PermohonanTimeline::eagerLoads(), [
            'layanan.persyaratans' => fn ($query) => $query->where('aktif', true),
            'dokumenPersyaratans.persyaratan',
        ]));
        $timeline->attachTo([$permohonan]);

        return view(
            'kelurahan.ttd-warga',
            compact('permohonan')
        );
    }

    public function uploadTtdWarga(
        Request $request,
        Permohonan $permohonan,
        PermohonanDocumentService $documentService
    ) {
        abort_unless(
            $request->user()->role === 'fo' &&
            $request->user()->kelurahan_id === $permohonan->kelurahan_id &&
            $permohonan->status === 'diajukan' &&
            $permohonan->current_stage === 'fo_ttd_warga',
            403
        );

        $permohonan->load([
            'layanan.persyaratans' => fn ($query) => $query->where('aktif', true),
        ]);

        $ttdPersyaratans = $permohonan->layanan
            ->persyaratans
            ->where('butuh_ttd_warga', true);

        abort_if($ttdPersyaratans->isEmpty(), 404);

        $rules = [
            'ttd_warga' => ['sometimes', 'array'],
        ];

        foreach ($ttdPersyaratans as $persyaratan) {
            $mimes = collect(
                explode(',', $persyaratan->tipe_file ?? 'pdf,jpg,jpeg,png')
            )
                ->map(fn ($type) => trim($type))
                ->filter()
                ->implode(',');

            $maxSize = (int) ($persyaratan->maks_size ?: 10240);

            $rules['ttd_warga.' . $persyaratan->id] = [
                'sometimes',
                'required',
                'file',
                'mimes:' . $mimes,
                'max:' . min($maxSize, 10240),
            ];
        }

        $validated = $request->validate($rules);
        $uploadedFiles = $validated['ttd_warga'] ?? [];

        abort_if(
            empty($uploadedFiles),
            422,
            'Pilih minimal satu file tanda tangan untuk diunggah.'
        );

        $operationId = $documentService->beginFileOperation();

        try {
            DB::transaction(function () use (
                $request,
                $permohonan,
                $documentService,
                $uploadedFiles,
                $ttdPersyaratans
            ) {
                $locked = Permohonan::query()
                    ->lockForUpdate()
                    ->findOrFail($permohonan->id);

                abort_unless(
                    $request->user()->role === 'fo' &&
                    $request->user()->kelurahan_id === $locked->kelurahan_id &&
                    $locked->status === 'diajukan' &&
                    $locked->current_stage === 'fo_ttd_warga',
                    403
                );

                foreach ($uploadedFiles as $requirementId => $file) {
                    $persyaratan = $ttdPersyaratans->first(
                        fn ($item) => (int) $item->id === (int) $requirementId
                    );

                    abort_unless($persyaratan, 422);

                    $existingDocument = $locked->dokumenPersyaratans()
                        ->where('persyaratan_id', $persyaratan->id)
                        ->where('jenis', 'ttd_warga')
                        ->whereDoesntHave('dokumenPengganti')
                        ->exists();

                    abort_if(
                        $existingDocument,
                        409,
                        'Dokumen TTD sudah tersedia. Penggantian dokumen harus melalui proses revisi.'
                    );

                    $documentService->store(
                        $locked,
                        $persyaratan->id,
                        $file,
                        'ttd_warga',
                        'ttd_warga'
                    );
                }
            });

            $documentService->commitFileOperation($operationId);
        } catch (Throwable $exception) {
            $documentService->rollbackFileOperation($operationId);

            throw $exception;
        }

        return redirect()
            ->route('kelurahan.pengajuan.detail', $permohonan)
            ->with(
                'success',
                'Dokumen tanda tangan berhasil diunggah. Periksa detail pengajuan sebelum mengirim ke Kasi Pemerintahan.'
            );
    }

    public function detail(
        Request $request,
        Permohonan $permohonan,
        PermohonanTimeline $timeline,
        ApprovalStageService $workflow
    ) {
        $user = $request->user();

        abort_unless(
            $user->role === 'fo'
                && $user->kelurahan_id !== null
                && (int) $user->kelurahan_id === (int) $permohonan->kelurahan_id,
            403
        );

        $permohonan->load(array_merge(PermohonanTimeline::eagerLoads(), [
            'kelurahan',
            'layanan.templateSurat',
            'dokumenPersyaratans.persyaratan',
            'dokumenPersyaratans.dokumenPengganti',
            'penerbitanSurats.revocations',
        ]));

        $timeline->attachTo([$permohonan]);

        $arsip = $permohonan->dokumenPersyaratans
            ->where('jenis', 'arsip_surat')
            ->filter(fn ($dokumen) => !$dokumen->dokumenPengganti)
            ->sortByDesc('id')
            ->first();

        $penerbitanAktif = $permohonan->penerbitanSurats
            ->where('status', 'aktif')
            ->first();

        $pencabutanMenunggu = $penerbitanAktif
            ? $penerbitanAktif->revocations
                ->where('status', 'menunggu_konfirmasi')
                ->isNotEmpty()
            : false;

        $canComplete = $workflow->canComplete($user, $permohonan);

        $canSubmitTtdWarga = $workflow->canSubmitTtdWarga(
            $user,
            $permohonan
        );

        return view('kelurahan.detail', compact(
            'permohonan',
            'arsip',
            'penerbitanAktif',
            'pencabutanMenunggu',
            'canComplete',
            'canSubmitTtdWarga',
        ));
    }

    public function uploadArsipSurat(
        Request $request,
        Permohonan $permohonan,
        PermohonanDocumentService $documentService
    ) {
        abort_unless(
            $request->user()->role === 'fo' &&
            (int) $request->user()->kelurahan_id === (int) $permohonan->kelurahan_id &&
            $permohonan->status !== 'ditolak' &&
            $permohonan->status === 'diajukan' &&
            $permohonan->current_stage === 'fo_finalisasi',
            403
        );

        $permohonan->load([
            'layanan.persyaratans' => fn ($query) => $query->where('aktif', true),
        ]);
        $persyaratan = $permohonan->layanan->persyaratans
            ->sortByDesc('butuh_ttd_warga')
            ->first();

        if (!$persyaratan) {
            $persyaratanId = $permohonan->dokumenPersyaratans()
                ->value('persyaratan_id');
            $persyaratan = $persyaratanId
                ? Persyaratan::query()->find($persyaratanId)
                : null;
        }

        abort_if(
            !$persyaratan,
            422,
            'Tidak ada persyaratan dokumen untuk mengaitkan arsip surat.'
        );

        $maxSize = min((int) ($persyaratan->maks_size ?: 10240), 10240);
        $validated = $request->validate([
            'arsip_surat' => ['required', 'file', 'mimes:pdf,jpg,png', 'max:' . $maxSize],
        ]);

        $operationId = $documentService->beginFileOperation();

        try {
            DB::transaction(function () use (
                $request,
                $permohonan,
                $documentService,
                $validated,
                $persyaratan
            ) {
                $locked = Permohonan::query()
                    ->lockForUpdate()
                    ->findOrFail($permohonan->id);

                abort_unless(
                    $request->user()->role === 'fo' &&
                    (int) $request->user()->kelurahan_id === (int) $locked->kelurahan_id &&
                    $locked->status !== 'ditolak' &&
                    $locked->status === 'diajukan' &&
                    $locked->current_stage === 'fo_finalisasi',
                    403
                );

                $lockedRequirement = Persyaratan::query()
                    ->where('layanan_id', $locked->layanan_id)
                    ->whereKey($persyaratan->id)
                    ->first();

                abort_if(
                    !$lockedRequirement,
                    422,
                    'Tidak ada persyaratan dokumen untuk mengaitkan arsip surat.'
                );

                $previousArchive = $locked->dokumenPersyaratans()
                    ->where('jenis', 'arsip_surat')
                    ->whereDoesntHave('dokumenPengganti')
                    ->lockForUpdate()
                    ->first();

                $archive = $documentService->store(
                    $locked,
                    (int) $lockedRequirement->id,
                    $validated['arsip_surat'],
                    'arsip-surat',
                    'arsip_surat',
                    $previousArchive
                );

                $auditLog = new AuditLog();
                $auditLog->permohonan_id = $locked->id;
                $auditLog->dokumen_persyaratan_id = $archive->id;
                $auditLog->user_id = $request->user()->id;
                $auditLog->aksi = 'arsip_surat_diunggah';
                $auditLog->status_sebelum = $previousArchive ? 'arsip_surat' : null;
                $auditLog->status_sesudah = 'arsip_surat';
                $auditLog->catatan = 'Arsip surat bertanda tangan diunggah oleh FO.';
                $auditLog->save();
            });

            $documentService->commitFileOperation($operationId);
        } catch (Throwable $exception) {
            $documentService->rollbackFileOperation($operationId);
            throw $exception;
        }

        return redirect()
            ->route('kelurahan.index')
            ->with('success', 'Arsip surat berhasil diunggah.');
    }



    public function preview(
        Request $request,
        Permohonan $permohonan,
        SuratGenerator $suratGenerator,
        ApprovalStageService $workflow,
        PermohonanTimeline $timeline,
        SignerAccountResolver $signerResolver
    ) {
        abort_if($permohonan->status === 'ditolak', 403);

        $user = $request->user();
        $workflowReviewer = in_array($user->role, [
            'kasi_pemerintahan',
            'lurah',
            'kasi_umum',
            'sekcam',
            'camat',
        ], true);
        $sameKelurahanOrUnscoped = $user->kelurahan_id === null
            || (int) $user->kelurahan_id === (int) $permohonan->kelurahan_id;

        $canPreview = $workflowReviewer
            ? $workflow->canView($user, $permohonan)
            : (
                ($user->role === 'kecamatan' && $sameKelurahanOrUnscoped)
                || ($user->isKelurahan()
                    && $user->kelurahan_id !== null
                    && (int) $user->kelurahan_id === (int) $permohonan->kelurahan_id)
            );

        abort_unless($canPreview, 403);

        $permohonan->load(array_merge(PermohonanTimeline::eagerLoads(), [
            'layanan.templateSurat',
            'dokumenPersyaratans',
        ]));
        $timeline->attachTo([$permohonan]);

        $isFoFinalization = $permohonan->status === 'diajukan'
            && $permohonan->current_stage === 'fo_finalisasi'
            && filled($permohonan->nomor_surat);
        $isFinalPrint = $isFoFinalization
            || in_array($permohonan->status, ['disetujui', 'selesai'], true);
        $isFoTtdWargaDraft = $user->role === 'fo'
            && $user->kelurahan_id !== null
            && (int) $user->kelurahan_id === (int) $permohonan->kelurahan_id
            && $permohonan->status === 'diajukan'
            && $permohonan->current_stage === 'fo_ttd_warga';

        if (
            $isFinalPrint
            && (int) $permohonan->layanan_id === 10
            && blank($permohonan->no_kk)
        ) {
            return response()->view(
                'errors.nomor-kk-belum-diisi',
                [],
                422
            );
        }

        $usesLurahSignature = in_array(
            $permohonan->layanan->alur_tte,
            ['lurah_saja', 'lurah_dan_camat'],
            true
        ) && preg_match(
            '/\{\{\s*(?:nama_lurah|nip_lurah)\s*\}\}/',
            (string) $permohonan->layanan->templateSurat?->isi_template
        ) === 1;
        $template = (string) $permohonan->layanan->templateSurat?->isi_template;
        $usesCamatSignature = $permohonan->layanan->alur_tte === 'lurah_dan_camat'
            && preg_match(
                '/\{\{\s*(?:nama_pejabat|nip_pejabat)\s*\}\}/',
                $template
            ) === 1;
        $lurahResolution = $signerResolver->lurahFor($permohonan);
        $camatResolution = $signerResolver->camat();
        $hasLurahData = $lurahResolution->isReady();

        $signerProblems = [];
        if ($usesLurahSignature && !$lurahResolution->isReady()) {
            $signerProblems[] = $lurahResolution->reason;
        }
        if (
            ($usesLurahSignature || $usesCamatSignature || $hasLurahData)
            && $permohonan->layanan->alur_tte === 'lurah_dan_camat'
            && !$camatResolution->isReady()
        ) {
            $signerProblems[] = $camatResolution->reason;
        }

        if ($isFinalPrint && $signerProblems !== []) {
            return response()->view(
                'errors.pejabat-belum-diisi',
                ['message' => 'Data penandatangan belum lengkap: ' . implode('; ', $signerProblems) . '.'],
                422
            );
        }

        $surat = null;

        if (
            in_array(
                $permohonan->status,
                ['disetujui', 'selesai'],
                true
            )
            || $isFoTtdWargaDraft
            || (
                $permohonan->status === 'diajukan'
                && $permohonan->current_stage === 'fo_finalisasi'
                && filled($permohonan->nomor_surat)
            )
            || (
                $workflowReviewer
                && $permohonan->status === 'diajukan'
                && in_array($permohonan->current_stage, [
                    'kasi_pemerintahan_review',
                    'lurah_review',
                    'kasi_umum_review',
                    'sekcam_review',
                    'camat_review',
                ], true)
            )
        ) {
            $surat = $suratGenerator
                ->generate($permohonan);
        }

        $penerbitanBeromor = $permohonan->penerbitanSurats()
            ->where('status', 'aktif')
            ->whereNotNull('nomor_surat')
            ->where('nomor_surat', '<>', '')
            ->whereNotNull('verification_token')
            ->latest('id')
            ->first();
        $verificationUrl = $penerbitanBeromor
            ? route('verifikasi.show', $penerbitanBeromor->verification_token)
            : null;

        return view(
            'permohonan.preview',
            compact(
                'permohonan',
                'surat',
                'verificationUrl',
                'usesLurahSignature',
                'hasLurahData',
                'lurahResolution',
                'camatResolution',
                'isFoTtdWargaDraft',
                'isFinalPrint',
            )
        );
    }

    public function editRevisi(
        Request $request,
        Permohonan $permohonan,
        PermohonanService $service,
        PermohonanTimeline $timeline
    ) {
        $user = $request->user();

        abort_unless(
            $user->isKelurahan()
                && $user->kelurahan_id !== null
                && (int) $permohonan->kelurahan_id
                    === (int) $user->kelurahan_id,
            403
        );
        abort_if($permohonan->status === 'ditolak', 403);

        $isFoDraft = $user->role === 'fo'
            && $permohonan->status === 'diajukan'
            && in_array($permohonan->current_stage, [
                'fo_input',
                'fo_ttd_warga',
            ], true);

        $isRevision = $permohonan->status === 'revisi';

        abort_unless($isFoDraft || $isRevision, 404);

        $permohonan->load(array_merge(PermohonanTimeline::eagerLoads(), [
            'dokumenPersyaratans.persyaratan',
            'dokumenPersyaratans.documentReviews',
        ]));
        $timeline->attachTo([$permohonan]);

        $layanan = $permohonan->layanan;

        $fields = config(
            'surat.' . $permohonan->layanan_id,
            []
        );

        // Draft FO tidak membutuhkan audit revisi.
        $revisionStage = null;

        if ($isRevision) {
            $revisionAudit = AuditLog::query()
                ->where('permohonan_id', $permohonan->id)
                ->where('aksi', 'revisi_diminta')
                ->latest('id')
                ->first();

            $revisionStage = $revisionAudit?->stage;

            $validRevisionStages = [
                'kasi_pemerintahan_review',
                'lurah_review',
                'kasi_umum_review',
                'sekcam_review',
                'camat_review',
            ];

            abort_unless(
                in_array($revisionStage, $validRevisionStages, true),
                409,
                'Tahap yang meminta revisi tidak ditemukan atau tidak valid. Periksa audit log permohonan ini.'
            );
        }

        $revisionRequirements = $service->revisionRequirementsFor(
            $layanan,
            $permohonan,
            $revisionStage
        );
        $activeRevisionDocuments = $service->activeRevisionDocuments($permohonan);

        return view(
            'permohonan.edit',
            compact(
                'permohonan',
                'layanan',
                'revisionRequirements',
                'fields',
                'revisionStage',
                'isFoDraft',
                'activeRevisionDocuments'
            )
        );
    }

    public function updateRevisi(
        Request $request,
        Permohonan $permohonan,
        PermohonanService $service,
        NikEncryptionService $nikEncryptionService,
        ApprovalStageService $approvalStageService
        ) {
        $isFoDraft = $request->user()->role === 'fo' && $permohonan->current_stage === 'fo_input' && $permohonan->status !== 'revisi';
        $service->updateRevision(
            $request,
            $permohonan,
            $nikEncryptionService,
            $approvalStageService
        );

        return redirect()
            ->route('kelurahan.index')
            ->with(
                'success',
                'Pengajuan diperbaiki dan dikirim ke Kasi Pemerintahan.'
            );
    }

    public function printCitizenStatement(
        Request $request,
        Permohonan $permohonan,
        \App\Models\Persyaratan $persyaratan,
        NikEncryptionService $nikEncryptionService
    ) {
        abort_unless(
            $request->user()->role === 'fo' &&
            $request->user()->kelurahan_id === $permohonan->kelurahan_id &&
            $permohonan->status !== 'ditolak' &&
            in_array($permohonan->current_stage, [
                'fo_input',
                'fo_ttd_warga',
            ], true) &&
            $persyaratan->layanan_id === $permohonan->layanan_id &&
            $persyaratan->butuh_ttd_warga,
            403
        );

        $permohonan->load(['layanan.templateSurat', 'kelurahan']);
        $nikPlain = $nikEncryptionService->decrypt($permohonan->nik);
        $suratDraft = $persyaratan->nama === 'Form Santunan Kematian bertanda tangan ahli waris'
            ? app(\App\Services\SuratGenerator::class)->generate($permohonan)
            : null;

        return view('permohonan.statement', compact('permohonan', 'persyaratan', 'nikPlain', 'suratDraft'));
    }

    public function pencabutan(Request $request, Permohonan $permohonan, PencabutanSuratService $service)
    {
        abort_unless($request->user()->role === 'fo', 403, 'Hanya FO yang dapat mengajukan pencabutan.');

        $penerbitan = $permohonan->penerbitanSurats()
            ->where('status', 'aktif')
            ->latest('id')
            ->first();

        abort_unless($penerbitan, 404, 'Penerbitan aktif tidak ditemukan untuk pengajuan ini.');

        $validated = $request->validate([
            'alasan' => 'required|string',
        ]);

        try {
            $service->ajukanPencabutan($penerbitan, $request->user(), $validated['alasan']);

            return redirect()
                ->route('kelurahan.index')
                ->with('success', 'Pengajuan pencabutan surat berhasil diajukan dan menunggu konfirmasi.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()
                ->withErrors($e->errors())
                ->withInput();
        }
    }

    public function konfirmasiPencabutan(Request $request, PencabutanSurat $pencabutan, PencabutanSuratService $service)
    {
        abort_unless(
            $service->canConfirmPencabutan($pencabutan, $request->user()),
            403,
            'Hanya Lurah kelurahan terkait atau Camat yang berwenang mengonfirmasi pencabutan untuk alur ini.'
        );

        $validated = $request->validate([
            'hasil' => 'required|in:salah,tidak_salah',
            'catatan' => 'required|string',
        ]);

        try {
            $service->konfirmasiPencabutan($pencabutan, $request->user(), $validated['hasil'], $validated['catatan']);

            $label = $validated['hasil'] === 'salah' ? 'ditolak' : 'disetujui';

            return redirect()
                ->route('workflow.index')
                ->with('success', 'Konfirmasi pencabutan berhasil: ' . $label . '.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()
                ->withErrors($e->errors())
                ->withInput();
        }
    }
}

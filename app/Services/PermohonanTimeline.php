<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\DokumenPersyaratan;
use App\Models\Permohonan;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class PermohonanTimeline
{
    private const APPROVAL_STAGES = [
        'kasi_pemerintahan_review' => [
            'label' => 'Pemeriksaan Kasi Pemerintahan',
            'actor_relation' => 'kasiPemerintahanApprover',
            'time_field' => 'kasi_pemerintahan_at',
        ],
        'lurah_review' => [
            'label' => 'Lurah (TTE)',
            'actor_relation' => 'lurahApprover',
            'time_field' => 'lurah_at',
        ],
        'kasi_umum_review' => [
            'label' => 'Kasi Umum (teruskan)',
            'actor_relation' => 'kasiUmumApprover',
            'time_field' => 'kasi_umum_at',
        ],
        'sekcam_review' => [
            'label' => 'Sekcam (teruskan)',
            'actor_relation' => 'sekcamApprover',
            'time_field' => 'sekcam_at',
        ],
        'camat_review' => [
            'label' => 'Camat (TTE)',
            'actor_relation' => 'camatApprover',
            'time_field' => 'camat_at',
        ],
    ];

    private const STAGE_LABELS = [
        'fo_input' => 'Pengajuan FO',
        'fo_ttd_warga' => 'TTD Warga',
        'kasi_pemerintahan_review' => 'Pemeriksaan Kasi Pemerintahan',
        'lurah_review' => 'Lurah (TTE)',
        'kasi_umum_review' => 'Kasi Umum (teruskan)',
        'sekcam_review' => 'Sekcam (teruskan)',
        'camat_review' => 'Camat (TTE)',
        'fo_finalisasi' => 'Finalisasi FO',
    ];

    public static function eagerLoads(): array
    {
        return [
            'layanan.persyaratans',
            'pembuat',
            'penyelesai',
            'kasiPemerintahanApprover',
            'lurahApprover',
            'kasiUmumApprover',
            'sekcamApprover',
            'camatApprover',
            'timelineDocuments.dokumenPengganti',
            'auditLogs.user',
        ];
    }

    /** @param iterable<Permohonan> $permohonans */
    public function attachTo(iterable $permohonans): void
    {
        foreach ($permohonans as $permohonan) {
            $permohonan->setAttribute('status_timeline', $this->build($permohonan));
        }
    }

    /**
     * @return array<int, array{
     *     type: string,
     *     key: string,
     *     label: string,
     *     state: string,
     *     actor: ?string,
     *     at: ?CarbonInterface,
     *     details: ?string,
     *     stage: ?string
     * }>
     */
    public function build(Permohonan $permohonan): array
    {
        $permohonan->loadMissing(self::eagerLoads());

        $revisions = $permohonan->auditLogs
            ->where('aksi', 'revisi_diminta')
            ->sortBy('created_at')
            ->values();
        $latestRevisionAt = $revisions->last()?->created_at;
        $resubmissions = $permohonan->auditLogs
            ->where('aksi', 'kirim_ulang')
            ->sortBy('created_at')
            ->values();
        $revisionEvents = [];
        foreach ($revisions as $index => $revision) {
            $nextRevision = $revisions->get($index + 1);
            $resubmission = $resubmissions->first(
                fn (AuditLog $log): bool => $log->created_at->gt($revision->created_at)
                    && (!$nextRevision || $log->created_at->lt($nextRevision->created_at))
            );
            $revisionEvents[$revision->stage][] = $this->buildRevisionEvent($revision);
            if ($resubmission) {
                $revisionEvents[$revision->stage][] = $this->buildResubmissionEvent($resubmission);
            }
        }

        $steps = $this->stepsFor($permohonan);
        $isRejected = $permohonan->status === 'ditolak';
        $rejection = $isRejected
            ? $permohonan->auditLogs->firstWhere('aksi', 'permohonan_ditolak')
            : null;

        if ($isRejected) {
            $rejectingStage = $rejection?->stage;
            $rejectingIndex = collect($steps)->search(
                fn (array $step): bool => $rejectingStage !== null
                    && $step['key'] === $rejectingStage
            );
            if ($rejectingIndex !== false) {
                $steps = array_slice($steps, 0, $rejectingIndex);
            } else {
                $steps = array_values(array_filter(
                    $steps,
                    fn (array $step): bool => $step['key'] !== 'selesai'
                ));
            }
        }

        $timeline = [];
        foreach ($steps as $step) {
            $timeline[] = $this->buildStep(
                $permohonan,
                $step,
                $latestRevisionAt
            );

            foreach ($revisionEvents[$step['key']] ?? [] as $event) {
                $timeline[] = $event;
            }
        }

        if ($isRejected) {
            foreach ($revisionEvents[$rejection?->stage] ?? [] as $event) {
                $timeline[] = $event;
            }

            $timeline[] = [
                'type' => 'rejection',
                'key' => 'ditolak',
                'label' => 'Permohonan Ditolak',
                'state' => 'rejected',
                'actor' => $rejection?->user?->name,
                'at' => $rejection?->created_at,
                'details' => $rejection?->catatan ?? $permohonan->alasan_penolakan,
                'stage' => $rejection
                    ? (self::STAGE_LABELS[$rejection->stage] ?? $rejection->stage)
                    : 'Tahap tidak tercatat',
            ];

            return $timeline;
        }

        return $timeline;
    }

    private function stepsFor(Permohonan $permohonan): array
    {
        $steps = [
            ['key' => 'fo_input', 'label' => 'Pengajuan FO'],
        ];

        if ($permohonan->layanan->ttdWargaPersyaratans()->isNotEmpty()) {
            $steps[] = ['key' => 'fo_ttd_warga', 'label' => 'TTD Warga'];
        }

        $steps[] = [
            'key' => 'kasi_pemerintahan_review',
            'label' => self::APPROVAL_STAGES['kasi_pemerintahan_review']['label'],
        ];

        if ($permohonan->layanan->alur_tte !== 'tanpa_tte') {
            $steps[] = [
                'key' => 'lurah_review',
                'label' => self::APPROVAL_STAGES['lurah_review']['label'],
            ];

            if ($permohonan->layanan->alur_tte === 'lurah_dan_camat') {
                $steps[] = [
                    'key' => 'kasi_umum_review',
                    'label' => self::APPROVAL_STAGES['kasi_umum_review']['label'],
                ];
                $steps[] = [
                    'key' => 'sekcam_review',
                    'label' => self::APPROVAL_STAGES['sekcam_review']['label'],
                ];
                $steps[] = [
                    'key' => 'camat_review',
                    'label' => self::APPROVAL_STAGES['camat_review']['label'],
                ];
            }

            $steps[] = ['key' => 'fo_finalisasi', 'label' => 'Finalisasi FO'];
        }

        $steps[] = ['key' => 'selesai', 'label' => 'Selesai'];

        return $steps;
    }

    private function buildStep(
        Permohonan $permohonan,
        array $step,
        ?CarbonInterface $latestRevisionAt
    ): array {
        $key = $step['key'];
        $actor = null;
        $at = null;
        $completed = false;
        $details = null;

        if ($key === 'fo_input') {
            $resubmission = $permohonan->auditLogs
                ->where('aksi', 'kirim_ulang')
                ->sortByDesc('created_at')
                ->first();
            if ($resubmission && $this->afterRevision($resubmission->created_at, $latestRevisionAt)) {
                $at = $resubmission->created_at;
                $actor = $resubmission->user?->name ?? $permohonan->pembuat?->name;
                $completed = true;
            } elseif (!$latestRevisionAt) {
                $at = $permohonan->created_at;
                $actor = $permohonan->pembuat?->name
                    ?? $permohonan->auditLogs->firstWhere('aksi', 'pengajuan_dibuat')?->user?->name;
                $completed = $permohonan->current_stage !== 'fo_input';
            }
        } elseif ($key === 'fo_ttd_warga') {
            [$at, $actor, $completed] = $this->citizenSignatureProgress(
                $permohonan,
                $latestRevisionAt
            );
        } elseif (isset(self::APPROVAL_STAGES[$key])) {
            $stage = self::APPROVAL_STAGES[$key];
            $at = $permohonan->{$stage['time_field']};
            $actor = $permohonan->{$stage['actor_relation']}?->name;
            $completed = $this->afterRevision($at, $latestRevisionAt);
        } elseif ($key === 'fo_finalisasi') {
            $at = $this->completionTimestamp($permohonan);
            $actor = $permohonan->penyelesai?->name
                ?? $this->completionAudit($permohonan)?->user?->name;
            $completed = in_array($permohonan->status, ['disetujui', 'selesai'], true)
                && $this->afterRevision($at, $latestRevisionAt);
            $archive = $this->latestActiveDocument($permohonan, 'arsip_surat');
            if ($archive) {
                $archiveLog = $permohonan->auditLogs
                    ->first(fn (AuditLog $log): bool => $log->aksi === 'arsip_surat_diunggah'
                        && (int) $log->dokumen_persyaratan_id === (int) $archive->id);
                if (!$at) {
                    $at = $archive->created_at;
                    $actor = $archiveLog?->user?->name;
                }
                $details = 'Arsip diunggah'
                    . ($archiveLog?->user?->name ? ' oleh ' . $archiveLog->user->name : '')
                    . ($archive->created_at ? ' · ' . $archive->created_at->format('d/m/Y H:i') : '');
            }
        } elseif ($key === 'selesai') {
            $isFinished = in_array($permohonan->status, ['disetujui', 'selesai'], true);
            $at = $this->completionTimestamp($permohonan);
            $actor = $permohonan->penyelesai?->name
                ?? $this->completionAudit($permohonan)?->user?->name;
            if (!$at && $isFinished) {
                $lastApproval = $this->lastApproval($permohonan);
                $at = $lastApproval['at'];
                $actor = $actor ?? $lastApproval['actor'];
            }
            $completed = $isFinished && $this->afterRevision($at, $latestRevisionAt);
        }

        $state = $completed
            ? 'done'
            : ($this->isCurrentStep($permohonan, $key) ? 'current' : 'waiting');

        return [
            'type' => 'step',
            'key' => $key,
            'label' => $step['label'],
            'state' => $state,
            'actor' => $actor,
            'at' => $at,
            'details' => $details,
            'stage' => null,
        ];
    }

    private function citizenSignatureProgress(
        Permohonan $permohonan,
        ?CarbonInterface $latestRevisionAt
    ): array {
        $requirements = $permohonan->layanan->ttdWargaPersyaratans();
        $documents = $permohonan->timelineDocuments
            ->where('jenis', 'ttd_warga')
            ->whereIn('persyaratan_id', $requirements->pluck('id'))
            ->reject(fn ($document) => $document->dokumenPengganti !== null)
            ->groupBy('persyaratan_id');

        if ($requirements->isEmpty() || $requirements->contains(
            fn ($requirement): bool => $documents->get($requirement->id, collect())->isEmpty()
        )) {
            return [null, null, false];
        }

        $latestDocument = $documents
            ->map(fn (Collection $versions) => $versions->sortByDesc('created_at')->first())
            ->sortByDesc('created_at')
            ->first();
        $at = $latestDocument?->created_at;
        $transitionLog = $permohonan->auditLogs
            ->filter(fn (AuditLog $log): bool => $log->aksi === 'tahap_diperbarui'
                && $at
                && $log->created_at->gte($at))
            ->sortBy('created_at')
            ->first();

        return [
            $at,
            $transitionLog?->user?->name,
            $this->afterRevision($at, $latestRevisionAt),
        ];
    }

    private function buildRevisionEvent(AuditLog $revision): array
    {
        return [
            'type' => 'revision',
            'key' => 'revisi-' . $revision->id,
            'label' => 'Revisi diminta',
            'state' => 'event',
            'actor' => $revision->user?->name,
            'at' => $revision->created_at,
            'details' => $revision->catatan,
            'stage' => self::STAGE_LABELS[$revision->stage] ?? $revision->stage,
        ];
    }

    private function buildResubmissionEvent(AuditLog $resubmission): array
    {
        return [
            'type' => 'resubmission',
            'key' => 'kirim-ulang-' . $resubmission->id,
            'label' => 'Perbaikan dikirim ulang',
            'state' => 'event',
            'actor' => $resubmission->user?->name,
            'at' => $resubmission->created_at,
            'details' => null,
            'stage' => null,
        ];
    }

    private function latestActiveDocument(
        Permohonan $permohonan,
        string $jenis
    ): ?DokumenPersyaratan
    {
        return $permohonan->timelineDocuments
            ->where('jenis', $jenis)
            ->reject(fn ($document) => $document->dokumenPengganti !== null)
            ->sortByDesc('created_at')
            ->first();
    }

    private function completionTimestamp(Permohonan $permohonan): ?CarbonInterface
    {
        return $permohonan->selesai_at
            ?? $this->completionAudit($permohonan)?->created_at;
    }

    private function completionAudit(Permohonan $permohonan): ?AuditLog
    {
        return $permohonan->auditLogs
            ->first(fn (AuditLog $log): bool => $log->aksi === 'permohonan_selesai');
    }

    private function lastApproval(Permohonan $permohonan): array
    {
        $prefix = match ($permohonan->layanan->alur_tte) {
            'tanpa_tte' => 'kasiPemerintahan',
            'lurah_dan_camat' => 'camat',
            default => 'lurah',
        };
        $field = match ($prefix) {
            'kasiPemerintahan' => 'kasi_pemerintahan_at',
            'camat' => 'camat_at',
            default => 'lurah_at',
        };

        return [
            'at' => $permohonan->{$field},
            'actor' => $permohonan->{$prefix . 'Approver'}?->name,
        ];
    }

    private function isCurrentStep(Permohonan $permohonan, string $key): bool
    {
        if ($permohonan->status === 'ditolak') {
            return false;
        }

        if ($key === 'selesai') {
            return $permohonan->current_stage === 'selesai'
                && !in_array($permohonan->status, ['disetujui', 'selesai'], true);
        }

        return $permohonan->current_stage === $key;
    }

    private function afterRevision(
        ?CarbonInterface $at,
        ?CarbonInterface $latestRevisionAt
    ): bool {
        return $at !== null
            && ($latestRevisionAt === null || $at->gt($latestRevisionAt));
    }
}

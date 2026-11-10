<?php

namespace App\Observers;

use App\Models\AuditLog;
use App\Models\Permohonan;
use App\Models\PenerbitanSurat;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use RuntimeException;

class PermohonanObserver
{
    public function saving(Permohonan $permohonan): void
    {
        if (!$permohonan->exists) {
            return;
        }

        if (!$permohonan->isDirty('nomor_surat')) {
            return;
        }

        if (!filled($permohonan->nomor_surat)) {
            // Nomor surat dikosongkan: token dan penerbitan tidak boleh
            // dihapus atau diregenerasi. Biarkan tetap apa adanya.
            return;
        }

        // Penerbitan hanya dibuat otomatis jika permohonan BELUM punya
        // penerbitan sama sekali (status apa pun). Jika sudah punya, jangan
        // buat baru dan jangan ubah token.
        $penerbitan = $permohonan->penerbitanSurats()
            ->latest('id')
            ->first();

        if (!$penerbitan) {
            // Belum ada penerbitan untuk permohonan ini: buat satu
            // penerbitan baru. Ini hanya terjadi pada penerbitan pertama,
            // bukan setiap kali permohonan disimpan ulang.
            $token = $this->generateUniqueToken();

            $penerbitan = PenerbitanSurat::create([
                'permohonan_id' => $permohonan->id,
                'nomor_surat' => $permohonan->nomor_surat,
                'verification_token' => $token,
                'tanggal_terbit' => now(),
                'status' => 'aktif',
                'is_tte' => false,
                'diterbitkan_oleh' => Auth::id() ?? $permohonan->dibuat_oleh,
            ]);
        } else {
            // Penerbitan sudah ada (status apa pun): gunakan penerbitan
            // terbaru, perbarui nomor_surat. Jangan buat penerbitan baru
            // dan jangan regenerasi token.
            $penerbitan->update([
                'nomor_surat' => $permohonan->nomor_surat,
            ]);

            $token = $penerbitan->verification_token;
        }

        // permohonans.verifikasi_token hanya ditulis kembali sebagai fallback
        // baca untuk kompatibilitas dengan kode dan tes lama yang masih
        // memakai kolom ini. Sumber kebenaran tetap
        // penerbitan_surats.verification_token.
        $permohonan->verifikasi_token = $token;
    }

    private function generateUniqueToken(): string
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $token = Str::random(24);

            if (!PenerbitanSurat::query()
                ->where('verification_token', $token)
                ->exists()) {
                return $token;
            }
        }

        throw new RuntimeException(
            'Unable to generate a unique verification token.'
        );
    }

    /**
     * Catat saat permohonan pertama kali dibuat.
     */
    public function created(Permohonan $permohonan): void
    {
        if (!$permohonan->status) {
            return;
        }

        AuditLog::create([
            'permohonan_id' => $permohonan->id,
            'user_id' => Auth::id() ?? $permohonan->dibuat_oleh,
            'aksi' => 'pengajuan_dibuat',
            'status_sebelum' => null,
            'status_sesudah' => $permohonan->status,
            'catatan' => $permohonan->current_stage === 'fo_input'
                ? 'Draf permohonan dibuat dan menunggu dilengkapi FO.'
                : 'Pengajuan dibuat dan dikirim untuk pemeriksaan.',
        ]);
    }

    /**
     * Catat setiap perubahan status workflow.
     */
    public function updated(Permohonan $permohonan): void
    {
        $stageChanged = $permohonan->wasChanged('current_stage');
        $statusChanged = $permohonan->wasChanged('status');
        $isRejection = $statusChanged && $permohonan->status === 'ditolak';

        if (!$stageChanged && !$statusChanged) {
            return;
        }

        if ($isRejection) {
            // The workflow service records the reviewer, stage, and reason atomically.
            return;
        }

        if ($stageChanged) {
            $stageLabels = [
                'fo_input' => 'Input FO',
                'kasi_pemerintahan_review' => 'Pemeriksaan Kasi Pemerintahan',
                'lurah_review' => 'Pemeriksaan Lurah',
                'kasi_umum_review' => 'Pemeriksaan Kasi Umum',
                'sekcam_review' => 'Pemeriksaan Sekcam',
                'camat_review' => 'Persetujuan Camat',
                'selesai' => 'Selesai',
            ];
            $stageBefore = $permohonan->getOriginal('current_stage');
            $stageAfter = $permohonan->current_stage;

            AuditLog::create([
                'permohonan_id' => $permohonan->id,
                'user_id' => Auth::id() ?? $permohonan->dibuat_oleh,
                'aksi' => 'tahap_diperbarui',
                'status_sebelum' => $permohonan->status,
                'status_sesudah' => $permohonan->status,
                'catatan' => sprintf(
                    'Tahap berpindah dari %s ke %s.',
                    $stageLabels[$stageBefore] ?? $stageBefore ?? 'belum diatur',
                    $stageLabels[$stageAfter] ?? $stageAfter
                ),
            ]);
        }

        if (!$statusChanged) {
            return;
        }

        $statusSebelum = $permohonan->getOriginal('status');
        $statusSesudah = $permohonan->status;

        $aksi = $this->resolveAction(
            $statusSebelum,
            $statusSesudah
        );

        $catatan = $this->resolveNote($permohonan, $aksi);

        AuditLog::create([
            'permohonan_id' => $permohonan->id,
            'user_id' => Auth::id() ?? $permohonan->diproses_oleh ?? $permohonan->selesai_oleh ?? $permohonan->dibuat_oleh,
            'aksi' => $aksi,
            'status_sebelum' => $statusSebelum,
            'status_sesudah' => $statusSesudah,
            'catatan' => $catatan,
        ]);
    }

    private function resolveAction(
        ?string $sebelum,
        ?string $sesudah
    ): string {
        return match ([$sebelum, $sesudah]) {
            ['diajukan', 'revisi'] =>
                'permohonan_revisi',

            ['disetujui', 'revisi'] =>
                'permohonan_dibuka_kembali',

            ['revisi', 'diajukan'] =>
                'kirim_ulang',

            ['diajukan', 'disetujui'] =>
                'permohonan_disetujui',

            ['disetujui', 'selesai'] =>
                'permohonan_selesai',

            default =>
                'perubahan_status',
        };
    }

    private function resolveNote(
        Permohonan $permohonan,
        string $aksi
    ): ?string {
        return match ($aksi) {
            'permohonan_revisi' =>
                $permohonan->catatan_revisi
                    ?: 'Pengajuan dikembalikan untuk revisi.',

            'permohonan_dibuka_kembali' =>
                $permohonan->catatan_revisi
                    ?: 'Pengajuan yang sebelumnya disetujui dibuka kembali untuk revisi.',

            'kirim_ulang' =>
                'Pengajuan diperbaiki dan dikirim ulang ke Kecamatan.',

            'permohonan_disetujui' =>
                'Pengajuan disetujui oleh Kecamatan.',

            'permohonan_selesai' =>
                'Pengajuan ditandai selesai.',

            default =>
                'Status pengajuan diperbarui.',
        };
    }
}

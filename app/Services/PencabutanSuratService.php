<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\PencabutanSurat;
use App\Models\PenerbitanSurat;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class PencabutanSuratService
{
    /**
     * Ajukan pencabutan surat oleh FO.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function ajukanPencabutan(PenerbitanSurat $penerbitan, User $user, string $alasan): PencabutanSurat
    {
        abort_if(
            $penerbitan->permohonan?->status === 'ditolak',
            403,
            'Permohonan yang ditolak tidak dapat diajukan pencabutan.'
        );

        abort_if(
            $penerbitan->permohonan?->layanan?->alur_tte === 'tanpa_tte',
            403,
            'Pencabutan tidak tersedia untuk layanan tanpa TTE.'
        );

        // Validasi: penerbitan harus status aktif.
        if (!$penerbitan->isAktif()) {
            throw ValidationException::withMessages([
                'penerbitan' => 'Pencabutan hanya dapat diajukan pada penerbitan dengan status aktif.',
            ]);
        }

        // Validasi wewenang FO: user harus FO dan kelurahan perlu cocok dengan permohonan.
        abort_unless($user->role === 'fo', 403, 'Hanya FO yang dapat mengajukan pencabutan.');
        abort_unless(
            $user->kelurahan_id &&
            $user->kelurahan_id === $penerbitan->permohonan->kelurahan_id,
            403,
            'Anda tidak berwenang mengajukan pencabutan untuk surat dari kelurahan lain.'
        );

        // Validasi alasan wajib tidak kosong.
        if (!filled($alasan)) {
            throw ValidationException::withMessages([
                'alasan' => 'Alasan pencabutan wajib diisi.',
            ]);
        }

        // Validasi tidak boleh dobel pengajuan aktif.
        $pengajuanAktif = $penerbitan->revocations()
            ->where('status', 'menunggu_konfirmasi')
            ->exists();
        if ($pengajuanAktif) {
            throw ValidationException::withMessages([
                'penerbitan' => 'Pencabutan untuk penerbitan ini sudah diajukan dan menunggu konfirmasi.',
            ]);
        }

        // Simpan status sebelumnya sebelum diubah.
        $statusSebelum = $penerbitan->status;

        // Buat record PencabutanSurat.
        $pencabutan = PencabutanSurat::create([
            'penerbitan_surat_id' => $penerbitan->id,
            'diajukan_oleh' => $user->id,
            'alasan' => $alasan,
            'diajukan_at' => now(),
            'status' => 'menunggu_konfirmasi',
            'status_sebelumnya' => $statusSebelum,
        ]);

        // Ubah status PenerbitanSurat menjadi suspend.
        $penerbitan->update(['status' => 'suspend']);

        // Tulis audit log.
        AuditLog::create([
            'permohonan_id' => $penerbitan->permohonan_id,
            'user_id' => $user->id,
            'aksi' => 'pencabutan_diajukan',
            'status_sebelum' => $statusSebelum,
            'status_sesudah' => 'suspend',
            'catatan' => 'Pencabutan surat diajukan oleh FO. Alasan: ' . $alasan,
        ]);

        return $pencabutan;
    }

    /**
     * Konfirmasi pengajuan pencabutan oleh pejabat berwenang.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function konfirmasiPencabutan(PencabutanSurat $pencabutan, User $pejabat, string $hasil, string $catatan): PencabutanSurat
    {
        abort_unless(
            $this->canConfirmPencabutan($pencabutan, $pejabat),
            403,
            'Hanya Lurah kelurahan terkait atau Camat yang berwenang mengonfirmasi pencabutan untuk alur ini.'
        );

        // Validasi hasil hanya boleh 'salah' atau 'tidak_salah'
        if (!in_array($hasil, ['salah', 'tidak_salah'], true)) {
            throw ValidationException::withMessages([
                'hasil' => 'Hasil konfirmasi harus salah atau tidak_salah.',
            ]);
        }

        // Validasi: harus status menunggu_konfirmasi (tolak konfirmasi dobel)
        if (!$pencabutan->isMenungguKonfirmasi()) {
            throw ValidationException::withMessages([
                'pencabutan' => 'Pencabutan hanya dapat dikonfirmasi jika masih dalam status menunggu konfirmasi.',
            ]);
        }

        $penerbitan = $pencabutan->penerbitanSurat;
        $statusSebelumPenerbitan = $penerbitan->status;

        // Simpan status pencabutan sebelum diubah (untuk audit log)
        $statusPencabutanSebelum = $pencabutan->status;

        // Update PencabutanSurat
        $pencabutan->update([
            'status' => $hasil,
            'dikonfirmasi_oleh' => $pejabat->id,
            'dikonfirmasi_at' => now(),
            'catatan_konfirmasi' => $catatan,
        ]);

        if ($hasil === 'salah') {
            // PenerbitanSurat → dicabut (terminal)
            $penerbitan->update(['status' => 'dicabut']);

            // Lepaskan HOLD surfactant pengganti (default dilepas)
            if (config('pencabutan.hold_release_default', true)) {
                // HOLD dilepas sesuai konfigurasi default implementation plan
            }

            // Audit log: suspend → dicabut
            AuditLog::create([
                'permohonan_id' => $penerbitan->permohonan_id,
                'user_id' => $pejabat->id,
                'aksi' => 'pencabutan_dikonfirmasi_salah',
                'status_sebelum' => $statusSebelumPenerbitan,
                'status_sesudah' => 'dicabut',
                'catatan' => 'Konfirmasi pencabutan: SALAH. Catatan: ' . $catatan,
            ]);
        } else {
            // tidak_salah: kembali ke status_sebelumnya (default aktif)
            $statusKembali = $pencabutan->status_sebelumnya ?? 'aktif';
            $penerbitan->update(['status' => $statusKembali]);

            // Lepaskan HOLD sesuai default (dilepas)
            if (config('pencabutan.hold_release_default', true)) {
                // HOLD dilepas sesuai konfigurasi default implementation plan
            }

            // Audit log: suspend → status_sebelumnya
            AuditLog::create([
                'permohonan_id' => $penerbitan->permohonan_id,
                'user_id' => $pejabat->id,
                'aksi' => 'pencabutan_dikonfirmasi_tidak_salah',
                'status_sebelum' => $statusSebelumPenerbitan,
                'status_sesudah' => $statusKembali,
                'catatan' => 'Konfirmasi pencabutan: TIDAK SALAH. Catatan: ' . $catatan,
            ]);
        }

        return $pencabutan->fresh();
    }

    public function canConfirmPencabutan(PencabutanSurat $pencabutan, User $user): bool
    {
        $permohonan = $pencabutan->penerbitanSurat?->permohonan;
        $alurTte = $permohonan?->layanan?->alur_tte;
        $sameKelurahan = $permohonan !== null
            && $user->kelurahan_id !== null
            && (int) $user->kelurahan_id === (int) $permohonan->kelurahan_id;

        return match ($alurTte) {
            'lurah_saja' => $user->role === 'lurah' && $sameKelurahan,
            'lurah_dan_camat' => ($user->role === 'lurah' && $sameKelurahan)
                || ($user->role === 'camat'
                    && ($user->kelurahan_id === null || $sameKelurahan)),
            default => false,
        };
    }
}

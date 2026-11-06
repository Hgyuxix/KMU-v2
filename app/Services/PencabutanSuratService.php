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
}

<?php

namespace App\Services;

use App\Models\Permohonan;
use Illuminate\Support\Facades\DB;

class NomorSuratService
{
    /**
     * Alokasikan nomor surat resmi untuk permohonan.
     * Jika permohonan sudah memiliki nomor_surat, nomor tersebut tidak diubah.
     */
    public function alokasi(Permohonan $permohonan): string
    {
        if (filled($permohonan->nomor_surat)) {
            return $permohonan->nomor_surat;
        }

        return DB::transaction(function () use ($permohonan): string {
            if ($permohonan->exists) {
                $persistedNomor = Permohonan::query()
                    ->whereKey($permohonan->id)
                    ->value('nomor_surat');

                if (filled($persistedNomor)) {
                    $permohonan->nomor_surat = $persistedNomor;
                    return $persistedNomor;
                }
            }

            $tahun = (int) now()->year;
            $urutan = $this->nextSequence($tahun);
            $nomorSurat = $this->formatNomorSurat($urutan, $tahun);

            $permohonan->nomor_surat = $nomorSurat;

            if ($permohonan->exists) {
                $permohonan->save();
            }

            return $nomorSurat;
        });
    }

    /**
     * Dapatkan urutan berikutnya untuk tahun tertentu secara atomik.
     * Menggunakan pola UPDATE ... nilai_terakhir = nilai_terakhir + 1 yang aman
     * untuk konkurensi di MySQL dan SQLite.
     */
    public function nextSequence(int $tahun): int
    {
        return DB::transaction(function () use ($tahun): int {
            $exists = DB::table('nomor_surat_counters')
                ->where('tahun', $tahun)
                ->exists();

            if (!$exists) {
                $initialMax = $this->getInitialCounterForYear($tahun);

                DB::table('nomor_surat_counters')->insertOrIgnore([
                    'tahun' => $tahun,
                    'nilai_terakhir' => $initialMax,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('nomor_surat_counters')
                ->where('tahun', $tahun)
                ->increment('nilai_terakhir');

            return (int) DB::table('nomor_surat_counters')
                ->where('tahun', $tahun)
                ->value('nilai_terakhir');
        });
    }

    /**
     * Format nomor surat standar: 470/{urutan 4 digit atau lebih}/KMU/{tahun}.
     * Nilai di atas 9999 tidak terpotong.
     */
    public function formatNomorSurat(int $urutan, int $tahun): string
    {
        return sprintf(
            '470/%s/KMU/%d',
            str_pad((string) $urutan, 4, '0', STR_PAD_LEFT),
            $tahun
        );
    }

    /**
     * Cari nilai urutan terbesar dari nomor_surat yang sudah ada di database
     * untuk tahun berjalan agar nomor baru tidak bentrok dengan nomor lama berbasis ID.
     */
    public function getInitialCounterForYear(int $tahun): int
    {
        $nomorList = Permohonan::query()
            ->whereNotNull('nomor_surat')
            ->where('nomor_surat', 'like', "%/{$tahun}")
            ->pluck('nomor_surat');

        $max = 0;
        foreach ($nomorList as $nomor) {
            if (preg_match('#^470/(\d+)/KMU/' . $tahun . '(?:[^\d].*)?$#', (string) $nomor, $matches)) {
                $val = (int) $matches[1];
                if ($val > $max) {
                    $max = $val;
                }
            }
        }

        return $max;
    }
}

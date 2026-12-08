<?php

namespace App\Services;

use App\Models\Kelurahan;
use App\Models\Permohonan;
use App\Models\RegistrasiSurat;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegistrasiSuratService
{
    public function nextSequence(int $kelurahanId, int $tahun): int
    {
        return DB::transaction(function () use ($kelurahanId, $tahun): int {
            DB::table('registrasi_buku_counters')->insertOrIgnore([
                'kelurahan_id' => $kelurahanId,
                'tahun' => $tahun,
                'nilai_terakhir' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $counter = DB::table('registrasi_buku_counters')
                ->where('kelurahan_id', $kelurahanId)
                ->where('tahun', $tahun)
                ->lockForUpdate()
                ->first();

            if (!$counter) {
                throw new \RuntimeException('Counter registrasi buku tidak dapat disiapkan.');
            }

            DB::table('registrasi_buku_counters')
                ->where('id', $counter->id)
                ->increment('nilai_terakhir');

            return (int) $counter->nilai_terakhir + 1;
        });
    }

    public function formatNomor(
        int $urutan,
        string $kodeRegistrasi,
        Carbon $tanggal,
        int $tahun
    ): string {
        return sprintf(
            '%s/470/%s/%s/%d',
            str_pad((string) $urutan, 2, '0', STR_PAD_LEFT),
            $kodeRegistrasi,
            $this->bulanRomawi($tanggal->month),
            $tahun
        );
    }

    public function alokasi(
        Permohonan $permohonan,
        Carbon $tanggalRegistrasi,
        int $userId
    ): RegistrasiSurat {
        return DB::transaction(function () use ($permohonan, $tanggalRegistrasi, $userId): RegistrasiSurat {
            // Serialisasi berdasarkan permohonan agar retry atau submit ganda
            // selalu mengembalikan nomor buku yang pertama dialokasikan.
            $lockedPermohonan = Permohonan::query()
                ->lockForUpdate()
                ->findOrFail($permohonan->id);

            $existing = RegistrasiSurat::query()
                ->where('permohonan_id', $lockedPermohonan->id)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return $existing;
            }

            $kelurahan = Kelurahan::query()
                ->lockForUpdate()
                ->findOrFail($lockedPermohonan->kelurahan_id);
            $kodeRegistrasi = trim((string) $kelurahan->kode_registrasi);

            if ($kodeRegistrasi === '') {
                throw ValidationException::withMessages([
                    'tanggal_registrasi' => 'Kode registrasi kelurahan belum diatur. Hubungi administrator.',
                ]);
            }

            $tahun = (int) $tanggalRegistrasi->year;
            $nomorUrut = $this->nextSequence((int) $kelurahan->id, $tahun);

            return RegistrasiSurat::create([
                'permohonan_id' => $lockedPermohonan->id,
                'kelurahan_id' => $kelurahan->id,
                'tahun' => $tahun,
                'nomor_urut' => $nomorUrut,
                'nomor_registrasi' => $this->formatNomor(
                    $nomorUrut,
                    $kodeRegistrasi,
                    $tanggalRegistrasi,
                    $tahun
                ),
                'tanggal_registrasi' => $tanggalRegistrasi->toDateString(),
                'diregistrasi_oleh' => $userId,
            ]);
        });
    }

    private function bulanRomawi(int $bulan): string
    {
        return [
            1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV',
            5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII',
            9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII',
        ][$bulan] ?? throw new \InvalidArgumentException('Bulan registrasi tidak valid.');
    }
}

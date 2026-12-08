<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Reconcile the historical SQL patch with the reproducible catalogue.
     *
     * Names identify services and requirements; database IDs are deliberately
     * not used. Existing alias rows are retained (but made inactive) so old
     * document relations remain intact without creating a second active slot.
     */
    public function up(): void
    {
        $now = now();

        foreach ($this->requirements() as $requirement) {
            $layanan = DB::table('layanans')
                ->where('nama', $requirement['layanan'])
                ->first(['id']);

            if (!$layanan) {
                continue;
            }

            $names = array_values(array_unique(array_merge(
                [$requirement['nama']],
                $requirement['aliases']
            )));
            $records = DB::table('persyaratans')
                ->where('layanan_id', $layanan->id)
                ->whereIn('nama', $names)
                ->orderBy('id')
                ->get();
            $canonical = $records->firstWhere('nama', $requirement['nama']);

            $attributes = [
                'wajib' => true,
                'butuh_ttd_warga' => true,
                'tipe_file' => 'pdf,jpg,jpeg,png',
                'maks_size' => 5120,
                'jumlah_file' => 1,
                'multiple' => false,
                'aktif' => true,
                'updated_at' => $now,
            ];

            if (!$canonical && $records->isNotEmpty()) {
                $canonical = $records->first();
                DB::table('persyaratans')->where('id', $canonical->id)->update(
                    array_merge($attributes, ['nama' => $requirement['nama']])
                );
            } elseif ($canonical) {
                DB::table('persyaratans')->where('id', $canonical->id)
                    ->update($attributes);
            } else {
                $id = DB::table('persyaratans')->insertGetId(array_merge(
                    $attributes,
                    [
                        'layanan_id' => $layanan->id,
                        'nama' => $requirement['nama'],
                        'created_at' => $now,
                    ]
                ));
                $canonical = (object) ['id' => $id];
            }

            // Preserve legacy rows and their relations, but prevent them from
            // becoming duplicate active upload requirements for new requests.
            DB::table('persyaratans')
                ->where('layanan_id', $layanan->id)
                ->whereIn('nama', $requirement['aliases'])
                ->where('id', '<>', $canonical->id)
                ->update(['aktif' => false, 'updated_at' => $now]);
        }
    }

    /**
     * This migration only normalizes configuration. Reversing it would risk
     * reactivating duplicate requirements or changing historical semantics.
     */
    public function down(): void
    {
        // Intentionally no-op: never delete or reactivate historical records.
    }

    private function requirements(): array
    {
        return [
            [
                'layanan' => 'Surat Pernyataan Belum Menikah',
                'nama' => 'Surat bertanda tangan dan bermaterai (hasil scan)',
                'aliases' => [
                    'Surat Pengantar Cerai ditandatangani pemohon (hasil scan)',
                ],
            ],
            [
                'layanan' => 'Surat Keterangan Penghasilan Orang Tua',
                'nama' => 'Surat Keterangan Penghasilan bermaterai',
                'aliases' => [],
            ],
            [
                'layanan' => 'Surat Keterangan Beda Nama (Satu Orang yang Sama)',
                'nama' => 'Surat bertanda tangan dan bermaterai (hasil scan)',
                'aliases' => [],
            ],
            [
                'layanan' => 'Surat Keterangan Ahli Waris',
                'nama' => 'Surat bertanda tangan dan bermaterai (hasil scan)',
                'aliases' => [],
            ],
        ];
    }
};

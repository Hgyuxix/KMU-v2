<?php

namespace App\Services;

use App\Models\PejabatKecamatan;
use App\Models\Permohonan;

class SignerAccountResolver
{
    public function lurahFor(Permohonan $permohonan): SignerResolution
    {
        $kelurahan = $permohonan->kelurahan;

        if ($kelurahan === null) {
            return new SignerResolution(
                null,
                null,
                'permohonan belum memiliki kelurahan'
            );
        }

        if (blank($kelurahan->nama_lurah)) {
            return new SignerResolution(
                null,
                null,
                'nama Lurah kelurahan ini belum diisi'
            );
        }

        if (blank($kelurahan->nip_lurah)) {
            return new SignerResolution(
                $kelurahan->nama_lurah,
                null,
                'NIP Lurah kelurahan ini belum diisi'
            );
        }

        return new SignerResolution(
            $kelurahan->nama_lurah,
            $kelurahan->nip_lurah
        );
    }

    public function camat(): SignerResolution
    {
        $pejabat = PejabatKecamatan::query()->first();

        if ($pejabat === null || blank($pejabat->nama_camat)) {
            return new SignerResolution(
                null,
                null,
                'nama Camat belum diisi'
            );
        }

        if (blank($pejabat->nip_camat)) {
            return new SignerResolution(
                $pejabat->nama_camat,
                null,
                'NIP Camat belum diisi'
            );
        }

        return new SignerResolution(
            $pejabat->nama_camat,
            $pejabat->nip_camat
        );
    }
}

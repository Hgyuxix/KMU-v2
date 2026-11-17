<?php

namespace App\Services;

use App\Models\Permohonan;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class SignerAccountResolver
{
    public function lurahFor(Permohonan $permohonan): SignerResolution
    {
        $kelurahanId = $permohonan->kelurahan_id;

        if ($kelurahanId === null) {
            return new SignerResolution(
                null,
                'permohonan belum memiliki kelurahan'
            );
        }

        return $this->resolve(
            User::query()
                ->where('role', 'lurah')
                ->where('kelurahan_id', $kelurahanId),
            'Lurah'
        );
    }

    public function camat(): SignerResolution
    {
        return $this->resolve(
            User::query()->where('role', 'camat'),
            'Camat'
        );
    }

    private function resolve(Builder $query, string $title): SignerResolution
    {
        $users = $query
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        if ($users->isEmpty()) {
            return new SignerResolution(
                null,
                "akun {$title} aktif tidak ditemukan"
            );
        }

        if ($users->count() > 1) {
            return new SignerResolution(
                null,
                "terdapat lebih dari satu akun {$title} aktif"
            );
        }

        $user = $users->first();

        if (blank($user->nip)) {
            return new SignerResolution(
                $user,
                "NIP akun {$title} aktif belum diisi"
            );
        }

        if (blank($user->name)) {
            return new SignerResolution(
                $user,
                "nama akun {$title} aktif belum diisi"
            );
        }

        return new SignerResolution($user);
    }
}

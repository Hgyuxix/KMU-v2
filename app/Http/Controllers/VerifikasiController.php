<?php

namespace App\Http\Controllers;

use App\Models\PenerbitanSurat;

class VerifikasiController extends Controller
{
    public function show(string $token)
    {
        $penerbitan = PenerbitanSurat::query()
            ->select([
                'id',
                'permohonan_id',
                'nomor_surat',
                'tanggal_terbit',
                'status',
                'digantikan_oleh_id',
            ])
            ->with([
                'permohonan:id,layanan_id,status',
                'permohonan.layanan:id,nama',
                'digantikanOleh:id,nomor_surat,verification_token',
            ])
            ->where('verification_token', $token)
            ->whereIn('status', ['aktif', 'suspend', 'dicabut', 'digantikan'])
            ->first();

        if (!$penerbitan) {
            return $this->unavailable();
        }

        if ($penerbitan->permohonan?->status === 'ditolak') {
            return $this->unavailable();
        }

        $tanggalSurat = $penerbitan->tanggal_terbit
            ? \Carbon\Carbon::parse($penerbitan->tanggal_terbit)
            : null;

        $replacement = $penerbitan->status === 'digantikan'
            ? $penerbitan->digantikanOleh
            : null;

        return response()->view('verifikasi.show', [
            'penerbitan' => $penerbitan,
            'tanggalSurat' => $tanggalSurat,
            'layanan' => $penerbitan->permohonan?->layanan?->nama,
            'replacement' => $replacement,
            'instansi' => config('app.name', 'Kecamatan Magelang Utara'),
        ])->header('Cache-Control', 'no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function unavailable()
    {
        return response('Tidak ditemukan atau sudah tidak berlaku', 404)
            ->header('Cache-Control', 'no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }
}

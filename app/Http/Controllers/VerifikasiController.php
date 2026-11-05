<?php

namespace App\Http\Controllers;

use App\Models\PenerbitanSurat;
use App\Models\Permohonan;

class VerifikasiController extends Controller
{
    public function show(string $token)
    {
        $penerbitan = PenerbitanSurat::with(['permohonan.layanan'])
            ->where('verification_token', $token)
            ->whereIn('status', ['aktif', 'suspend', 'dicabut', 'digantikan'])
            ->first();

        if (!$penerbitan) {
            return $this->unavailable();
        }

        $permohonan = $penerbitan->permohonan;
        $tanggalSurat = $penerbitan->tanggal_terbit
            ? \Carbon\Carbon::parse($penerbitan->tanggal_terbit)
            : null;

        $replacementNomorSurat = null;
        $replacementToken = null;
        if ($penerbitan->status === 'digantikan' && $penerbitan->digantikan_oleh_id) {
            $replacement = PenerbitanSurat::where('id', $penerbitan->digantikan_oleh_id)
                ->first();
            if ($replacement) {
                $replacementNomorSurat = $replacement->nomor_surat;
                $replacementToken = $replacement->verification_token;
            }
        }

        return response()->view('verifikasi.show', [
            'penerbitan_surat' => $penerbitan,
            'penerbitan' => $penerbitan,
            'permohonan' => $permohonan,
            'tanggalSurat' => $tanggalSurat,
            'replacementNomorSurat' => $replacementNomorSurat,
            'replacementToken' => $replacementToken,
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

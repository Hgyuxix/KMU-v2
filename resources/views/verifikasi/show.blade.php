<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta name="robots" content="noindex,nofollow">
        <title>Verifikasi Surat — Kecamatan Magelang Utara</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>

    <body style="background:#f8fafc;min-height:100vh;display:flex;align-items:center;justify-content:center">
        <div style="max-width:420px;width:100%;margin:20px;background:#fff;border:1px solid #e5e9f0;border-radius:16px;padding:32px;text-align:center">
            <img src="{{ asset('assets/logo-kota-magelang.png') }}" alt="Logo Kota Magelang" style="height:48px;margin-bottom:16px">

            @if($penerbitan)
                @php
                    $statusBadge = [
                        'aktif' => ['bg-green-100', 'text-green-700', 'Sah'],
                        'suspend' => ['bg-yellow-100', 'text-yellow-700', 'Dalam Peninjauan'],
                        'dicabut' => ['bg-red-100', 'text-red-700', 'Dicabut'],
                        'digantikan' => ['bg-blue-100', 'text-blue-700', 'Digantikan'],
                    ][$penerbitan->status ?? 'aktif'];
                @endphp

                <div style="width:56px;height:56px;border-radius:999px;background:{{ $statusBadge[0] }};color:{{ $statusBadge[1] }};display:flex;align-items:center;justify-content:center;font-size:28px;margin:0 auto 14px">
                    @if($penerbitan->status === 'aktif') ✓ @elseif($penerbitan->status === 'suspend') … @elseif($penerbitan->status === 'dicabut') ✕ @else ↻ @endif
                </div>
                <h1 style="font-size:19px;margin:0 0 6px">{{ $statusBadge[2] }}</h1>

                @if($penerbitan->status === 'suspend')
                    <p style="color:#64748b;font-size:13px;margin:0 0 20px">Surat sedang dalam peninjauan.</p>
                @elseif($penerbitan->status === 'dicabut')
                    <p style="color:#64748b;font-size:13px;margin:0 0 20px">
                        Surat telah dicabut.
                        @if($tanggalSurat)
                            <br>Tanggal {{ $tanggalSurat->locale('id')->translatedFormat('d F Y') }}.
                        @endif
                    </p>
                @elseif($penerbitan->status === 'digantikan')
                    <p style="color:#64748b;font-size:13px;margin:0 0 20px">
                        Digantikan oleh surat nomor
                        @if($replacementNomorSurat && $replacementToken)
                            <br><a href="{{ route('verifikasi.show', $replacementToken) }}" style="color:#2563eb;text-decoration:underline">{{ $replacementNomorSurat }}</a>.
                        @elseif($replacementNomorSurat)
                            <br><strong>{{ $replacementNomorSurat }}</strong>.
                        @else
                            <br>…
                        @endif
                    </p>
                @else
                    <p style="color:#64748b;font-size:13px;margin:0 0 20px">Dokumen resmi diterbitkan oleh {{ $instansi }}.</p>
                @endif

                <div style="text-align:left;border-top:1px solid #edf0f4;padding-top:16px;display:grid;gap:12px">
                    <div>
                        <span style="font-size:11px;color:#7b8798;text-transform:uppercase">Nomor Surat</span>
                        <br>
                        <strong>{{ $penerbitan->nomor_surat ?? '-' }}</strong>
                    </div>
                    <div>
                        <span style="font-size:11px;color:#7b8798;text-transform:uppercase">Jenis Layanan</span>
                        <br>
                        <strong>{{ $penerbitan->permohonan->layanan->nama ?? '-' }}</strong>
                    </div>
                    <div>
                        <span style="font-size:11px;color:#7b8798;text-transform:uppercase">Instansi</span>
                        <br>
                        <strong>{{ $instansi }}</strong>
                    </div>
                    <div>
                        <span style="font-size:11px;color:#7b8798;text-transform:uppercase">Tanggal Terbit</span>
                        <br>
                        <strong>{{ $tanggalSurat ? $tanggalSurat->locale('id')->translatedFormat('d F Y') : '-' }}</strong>
                    </div>
                    <div>
                        <span style="font-size:11px;color:#7b8798;text-transform:uppercase">Status Hukum</span>
                        <br>
                        <strong style="text-transform:uppercase">{{ $penerbitan->status }}</strong>
                    </div>
                </div>
            @endif

        </div>
    </body>
</html>

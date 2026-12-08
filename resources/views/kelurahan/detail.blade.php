<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Pengajuan #{{ str_pad($permohonan->id, 4, '0', STR_PAD_LEFT) }} — Kelurahan</title>
    @include('partials.theme-init')
        @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body>
    <nav class="kmu-nav">
        <a class="kmu-brand" href="{{ route('layanan.index') }}">
            <img src="{{ asset('assets/logo-kota-magelang.png') }}" alt="Logo Kota Magelang">
            <span>Pelayanan Administrasi<br>Kecamatan Magelang Utara</span>
        </a>

        <div class="kmu-navlinks">
            @include('partials.user-chip')
            <a href="{{ route('layanan.index') }}">Beranda</a>
            <a class="active" href="{{ route('kelurahan.index') }}">Pengajuan Saya</a>
            <form method="POST" action="{{ route('logout') }}" style="display:inline">
                @csrf
                <button class="nav-logout" type="submit">Keluar</button>
            </form>
        </div>
    </nav>

    @if(session('success'))<div class="alert success" style="max-width:1100px;margin:20px auto 0">{{ session('success') }}</div>@endif

    <main class="dashboard-wrap">
        <a class="back" href="{{ route('kelurahan.index') }}">← Kembali ke Pengajuan Saya</a>

        <div class="dashboard-head">
            <div>
                <div class="eyebrow">Detail Pengajuan #{{ str_pad($permohonan->id, 4, '0', STR_PAD_LEFT) }}</div>
                <h1>{{ $permohonan->nama_lengkap }}</h1>
                <p>
                    {{ $permohonan->layanan->nama }}
                    @include('partials.tte-badge', ['layanan' => $permohonan->layanan])
                </p>
            </div>
            <span class="status-badge status-{{ $permohonan->status }}">
                @switch($permohonan->status)
                    @case('diajukan') ⏳ @break
                    @case('revisi') ! @break
                    @case('disetujui') ✓ @break
                    @case('selesai') ✓ @break
                    @case('ditolak') × @break
                @endswitch
                {{ $permohonan->status === 'disetujui' ? 'Selesai' : ucfirst($permohonan->status) }}
            </span>
        </div>

        <div class="section-box">
            <div class="panel-title-row">
                <h2>Progres Pengajuan</h2>
            </div>
            <x-status-tracker :steps="$permohonan->status_timeline ?? []" stacked />
        </div>

        @if($permohonan->current_stage === 'fo_ttd_warga')
            <div class="section-box">
                <div class="panel-title-row">
                    <h2>Pengiriman ke Kasi Pemerintahan</h2>
                </div>

                @if($canSubmitTtdWarga)
                    <p>
                        Dokumen tanda tangan warga sudah lengkap.
                        Periksa kembali sebelum mengirim permohonan.
                    </p>

                    <form
                        method="POST"
                        action="{{ route('workflow.submit', $permohonan) }}"
                        onsubmit="return confirm('Kirim permohonan ini ke Kasi Pemerintahan?')"
                    >
                        @csrf
                        @method('PATCH')

                        <button type="submit" class="btn-emerald">
                            Kirim ke Kasi Pemerintahan →
                        </button>
                    </form>
                @else
                    <p class="hint">
                        Dokumen tanda tangan warga belum lengkap.
                        Lengkapi unggahan terlebih dahulu.
                    </p>

                    <a
                        class="outline-btn"
                        href="{{ route('kelurahan.pengajuan.ttd-warga', $permohonan) }}"
                    >
                        Periksa Dokumen TTD →
                    </a>
                @endif
            </div>
        @endif

        <div class="section-box">
            <div class="panel-title-row">
                <h2>Cetak &amp; Arsip Surat</h2>
                <p>Cetak surat resmi dan simpan scan arsipnya di sini.</p>
            </div>

            <div class="grid-2">
                <div>
                    <a class="outline-btn" href="{{ route('permohonan.preview', $permohonan) }}" target="_blank" rel="noopener">
                        Cetak Surat ↗
                    </a>
                </div>

                <div>
                    @if($arsip)
                        <a class="table-link" href="{{ route('dokumen.file', $arsip->uuid) }}">
                            Arsip saat ini: {{ $arsip->file_original_name }}
                        </a>
                    @else
                        <span class="hint">Belum ada scan arsip diunggah.</span>
                    @endif
                </div>
            </div>

            @if($canComplete)
                <form method="POST" action="{{ route('kelurahan.pengajuan.arsip-surat.upload', $permohonan) }}" enctype="multipart/form-data" style="margin-top:16px">
                    @csrf
                    <div class="form-group">
                        <label for="arsip-surat-{{ $permohonan->id }}">Unggah scan arsip (opsional)</label>
                        <input id="arsip-surat-{{ $permohonan->id }}" type="file" name="arsip_surat" accept=".pdf,.jpg,.png" required>
                        @error('arsip_surat')
                            <div class="revision-note">{{ $message }}</div>
                        @enderror
                    </div>
                    <button class="secondary-btn" type="submit">Unggah Arsip</button>
                </form>

                <form method="POST" action="{{ route('workflow.finalize', $permohonan) }}" style="margin-top:12px">
                    @csrf
                    @method('PATCH')
                    @if(in_array((int) $permohonan->layanan_id, [1, 4, 5, 6, 7, 11], true))
                        <div class="form-group" style="margin-bottom:12px">
                            <label for="tanggal-registrasi-{{ $permohonan->id }}">
                                Tanggal Registrasi Buku Kelurahan <span>*</span>
                            </label>
                            <input
                                id="tanggal-registrasi-{{ $permohonan->id }}"
                                type="date"
                                name="tanggal_registrasi"
                                value="{{ old('tanggal_registrasi', now()->toDateString()) }}"
                                required
                            >
                            @error('tanggal_registrasi')
                                <div class="revision-note">{{ $message }}</div>
                            @enderror
                        </div>
                    @endif
                    <button class="btn-emerald" type="submit">Tandai Selesai →</button>
                </form>
            @endif
        </div>

        @if($penerbitanAktif && !$pencabutanMenunggu)
            <div class="section-box" style="border-top-color:var(--kmu-danger)">
                <div class="panel-title-row">
                    <h2>Pencabutan Surat</h2>
                    <p>Hati-hati — aksi ini mengajukan pencabutan surat yang sudah terbit.</p>
                </div>

                @if($permohonan->layanan?->alur_tte === 'tanpa_tte')
                    <span class="hint">Pencabutan tidak tersedia untuk layanan tanpa TTE.</span>
                @else
                    <form method="POST" action="{{ route('kelurahan.pengajuan.pencabutan', $permohonan) }}">
                        @csrf
                        <div class="form-group">
                            <label for="alasan-pencabutan-{{ $permohonan->id }}">Alasan pencabutan</label>
                            <textarea id="alasan-pencabutan-{{ $permohonan->id }}" name="alasan" rows="3" required>{{ old('alasan') }}</textarea>
                        </div>
                        <button class="btn-danger" type="submit" onclick="return confirm('Ajukan pencabutan surat ini?')">
                            Ajukan Pencabutan →
                        </button>
                    </form>
                @endif
            </div>
        @elseif($pencabutanMenunggu)
            <div class="section-box" style="border-top-color:var(--kmu-warning)">
                <div class="panel-title-row">
                    <h2>Pencabutan Surat</h2>
                </div>
                <span class="hint" style="color:#c2410c">Pencabutan menunggu konfirmasi.</span>
            </div>
        @endif
    </main>
</body>

</html>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Permohonan Ditolak — Pengajuan Saya</title>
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

    <main class="dashboard-wrap" style="max-width:900px">
        <div class="dashboard-head">
            <div>
                <div class="eyebrow">Detail Pengajuan</div>
                <h1>Permohonan Ditolak</h1>
                <p>#{{ str_pad($permohonan->id, 4, '0', STR_PAD_LEFT) }} · {{ $permohonan->layanan->nama }}</p>
            </div>
            <a class="secondary-btn" href="{{ route('kelurahan.index') }}">← Kembali ke Pengajuan Saya</a>
        </div>

        <section class="dashboard-panel">
            <div style="display:grid;gap:14px">
                <div>
                    <strong>Status</strong>
                    <div><span class="status-badge status-ditolak">Ditolak</span></div>
                </div>
                <div>
                    <strong>Nama pemohon</strong>
                    <div>{{ $permohonan->nama_lengkap }}</div>
                </div>
                <div>
                    <strong>Alasan penolakan</strong>
                    <p class="revision-note" style="white-space:pre-line">{{ $permohonan->alasan_penolakan }}</p>
                </div>
                <p style="margin:0;color:#64748b">Permohonan ini final dan tidak dapat diedit atau dikirim ulang.</p>
            </div>
        </section>
        <x-status-tracker :steps="$permohonan->status_timeline ?? []" />
    </main>
</body>

</html>

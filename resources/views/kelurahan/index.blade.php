<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengajuan Saya — Kelurahan</title>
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
        <div class="dashboard-head">
            <div>
                <div class="eyebrow">Kelurahan</div>
                <h1>Pengajuan Saya</h1>
                <p>Daftar surat yang sudah diajukan ke Kecamatan dari kelurahan ini.</p>
            </div>
            <a class="primary-btn" href="{{ route('layanan.index') }}">+ Pengajuan Baru</a>
        </div>

        <div class="stat-grid">
            <div class="stat-card">
                <div class="stat-label">Menunggu ACC</div>
                <div class="stat-value">{{ $stats->diajukan }}</div>
                <div class="stat-note">Belum diproses kecamatan</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Perlu Revisi</div>
                <div class="stat-value">{{ $stats->revisi }}</div>
                <div class="stat-note">Menunggu perbaikan pengajuan</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Selesai</div>
                <div class="stat-value">{{ $stats->disetujui }}</div>
                <div class="stat-note">Surat resmi terbit</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Selesai</div>
                <div class="stat-value">{{ $stats->selesai }}</div>
                <div class="stat-note">Pengajuan telah selesai</div>
            </div>

        </div>

        <section class="dashboard-panel">
            <div class="panel-title-row">
                <div><h2>Riwayat Pengajuan</h2><p>{{ $permohonans->total() }} data ditemukan.</p></div>
            </div>

            <form class="filter-bar" method="GET" action="{{ route('kelurahan.index') }}" style="grid-template-columns:minmax(180px,1fr) auto">
                <div>
                    <label for="status">Status</label>
                        <select id="status" name="status">
                            <option value="">Semua status</option>
                            <option value="diajukan" @selected(request('status') === 'diajukan')>Diajukan</option>
                            <option value="disetujui" @selected(request('status') === 'disetujui')>Selesai</option>
                            <option value="revisi" @selected(request('status') === 'revisi')>Revisi</option>
                            <option value="selesai" @selected(request('status') === 'selesai')>Selesai</option>
                            <option value="ditolak" @selected(request('status') === 'ditolak')>Ditolak</option>
                        </select>
                </div>
                <div class="filter-actions">
                    <button class="primary-btn" type="submit">Terapkan</button>
                    <a class="secondary-btn" href="{{ route('kelurahan.index') }}">Reset</a>
                </div>
            </form>

            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Warga</th>
                            <th>Layanan</th>
                            <th>Status</th>
                            <th>Tanggal</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($permohonans as $permohonan)
                            <tr>
                                <td>
                                    <strong>#{{ str_pad($permohonan->id, 4, '0', STR_PAD_LEFT) }}</strong>
                                </td>
                                <td>
                                    <div class="table-main">{{ $permohonan->nama_lengkap }}</div>
                                </td>
                                <td>
                                    {{ $permohonan->layanan->nama }}<br>
                                    @include('partials.tte-badge', ['layanan' => $permohonan->layanan])
                                </td>
                                <td>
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
                                    @if($permohonan->status === 'ditolak' && $permohonan->alasan_penolakan)
                                        <div class="revision-note">
                                            Alasan penolakan: {{ $permohonan->alasan_penolakan }}
                                        </div>
                                    @endif
                                    @if($permohonan->status === 'revisi' && $permohonan->catatan_revisi)
                                        <div class="revision-note">
                                            {{ $permohonan->catatan_revisi }}
                                        </div>
                                    @endif
                                    <x-status-tracker :steps="$permohonan->status_timeline ?? []" compact />
                                </td>
                                <td>{{ $permohonan->created_at->format('d/m/Y H:i') }}</td>
                                <td>
                                    @if($permohonan->status === 'ditolak' && auth()->user()->role === 'fo')
                                        <a
                                            class="table-link"
                                            href="{{ route('kelurahan.pengajuan.ditolak', $permohonan) }}"
                                        >
                                            Lihat alasan →
                                        </a>
                                    @elseif($permohonan->current_stage === 'fo_input' && auth()->user()->role === 'fo')
                                        <a class="table-link" href="{{ route('kelurahan.pengajuan.revisi', $permohonan) }}">Lengkapi draf →</a>
                                    @elseif($permohonan->current_stage === 'fo_ttd_warga' && auth()->user()->role === 'fo')
                                        <a class="table-link" href="{{ route('kelurahan.pengajuan.ttd-warga', $permohonan) }}">Unggah TTD Warga →</a>
                                    @elseif($permohonan->status === 'revisi')
                                        <a
                                            class="table-link"
                                            href="{{ route('kelurahan.pengajuan.revisi', $permohonan) }}"
                                        >
                                            Perbaiki →
                                        </a>

                                    @elseif($permohonan->current_stage === 'fo_finalisasi' && auth()->user()->role === 'fo')
                                        <div style="display:grid;gap:8px;min-width:190px">
                                            <a
                                                class="table-link"
                                                href="{{ route('permohonan.preview', $permohonan) }}"
                                                target="_blank"
                                                rel="noopener"
                                            >
                                                Cetak Surat ↗
                                            </a>
                                            @if($arsip = $permohonan->dokumenPersyaratans->first())
                                                <a class="table-link" href="{{ route('dokumen.file', $arsip->uuid) }}">
                                                    Arsip: {{ $arsip->file_original_name }}
                                                </a>
                                            @endif
                                            <form method="POST" action="{{ route('kelurahan.pengajuan.arsip-surat.upload', $permohonan) }}" enctype="multipart/form-data">
                                                @csrf
                                                <label for="arsip-surat-{{ $permohonan->id }}">Unggah scan (opsional)</label>
                                                <input id="arsip-surat-{{ $permohonan->id }}" type="file" name="arsip_surat" accept=".pdf,.jpg,.png" required>
                                                @error('arsip_surat')
                                                    <div class="revision-note">{{ $message }}</div>
                                                @enderror
                                                <button class="table-link" type="submit">Unggah Arsip</button>
                                            </form>
                                            <form method="POST" action="{{ route('workflow.finalize', $permohonan) }}">
                                                @csrf
                                                @method('PATCH')
                                                <button class="table-link" type="submit">Selesai →</button>
                                            </form>
                                            @php
                                                $penerbitanAktif = $permohonan->penerbitanSurats
                                                    ->where('status', 'aktif')
                                                    ->first();
                                                $pencabutanMenunggu = $penerbitanAktif
                                                    ? $penerbitanAktif->revocations
                                                        ->where('status', 'menunggu_konfirmasi')
                                                        ->isNotEmpty()
                                                    : false;
                                            @endphp

                                            @if($penerbitanAktif && !$pencabutanMenunggu)
                                                @if($permohonan->layanan?->alur_tte === 'tanpa_tte')
                                                    <span role="note" class="table-link" style="color:#64748b;cursor:default">
                                                        Pencabutan tidak tersedia untuk layanan tanpa TTE.
                                                    </span>
                                                @else
                                                    <form method="POST" action="{{ route('kelurahan.pengajuan.pencabutan', $permohonan) }}">
                                                        @csrf
                                                        <label for="alasan-pencabutan-{{ $permohonan->id }}">Alasan pencabutan</label>
                                                        <textarea id="alasan-pencabutan-{{ $permohonan->id }}" name="alasan" rows="2" required>{{ old('alasan') }}</textarea>
                                                        <button class="table-link" type="submit" onclick="return confirm('Ajukan pencabutan surat ini?')">Ajukan Pencabutan →</button>
                                                    </form>
                                                @endif
                                            @elseif($pencabutanMenunggu)
                                                <span class="table-link" style="color:#c2410c;cursor:default">Pencabutan menunggu konfirmasi</span>
                                            @endif
                                        </div>

                                    @else
                                        <a
                                            class="table-link"
                                            href="{{ route('permohonan.preview', $permohonan) }}"
                                        >
                                            Detail →
                                        </a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6">
                                    <div class="empty-state">
                                        <div class="empty-icon">⌕</div>
                                        <strong>Belum ada pengajuan</strong>
                                        <span>Klik "+ Pengajuan Baru" buat mulai.</span>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($permohonans->hasPages())
                <div class="pagination-wrap">{{ $permohonans->links('vendor.pagination.kmu') }}</div>
            @endif
        </section>
    </main>
    <footer class="footer">Kecamatan Magelang Utara · Pemerintah Kota Magelang</footer>
</body>
</html>

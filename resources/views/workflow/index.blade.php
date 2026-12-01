<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Antrian Persetujuan — KMU</title>
    @include('partials.theme-init')
        @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
@include('partials.main-nav')
<main class="container workflow-page">
    <section class="section-head">
        <div>
            <div class="eyebrow">KMU v3 · Alur Persetujuan</div>
            <h1>Antrian Persetujuan</h1>
            <p>Permohonan yang menunggu tindakan sesuai kewenangan akun Anda.</p>
        </div>
    </section>

    @if(session('success'))
        <div class="alert success">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert error">{{ $errors->first() }}</div>
    @endif

    <section class="section-box">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap">
            <div>
                <h2>{{ request('filter') === 'handled' ? 'Permohonan yang sudah saya tangani' : 'Menunggu tindakan Anda' }}</h2>
                <p class="muted">Lacak setiap tahap proses permohonan.</p>
            </div>
            <form class="workflow-filter" method="GET" action="{{ route('workflow.index') }}">
                <label for="workflow-filter">Tampilkan</label>
                <select id="workflow-filter" name="filter">
                    <option value="pending" @selected(request('filter') !== 'handled')>Menunggu tindakan</option>
                    <option value="handled" @selected(request('filter') === 'handled')>Sudah saya tangani</option>
                </select>
                <button class="kmu-theme-btn-outline" type="submit">Terapkan</button>
            </form>
        </div>
        <div class="table-wrap">
            <table class="kmu-theme-table">
                <thead>
                    <tr><th>No.</th><th>Pemohon</th><th>Layanan</th><th>Kelurahan</th><th>Tahap</th><th></th></tr>
                </thead>
                <tbody>
                @forelse($permohonans as $permohonan)
                    <tr>
                        <td>#{{ str_pad($permohonan->id, 4, '0', STR_PAD_LEFT) }}</td>
                        <td>{{ $permohonan->nama_lengkap }}</td>
                        <td>
                            {{ $permohonan->layanan->nama }}<br>
                            @include('partials.tte-badge', ['layanan' => $permohonan->layanan])
                        </td>
                        <td>{{ $permohonan->kelurahan->nama ?? '—' }}</td>
                        <td>
                            <span class="kmu-theme-badge-neutral">{{ str_replace('_', ' ', ucfirst($permohonan->current_stage)) }}</span>
                            <x-status-tracker :steps="$permohonan->status_timeline ?? []" compact />
                        </td>
                        <td><a class="kmu-theme-btn-outline" href="{{ route('workflow.show', $permohonan) }}">Tinjau →</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6">{{ request('filter') === 'handled' ? 'Anda belum menangani permohonan.' : 'Tidak ada permohonan yang menunggu di tahap Anda.' }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $permohonans->links('vendor.pagination.kmu') }}
    </section>

    @if($monitoring)
        <section class="section-box">
            <h2>Monitoring layanan tanpa TTE pejabat</h2>
            <p class="muted">Daftar ini hanya untuk pemantauan Lurah; persetujuan sudah diselesaikan oleh Kasi Pemerintahan.</p>
            <div class="table-wrap">
                <table class="kmu-theme-table">
                    <thead><tr><th>No.</th><th>Pemohon</th><th>Layanan</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    @forelse($monitoring as $permohonan)
                        <tr>
                            <td>#{{ str_pad($permohonan->id, 4, '0', STR_PAD_LEFT) }}</td>
                            <td>{{ $permohonan->nama_lengkap }}</td>
                            <td>
                                {{ $permohonan->layanan->nama }}<br>
                                @include('partials.tte-badge', ['layanan' => $permohonan->layanan])
                            </td>
                            <td>
                                {{ ucfirst($permohonan->status) }}
                                <x-status-tracker :steps="$permohonan->status_timeline ?? []" compact />
                            </td>
                            <td><a class="kmu-theme-btn-outline" href="{{ route('workflow.show', $permohonan) }}">Lihat →</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5">Belum ada permohonan selesai tanpa TTE pejabat.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</main>
</body>
</html>

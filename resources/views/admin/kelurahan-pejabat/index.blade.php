<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Pejabat Kelurahan — Kecamatan Magelang Utara</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body>
    <nav class="kmu-nav">
        <a class="kmu-brand" href="{{ route('admin.users.index') }}">
            <img src="{{ asset('assets/logo-kota-magelang.png') }}" alt="Logo Kota Magelang">
            <span>Pelayanan Administrasi<br>Kecamatan Magelang Utara</span>
        </a>

        <div class="kmu-navlinks">
            @include('partials.user-chip')
            <a href="{{ route('admin.users.index') }}">Manajemen Akun</a>
            <a class="active" href="{{ route('admin.kelurahan.pejabat.index') }}">Data Pejabat</a>
            <form method="POST" action="{{ route('logout') }}" style="display:inline">
                @csrf
                <button class="nav-logout" type="submit">Keluar</button>
            </form>
        </div>
    </nav>

    <main class="dashboard-wrap">
        <div class="dashboard-head">
            <div>
                <div class="eyebrow">Administrator</div>
                <h1>Data Pejabat Kelurahan</h1>
                <p>Perbarui nama dan NIP lurah yang digunakan pada surat. NIP harus 18 angka.</p>
            </div>
        </div>

        @if(session('success'))
            <div class="alert success">{{ session('success') }}</div>
        @endif

        @forelse($kelurahans as $kelurahan)
            <section class="dashboard-panel" style="margin-bottom:20px">
                <div class="panel-title-row">
                    <div>
                        <h2>{{ $kelurahan->nama }}</h2>
                        <p>Isi data penandatangan untuk surat Kelurahan ini.</p>
                    </div>
                </div>

                <form method="POST" action="{{ route('admin.kelurahan.pejabat.update', $kelurahan) }}">
                    @csrf
                    @method('PATCH')

                    <div class="form-group">
                        <label for="nama_lurah_{{ $kelurahan->id }}">Nama Lurah <span>*</span></label>
                        <input
                            id="nama_lurah_{{ $kelurahan->id }}"
                            type="text"
                            name="pejabat[{{ $kelurahan->id }}][nama_lurah]"
                            value="{{ old('pejabat.'.$kelurahan->id.'.nama_lurah', $kelurahan->nama_lurah) }}"
                            maxlength="255"
                            required
                        >
                        @error('pejabat.'.$kelurahan->id.'.nama_lurah')
                            <div class="error">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="form-group">
                        <label for="nip_lurah_{{ $kelurahan->id }}">NIP Lurah <span>*</span></label>
                        <input
                            id="nip_lurah_{{ $kelurahan->id }}"
                            type="text"
                            name="pejabat[{{ $kelurahan->id }}][nip_lurah]"
                            value="{{ old('pejabat.'.$kelurahan->id.'.nip_lurah', $kelurahan->nip_lurah) }}"
                            maxlength="18"
                            minlength="18"
                            inputmode="numeric"
                            pattern="[0-9]{18}"
                            required
                        >
                        @error('pejabat.'.$kelurahan->id.'.nip_lurah')
                            <div class="error">{{ $message }}</div>
                        @enderror
                    </div>

                    <button class="primary-btn" type="submit">Simpan Data Lurah</button>
                </form>
            </section>
        @empty
            <section class="dashboard-panel">
                <p>Data kelurahan belum tersedia.</p>
            </section>
        @endforelse
    </main>

    <footer class="footer">
        Kecamatan Magelang Utara · Pemerintah Kota Magelang
    </footer>
</body>
</html>

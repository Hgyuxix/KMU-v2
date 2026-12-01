<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Pejabat — Kecamatan Magelang Utara</title>
    @include('partials.theme-init')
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
                <h1>Data Pejabat</h1>
                <p>Perbarui nama dan NIP Camat serta Lurah yang digunakan pada surat. NIP harus 18 angka.</p>
            </div>
        </div>

        @if(session('success'))
            <div class="alert success">{{ session('success') }}</div>
        @endif

        <section class="dashboard-panel" style="margin-bottom:20px; border-top:3px solid var(--kmu-gold)">
            <div class="panel-title-row">
                <div>
                    <h2>Camat</h2>
                    <p>Isi data penandatangan untuk surat yang butuh TTE Camat (berlaku untuk seluruh kecamatan).</p>
                </div>
            </div>

            <form method="POST" action="{{ route('admin.kelurahan.pejabat.update-camat') }}">
                @csrf
                @method('PATCH')

                <div class="form-group">
                    <label for="nama_camat">Nama Camat <span>*</span></label>
                    <input
                        id="nama_camat"
                        type="text"
                        name="nama_camat"
                        value="{{ old('nama_camat', $pejabatKecamatan->nama_camat) }}"
                        maxlength="255"
                        required
                    >
                    @error('nama_camat')
                        <div class="error">{{ $message }}</div>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="nik_camat">NIK Camat (untuk TTE BSrE)</label>
                    <input
                        id="nik_camat"
                        type="text"
                        name="nik_camat"
                        value="{{ old('nik_camat') }}"
                        maxlength="16"
                        minlength="16"
                        inputmode="numeric"
                        pattern="[0-9]{16}"
                        placeholder="{{ $pejabatKecamatan->nik_camat ? 'Sudah diisi — isi ulang untuk mengganti' : 'Belum diisi' }}"
                    >
                    <div class="hint">Diperlukan untuk integrasi tanda tangan elektronik BSrE. Kosongkan jika tidak ingin mengubah nilai yang sudah tersimpan.</div>
                    @error('nik_camat')
                        <div class="error">{{ $message }}</div>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="nip_camat">NIP Camat <span>*</span></label>
                    <input
                        id="nip_camat"
                        type="text"
                        name="nip_camat"
                        value="{{ old('nip_camat', $pejabatKecamatan->nip_camat) }}"
                        maxlength="18"
                        minlength="18"
                        inputmode="numeric"
                        pattern="[0-9]{18}"
                        required
                    >
                    @error('nip_camat')
                        <div class="error">{{ $message }}</div>
                    @enderror
                </div>

                <button class="primary-btn" type="submit">Simpan Data Camat</button>
            </form>
        </section>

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

                    <div class="form-group">
                        <label for="nik_lurah_{{ $kelurahan->id }}">NIK Lurah (untuk TTE BSrE)</label>
                        <input
                            id="nik_lurah_{{ $kelurahan->id }}"
                            type="text"
                            name="pejabat[{{ $kelurahan->id }}][nik_lurah]"
                            value="{{ old('pejabat.'.$kelurahan->id.'.nik_lurah') }}"
                            maxlength="16"
                            minlength="16"
                            inputmode="numeric"
                            pattern="[0-9]{16}"
                            placeholder="{{ $kelurahan->nik_lurah ? 'Sudah diisi — isi ulang untuk mengganti' : 'Belum diisi' }}"
                        >
                        <div class="hint">Diperlukan untuk integrasi tanda tangan elektronik BSrE. Kosongkan jika tidak ingin mengubah nilai yang sudah tersimpan.</div>
                        @error('pejabat.'.$kelurahan->id.'.nik_lurah')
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

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Akun — Kecamatan Magelang Utara</title>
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
            <a class="active" href="{{ route('admin.users.index') }}">
                Manajemen Akun
            </a>

            <form method="POST" action="{{ route('logout') }}" style="display:inline">
                @csrf
                <button class="nav-logout" type="submit">Keluar</button>
            </form>
        </div>
    </nav>

    <main class="form-wrap">

        <a class="back" href="{{ route('admin.users.index') }}">
            ← Kembali ke Manajemen Akun
        </a>

        <div class="form-header">
            <div class="eyebrow">Administrator</div>
            <h1>Edit Akun</h1>
            <p>
                Perbarui informasi akun <strong>{{ $user->name }}</strong>.
            </p>
        </div>

        @if($errors->any())
            <div class="error">
                <strong>Periksa kembali data berikut:</strong>

                <ul>
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form
            method="POST"
            action="{{ route('admin.users.update', $user) }}"
        >
            @csrf
            @method('PATCH')

            <div class="section-box">

                <h2>Data Akun</h2>

                <div class="form-group">
                    <label for="name">
                        Nama <span>*</span>
                    </label>

                    <input
                        id="name"
                        type="text"
                        name="name"
                        value="{{ old('name', $user->name) }}"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="email">
                        Email <span>*</span>
                    </label>

                    <input
                        id="email"
                        type="email"
                        name="email"
                        value="{{ old('email', $user->email) }}"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="role">
                        Role <span>*</span>
                    </label>

                    <select id="role" name="role" required>

                        <option value="fo" @selected(old('role', $user->role) === 'fo')>Front Office (FO)</option>
                        <option value="kasi_pemerintahan" @selected(old('role', $user->role) === 'kasi_pemerintahan')>Kasi Pemerintahan</option>
                        <option value="lurah" @selected(old('role', $user->role) === 'lurah')>Lurah</option>
                        <option value="kasi_umum" @selected(old('role', $user->role) === 'kasi_umum')>Kasi Umum</option>
                        <option value="sekcam" @selected(old('role', $user->role) === 'sekcam')>Sekretaris Kecamatan</option>
                        <option value="camat" @selected(old('role', $user->role) === 'camat')>Camat</option>

                    </select>
                </div>

                <div
                    class="form-group"
                    id="kelurahan-wrapper"
                >
                    <label for="kelurahan_id">
                        Kelurahan
                    </label>

                    <select
                        id="kelurahan_id"
                        name="kelurahan_id"
                    >
                        <option value="">Pilih Kelurahan</option>

                        @foreach($kelurahans as $kelurahan)
                            <option
                                value="{{ $kelurahan->id }}"
                                @selected(old('kelurahan_id', $user->kelurahan_id) == $kelurahan->id)
                            >
                                {{ $kelurahan->nama }}
                            </option>
                        @endforeach
                    </select>

                    <div class="hint">
                        Wajib untuk FO, Kasi Pemerintahan, dan Lurah. Opsional untuk role lainnya.
                    </div>
                </div>

                <div class="form-group">
                    <label for="nip">
                        NIP
                    </label>

                    <input
                        id="nip"
                        type="text"
                        name="nip"
                        value="{{ old('nip', $user->nip) }}"
                        maxlength="18"
                        inputmode="numeric"
                        pattern="[0-9]{18}"
                    >

                    <div class="hint">
                        Wajib untuk Lurah dan Camat; jika diisi harus 18 angka.
                    </div>
                </div>

            </div>

            <div class="section-box">

                <h2>Ganti Password</h2>

                <div class="form-group">
                    <label for="password">
                        Password Baru
                    </label>

                    <input
                        id="password"
                        type="password"
                        name="password"
                    >

                    <div class="hint">
                        Kosongkan apabila password tidak ingin diubah.
                        Minimal 8 karakter jika diisi.
                    </div>
                </div>

                <div class="form-group">
                    <label for="password_confirmation">
                        Konfirmasi Password Baru
                    </label>

                    <input
                        id="password_confirmation"
                        type="password"
                        name="password_confirmation"
                    >
                </div>

            </div>

            <div class="actions">
                <a
                    class="secondary-btn"
                    href="{{ route('admin.users.index') }}"
                >
                    Batal
                </a>

                <button
                    class="primary-btn"
                    type="submit"
                >
                    Simpan Perubahan
                </button>
            </div>

        </form>

    </main>

    <footer class="footer">
        Kecamatan Magelang Utara · Pemerintah Kota Magelang
    </footer>

    <script>
        const role = document.getElementById('role');
        const kelurahan = document.getElementById('kelurahan_id');
        const nip = document.getElementById('nip');

        function updateKelurahanField() {
            kelurahan.required = ['fo', 'kasi_pemerintahan', 'lurah'].includes(role.value);
            nip.required = ['lurah', 'camat'].includes(role.value);
        }

        role.addEventListener('change', updateKelurahanField);

        updateKelurahanField();
    </script>

</body>
</html>

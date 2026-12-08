<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ganti Password — Kecamatan Magelang Utara</title>
    @include('partials.theme-init')
        @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body>
    @include('partials.main-nav')

    <main class="form-wrap">
        <div class="form-header">
            <span class="eyebrow">Akun</span>
            <h1>Pengaturan Akun</h1>
            <p>Kelola nama, email, dan password akun Anda.</p>
        </div>

        {{-- Jika alert di password.blade.php memakai class lain, pakai class itu. --}}
        @if (session('success'))
            <div class="alert alert-success" role="status">{{ session('success') }}</div>
        @endif

        {{-- ========== PROFIL ========== --}}
        <form method="POST" action="{{ route('account.profile.update') }}" class="section-box" id="profil">
            @csrf
            @method('PATCH')

            <h2>Profil</h2>

            @if ($errors->getBag('profile')->any())
                <div class="alert alert-error" role="alert">
                    <ul>
                        @foreach ($errors->getBag('profile')->all() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($profileLocked)
                <p>Nama dan email akun ini hanya dapat diubah oleh administrator.</p>
            @endif

            <div class="form-group">
                <label for="name">Nama</label>
                <input id="name" name="name" type="text" maxlength="255" autocomplete="name"
                    value="{{ old('name', $user->name) }}" @disabled($profileLocked) required>
            </div>

            <div class="form-group">
                <label for="email">Email</label>
                <input id="email" name="email" type="email" maxlength="255" autocomplete="email"
                    value="{{ old('email', $user->email) }}" @disabled($profileLocked) required>
            </div>

            @unless ($profileLocked)
                <div class="form-group">
                    <label for="profile_current_password">Password saat ini</label>
                    <input id="profile_current_password" name="current_password" type="password"
                        autocomplete="current-password">
                    <small>Wajib diisi hanya jika Anda mengganti email.</small>
                </div>

                <div class="actions">
                    <button class="primary-btn" type="submit">Simpan Profil</button>
                </div>
            @endunless
        </form>

        {{-- ========== PASSWORD ========== --}}
        <form method="POST" action="{{ route('account.password.update') }}" class="section-box" id="password">
            @csrf
            @method('PATCH')

            <h2>Ganti Password</h2>
            <p>Minimal 12 karakter. Sesi di perangkat lain akan dikeluarkan.</p>

            @if ($errors->getBag('password')->any())
                <div class="alert alert-error" role="alert">
                    <ul>
                        @foreach ($errors->getBag('password')->all() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="form-group">
                <label for="current_password">Password saat ini</label>
                <input id="current_password" name="current_password" type="password"
                    autocomplete="current-password" required>
            </div>

            <div class="form-group">
                <label for="new_password">Password baru</label>
                <input id="new_password" name="password" type="password" minlength="12"
                    autocomplete="new-password" required>
            </div>

            <div class="form-group">
                <label for="password_confirmation">Konfirmasi password baru</label>
                <input id="password_confirmation" name="password_confirmation" type="password" minlength="12"
                    autocomplete="new-password" required>
            </div>

            <div class="actions">
                <button class="primary-btn" type="submit">Ganti Password</button>
            </div>
        </form>

        {{-- ========== KELUAR ========== --}}
        <form method="POST" action="{{ route('logout') }}" class="section-box">
            @csrf
            <h2>Keluar</h2>
            <p>Akhiri sesi Anda di perangkat ini.</p>
            <div class="actions">
                <button class="primary-btn" type="submit">Keluar dari Sistem</button>
            </div>
        </form>
    </main>
</body>
</html>

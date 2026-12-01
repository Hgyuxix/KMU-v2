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
            <div class="eyebrow">Pengaturan Akun</div>
            <h1>Ganti Password</h1>
            <p>Masukkan password saat ini, lalu tentukan password baru minimal 12 karakter.</p>
        </div>

        @if(session('success'))
            <div class="alert success">{{ session('success') }}</div>
        @endif

        @if($errors->any())
            <div class="alert error">
                <strong>Periksa kembali data berikut:</strong>
                <ul>
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('account.password.update') }}">
            @csrf
            @method('PATCH')

            <div class="section-box">
                <h2>Password Akun</h2>

                <div class="form-group">
                    <label for="current_password">Password Saat Ini <span>*</span></label>
                    <input id="current_password" type="password" name="current_password" autocomplete="current-password" required>
                </div>

                <div class="form-group">
                    <label for="password">Password Baru <span>*</span></label>
                    <input id="password" type="password" name="password" autocomplete="new-password" minlength="12" required>
                </div>

                <div class="form-group">
                    <label for="password_confirmation">Konfirmasi Password Baru <span>*</span></label>
                    <input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" minlength="12" required>
                </div>
            </div>

            <div class="actions">
                <button class="primary-btn" type="submit">Ganti Password</button>
            </div>
        </form>
    </main>
</body>
</html>

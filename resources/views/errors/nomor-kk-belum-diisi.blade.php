<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nomor KK Belum Diisi</title>
</head>
<body>
    <main>
        <h1>Nomor KK belum diisi</h1>
        <p>{{ \App\Models\Permohonan::NOMOR_KK_REQUIRED_MESSAGE }}</p>
        <a href="{{ route('kelurahan.index') }}">Kembali ke daftar pengajuan</a>
    </main>
</body>
</html>

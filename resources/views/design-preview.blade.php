<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Preview Komponen — Kecamatan Magelang Utara</title>
    @include('partials.theme-init')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="ui-preview">
    @include('partials.main-nav')

    <main class="page-shell ui-preview-shell">
        <header class="ui-preview-header">
            <p class="eyebrow">Tahap 3 · Komponen reusable</p>
            <h1>Preview sistem antarmuka</h1>
            <p>Seluruh state berikut memakai token tema yang sama. Gunakan toggle di navbar untuk meninjau light dan dark mode.</p>
        </header>

        <section class="ui-preview-section" aria-labelledby="preview-buttons">
            <div class="ui-preview-section__head">
                <h2 id="preview-buttons">Button & status badge</h2>
                <p>Varian aksi dan status workflow.</p>
            </div>
            <div class="ui-preview-row">
                <x-ui.button>Ajukan layanan</x-ui.button>
                <x-ui.button variant="secondary">Batal</x-ui.button>
                <x-ui.button variant="danger">Nonaktifkan</x-ui.button>
                <x-ui.badge variant="success">Selesai</x-ui.badge>
                <x-ui.badge variant="info">Sedang diproses</x-ui.badge>
                <x-ui.badge variant="warning">Diajukan</x-ui.badge>
                <x-ui.badge variant="danger">Revisi</x-ui.badge>
                <x-ui.badge>Manual</x-ui.badge>
            </div>
        </section>

        <section class="ui-preview-grid" aria-label="Contoh formulir dan unggahan">
            <x-ui.card class="ui-form-section">
                <div class="ui-preview-section__head">
                    <h2>Input & section form</h2>
                    <p>Focus ring dan label wajib.</p>
                </div>
                <div class="ui-field-grid">
                    <x-ui.field label="Nama warga" :required="true"><input type="text" value="Siti Rahma" aria-label="Nama warga"></x-ui.field>
                    <x-ui.field label="Tanggal lahir" :required="true"><input type="date" value="1990-08-17" aria-label="Tanggal lahir"></x-ui.field>
                    <x-ui.field label="Jenis surat"><select aria-label="Jenis surat"><option>Surat Keterangan Domisili</option></select></x-ui.field>
                    <x-ui.field label="Keterangan"><textarea aria-label="Keterangan" rows="2">Keperluan administrasi warga.</textarea></x-ui.field>
                </div>
            </x-ui.card>

            <x-ui.card class="ui-form-section">
                <div class="ui-preview-section__head">
                    <h2>Dropzone dokumen</h2>
                    <p>Format dan ukuran file selalu terlihat.</p>
                </div>
                <x-ui.dropzone role="group" aria-label="Unggah dokumen contoh">
                    <x-ui.button variant="secondary">Pilih berkas</x-ui.button>
                </x-ui.dropzone>
            </x-ui.card>
        </section>

        <section class="ui-preview-section" aria-labelledby="preview-table">
            <div class="ui-preview-section__head">
                <h2 id="preview-table">Tabel & pagination</h2>
                <p>Wadah tabel dapat digulir secara horizontal tanpa membuat halaman ikut melebar.</p>
            </div>
            <div class="ui-table-wrap">
                <table class="ui-table">
                    <thead><tr><th>Nomor</th><th>Warga</th><th>Status</th><th>Tahap</th><th class="ui-table__actions">Aksi</th></tr></thead>
                    <tbody><tr><td class="tabular-nums">#0050</td><td>Siti Rahma</td><td><x-ui.badge variant="info">Diproses</x-ui.badge></td><td>TTD Warga</td><td class="ui-table__actions"><x-ui.button variant="secondary">Tinjau</x-ui.button></td></tr></tbody>
                </table>
            </div>
            <nav class="ui-pagination" aria-label="Contoh pagination"><button disabled>‹</button><button class="is-current" aria-current="page">1</button><button>2</button><button>3</button><button>›</button></nav>
        </section>

        <section class="ui-preview-section" aria-labelledby="preview-stepper">
            <div class="ui-preview-section__head"><h2 id="preview-stepper">Stepper persetujuan</h2><p>Label tahap tetap utuh; di layar sempit wadah dapat digulir.</p></div>
            <x-status-tracker :steps="[
                ['state' => 'done', 'type' => 'approval', 'label' => 'Pengajuan FO', 'stage' => 'Selesai', 'actor' => null, 'at' => null, 'details' => null],
                ['state' => 'current', 'type' => 'approval', 'label' => 'TTD Warga', 'stage' => 'Tahap aktif', 'actor' => null, 'at' => null, 'details' => null],
                ['state' => 'waiting', 'type' => 'approval', 'label' => 'Pemeriksaan Kasi', 'stage' => null, 'actor' => null, 'at' => null, 'details' => null],
                ['state' => 'waiting', 'type' => 'approval', 'label' => 'Penerbitan Surat', 'stage' => null, 'actor' => null, 'at' => null, 'details' => null],
            ]" />
            <div class="ui-stepper-compact"><x-status-tracker :compact="true" :steps="[
                ['state' => 'done', 'type' => 'approval', 'label' => 'FO', 'stage' => null, 'actor' => null, 'at' => null, 'details' => null],
                ['state' => 'current', 'type' => 'approval', 'label' => 'TTD Warga', 'stage' => null, 'actor' => null, 'at' => null, 'details' => null],
                ['state' => 'waiting', 'type' => 'approval', 'label' => 'Kasi', 'stage' => null, 'actor' => null, 'at' => null, 'details' => null],
            ]" /></div>
        </section>
    </main>
</body>
</html>

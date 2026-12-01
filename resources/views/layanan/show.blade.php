<!DOCTYPE html>
<html lang="id">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>{{ $layanan->nama }} — Pelayanan Administrasi</title>
        @include('partials.theme-init')
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>

    <body>
        @include('partials.main-nav')

        <main class="detail-wrap">
            <a class="back" href="{{ route('layanan.index') }}">← Kembali ke layanan</a>
            <section class="panel service-detail-card">
                <div class="service-detail-card__header">
                    <div>
                        <div class="eyebrow">Layanan {{ $layanan->id }}</div>
                        <h1>{{ $layanan->nama }}</h1>
                        <p class="lead">{{ $layanan->deskripsi }}</p>
                    </div>
                    @include('partials.tte-badge', ['layanan' => $layanan])
                </div>
                <div class="service-detail-card__requirements">
                    <h2>Persyaratan</h2>
                    <p>Siapkan dokumen berikut sebelum melanjutkan pengajuan.</p>
                </div>
                <div class="req-list service-requirements">
                    @foreach($layanan->persyaratans as $index => $persyaratan)
                    <div class="req service-requirement">
                        <div class="service-requirement__number" aria-hidden="true">{{ $index + 1 }}</div>
                        <div>
                            <div class="req-title">{{ $persyaratan->nama }}
                            @if($persyaratan->wajib)
                            <span class="service-requirement__required" aria-label="wajib">*</span>
                            @endif
                            </div>
                            <div class="req-meta">
                                {{ $persyaratan->wajib ? 'Wajib' : 'Opsional' }} · {{ strtoupper(str_replace(',', ', ', $persyaratan->tipe_file)) }} · Maks. {{ $persyaratan->maks_size >= 1024 ? ($persyaratan->maks_size / 1024).' MB' : $persyaratan->maks_size.' KB' }}
                            </div>
                        </div>
                    </div>
                    @endforeach
                </div>
                @if(auth()->user()?->role === 'fo')
                    <a class="ui-button service-detail-card__cta" href="{{ route('permohonan.create', $layanan) }}">
                        Lanjutkan Pengajuan →
                    </a>
                @endif
            </section>
        </main>
    </body>
</html>

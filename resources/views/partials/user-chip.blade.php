@auth
    @php
        $headerUser = auth()->user();
        $headerRoleLabel = [
            'admin' => 'Administrator',
            'kelurahan' => 'Kelurahan',
            'kecamatan' => 'Kecamatan',
            'fo' => 'Front Office',
            'kasi_pemerintahan' => 'Kasi Pemerintahan',
            'lurah' => 'Lurah',
            'kasi_umum' => 'Kasi Umum',
            'sekcam' => 'Sekcam',
            'camat' => 'Camat',
        ][$headerUser->role] ?? ucfirst((string) $headerUser->role);
        $headerWard = $headerUser->kelurahan?->nama;
    @endphp

    <style>
        .kmu-usermenu { position: relative; }
        .kmu-usermenu > summary { list-style: none; cursor: pointer; display: flex; align-items: center; gap: .5rem; }
        .kmu-usermenu > summary::-webkit-details-marker { display: none; }
        .kmu-usermenu__caret { width: .6rem; height: .6rem; flex: none; transition: transform .15s ease; opacity: .8; }
        .kmu-usermenu[open] .kmu-usermenu__caret { transform: rotate(180deg); }
        .kmu-usermenu__panel {
            position: fixed; right: 1rem; top: calc(100% + .5rem); z-index: 60;
            min-width: 15rem; max-width: calc(100vw - 2rem); padding: .375rem;
            border-radius: 14px; background: #fff; color: #0f172a;
            border: 1px solid rgba(15, 23, 42, .12);
            box-shadow: 0 12px 32px rgba(15, 23, 42, .18);
        }
        [data-theme="dark"] .kmu-usermenu__panel {
            background: #111a2b; color: #e6edf7; border-color: rgba(255, 255, 255, .12);
            box-shadow: 0 12px 32px rgba(0, 0, 0, .5);
        }
        .kmu-usermenu__who { padding: .6rem .75rem .7rem; border-bottom: 1px solid rgba(100, 116, 139, .25); margin-bottom: .25rem; }
        .kmu-usermenu__who strong { display: block; font-size: .9rem; }
        .kmu-usermenu__who small { display: block; font-size: .78rem; opacity: .7; overflow-wrap: anywhere; }
        .kmu-usermenu__item {
            display: block; width: 100%; text-align: left; padding: .6rem .75rem;
            border: 0; border-radius: 10px; background: none; color: inherit;
            font: inherit; font-size: .9rem; cursor: pointer; text-decoration: none;
        }
        .kmu-usermenu__item:hover, .kmu-usermenu__item:focus-visible { background: rgba(100, 116, 139, .18); outline: none; }
        .kmu-usermenu__item.is-active { font-weight: 600; }
        .kmu-usermenu__item--danger { color: #b91c1c; }
        [data-theme="dark"] .kmu-usermenu__item--danger { color: #fca5a5; }
    </style>

    <details class="kmu-usermenu">
        <summary aria-label="Menu akun">
            {{-- Jika tampilan chip berbeda dari sebelumnya, tempel isi .user-chip lama di sini. --}}
            <span class="user-chip">
                <span class="dot" aria-hidden="true"></span>
                <span>
                    <strong>{{ $headerRoleLabel }}</strong>
                    <small>{{ $headerUser->name }}@if ($headerWard) · {{ $headerWard }}@endif</small>
                </span>
            </span>
            <svg class="kmu-usermenu__caret" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 4.5l4 4 4-4"/></svg>
        </summary>

        <div class="kmu-usermenu__panel">
            <div class="kmu-usermenu__who">
                <strong>{{ $headerUser->name }}</strong>
                <small>{{ $headerUser->email }}</small>
            </div>

            <a class="kmu-usermenu__item {{ request()->routeIs('account.*') ? 'is-active' : '' }}"
               href="{{ route('account.settings') }}">Pengaturan Akun</a>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="kmu-usermenu__item kmu-usermenu__item--danger" type="submit">Keluar</button>
            </form>
        </div>
    </details>
@endauth

<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Konfigurasi HOLD Surat Pengganti
    |--------------------------------------------------------------------------
    |
    | Menentukan apakah HOLD surat pengganti dilepas atau dipertahankan
    | saat konfirmasi pencabutan. Default: dilepas (true), sesuai
    | implementation plan bagian 0 aturan 58.
    */
    'hold_release_default' => true,

    /*
    |--------------------------------------------------------------------------
    | Role Pejabat Berwenang Konfirmasi Pencabutan
    |--------------------------------------------------------------------------
    |
    | Jabatan yang berwenang mengonfirmasi pengajuan pencabutan
    * (salah / tidak_salah). Sesuai route workflow yang ada.
    */
    'pejabat_roles' => [
        'kasi_pemerintahan',
        'lurah',
        'kasi_umum',
        'sekcam',
        'camat',
    ],

];
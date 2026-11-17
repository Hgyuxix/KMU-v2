# Audit 12 layanan aktif

## Cakupan dan sumber

Audit ini memakai `database/dev-copy.sqlite` sebagai sumber template dan membaca tabelnya dengan `SELECT` saja. Seeder tidak dijalankan dan database tidak diubah. Definisi field form diperiksa pada [config/surat.php](../config/surat.php), form [create](../resources/views/permohonan/create.blade.php) dan [edit](../resources/views/permohonan/edit.blade.php), serta pemetaan pada [SuratGenerator](../app/Services/SuratGenerator.php). Perbandingan template dengan [TemplateSuratSeeder](../database/seeders/TemplateSuratSeeder.php) menormalisasi whitespace.

Jumlah field form di bawah menghitung field tambahan pada `config/surat.php`; identitas pemohon umum (nama, NIK, tanggal lahir, RT/RW, dan nomor KK) disediakan terpisah di form create/edit. Semua status persyaratan menghitung baris aktif pada DB; “TTD warga” berarti setidaknya satu persyaratan aktif memiliki `butuh_ttd_warga=1`.

## Daftar layanan

| ID | Layanan | `alur_tte` | Form | Syarat | Template | Placeholder | Tabel / tanda tangan |
|---:|---|---|---|---|---|---|---|
| 1 | Surat Keterangan Tidak Mampu (SKTM/PIP/KIS) | `lurah_dan_camat` | OK, 11 field (1 opsional) | 4 aktif; TTD warga: tidak | Aktif; sama dengan seeder | Sumber ditemukan | TTE Lurah + Camat |
| 2 | Surat Pernyataan Belum Menikah | `tanpa_tte` | OK, 9 field | 3 aktif; TTD warga: tidak | Aktif; sama dengan seeder | Sumber ditemukan | Blok tanda tangan pemohon dan grid 4 saksi |
| 3 | Surat Keterangan Domisili | `lurah_saja` | 1 field (`alamat_domisili`) | 3 aktif; TTD warga: tidak | Aktif; sama dengan seeder | Tidak ada yang tanpa sumber | TTE Lurah |
| 4 | Surat Pengantar Permohonan Cerai | `lurah_dan_camat` | 10 field | 7 aktif; TTD warga: tidak | Aktif; sama dengan seeder | Tidak ada yang tanpa sumber | TTE Lurah + Camat |
| 5 | Santunan Kematian | `lurah_saja` | 14 field | 7 aktif; TTD warga: tidak | Aktif; sama dengan seeder | Tidak ada yang tanpa sumber | TTE Lurah |
| 6 | Surat Kuasa Pengambilan Pensiun | `lurah_dan_camat` | OK, 12 field | 6 aktif; TTD warga: tidak | Aktif; sama dengan seeder | Sumber ditemukan | TTE Lurah + Camat |
| 7 | Surat Keterangan Penghasilan Orang Tua | `tanpa_tte` | OK, 9 field | 5 aktif; TTD warga: tidak | Aktif; reference dan seeder sama | Sumber ditemukan | Blok registrasi di atas tanda tangan pemohon |
| 10 | Surat Keterangan Beda Nama (Satu Orang yang Sama) | `lurah_dan_camat` | OK, 7 field (3 opsional) | 4 aktif; TTD warga: tidak | Aktif; sama dengan seeder | Sumber ditemukan; alias ditangani | Blok pemohon, grid saksi, dan TTE Lurah + Camat |
| 11 | Surat Keterangan Usaha | `lurah_saja` | OK, 16 field | 4 aktif; TTD warga: tidak | Aktif; sama dengan seeder | Sumber ditemukan; `lama_usaha` dihitung otomatis | TTE Lurah |
| 14 | Surat Keterangan Ahli Waris | `lurah_dan_camat` | OK, 8 field | 5 aktif; TTD warga: tidak | Aktif; sama dengan seeder | Sumber ditemukan; alias ditangani | Tabel ahli waris, baris tanda tangan ahli waris, dan TTE Lurah + Camat |
| 15 | Surat Keterangan Wali Nikah | `lurah_saja` | OK, 13 field | 10 aktif; TTD warga: tidak | Aktif; sama dengan seeder | Sumber ditemukan; alias ditangani | TTE Lurah |
| 16 | Surat Keterangan Wali Hakim | `lurah_saja` | OK, 14 field | 11 aktif; TTD warga: tidak | Aktif; sama dengan seeder | Sumber ditemukan; alias ditangani | TTE Lurah |

`Sumber ditemukan` berarti setiap placeholder `{{ ... }}` pada template aktif dapat dipetakan ke field form/pemohon, nilai otomatis, atau alias di generator. Tidak ditemukan placeholder aktif yang tidak memiliki sumber. Ini pemeriksaan statis pemetaan, bukan uji hasil cetak.

### Sumber dan ejaan placeholder

- Nilai umum dari pemohon: `nama_lengkap`, `nik` (didekripsi), `tanggal_lahir`, `rt`, dan `rw`. `nomor_surat` berasal dari penerbitan; `tanggal` memakai tanggal saat render. `nama_lurah` dan `nip_lurah` berasal dari satu akun Lurah aktif yang memiliki scope kelurahan permohonan; `nama_pejabat` dan `nip_pejabat` berasal dari satu akun Camat aktif. Data yang tidak ada, NIP kosong, atau akun aktif ganda dianggap belum lengkap. `nama_kelurahan` berasal dari kelurahan, sedangkan `nama_kecamatan` diisi konstan sebagai “Magelang Utara”.
- Field tambahan pada `data_surat` dipetakan langsung bila nama key sama. Pengecualian yang berbeda ejaannya ditangani eksplisit oleh generator:
  - Layanan 10: `nama_ktp` dari `nama_lengkap`, `nomor_ktp` dari NIK, `nomor_kk` dari `no_kk`; `nama_sertifikat` dari `nama_lain`; `nomor_sertifikat` dari `nomor_dokumen_perbedaan`.
  - Layanan 11: `lama_usaha` dihitung dari `tanggal_berdiri_usaha`.
  - Layanan 14: `nomor_akta_kematian` dari `nomor_surat_kematian`, dan `tanggal_akta_kematian` dari `tanggal_surat_kematian`.
  - Layanan 15: `tempat_tinggal_wali` dari `alamat_wali`, dan `tempat_tinggal_calon` dari `alamat_calon`.
  - Layanan 16: placeholder berakhiran `_pria`/`_wanita`, `bin`, `binti`, dan `tempat_tinggal_*` dipetakan dari field form berakhiran `_laki`/`_perempuan`, `nama_ayah_calon*`, dan `alamat_calon_*`.
- Pada layanan 10, `no_kk` wajib untuk permohonan baru dan revisi. Permohonan lama tanpa nomor KK ditolak saat approval Kasi dan cetak final dengan pesan untuk dikembalikan ke FO; FO dapat melengkapinya melalui form revisi.
- Token `[[...]]` pada template bukan field form. Preview menafsirkan token blok tanda tangan/pernyataan dan saksi; layanan 14 membangun tabel dan baris tanda tangan dari data ahli waris.

## Perbandingan template dengan seeder

Setelah normalisasi whitespace, template referensi pada `database/reference/template_surats.json` untuk layanan aktif **1, 2, 3, 4, 5, 6, 7, 10, 11, 14, 15, dan 16 sama** dengan template pada seeder. Untuk layanan 7, blok “Tercatat di registrasi Kelurahan” dan nomor/tanggal sekarang berada **di atas** blok tanda tangan pemohon.

Database SQLite tidak diubah dan seeder tidak dijalankan. Karena itu `dev-copy.sqlite` yang dipakai sebagai sumber audit tetap merupakan snapshot urutan lama dan bukan bukti bahwa database operasional sudah disinkronkan.

Template untuk layanan **8, 9, 12, dan 13 hanya ada di dev-copy**; keempatnya nonaktif dan template-nya juga nonaktif. Tidak ada template seeder yang tidak ditemukan di dev-copy.

## Temuan, diurutkan menurut dampak pada surat tercetak

1. **Selesai — layanan 3, 4, dan 5.** Field yang tidak dipakai template telah dihapus dari config/form sehingga tidak lagi divalidasi atau ditampilkan. Sisa field layanan 3 adalah `alamat_domisili`. Key lama dalam `data_surat` tetap dapat dibaca; tidak ada migrasi atau penghapusan data.
2. **Selesai — layanan 7.** Posisi blok registrasi di seeder dan file reference sudah disamakan: di atas tanda tangan pemohon. Database tidak disentuh.
3. **Selesai — layanan 10.** Permohonan lama tanpa `no_kk` tidak dapat dicetak final atau disetujui Kasi sebelum dikembalikan ke FO; revisi mewajibkan KK agar FO dapat melengkapi data.

### `DummySuratPrintTest`

Aturan wajib saat submit ditentukan di [PermohonanService::store](../app/Services/PermohonanService.php), yang mengambil definisi field dari `config('surat.' . $layanan->id, [])` lalu membangun aturan melalui `buildStoreRules()`. Untuk setiap field, `buildStoreRules()` menetapkan `$required = !is_array($config) || ($config['required'] ?? true)`. Jadi field yang tidak memiliki key `required` **wajib secara default**; hanya `required => false` yang membuat field nullable. Layanan 14 menambahkan aturan khusus: `ahli_waris` wajib berisi minimal satu record, dan setiap subfield record wajib.

Skenario (b) di test membentuk payload memakai default yang sama dengan aturan submit tersebut. Sebelumnya payload hanya menyertakan definisi dengan `required => true`, sehingga keliru menghilangkan field yang sebenarnya wajib secara default. Test kini hanya mengiterasi layanan aktif, merender skenario semua field dan field wajib, serta memeriksa HTML untuk placeholder `{{ ... }}` dan `[[ ... ]]`.

Hasil pengujian ulang skenario field wajib: tidak ada placeholder bocor pada layanan aktif 1, 2, 3, 4, 5, 6, 7, 10, 11, 14, 15, dan 16 (termasuk kedua alur layanan 3 dan 14). Tidak ditemukan kebocoran nyata dari field opsional yang kosong pada hasil render ini.

## Perubahan test terkait

Test pengelompokan layanan 4/5 ditulis ulang untuk memeriksa field dan grup yang tersisa. Test layanan 3 ditulis ulang untuk memastikan hanya `alamat_domisili` yang tampil serta key `keperluan` dari data lama masih terbaca. Test guard layanan 10 mencakup data lama tanpa KK, data dengan KK, alur revisi FO, dan layanan lain yang tetap boleh tanpa KK.

# Serah-terima deployment KMU v2

Dokumen ini disiapkan untuk pengelola infrastruktur. Isinya merangkum fakta yang dapat diperiksa pada repo saat penulisan; bukan bukti bahwa deployment atau perubahan database telah dilakukan. Tidak ada migration atau operasi database yang dijalankan untuk serah-terima ini.

## Konfigurasi lingkungan

Atur nilai produksi di secret manager atau `.env` pada host, bukan di image atau repo. `.env.example` berisi nilai lokal (`APP_ENV=local`, `APP_DEBUG=true`, SQLite, dan Turnstile kosong), jadi jangan gunakan tanpa mengganti nilai berikut.

### Wajib untuk operasi aplikasi

| Variabel | Pengaturan |
|---|---|
| `APP_ENV` | `production`. |
| `APP_DEBUG` | `false`. |
| `APP_KEY` | Kunci aplikasi non-kosong dan stabil. Jangan mengganti kunci instalasi yang sudah berjalan tanpa prosedur rotasi yang disetujui. |
| `APP_URL` | URL publik aplikasi. Domain dan skema HTTPS harus ditentukan pengelola. |
| `DB_CONNECTION` | Pilih driver dan endpoint database yang dipakai. Konfigurasi mendukung SQLite, MySQL/MariaDB, PostgreSQL, dan SQL Server. |
| `DB_DATABASE` | Nama database atau path SQLite yang benar-benar persisten. |
| `DB_HOST`, `DB_PORT`, `DB_USERNAME`, `DB_PASSWORD` | Isi untuk koneksi database jaringan; alternatifnya koneksi dapat diberikan melalui `DB_URL`. |
| `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY` | Pasangan kunci Cloudflare Turnstile yang valid. Route login memakai verifikasi Turnstile; jika token atau secret tidak tersedia/verifikasi gagal, login ditolak. |
| `NIK_ENCRYPTION_KEY` | Base64 dari tepat 32 byte. Key ini diperlukan untuk mengenkripsi dan mendekripsi NIK; simpan stabil dan backup secara aman bersama backup database. Kehilangan atau penggantian key tanpa rencana re-enkripsi membuat NIK yang telah tersimpan tidak dapat didekripsi. |

Konfigurasi juga membaca `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION`, `FILESYSTEM_DISK`, dan `MAIL_*`. Default repo untuk session, cache, dan queue adalah `database`; disk default adalah `local`, dengan root dokumen privat di `storage/app/private`. Sesuaikan pilihan driver dan prasyarat skemanya dengan lingkungan yang diputuskan pengelola. Mail default di konfigurasi adalah `log`; bila mail harus dikirim keluar, tentukan mailer dan kredensialnya.

`SEED_USER_PASSWORD` hanya untuk seeder pada lingkungan non-produksi dan PHPUnit. Jangan gunakan seeder untuk provisioning akun produksi: `UserSeeder` menolak berjalan ketika `app()->isProduction()`. Jika variabel itu kosong pada lingkungan non-produksi, seeder membuat password acak per akun baru dan mencetak kredensial tersebut sekali saat seeder berjalan. Simpan output dengan aman.

### Catatan database dan volume Compose

`config/database.php` memakai SQLite dan `database/database.sqlite` sebagai default. [compose.yaml](../compose.yaml) memasang volume `kmu_db_data` pada `/var/lib/kmu-db`, tetapi tidak menetapkan `DB_DATABASE` ke path tersebut. [`.env.docker.example`](../.env.docker.example) menetapkan `DB_DATABASE=kec_magelang`, dan [DOCKER_SETUP.md](../DOCKER_SETUP.md) menjelaskan file itu berada di folder project. Compose memasang folder project di `/var/www/html` dan volume terpisah di `/var/lib/kmu-db`; file Compose sendiri tidak menghubungkan `DB_DATABASE` dengan volume database.

Service `app` dan `vite` memakai `env_file: .env`. Nilai environment menjadi konfigurasi container saat container dibuat; mengubah `.env` tidak mengubah environment container yang sudah ada hanya dengan me-restart-nya. Buat ulang container agar mengambil nilai env baru. Repo membuktikan lokasi mount volume, tetapi tidak membuktikan path database SQLite yang sedang dipakai deployment aktif atau apakah path tersebut berada di volume. Pengelola harus memeriksa konfigurasi container yang berjalan dan memutuskan/memastikan `DB_DATABASE` menunjuk file persisten yang benar sebelum menjalankan operasi database.

## Provisioning instalasi baru

Urutan berikut ditujukan untuk membuat instalasi produksi dari database kosong. Perintah migrasi dijalankan secara eksplisit oleh pengelola; tidak ada migration atau seeder otomatis saat startup.

1. Siapkan source dan konfigurasi lingkungan produksi sesuai bagian [Konfigurasi lingkungan](#konfigurasi-lingkungan), termasuk database persisten dan rahasia.
2. Pengelola menjalankan migration yang telah ditinjau pada database target, misalnya `php artisan migrate --force`.
3. Setelah empat tabel referensi kosong, pengelola menjalankan `php artisan kmu:muat-data-referensi`. Command membaca empat file JSON di `database/reference/` dan hanya mengisi `kelurahans`, `layanans`, `persyaratans`, serta `template_surats`. File referensi berasal dari salinan volume pengembangan (`dev-copy.sqlite`); jangan jalankan command jika salah satu tabel sudah berisi data. JSON persyaratan saat ini berisi 151 baris, termasuk slot scan bertanda tangan untuk layanan 2, 10, dan 14 serta perubahan flag persyaratan 113 pada layanan 7.
4. Jalankan `php artisan kmu:buat-admin` secara interaktif. Password dimasukkan tersembunyi, dikonfirmasi, dan minimal 12 karakter. Command membuat akun ber-role `admin`; password tidak dicetak.
5. Admin membuat akun pengguna lain melalui manajemen pengguna di aplikasi.
6. Sampaikan kredensial awal secara aman. Pada login pertama, setiap pengguna wajib mengganti password awal melalui menu **Ganti Password** sebelum melanjutkan penggunaan rutin. Ini adalah prosedur operasional, bukan pemaksaan oleh sistem; pemaksaan otomatis memerlukan migration dan keputusan pengelola.
7. Lakukan smoke test yang disetujui pengelola: login admin, akses manajemen pengguna, alur permohonan yang relevan, dan pembacaan template/dokumen pada lingkungan target.

### Slot scan tanda tangan warga

Database yang sudah berjalan menggunakan dua patch SQL setelah ditinjau dan dicadangkan:

- [Patch slot TTD](../database/patches/2026-11-slot-ttd.sql) menambahkan slot untuk layanan 2, 10, dan 14 jika kombinasi layanan/nama belum ada, serta mengaktifkan `butuh_ttd_warga` untuk persyaratan ID 113 pada layanan 7.
- [Patch template layanan 7](../database/patches/2026-11-template-layanan7.sql) memindahkan blok registrasi Kelurahan ke atas tanda tangan pemohon, hanya jika isi template masih persis dengan teks lama.

Jika isi template di database sudah berbeda dari teks lama, patch template mengubah 0 baris tanpa error; periksa isinya dengan `SELECT isi_template FROM template_surats WHERE layanan_id = 7;`.

Kedua patch hanya untuk database yang sudah berjalan; instalasi baru **tidak** perlu menjalankannya karena konfigurasi persyaratan tersedia di `database/reference/persyaratans.json` dan urutan template baru tersedia di `database/reference/template_surats.json` untuk provisioning. Patch tidak dijalankan sebagai bagian dari perubahan ini. Jalankan pada database operasional hanya dengan prosedur perubahan yang disetujui.

Tombol **“Bubuhkan TTE”** saat ini masih simulasi persetujuan/alur aplikasi, bukan tanda tangan elektronik atau integrasi BSrE. Perlakukan sebagai simulasi sampai integrasi BSrE benar-benar dipasang dan diverifikasi.

Data penandatangan dibuat dan dikelola sebagai akun melalui **Manajemen Akun**:

1. Buat akun ber-role `lurah` dan pilih Kelurahan penempatannya; NIP wajib 18 angka.
2. Buat akun ber-role `camat`; scope Kelurahan boleh kosong atau dipilih, dan NIP wajib 18 angka.
3. Hanya satu akun aktif Lurah per Kelurahan dan satu akun aktif Camat yang dapat menjadi sumber penandatangan. Nonaktifkan akun lama sebelum membuat pengganti.
4. Untuk mengganti pejabat, nonaktifkan akun pejabat lama lalu buat akun baru dengan role, penempatan, nama, dan NIP yang sesuai.

Migration `users.nip` wajib dijalankan pada database aplikasi yang sedang berjalan sebelum akun pejabat dikelola. Migration hanya ditambahkan pada repo dalam perubahan ini dan belum dijalankan. Data penandatangan dibaca dari akun aktif, bukan dari kolom pejabat di tabel Kelurahan atau konfigurasi `penandatangan.php`. Data historis `audit_log_data_master` dan kolom pejabat `kelurahans.*` tidak dihapus.

Cetak final ditolak apabila penandatangan yang dibutuhkan tidak ditemukan, NIP belum diisi, atau ada lebih dari satu akun aktif; pesan penolakan menyebut penyebabnya. Preview draft tetap tersedia dengan penanda draft. Celah operasional: cetak ulang surat lama setelah pejabat berganti akan memakai nama dan NIP pejabat yang aktif saat cetak ulang, bukan snapshot pejabat saat surat pertama kali dicetak. File JSON referensi tidak berisi data pengguna, permohonan, dokumen, atau audit. Template layanan 7 tetap memakai urutan lama sampai pihak kecamatan memutuskan perubahan.

### Penomoran surat berurutan tahunan

Migration `2026_11_17_000000_create_nomor_surat_counters_table.php` (`nomor_surat_counters`) wajib dijalankan pada database aplikasi yang sedang berjalan. Migration hanya ditambahkan pada repo dalam perubahan ini dan belum dijalankan di database produksi.

Format nomor surat resmi adalah `470/{urutan}/KMU/{tahun}` (contoh: `470/0001/KMU/2026`), berlaku satu urutan terpusat per tahun untuk seluruh kecamatan. Urutan dimulai dari `0001` setiap tanggal 1 Januari dan di-pad minimal 4 digit (nomor di atas 9999 tidak terpotong, misalnya `470/10000/KMU/2026`).

Counter tahun berjalan diinisialisasi otomatis dari nomor urut terbesar yang sudah ada pada `permohonans.nomor_surat` di tahun bersangkutan, sehingga nomor baru tidak bentrok dengan nomor lama berbasis ID. Nomor surat lama yang sudah terbit tidak diubah.

Celah operasional: apabila permohonan yang telah memperoleh nomor surat kemudian diminta revisi (`requestRevision`), kolom `nomor_surat` dikosongkan. Nomor yang telah dialokasikan tersebut tidak dipakai ulang oleh sistem (menjadi jeda/gap pada urutan), dan saat permohonan diajukan serta disetujui kembali, permohonan akan memperoleh nomor urut baru.

## Aturan pencabutan surat

Wewenang konfirmasi ditentukan oleh `layanans.alur_tte`, bukan `penerbitan_surats.is_tte`:

- `lurah_saja`: hanya Lurah dengan scope kelurahan yang sama dengan permohonan.
- `lurah_dan_camat`: Lurah dengan scope kelurahan tersebut atau Camat; salah satu cukup. Camat mengikuti scope yang sudah berlaku, yaitu tanpa `kelurahan_id` atau dengan scope kelurahan yang sama.
- `tanpa_tte`: pengajuan pencabutan ditolak server dan tombol/form FO tidak ditampilkan; halaman memberi pesan bahwa pencabutan tidak tersedia untuk layanan tanpa TTE.

Pencabutan tetap melalui status `suspend`, hasil `salah` tetap mengubah penerbitan menjadi `dicabut`, dan `tidak_salah` tetap memulihkan status sebelumnya. Aturan ini tidak mengubah verifikasi publik. Tidak diperlukan migration untuk keputusan ini.

## Perintah dan perilaku startup yang ada di repo

Perintah Compose yang didefinisikan:

```sh
docker compose build app
docker compose up -d app
docker compose ps
docker compose logs -f app
```

Ini menjelaskan cara membangun dan menjalankan service `app` yang ada; **bukan** pernyataan bahwa konfigurasi Compose saat ini siap produksi. `Dockerfile` dan `compose.yaml` menjalankan `php artisan serve --host=0.0.0.0 --port=8000`, Compose memasang seluruh direktori repo sebagai bind mount, dan service `vite` adalah server development. Tinjau pemisahan source/image, server aplikasi produksi, proses, dan port sebelum deployment internet-facing.

Tidak ada `docker-entrypoint.sh` di repo. Tidak ada perintah `migrate` atau `db:seed` pada `CMD` Dockerfile maupun command service `app` di Compose. Karena itu startup yang didefinisikan repo **tidak** menjalankan migration atau seeder otomatis. Tidak ada deployment yang dijalankan sebagai bagian dari dokumen ini.

### Larangan operasional

- Jangan menjalankan `php artisan db:seed` di produksi.
- Jangan menjalankan `php artisan migrate:fresh` atau `php artisan migrate:rollback` pada database produksi.
- Jangan menjalankan `TemplateSuratSeeder` di produksi. Template produksi dikelola terpisah; seeder bukan sumber kebenaran template produksi.
- Jangan menjalankan migration atau seeder sebagai langkah startup otomatis tanpa prosedur dan persetujuan pengelola.

## Port dan reverse proxy

Mapping Compose `"8000:8000"` tidak menetapkan alamat host, sehingga port dipublikasikan pada semua interface host. Service Vite juga mempublikasikan `"5173:5173"` dengan host `0.0.0.0`. Jangan mengekspos port development Vite ke publik.

Untuk konfigurasi di belakang reverse proxy, rekomendasinya adalah bind port aplikasi hanya ke loopback host, misalnya `127.0.0.1:8000:8000`, dan proxy ke sana melalui HTTPS. Mapping tersebut **belum** diterapkan pada `compose.yaml`; perubahan konfigurasi dan terminasi TLS/domain menjadi tanggung jawab pengelola.

## Dokumen privat, backup, dan restore

`config/filesystems.php` mendefinisikan disk `local` dengan root `storage/app/private` dan `serve=false`. Kode aplikasi menyimpan/membaca dokumen melalui disk lokal tersebut. Pastikan direktori itu persisten dan tidak disajikan langsung sebagai konten publik.

Repo tidak mendefinisikan mekanisme, jadwal, retensi, enkripsi, atau tool backup/restore database produksi. Prosedur yang perlu disiapkan pengelola:

1. Ambil backup database dan arsip `storage/app/private` sebagai satu titik pemulihan yang konsisten; catatan database merujuk berkas dokumen.
2. Batasi akses dan lindungi backup yang berisi dokumen warga serta data NIK dengan kontrol yang sesuai.
3. Untuk restore, pulihkan snapshot database dan arsip dokumen pasangannya ke lokasi disk lokal yang dikonfigurasi, pertahankan path dan permission yang diperlukan, lalu uji pembacaan dokumen pada lingkungan terisolasi.
4. Tetapkan dan dokumentasikan verifikasi integritas serta uji restore berkala. Detail perintah backup database bergantung pada driver yang dipilih dan tidak ditentukan repo.

## Queue dan scheduler

Konfigurasi queue default adalah `database`, tetapi pencarian pada kode aplikasi tidak menemukan job `ShouldQueue` atau pemanggilan dispatch. Tidak ditemukan task scheduler; `routes/console.php` mendefinisikan command `inspire`, sedangkan command provisioning didaftarkan terpisah. Berdasarkan kode saat ini tidak ada worker queue atau cron scheduler khusus aplikasi yang perlu dijalankan. Tinjau ulang apabila fitur/aset baru menambahkan job atau task terjadwal.

## Perlu diputuskan pengelola infrastruktur

Hal berikut tidak dapat ditentukan dari repo:

- Domain/hostname publik dan terminasi HTTPS, sertifikat, serta konfigurasi reverse proxy.
- Database produksi, lokasi persisten yang dipilih, kredensial, jaringan, dan siapa yang mengelola migration saat perubahan skema disetujui.
- Sistem backup, enkripsi, lokasi salinan, retensi, jadwal, pemilik, serta frekuensi uji restore.
- Monitoring, alerting, pengumpulan log, kebijakan retensi, dan penanggung jawab respons insiden.
- Nilai produksi Turnstile dan pengelolaan rahasia `APP_KEY`/`NIK_ENCRYPTION_KEY`.
- Server proses produksi dan strategi deployment yang menggantikan server development `artisan serve`/Vite pada Compose saat ini.

## Ringkasan gap penerimaan dan audit

Ringkasan ini mengacu pada [penerimaan.md](./penerimaan.md) dan [audit-layanan.md](./audit-layanan.md); status test di dokumen penerimaan adalah hasil yang tercatat pada dokumen tersebut, bukan hasil run baru.

- **Penerimaan:** migrasi diuji pada SQLite in-memory, belum otomatis pada salinan database file terisolasi. Sejumlah kriteria R2–R5 hanya terbukti sebagian: perilaku TTD warga belum aktif pada data volume (flag `butuh_ttd_warga` tercatat 0 baris); cakupan uji historis, kombinasi tahap/alur dan permukaan UI tracker belum lengkap; uji batas query hanya pada dashboard; dan uji permohonan ditolak tidak mencakup semua permukaan dalam satu test. Dokumen juga mencatat permohonan ditolak tidak masuk filter “Sudah saya tangani” dan QR preview belum membatasi ke penerbitan aktif. Aturan pencabutan per `alur_tte` tercatat di bagian [Aturan pencabutan surat](#aturan-pencabutan-surat).
- **Audit layanan/template:** tindak lanjut R11 selesai di config/form, seeder, reference template, dan guard layanan 10. Field layanan 3/4/5 yang tidak dicetak dihapus dari form (sisa layanan 3: `alamat_domisili`); data lama tetap dibaca tanpa migrasi. Blok registrasi layanan 7 sudah ditempatkan di atas tanda tangan pada seeder dan reference. Layanan 10 tanpa KK kini ditolak saat cetak final dan approval Kasi, serta bisa dilengkapi FO lewat revisi. Audit ini tetap memakai snapshot `dev-copy.sqlite`; tidak ada database yang diubah dan seeder tidak dijalankan.
- **Uji render dummy:** test placeholder aktif menjalankan semua layanan aktif dengan payload lengkap dan payload field wajib sesuai aturan validasi; dokumen audit mencatat tidak ada placeholder bocor pada run pengujian tersebut. Itu tidak menyelesaikan temuan konten wajib yang tidak dicetak di atas.

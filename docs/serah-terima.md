# Serah-terima deployment KMU v2

Dokumen ini disiapkan untuk pengelola infrastruktur yang belum pernah mengenal sistem ini. Isinya merangkum fakta yang dapat diperiksa pada repo saat penulisan; bukan bukti bahwa deployment atau perubahan database telah dilakukan. Tidak ada migration atau operasi database yang dijalankan untuk serah-terima ini.

## Status dan batasan yang perlu diketahui

Baca bagian ini terlebih dahulu sebelum melanjutkan.

**Simulasi TTE.** Tombol **"Bubuhkan TTE"** adalah simulasi persetujuan/alur di dalam aplikasi, bukan integrasi tanda tangan elektronik BSrE yang sesungguhnya. Halaman verifikasi QR tetap menyatakan surat berlaku. Perlakukan tombol ini sebagai penanda status internal sampai integrasi BSrE benar-benar dipasang dan diverifikasi. Integrasi BSrE menjadi tanggung jawab Diskominfo; dokumen rancangan terpisah ada di [docs/rancangan-nomor-tte.md](./rancangan-nomor-tte.md).

**Format nomor surat (R15).** Format resmi adalah `470/{urutan 4+ digit}/KMU/{tahun}`, contoh: `470/0001/KMU/2026`. Urutan terpusat per tahun untuk seluruh kecamatan, dimulai dari `0001` setiap 1 Januari. Nomor di atas 9999 tidak terpotong (misal `470/10000/KMU/2026`). Lihat bagian [Penomoran surat berurutan tahunan](#penomoran-surat-berurutan-tahunan) untuk detail migration dan celah operasional.

**Cetak surat.** Cetak dilakukan lewat dialog cetak browser (File → Print atau Ctrl+P) dan dapat disimpan sebagai PDF. Ukuran halaman A4. Hasil cetak dapat sedikit berbeda antar browser atau printer. Pembuatan PDF di sisi server belum ada.

**Layanan yang belum aktif.** Empat layanan dalam database referensi belum memiliki template surat dari kecamatan. Layanan-layanan tersebut tidak dapat diproses sampai template diterima dan dikonfigurasi pengelola.

**Pekerjaan lanjutan yang terdokumentasi.**
- Rancangan nomor surat dan integrasi TTE: [docs/rancangan-nomor-tte.md](./rancangan-nomor-tte.md)
- Integrasi BSrE: ditangani Diskominfo
- Template empat layanan nonaktif: menunggu contoh surat dari kecamatan

---

## Konfigurasi lingkungan

Atur nilai produksi di secret manager atau `.env` pada host, bukan di image atau repo. `.env.example` berisi nilai lokal (`APP_ENV=local`, `APP_DEBUG=true`, SQLite, dan Turnstile kosong), jadi jangan gunakan tanpa mengganti nilai berikut.

### Wajib untuk operasi aplikasi

| Variabel | Pengaturan |
|---|---|
| `APP_ENV` | `production`. |
| `APP_DEBUG` | `false`. |
| `APP_KEY` | Kunci aplikasi non-kosong dan stabil. Generate sekali dengan `php artisan key:generate --show`, salin hasilnya ke `.env`. Jangan mengganti kunci instalasi yang sudah berjalan tanpa prosedur rotasi yang disetujui. |
| `APP_URL` | URL publik aplikasi. Domain dan skema HTTPS harus ditentukan pengelola. |
| `DB_CONNECTION` | Pilih driver dan endpoint database yang dipakai. Konfigurasi mendukung SQLite, MySQL/MariaDB, PostgreSQL, dan SQL Server. |
| `DB_DATABASE` | Nama database atau path SQLite yang benar-benar persisten. |
| `DB_HOST`, `DB_PORT`, `DB_USERNAME`, `DB_PASSWORD` | Isi untuk koneksi database jaringan; alternatifnya koneksi dapat diberikan melalui `DB_URL`. |
| `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY` | Pasangan kunci Cloudflare Turnstile yang valid. Route login memakai verifikasi Turnstile; jika token atau secret tidak tersedia atau verifikasi gagal, login ditolak. Daftar dan kelola kunci di [dash.cloudflare.com](https://dash.cloudflare.com) → Turnstile. Untuk staging/pengujian gunakan kunci uji publik resmi Cloudflare (`1x00000000000000000000AA` / `1x0000000000000000000000000000000AA`) yang selalu lulus — kunci ini sudah ada di komentar `.env.example` dan **tidak boleh** dipakai di produksi. |
| `NIK_ENCRYPTION_KEY` | Base64 dari tepat 32 byte acak. Generate dengan `php -r "echo base64_encode(random_bytes(32));"`. Key ini dipakai mengenkripsi dan mendekripsi NIK; simpan stabil dan backup aman bersama backup database. Kehilangan atau penggantian key tanpa rencana re-enkripsi membuat NIK yang telah tersimpan tidak dapat didekripsi. |

Konfigurasi juga membaca `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION`, `FILESYSTEM_DISK`, dan `MAIL_*`. Default repo untuk session, cache, dan queue adalah `database`; disk default adalah `local`, dengan root dokumen privat di `storage/app/private`. Sesuaikan pilihan driver dan prasyarat skemanya dengan lingkungan yang diputuskan pengelola. Mail default di konfigurasi adalah `log`; bila mail harus dikirim keluar, tentukan mailer dan kredensialnya.

`SEED_USER_PASSWORD` hanya untuk seeder pada lingkungan non-produksi dan PHPUnit. Jangan gunakan seeder untuk provisioning akun produksi: `UserSeeder` menolak berjalan ketika `app()->isProduction()`. Jika variabel itu kosong pada lingkungan non-produksi, seeder membuat password acak per akun baru dan mencetak kredensial tersebut sekali saat seeder berjalan. Simpan output dengan aman.

### Catatan database dan volume Compose

`config/database.php` memakai SQLite dan `database/database.sqlite` sebagai default. [compose.yaml](../compose.yaml) memasang volume `kmu_db_data` pada `/var/lib/kmu-db`, tetapi tidak menetapkan `DB_DATABASE` ke path tersebut. Service `app` dan `vite` memakai `env_file: .env`. Nilai environment menjadi konfigurasi container saat container dibuat; mengubah `.env` tidak mengubah environment container yang sudah ada hanya dengan me-restart-nya. Buat ulang container agar mengambil nilai env baru. Pengelola harus memeriksa konfigurasi container yang berjalan dan memastikan `DB_DATABASE` menunjuk file persisten yang benar sebelum menjalankan operasi database.

---

## Menjalankan di server biasa (tanpa Docker)

Gunakan bagian ini untuk deployment ke server Linux/VPS biasa. Bagian Docker ada di bawah dan hanya untuk pengembangan.

### Prasyarat runtime

| Komponen | Versi minimum | Sumber bukti |
|---|---|---|
| PHP | 8.2 | `composer.json` → `require.php: "^8.2"` |
| Node.js | 22 | `Dockerfile` → `FROM node:22-bookworm` |
| Composer | 2 | `Dockerfile` → `--from=composer:2` |

**Ekstensi PHP yang dibutuhkan** (diinstal di Dockerfile):

| Ekstensi | Paket Debian |
|---|---|
| BCMath | `php8.2-bcmath` |
| cURL | `php8.2-curl` |
| Mbstring | `php8.2-mbstring` |
| XML | `php8.2-xml` |
| Zip | `php8.2-zip` |
| SQLite3 / PDO SQLite | `php8.2-sqlite3` |
| Intl | `php8.2-intl` |
| Opcache | `php8.2-opcache` |

Jika menggunakan MySQL/MariaDB atau PostgreSQL, pastikan ekstensi PDO yang sesuai juga terpasang. Verifikasi ekstensi aktif dengan `php -m`.

Aplikasi menggunakan fitur OCR (Python + Tesseract). Di lingkungan produksi, `OCR_PYTHON_BIN` dan `TESSERACT_CMD` harus menunjuk ke binary yang tersedia; jika tidak dikonfigurasi, fitur OCR tidak tersedia tetapi aplikasi tetap berjalan untuk layanan lainnya.

### Langkah instalasi

```sh
# 1. Clone atau ekstrak repo ke direktori server
# 2. Install dependensi PHP (tanpa paket dev)
composer install --no-dev --optimize-autoloader

# 3. Install dependensi Node dan build aset frontend
npm ci
npm run build

# 4. Salin dan isi konfigurasi
cp .env.example .env
# Edit .env: APP_ENV=production, APP_DEBUG=false, kunci-kunci, database

# 5. Beri izin tulis pada direktori yang dibutuhkan
chmod -R 775 storage bootstrap/cache

# 6. Jika memakai SQLite, buat file database kosong
touch database/database.sqlite   # atau path yang dikonfigurasi di DB_DATABASE
```

**Document root** harus diarahkan ke `public/`, bukan ke root repo. Pastikan server web (Nginx/Apache) tidak mengekspos direktori `storage/`, `bootstrap/`, atau `app/`.

### Setelah instalasi — jalankan migration

```sh
php artisan migrate --force
```

Lihat bagian [Provisioning instalasi baru](#provisioning-instalasi-baru) untuk urutan lengkap.

---

## Hanya untuk pengembangan (Docker)

Konfigurasi Docker di repo **tidak siap produksi**. `Dockerfile` menjalankan `php artisan serve --host=0.0.0.0 --port=8000`, Compose memasang seluruh direktori repo sebagai bind mount, dan service `vite` adalah server development. Tinjau pemisahan source/image, server aplikasi produksi, proses, dan port sebelum deployment internet-facing.

```sh
docker compose build app
docker compose up -d app
docker compose ps
docker compose logs -f app
```

Service `vite` berjalan di port 5173 dan hanya untuk hot-reload saat development. Jangan mengekspos port 5173 ke publik. Mapping Compose `"8000:8000"` tidak menetapkan alamat host, sehingga port dipublikasikan pada semua interface host; untuk deployment di belakang reverse proxy, bind ke loopback: `127.0.0.1:8000:8000`.

Tidak ada `docker-entrypoint.sh` di repo. Tidak ada perintah `migrate` atau `db:seed` pada `CMD` Dockerfile maupun command service `app` di Compose. Startup yang didefinisikan repo **tidak** menjalankan migration atau seeder otomatis.

---

## Kunci dan rahasia

```sh
# APP_KEY — generate sekali, simpan stabil
php artisan key:generate --show
# Salin hasilnya ke APP_KEY= di .env

# NIK_ENCRYPTION_KEY — 32 byte acak di-encode base64
php -r "echo base64_encode(random_bytes(32));"
# Salin hasilnya ke NIK_ENCRYPTION_KEY= di .env
```

Turnstile dibutuhkan agar halaman login dapat memproses login. Daftarkan domain di [dash.cloudflare.com](https://dash.cloudflare.com) → Turnstile → Add Site, pilih "Managed" atau "Invisible", salin Site Key dan Secret Key ke `.env`. Untuk staging/pengujian lokal gunakan kunci uji publik Cloudflare yang ada di komentar `.env.example` — kunci tersebut selalu lulus dan **tidak boleh** dipakai di produksi.

---

## Provisioning instalasi baru

Urutan berikut ditujukan untuk membuat instalasi produksi dari database kosong. Perintah migration dijalankan secara eksplisit oleh pengelola; tidak ada migration atau seeder otomatis saat startup.

1. Siapkan source dan konfigurasi lingkungan produksi sesuai bagian [Konfigurasi lingkungan](#konfigurasi-lingkungan), termasuk database persisten dan rahasia.
2. Pengelola menjalankan migration yang telah ditinjau pada database target:
   ```sh
   php artisan migrate --force
   ```
3. Setelah empat tabel referensi kosong, pengelola menjalankan:
   ```sh
   php artisan kmu:muat-data-referensi
   ```
   Command membaca empat file JSON di `database/reference/` dan hanya mengisi `kelurahans`, `layanans`, `persyaratans`, serta `template_surats`. Jangan jalankan jika salah satu tabel sudah berisi data.
4. Jalankan command pembuatan akun admin secara interaktif:
   ```sh
   php artisan kmu:buat-admin
   ```
   Password dimasukkan tersembunyi, dikonfirmasi, dan minimal 12 karakter. Command membuat akun ber-role `admin`; password tidak dicetak.
5. Admin masuk ke aplikasi dan membuat akun pengguna lain melalui **Manajemen Akun** (menu admin).
6. **Buat akun pejabat penandatangan** (alur R14 — wajib sebelum cetak final bisa berjalan):
   - Buat akun ber-role `lurah`, pilih Kelurahan penempatannya, dan isi NIP (18 angka).
   - Buat akun ber-role `camat`, isi NIP (18 angka); kolom Kelurahan boleh kosong atau dipilih.
   - Hanya satu akun aktif Lurah per Kelurahan dan satu akun aktif Camat yang diakui sebagai penandatangan. Jika ada lebih dari satu akun aktif untuk posisi yang sama, cetak final ditolak dengan pesan penyebab.
   - Untuk mengganti pejabat di kemudian hari: nonaktifkan akun pejabat lama, lalu buat akun baru dengan nama dan NIP yang sesuai.
7. Sampaikan kredensial awal secara aman. Pada login pertama, setiap pengguna wajib mengganti password awal melalui menu **Ganti Password** sebelum melanjutkan penggunaan rutin.
8. Lakukan smoke test; lihat [Checklist smoke test](#checklist-smoke-test).

### Slot scan tanda tangan warga

Database yang sudah berjalan (bukan instalasi baru) memerlukan dua patch SQL setelah ditinjau dan dicadangkan:

- [Patch slot TTD](../database/patches/2026-11-slot-ttd.sql) menambahkan slot untuk layanan 2, 10, dan 14 jika kombinasi layanan/nama belum ada, serta mengaktifkan `butuh_ttd_warga` untuk persyaratan ID 113 pada layanan 7. Flag `butuh_ttd_warga` aktif pada instalasi baru; database lama perlu patch ini.
- [Patch template layanan 7](../database/patches/2026-11-template-layanan7.sql) memindahkan blok registrasi Kelurahan ke atas tanda tangan pemohon, hanya jika isi template masih persis dengan teks lama.

Jika isi template di database sudah berbeda dari teks lama, patch template mengubah 0 baris tanpa error; periksa isinya dengan:
```sql
SELECT isi_template FROM template_surats WHERE layanan_id = 7;
```

Kedua patch hanya untuk database yang sudah berjalan; instalasi baru **tidak** perlu menjalankannya karena konfigurasi persyaratan tersedia di `database/reference/persyaratans.json` dan urutan template baru tersedia di `database/reference/template_surats.json`.

---

## Tabel peran (role) akun

Semua peran berikut dibuktikan dari `app/Models/User.php` dan `routes/web.php`.

| Role | Kelompok | Kelurahan wajib? | Fungsi utama |
|---|---|---|---|
| `admin` | — | Tidak | Manajemen akun pengguna; tidak mengakses alur permohonan. |
| `fo` | Kelurahan | **Ya** | Mengajukan, merevisi, dan memfinalisasi permohonan; entri data warga. |
| `kelurahan` | Kelurahan | **Ya** | Melihat pengajuan kelurahan; akses baca alur. |
| `kasi_pemerintahan` | Kelurahan | **Ya** | Verifikasi dan approval di tahap Kasi; akses workflow persetujuan. |
| `lurah` | Kelurahan | **Ya** | Approval dan konfirmasi pencabutan; sumber nama + NIP penandatangan untuk surat. NIP wajib diisi. |
| `kecamatan` | Kecamatan | Tidak | Melihat dashboard; akses baca alur kecamatan. |
| `kasi_umum` | Kecamatan | Tidak | Approval di workflow kecamatan. |
| `sekcam` | Kecamatan | Tidak | Approval di workflow kecamatan. |
| `camat` | Kecamatan | Tidak | Approval dan konfirmasi pencabutan; sumber nama + NIP penandatangan untuk surat. NIP wajib diisi. |

Catatan: `kelurahan_id` diwajibkan pada saat buat/edit akun untuk role yang ada di kolom "Kelurahan wajib? = Ya". Kolom `kelurahan_id` pada akun `camat` boleh kosong atau dipilih. Jumlah akun per role tidak ditentukan sistem kecuali aturan satu akun aktif Lurah per Kelurahan dan satu akun aktif Camat sebagai penandatangan.

---

## Penomoran surat berurutan tahunan

Migration `2026_11_17_000000_create_nomor_surat_counters_table.php` (tabel `nomor_surat_counters`) wajib dijalankan pada database aplikasi yang sedang berjalan. Migration hanya ditambahkan pada repo dan belum dijalankan di database produksi; jalankan dengan `php artisan migrate --force` setelah ditinjau.

Format nomor surat resmi adalah `470/{urutan}/KMU/{tahun}` (contoh: `470/0001/KMU/2026`), berlaku satu urutan terpusat per tahun untuk seluruh kecamatan. Urutan dimulai dari `0001` setiap tanggal 1 Januari dan di-pad minimal 4 digit (nomor di atas 9999 tidak terpotong, misalnya `470/10000/KMU/2026`).

Counter tahun berjalan diinisialisasi otomatis dari nomor urut terbesar yang sudah ada pada `permohonans.nomor_surat` di tahun bersangkutan, sehingga nomor baru tidak bentrok dengan nomor lama berbasis ID. Nomor surat lama yang sudah terbit tidak diubah.

Celah operasional: apabila permohonan yang telah memperoleh nomor surat kemudian diminta revisi (`requestRevision`), kolom `nomor_surat` dikosongkan. Nomor yang telah dialokasikan tersebut tidak dipakai ulang oleh sistem (menjadi jeda/gap pada urutan), dan saat permohonan diajukan serta disetujui kembali, permohonan akan memperoleh nomor urut baru.

---

## Aturan pencabutan surat

Wewenang konfirmasi ditentukan oleh `layanans.alur_tte`, bukan `penerbitan_surats.is_tte`:

- `lurah_saja`: hanya Lurah dengan scope kelurahan yang sama dengan permohonan.
- `lurah_dan_camat`: Lurah dengan scope kelurahan tersebut atau Camat; salah satu cukup. Camat mengikuti scope yang sudah berlaku, yaitu tanpa `kelurahan_id` atau dengan scope kelurahan yang sama.
- `tanpa_tte`: pengajuan pencabutan ditolak server dan tombol/form FO tidak ditampilkan; halaman memberi pesan bahwa pencabutan tidak tersedia untuk layanan tanpa TTE.

Pencabutan tetap melalui status `suspend`, hasil `salah` tetap mengubah penerbitan menjadi `dicabut`, dan `tidak_salah` tetap memulihkan status sebelumnya. Aturan ini tidak mengubah verifikasi publik. Tidak diperlukan migration untuk keputusan ini.

---

## Port dan reverse proxy

Mapping Compose `"8000:8000"` tidak menetapkan alamat host, sehingga port dipublikasikan pada semua interface host. Service Vite juga mempublikasikan `"5173:5173"` dengan host `0.0.0.0`. Jangan mengekspos port development Vite ke publik.

Untuk konfigurasi di belakang reverse proxy, rekomendasinya adalah bind port aplikasi hanya ke loopback host, misalnya `127.0.0.1:8000:8000`, dan proxy ke sana melalui HTTPS. Mapping tersebut **belum** diterapkan pada `compose.yaml`; perubahan konfigurasi dan terminasi TLS/domain menjadi tanggung jawab pengelola.

---

## Dokumen privat, backup, dan restore

`config/filesystems.php` mendefinisikan disk `local` dengan root `storage/app/private` dan `serve=false`. Kode aplikasi menyimpan/membaca dokumen melalui disk lokal tersebut. Pastikan direktori itu persisten dan tidak disajikan langsung sebagai konten publik.

Repo tidak mendefinisikan mekanisme, jadwal, retensi, enkripsi, atau tool backup/restore database produksi. Prosedur yang perlu disiapkan pengelola:

1. Ambil backup database dan arsip `storage/app/private` sebagai satu titik pemulihan yang konsisten; catatan database merujuk berkas dokumen.
2. Batasi akses dan lindungi backup yang berisi dokumen warga serta data NIK dengan kontrol yang sesuai.
3. Untuk restore, pulihkan snapshot database dan arsip dokumen pasangannya ke lokasi disk lokal yang dikonfigurasi, pertahankan path dan permission yang diperlukan, lalu uji pembacaan dokumen pada lingkungan terisolasi.
4. Tetapkan dan dokumentasikan verifikasi integritas serta uji restore berkala. Detail perintah backup database bergantung pada driver yang dipilih dan tidak ditentukan repo.

---

## Queue dan scheduler

Konfigurasi queue default adalah `database`, tetapi pencarian pada kode aplikasi tidak menemukan job `ShouldQueue` atau pemanggilan dispatch. Tidak ditemukan task scheduler; `routes/console.php` mendefinisikan command `inspire`, sedangkan command provisioning didaftarkan terpisah. Berdasarkan kode saat ini tidak ada worker queue atau cron scheduler khusus aplikasi yang perlu dijalankan. Tinjau ulang apabila fitur/aset baru menambahkan job atau task terjadwal.

---

## Larangan operasional

- Jangan menjalankan `php artisan db:seed` di produksi.
- Jangan menjalankan `php artisan migrate:fresh` atau `php artisan migrate:rollback` pada database produksi.
- Jangan menjalankan `TemplateSuratSeeder` di produksi. Template produksi dikelola terpisah; seeder bukan sumber kebenaran template produksi.
- Jangan menjalankan migration atau seeder sebagai langkah startup otomatis tanpa prosedur dan persetujuan pengelola.

---

## Ringkasan gap penerimaan dan audit

Ringkasan ini mengacu pada [penerimaan.md](./penerimaan.md) dan [audit-layanan.md](./audit-layanan.md); status test di dokumen penerimaan adalah hasil yang tercatat pada dokumen tersebut, bukan hasil run baru.

- **Penerimaan:** migrasi diuji pada SQLite in-memory, belum otomatis pada salinan database file terisolasi. Sejumlah kriteria R2–R5 hanya terbukti sebagian: flag `butuh_ttd_warga` aktif pada instalasi baru; database lama perlu patch SQL di atas sebelum fitur ini berjalan. Cakupan uji historis, kombinasi tahap/alur dan permukaan UI tracker belum lengkap; uji batas query hanya pada dashboard; dan uji permohonan ditolak tidak mencakup semua permukaan dalam satu test. Dokumen juga mencatat permohonan ditolak tidak masuk filter "Sudah saya tangani" dan QR preview belum membatasi ke penerbitan aktif. Aturan pencabutan per `alur_tte` tercatat di bagian [Aturan pencabutan surat](#aturan-pencabutan-surat).
- **Audit layanan/template:** tindak lanjut R11 selesai di config/form, seeder, reference template, dan guard layanan 10. Field layanan 3/4/5 yang tidak dicetak dihapus dari form (sisa layanan 3: `alamat_domisili`); data lama tetap dibaca tanpa migrasi. Blok registrasi layanan 7 sudah ditempatkan di atas tanda tangan pada seeder dan reference. Layanan 10 tanpa KK kini ditolak saat cetak final dan approval Kasi, serta bisa dilengkapi FO lewat revisi. Audit ini tetap memakai database pengembangan; tidak ada database yang diubah dan seeder tidak dijalankan.
- **Uji render dummy:** test placeholder aktif menjalankan semua layanan aktif dengan payload lengkap dan payload field wajib sesuai aturan validasi; dokumen audit mencatat tidak ada placeholder bocor pada run pengujian tersebut. Itu tidak menyelesaikan temuan konten wajib yang tidak dicetak di atas.

---

## Checklist smoke test

Jalankan urutan ini setelah provisioning selesai untuk memastikan fungsi inti bekerja:

1. **Login admin** — masuk dengan akun admin yang dibuat `kmu:buat-admin`; pastikan halaman Manajemen Akun terbuka.
2. **Buat akun FO** — buat akun baru ber-role `fo`, pilih kelurahan; login dengan akun tersebut dan pastikan halaman Pengajuan terbuka.
3. **Buat akun lurah dengan NIP** — kembali ke admin, buat akun ber-role `lurah`, pilih kelurahan, isi NIP 18 angka. Pastikan akun tersimpan.
4. **Buat satu permohonan sampai preview** — login sebagai FO, buat permohonan baru pilih layanan yang aktif, lengkapi data, ajukan. Masuk ke Workflow sebagai Kasi/Lurah/Camat (sesuai alur layanan), setujui sampai status final. Buka halaman Preview surat; pastikan nama dan jabatan Lurah muncul dengan benar (bukan kosong atau "belum diisi").
5. **Verifikasi tolak cetak final** — nonaktifkan akun lurah, coba akses cetak final; pastikan pesan penolakan muncul dengan penyebab yang jelas.

---

## Perlu diputuskan pengelola

Hal berikut tidak dapat ditentukan dari repo:

- Domain/hostname publik dan terminasi HTTPS, sertifikat, serta konfigurasi reverse proxy.
- Database produksi, lokasi persisten yang dipilih, kredensial, jaringan, dan siapa yang mengelola migration saat perubahan skema disetujui.
- Sistem backup, enkripsi, lokasi salinan, retensi, jadwal, pemilik, serta frekuensi uji restore.
- Monitoring, alerting, pengumpulan log, kebijakan retensi, dan penanggung jawab respons insiden.
- Nilai produksi Turnstile dan pengelolaan rahasia `APP_KEY`/`NIK_ENCRYPTION_KEY`.
- Server proses produksi dan strategi deployment yang menggantikan server development `artisan serve`/Vite pada Compose saat ini.
- Versi Node.js minimum yang diwajibkan di luar konteks Docker belum ditetapkan secara eksplisit di `package.json` (tidak ada `engines.node`); Dockerfile memakai Node 22 sebagai basis pengembangan.
- Prosedur dan frekuensi rotasi `APP_KEY` dan `NIK_ENCRYPTION_KEY` apabila diperlukan.
- Keputusan template untuk empat layanan yang belum aktif.

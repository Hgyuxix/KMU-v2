# Serah-terima deployment KMU v2

Dokumen ini disiapkan untuk pengelola infrastruktur yang belum pernah mengenal sistem ini. Isinya merangkum fakta yang dapat diperiksa pada repo saat penulisan; bukan bukti bahwa deployment atau perubahan database produksi telah dilakukan. Pembaruan dokumen ini tidak menjalankan migration, seeder, atau perintah database ke database dev/produksi. Test dijalankan dengan SQLite in-memory seperti tercatat pada bagian [Status Fitur Nomor Registrasi Buku Kelurahan](#status-fitur-nomor-registrasi-buku-kelurahan-pemeriksaan-repo-8-desember-2026). Catatan audit pemilik per 4 Desember 2026 melaporkan empat migration registrasi telah dijalankan di **DATABASE PENGEMBANGAN saja**, bukan produksi; status migration produksi **BELUM TERVERIFIKASI**.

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

`config/database.php` memakai `database/database.sqlite` sebagai default SQLite lokal ([config/database.php:38](../config/database.php#L38)). Pada service Docker `app`, [compose.yaml:13](../compose.yaml#L13) menetapkan `DB_DATABASE=/var/lib/kmu-db/kec_magelang.sqlite` dan memasang volume ke `/var/lib/kmu-db` ([compose.yaml:18](../compose.yaml#L18)); backup container di bagian [Dokumen privat, backup, dan restore](#dokumen-privat-backup-dan-restore) memakai path yang sama. `DB_DATABASE` di dalam container **harus berupa path di filesystem container**, bukan path Windows host seperti `D:\...`. Path host yang tidak ada di container dapat membuat Laravel gagal membuka file database; laporan insiden 500 dengan pesan `Database file ... does not exist` berasal dari pemilik dan **BELUM TERVERIFIKASI** dari repo. Service `app` dan `vite` membaca `env_file: .env` ([compose.yaml:9](../compose.yaml#L9)); perubahan `.env` tidak mengubah environment container yang sudah dibuat. Setelah perubahan `.env`, buat ulang container terkait, lalu jalankan `php artisan optimize:clear` di konteks aplikasi.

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

### Checklist produksi non-Docker

- Hapus marker development [public/hot](../public/hot) sebelum melayani trafik produksi; isi yang diperiksa adalah `http://127.0.0.1:5173`.
- Setelah konfigurasi environment berubah, jalankan `php artisan optimize:clear` (perintah ini juga dipakai Dockerfile: [Dockerfile:58](../Dockerfile#L58)); sebelum aplikasi dipakai, siapkan cache produksi dengan `php artisan config:cache`, `php artisan route:cache`, dan `php artisan view:cache` ([ConfigCacheCommand.php:13](../vendor/laravel/framework/src/Illuminate/Foundation/Console/ConfigCacheCommand.php#L13), [RouteCacheCommand.php:11](../vendor/laravel/framework/src/Illuminate/Foundation/Console/RouteCacheCommand.php#L11), [ViewCacheCommand.php:12](../vendor/laravel/framework/src/Illuminate/Foundation/Console/ViewCacheCommand.php#L12)).
- **Batas unggahan:** controller membatasi satu berkas ke paling banyak 10.240 KB atau nilai `maks_size` yang lebih rendah ([PermohonanController.php:263](../app/Http/Controllers/PermohonanController.php#L263), [PermohonanController.php:435](../app/Http/Controllers/PermohonanController.php#L435)). Nilai [docker/php.ini:2](../docker/php.ini#L2) dan [docker/php.ini:3](../docker/php.ini#L3) (`upload_max_filesize=16M`, `post_max_size=210M`) hanya bukti konfigurasi image Docker, bukan konfigurasi server non-Docker. Tetapkan nilai PHP dan batas body di Nginx (`client_max_body_size`) atau Apache yang tidak lebih rendah dari batas aplikasi; nilai total request dan konfigurasi final server **perlu diputuskan pengelola**.
- **Reverse proxy dan cookie:** `bootstrap/app.php` saat ini mempercayai proxy `*` dan header `X-Forwarded-*` ([bootstrap/app.php:17](../bootstrap/app.php#L17)); alamat/rentang proxy yang benar untuk produksi **perlu diputuskan pengelola**. `SESSION_SECURE_COOKIE` dan `SESSION_DOMAIN` dibaca dari environment ([session.php:159](../config/session.php#L159), [session.php:172](../config/session.php#L172)), tetapi nilai produksinya tidak ditetapkan repo. Aktifkan secure cookie saat memakai HTTPS dan tentukan domain cookie sesuai domain deployment.
- **OCR:** Dockerfile memasang `python3`, `python3-pip`, `python3-venv`, `tesseract-ocr`, `libgl1`, `libglib2.0-0`, `libsm6`, `libxext6`, dan `libxrender1` ([Dockerfile:22](../Dockerfile#L22), [Dockerfile:25](../Dockerfile#L25), [Dockerfile:26](../Dockerfile#L26), [Dockerfile:28](../Dockerfile#L28), [Dockerfile:29](../Dockerfile#L29), [Dockerfile:30](../Dockerfile#L30)), lalu memasang modul Python dari `ocr/requirements.txt` ([Dockerfile:48](../Dockerfile#L48), [requirements.txt:1](../ocr/requirements.txt#L1), [requirements.txt:2](../ocr/requirements.txt#L2), [requirements.txt:3](../ocr/requirements.txt#L3), [requirements.txt:4](../ocr/requirements.txt#L4)): `Pillow`, `pytesseract`, `opencv-python`, dan `numpy`. Skrip meminta bahasa Tesseract `ind+eng` ([ocr_ktp_v3.py:325](../ocr/ocr_ktp_v3.py#L325)), tetapi Dockerfile tidak memasang paket data bahasa Indonesia secara eksplisit; ketersediaan `ind` pada image **BELUM TERVERIFIKASI**. Untuk server non-Docker, pasang binary dan modul yang dibutuhkan serta verifikasi data bahasa `ind` dan `eng`; versi/paket sistem final **perlu diputuskan pengelola**.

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

### Runbook NIK encryption dan rotasi key

`NIK_ENCRYPTION_KEY` adalah Base64 dari tepat 32 byte acak untuk AES-256-GCM. Nilai ini tidak boleh dimasukkan ke Git, parameter command, log, ticket, atau output CI. Buat key dengan `php -r "echo base64_encode(random_bytes(32));"`, simpan di secret manager yang aksesnya dibatasi, dan buat salinan pemulihan terenkripsi di lokasi terpisah dari backup database. Ciphertext tidak memuat salinan key: jika key aktif hilang, NIK yang dibuat dengan key tersebut tidak dapat dipulihkan.

Kolom yang saat ini menyimpan NIK terenkripsi adalah `permohonans.nik`, `kelurahans.nik_lurah`, dan `pejabat_kecamatan.nik_camat`. Semua penulisan aplikasi harus melalui `NikEncryptionService`; pesan kesalahan operasional tidak boleh menyertakan ciphertext, NIK plaintext, atau nilai key.

**Pemulihan:** pulihkan database dan dokumen sebagai satu pasangan, lalu gunakan secret `NIK_ENCRYPTION_KEY` yang sama dengan saat ciphertext dibuat sebelum aplikasi dibuka kembali. Validasi pada lingkungan terisolasi dengan membaca sampel yang disetujui pemilik data; jangan menyalin NIK ke log atau bukti uji.

**Rotasi:** versi aplikasi saat ini belum memiliki command rotasi yang aman. Format ciphertext tidak membawa key identifier dan konfigurasi hanya menerima satu key aktif, sehingga mengganti environment key sebelum seluruh record dire-enkripsi akan membuat sebagian data tidak dapat dibaca. Jangan melakukan rotasi langsung pada produksi atau development database.

Sebelum rotasi dapat disetujui, pengelola harus meminta tooling yang diuji untuk: (1) mengambil backup terverifikasi dan menguji restore, (2) menghentikan penulisan melalui maintenance mode, (3) memuat key lama dan baru hanya dari secret manager, (4) mendekripsi lalu mengenkripsi ulang ketiga kolom di atas dalam batch yang dapat dilanjutkan, (5) memvalidasi setiap hasil dengan decrypt memakai key baru tanpa mencetak plaintext, (6) mencatat hanya ID record dan status kegagalan, (7) mempertahankan key lama sampai seluruh validasi dan smoke test selesai, dan (8) menyediakan rollback dari backup jika ada record gagal didekripsi atau proses terhenti. Record yang gagal tidak boleh ditimpa; investigasi dilakukan pada salinan terisolasi. Setelah validasi selesai, ubah secret aktif, restart aplikasi secara terkendali, lakukan smoke test, dan simpan key lama sesuai retensi insiden sebelum pemusnahan yang disetujui.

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
   - Nama dan email akun ber-role `lurah` dan `camat` dikunci pada Pengaturan Akun; perubahan profil untuk role tersebut ditolak selain oleh administrator ([AccountSettingsController.php:17](../app/Http/Controllers/AccountSettingsController.php#L17), [AccountSettingsController.php:29](../app/Http/Controllers/AccountSettingsController.php#L29)).
7. Sampaikan kredensial awal secara aman dan **anjurkan** pengguna mengganti password awal melalui **Pengaturan Akun**. Perubahan password tersedia untuk pengguna login, tetapi penggantian pada login pertama **tidak dipaksakan**: login memvalidasi kredensial lalu menjalankan `Auth::attempt` tanpa pemeriksaan wajib-ganti-password ([AuthController.php:34](../app/Http/Controllers/AuthController.php#L34), [AuthController.php:55](../app/Http/Controllers/AuthController.php#L55)). Ini merupakan gap implementasi; tidak ditemukan flag atau middleware pemaksaan dalam pemeriksaan kode.
8. Lakukan smoke test; lihat [Checklist smoke test](#checklist-smoke-test).

### Slot scan tanda tangan warga

Database yang sudah berjalan (bukan instalasi baru) memerlukan dua patch SQL setelah ditinjau dan dicadangkan:

- [Patch slot TTD](../database/patches/2026-11-slot-ttd.sql) menambahkan slot untuk layanan 2, 10, dan 14 jika kombinasi layanan/nama belum ada, serta mengaktifkan `butuh_ttd_warga` untuk persyaratan ID 113 pada layanan 7. Flag `butuh_ttd_warga` aktif pada instalasi baru; database lama perlu patch ini.
- [Patch template layanan 7](../database/patches/2026-11-template-layanan7.sql) memindahkan blok registrasi Kelurahan ke atas tanda tangan pemohon, hanya jika isi template masih persis dengan teks lama.
- **Patch nomor registrasi 2026-12** (`database/patches/2026-12-patch-nomor-registrasi.sql`) belum ditemukan di repo dan bukan patch yang dapat dijalankan. Jika disediakan serta disetujui, urutannya sesudah patch template layanan 7; hasil yang diharapkan dan query sebelum/sesudah ada di bagian [Status Fitur Nomor Registrasi Buku Kelurahan](#status-fitur-nomor-registrasi-buku-kelurahan-pemeriksaan-repo-8-desember-2026).

Jika isi template di database sudah berbeda dari teks lama, patch template mengubah 0 baris tanpa error; periksa isinya dengan:
```sql
SELECT isi_template FROM template_surats WHERE layanan_id = 7;
```

Kedua patch hanya untuk database yang sudah berjalan; instalasi baru **tidak** perlu menjalankannya karena konfigurasi persyaratan tersedia di `database/reference/persyaratans.json` dan urutan template baru tersedia di `database/reference/template_surats.json`.

### Migration dan kode registrasi buku kelurahan

Untuk database yang sudah berisi data, empat migration berikut wajib diterapkan melalui prosedur migration yang disetujui: [2026_12_03_000000_sync_citizen_signature_requirements.php](../database/migrations/2026_12_03_000000_sync_citizen_signature_requirements.php#L1), [2026_12_03_120000_add_kode_registrasi_to_kelurahans_table.php](../database/migrations/2026_12_03_120000_add_kode_registrasi_to_kelurahans_table.php#L1), [2026_12_03_120001_create_registrasi_buku_counters_table.php](../database/migrations/2026_12_03_120001_create_registrasi_buku_counters_table.php#L1), dan [2026_12_03_120002_create_registrasi_surats_table.php](../database/migrations/2026_12_03_120002_create_registrasi_surats_table.php#L1). Catatan audit yang disebut di atas melaporkan migration ini sudah dijalankan pada database pengembangan saja; tidak ada pemeriksaan database produksi pada pembaruan dokumen ini.

`database/reference/kelurahans.json` tidak memiliki `kode_registrasi` (hasil `rg '"kode_registrasi"' database/reference/kelurahans.json`: **No matches found**); command `kmu:muat-data-referensi` memasukkan baris JSON apa adanya ke tabel ([MuatDataReferensi.php:48](../app/Console/Commands/MuatDataReferensi.php#L48)). Pada database lama yang sudah berisi lima Kelurahan, migration `add_kode_registrasi_to_kelurahans_table` menambahkan kolom dan mengisi kode berdasarkan nama yang sudah ada ([migration:13](../database/migrations/2026_12_03_120000_add_kode_registrasi_to_kelurahans_table.php#L13), [migration:17](../database/migrations/2026_12_03_120000_add_kode_registrasi_to_kelurahans_table.php#L17)). Untuk instalasi kosong, urutan provisioning di atas menjalankan migration sebelum import JSON; karena JSON tidak memuat kode, migration tidak memiliki baris untuk di-backfill dan importer tidak mengisinya. `KelurahanSeeder` memiliki kelima kode, tetapi alur provisioning yang didokumentasikan memakai importer JSON dan melarang seeder produksi ([KelurahanSeeder.php:16](../database/seeders/KelurahanSeeder.php#L16), [larangan operasional](#larangan-operasional)). Tidak ditemukan patch atau command khusus untuk mengisi kode setelah import. Karena `RegistrasiSuratService` menolak alokasi jika kode kosong ([RegistrasiSuratService.php:82](../app/Services/RegistrasiSuratService.php#L82)), cara pengisian kode untuk instalasi baru atau baris yang tetap kosong **BELUM TERVERIFIKASI** dan perlu diputuskan pengelola sebelum fitur dipakai.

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

Route `GET /akun` adalah halaman **Pengaturan Akun**; route `GET /akun/password` mengalihkan ke `/akun` ([routes/web.php:58](../routes/web.php#L58), [routes/web.php:63](../routes/web.php#L63)). Nama dan email role `lurah`/`camat` dikunci di controller; password tetap dapat diubah dari halaman Pengaturan Akun.

---

## Penomoran surat berurutan tahunan

Migration `2026_11_17_000000_create_nomor_surat_counters_table.php` (tabel `nomor_surat_counters`) wajib dijalankan pada database aplikasi yang sedang berjalan. Migration hanya ditambahkan pada repo dan belum dijalankan di database produksi; jalankan dengan `php artisan migrate --force` setelah ditinjau.

Format nomor surat resmi adalah `470/{urutan}/KMU/{tahun}` (contoh: `470/0001/KMU/2026`), berlaku satu urutan terpusat per tahun untuk seluruh kecamatan. Urutan dimulai dari `0001` setiap tanggal 1 Januari dan di-pad minimal 4 digit (nomor di atas 9999 tidak terpotong, misalnya `470/10000/KMU/2026`).

Counter tahun berjalan diinisialisasi otomatis dari nomor urut terbesar yang sudah ada pada `permohonans.nomor_surat` di tahun bersangkutan, sehingga nomor baru tidak bentrok dengan nomor lama berbasis ID. Nomor surat lama yang sudah terbit tidak diubah.

Celah operasional: apabila permohonan yang telah memperoleh nomor surat kemudian diminta revisi (`requestRevision`), kolom `nomor_surat` dikosongkan. Nomor yang telah dialokasikan tersebut tidak dipakai ulang oleh sistem (menjadi jeda/gap pada urutan), dan saat permohonan diajukan serta disetujui kembali, permohonan akan memperoleh nomor urut baru.

## Status Fitur Nomor Registrasi Buku Kelurahan (pemeriksaan repo 8 Desember 2026)

### Backend dan status database

- `RegistrasiSuratService`, relasi model `registrasiSurat`, dan pemanggilan alokasi dari `ApprovalStageService::markComplete()` tersedia di kode ([RegistrasiSuratService.php:14](../app/Services/RegistrasiSuratService.php#L14), [Permohonan.php:129](../app/Models/Permohonan.php#L129), [ApprovalStageService.php:507](../app/Services/ApprovalStageService.php#L507), [ApprovalStageService.php:531](../app/Services/ApprovalStageService.php#L531)).
- Migration `sync_citizen_signature_requirements` mengonsolidasikan nama persyaratan dan menonaktifkan baris alias agar relasi historis tetap ada; implementasinya tidak menghapus data ([migration:14](../database/migrations/2026_12_03_000000_sync_citizen_signature_requirements.php#L14), [migration:70](../database/migrations/2026_12_03_000000_sync_citizen_signature_requirements.php#L70)). Catatan audit pemilik menyebut perubahan ini memperbaiki duplikasi `butuh_ttd_warga` yang sempat mengaitkan nama milik layanan 4 ke layanan 2; pelaksanaan migration pada database produksi **BELUM TERVERIFIKASI**.
- Status eksekusi empat migration pada database pengembangan berasal dari catatan audit pemilik per 4 Desember, bukan pemeriksaan database dalam tugas ini. Produksi tidak diperiksa dan tidak boleh dianggap sudah dimigrasikan.

### Template, patch, dan keputusan bisnis

Enam template target adalah layanan 1, 4, 5, 6, 7, dan 11. Seeder masih memiliki baris `Nomor : {{ nomor_surat }}` untuk layanan target (contoh: [TemplateSuratSeeder.php:52](../database/seeders/TemplateSuratSeeder.php#L52), [TemplateSuratSeeder.php:145](../database/seeders/TemplateSuratSeeder.php#L145), [TemplateSuratSeeder.php:179](../database/seeders/TemplateSuratSeeder.php#L179), [TemplateSuratSeeder.php:213](../database/seeders/TemplateSuratSeeder.php#L213), [TemplateSuratSeeder.php:255](../database/seeders/TemplateSuratSeeder.php#L255), [TemplateSuratSeeder.php:336](../database/seeders/TemplateSuratSeeder.php#L336)). Format `470/{urutan}/KMU/{tahun}` adalah nomor surat internal ([NomorSuratService.php:80](../app/Services/NomorSuratService.php#L80)).

Pemeriksaan SQLite `:memory:` memuat enam template dari `database/reference/template_surats.json`, lalu menjalankan patch [2026-11-template-layanan7.sql](../database/patches/2026-11-template-layanan7.sql). Patch 2026-11 memperbarui **0 baris** pada data reference saat ini; blok layanan 7 sudah berada sebelum blok tanda tangan, tetapi isi tersebut tidak lagi cocok dengan pola `WHERE isi_template = ...` pada patch lama ([patch:35](../database/patches/2026-11-template-layanan7.sql#L35)). Pemeriksaan bytes menemukan file JSON, seeder, dan patch 2026-11 semuanya LF (CRLF=0); nilai template hasil decode JSON juga LF, bukan CRLF. Patch 2026-11 menggunakan pencocokan persis, bukan `LIKE`/`REPLACE`, sehingga hasil 0 baris pada simulasi bukan akibat beda LF/CRLF. Apakah hasil patch 2026-11 cocok dengan pola yang dimaksud patch 2026-12 **BELUM TERVERIFIKASI**, karena patch 2026-12 tidak tersedia.

```text
Simulasi SQLite :memory: (input: database/reference/template_surats.json)
target_rows_before=6
keenam target: nomor_registrasi_kelurahan=False
keenam target: tanggal_registrasi_kelurahan=False
patch_2026_11_rows_updated=0
service7_registration_block_before_signature=True
service7_matches_old_patch_where_pattern=0
patch_2026_12_exists=False
json/seeder/patch 2026-11: CRLF=0
decoded_template1_lf=True; decoded_template1_crlf=False
```

Placeholder `nomor_registrasi_kelurahan` dan `tanggal_registrasi_kelurahan` disiapkan oleh generator umum untuk template yang diproses ([SuratGenerator.php:23](../app/Services/SuratGenerator.php#L23), [SuratGenerator.php:28](../app/Services/SuratGenerator.php#L28), [SuratGenerator.php:133](../app/Services/SuratGenerator.php#L133)). Jika record registrasi belum ada, kedua nilainya menjadi string kosong ([SuratGenerator.php:112](../app/Services/SuratGenerator.php#L112)). Akan tetapi, kedua placeholder belum ada pada keenam template dalam reference JSON; hasil pemeriksaan di atas menunjukkan belum ada nomor registrasi yang akan tampil di surat.

**Keputusan bisnis: BELUM TERVERIFIKASI.** Tidak ditemukan file `database/patches/2026-12-patch-nomor-registrasi.sql` pada repo (`glob database/patches/*.sql` hanya menemukan dua patch 2026-11). Karena itu belum ada bukti repo yang menentukan apakah nomor registrasi menjadi baris terpisah atau mengganti `{{ nomor_surat }}`. Jangan mengarang atau menjalankan patch yang belum tersedia.

Urutan patch untuk template, apabila patch baru sudah disediakan dan ditinjau:

1. Tinjau/jalankan [patch 2026-11 layanan 7](../database/patches/2026-11-template-layanan7.sql).
2. `database/patches/2026-12-patch-nomor-registrasi.sql` — **BELUM TERVERIFIKASI; file belum ditemukan**, jadi belum dapat dijalankan atau disimulasikan.
3. Sebelum dan sesudah patch yang disetujui, jalankan query baca-saja berikut pada database target. Sebelum perubahan, hasil reference saat ini adalah 0 baris; sesudah patch yang benar, harapannya **6 baris** (layanan 1, 4, 5, 6, 7, 11). Query tidak dijalankan pada database aplikasi dalam pemeriksaan ini.

```sql
SELECT layanan_id
FROM template_surats
WHERE layanan_id IN (1, 4, 5, 6, 7, 11)
  AND isi_template LIKE '%{{ nomor_registrasi_kelurahan }}%'
  AND isi_template LIKE '%{{ tanggal_registrasi_kelurahan }}%'
ORDER BY layanan_id;
```

### Field layanan dan preview dummy

- `jenis_usaha` dan `sumber_penghasilan` tidak ditemukan sebagai placeholder `{{ ... }}` pada seeder maupun reference template (pemeriksaan `rg` tidak menemukan hasil; parsing JSON juga menunjukkan keduanya `False` pada layanan target). Ini hanya membuktikan keduanya tidak dicetak dengan placeholder tersebut; apakah field dengan nama lain digunakan di redaksi **BELUM TERVERIFIKASI**.
- Untuk layanan 2, definisi `2 => [...]` di [config/surat.php:94](../config/surat.php#L94) tidak memiliki field `keperluan`, dan template reference layanan 2 di [template_surats.json:13](../database/reference/template_surats.json#L13) juga tidak memiliki `{{ keperluan }}`. Klaim lama bahwa field itu sedang dikumpulkan oleh layanan 2 tidak didukung konfigurasi saat ini; pemakaian data lama di luar konfigurasi/template tersebut **BELUM TERVERIFIKASI**.
- File `previewsurataktif.php` tidak ditemukan saat pencarian nama file (hasil glob: **No files matched**). `DummySuratPrintTest` mengiterasi layanan aktif, merender surat dummy dan menyimpan HTML/index untuk pemeriksaan placeholder ([DummySuratPrintTest.php:73](../tests/Feature/DummySuratPrintTest.php#L73), [DummySuratPrintTest.php:90](../tests/Feature/DummySuratPrintTest.php#L90), [DummySuratPrintTest.php:149](../tests/Feature/DummySuratPrintTest.php#L149)). Test tersebut bukan bukti fungsi yang sama dengan file lama; kesetaraan **BELUM TERVERIFIKASI**.

### Hasil test

Sebelum test, `phpunit.xml` menunjukkan `DB_CONNECTION=sqlite` dan `DB_DATABASE=:memory:` ([phpunit.xml:28](../phpunit.xml#L28), [phpunit.xml:29](../phpunit.xml#L29)). Run `php artisan test` pada pemeriksaan 8 Desember 2026 menghasilkan:

```text
Tests:    273 passed (3070 assertions)
Duration: 41.59s
```

Tidak ada migration, seeder, atau query ke database dev/produksi yang dijalankan untuk pemeriksaan ini.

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

Untuk Docker, database SQLite berada pada volume `kmu-v2_kmu_db_data` di path `/var/lib/kmu-db/kec_magelang.sqlite`; dokumen privat berada pada bind mount source di `storage/app/private`. Backup keduanya sebagai satu pasangan. Dockerfile memasang CLI `sqlite3` ([Dockerfile:12](../Dockerfile#L12)), sehingga operator dapat menggunakan prosedur backup SQLite yang konsisten saat aplikasi memasuki maintenance mode: `docker compose exec app sqlite3 /var/lib/kmu-db/kec_magelang.sqlite ".backup '/var/lib/kmu-db/kec_magelang.sqlite.backup'"`, lalu salin hasil backup dan arsip `storage/app/private` ke media di luar repository dengan akses terbatas. Jangan menyalin file SQLite aktif secara langsung.

Restore harus dilakukan oleh pengelola setelah maintenance mode aktif dan backup tervalidasi: pulihkan database ke path volume yang sama serta arsip dokumen ke `storage/app/private`, pastikan permission proses PHP, lalu jalankan pemeriksaan baca-only/smoke test sebelum menonaktifkan maintenance mode. Restore tidak boleh menimpa database aktif tanpa konfirmasi dan backup pemulihan.

Repo tidak mendefinisikan jadwal, retensi, enkripsi, atau tool backup/restore database produksi. Prosedur yang perlu disiapkan pengelola:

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

1. **Login admin** — masuk dengan akun admin yang dibuat `kmu:buat-admin`; pastikan halaman Manajemen Akun dan **Pengaturan Akun** dapat dibuka.
2. **Buat akun FO** — buat akun baru ber-role `fo`, pilih kelurahan; login dengan akun tersebut dan pastikan halaman Pengajuan terbuka.
3. **Buat akun lurah dengan NIP** — kembali ke admin, buat akun ber-role `lurah`, pilih kelurahan, isi NIP 18 angka. Pastikan akun tersimpan.
4. **Buat satu permohonan sampai preview** — login sebagai FO, buat permohonan baru pilih layanan yang aktif, lengkapi data, ajukan. Masuk ke Workflow sebagai Kasi/Lurah/Camat (sesuai alur layanan), setujui sampai status final. Buka halaman Preview surat; pastikan nama dan jabatan Lurah muncul dengan benar (bukan kosong atau "belum diisi").
5. **Verifikasi tolak cetak final** — nonaktifkan akun lurah, coba akses cetak final; pastikan pesan penolakan muncul dengan penyebab yang jelas.

---

## Perlu diputuskan pengelola

Hal berikut tidak dapat ditentukan dari repo:

- Domain/hostname publik dan terminasi HTTPS, sertifikat, serta konfigurasi reverse proxy.
- Database produksi, lokasi persisten yang dipilih, kredensial, jaringan, dan siapa yang mengelola migration saat perubahan skema disetujui; status migration produksi **BELUM TERVERIFIKASI**.
- Cara mengisi `kode_registrasi` pada instalasi baru atau baris yang masih kosong; importer reference saat ini tidak mengisi kolom tersebut.
- Keputusan bisnis posisi nomor registrasi di template surat serta keberadaan/isi patch 2026-12.
- Kesetaraan fungsi `previewsurataktif.php` dengan test render dummy; file lama tidak ada di repo untuk dibandingkan.
- Sistem backup, enkripsi, lokasi salinan, retensi, jadwal, pemilik, serta frekuensi uji restore.
- Monitoring, alerting, pengumpulan log, kebijakan retensi, dan penanggung jawab respons insiden.
- Nilai produksi Turnstile dan pengelolaan rahasia `APP_KEY`/`NIK_ENCRYPTION_KEY`.
- Server proses produksi dan strategi deployment yang menggantikan server development `artisan serve`/Vite pada Compose saat ini.
- Paket/data bahasa Tesseract `ind` yang tersedia di server serta batas unggahan akhir PHP dan web server; nilai non-Docker **perlu diputuskan pengelola**.
- Versi Node.js minimum yang diwajibkan di luar konteks Docker belum ditetapkan secara eksplisit di `package.json` (tidak ada `engines.node`); Dockerfile memakai Node 22 sebagai basis pengembangan.
- Prosedur dan frekuensi rotasi `APP_KEY` dan `NIK_ENCRYPTION_KEY` apabila diperlukan.
- Keputusan template untuk empat layanan yang belum aktif.

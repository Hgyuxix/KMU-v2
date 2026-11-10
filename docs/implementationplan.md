# Implementation Plan — QR/Verifikasi & Pencabutan Surat (KMU)

Target: 2 hari kerja. Cakupan: Tahap 1 (QR & verifikasi) + Tahap 2 inti (pencabutan surat).
Di luar cakupan: audit 12 layanan, polish preview/cetak, audit keamanan akhir, deployment, UAT, integrasi BSrE.

## 0. Keputusan desain (FINAL, jangan dibuka lagi selama 2 hari)

| # | Keputusan | Pilihan final |
|---|-----------|---------------|
| 1 | Relasi permohonan ↔ penerbitan | Satu permohonan boleh punya **banyak** penerbitan (riwayat terpisah). Token menempel ke `penerbitan_surats`, bukan `permohonans`. |
| 2 | Data halaman publik | Hanya: nomor surat, jenis layanan, tanggal terbit, instansi, status hukum. **Tanpa** nama, NIK, alamat, kelurahan warga. Detail tambahan didiskusikan dengan kecamatan nanti (ditunda, tidak memblokir). |
| 3 | QR surat lama saat ada pengganti | QR lama **tetap aktif**, menampilkan status surat lama + info "digantikan oleh surat nomor X". Tidak pernah dialihkan. |

Aturan turunan:
- Token tidak boleh dihapus/diregenerasi karena perubahan data permohonan (termasuk `nomor_surat` dikosongkan).
- Token QR yang sudah pernah dicetak harus dipertahankan saat backfill.
- Status hukum surat hanya berubah lewat service/transisi yang tercatat di audit log.

## 1. Skema

### `penerbitan_surats` (baru / disesuaikan dengan yang sudah ada)
- `id`
- `permohonan_id` (FK, **tidak unique**)
- `nomor_surat` (nullable sampai terbit)
- `verification_token` (unique, tidak berubah setelah dibuat)
- `tanggal_terbit`
- `status` : `aktif` | `suspend` | `dicabut` | `digantikan`
- `digantikan_oleh_id` (nullable, FK ke `penerbitan_surats`)
- `pengganti_dari_id` (nullable, FK ke `penerbitan_surats`)
- `is_tte` (boolean) — untuk membedakan jalur TTE vs non-TTE
- `diterbitkan_oleh` (FK user)
- timestamps

### `pencabutan_surats` (baru)
- `id`, `penerbitan_surat_id` (FK)
- `diajukan_oleh` (FK user, FO), `alasan`, `diajukan_at`
- `status` : `menunggu_konfirmasi` | `salah` | `tidak_salah`
- `dikonfirmasi_oleh` (FK user, nullable), `dikonfirmasi_at`, `catatan_konfirmasi`
- `status_sebelumnya` (untuk memulihkan status jika `tidak_salah`)
- timestamps

### Audit log
Pakai mekanisme audit log yang sudah ada. Setiap transisi status mencatat: user, waktu, status lama → baru, alasan.

## 2. State machine status surat

```
aktif ──(FO ajukan pencabutan)──> suspend
suspend ──(konfirmasi: salah)──> dicabut
suspend ──(konfirmasi: tidak_salah)──> aktif   (kembali ke status_sebelumnya)
aktif/suspend ──(surat pengganti terbit)──> digantikan   (hanya jika alur pengganti dipakai)
dicabut : terminal
```

Aturan:
- Hanya transisi di atas yang valid. Selain itu → exception + tidak ada perubahan data.
- Konfirmasi hanya oleh jabatan berwenang (cek policy yang sudah ada; jangan membuat aturan jabatan baru tanpa keputusan).
- HOLD surat pengganti: dilepas saat `salah`, dipertahankan/dilepas sesuai keputusan saat `tidak_salah` → **default: dilepas, flag di config**, karena aturan resminya belum final.
- Non-TTE: belum ada keputusan pejabat. Implementasikan jalur TTE dulu, beri flag `is_tte` dan jangan buat aturan baru untuk non-TTE.

## 3. Halaman verifikasi publik

- Route: yang sudah ada, tetap dengan throttle + header keamanan.
- Lookup lewat `verification_token` pada `penerbitan_surats`.
- Tampilkan: nomor surat, jenis layanan, tanggal terbit, instansi, badge status hukum.
- Status `suspend`: tampilkan "Surat sedang dalam peninjauan". `dicabut`: "Surat telah dicabut" + tanggal. `digantikan`: "Digantikan oleh surat nomor X" (tautan ke token pengganti).
- Token tidak ditemukan: pesan generik, tanpa membedakan alasan.
- Tidak ada data warga di HTML, JSON, meta tag, maupun log.

## 4. Jadwal

### Hari 1 — Tahap 1
| Blok | Pekerjaan | Hasil |
|------|-----------|-------|
| 1 | Audit repo (read-only) + tulis `docs/qr-verifikasi.md` | Laporan kondisi + dokumen keputusan |
| 2 | Migration + model `penerbitan_surats` | Skema siap, jalan di salinan DB |
| 3 | Perbaiki 5 temuan audit (Observer, controller status, test, privasi, backfill) | QR/verifikasi benar |
| 4 | Test QR/verifikasi + migration di salinan DB, commit | Test hijau |

### Hari 2 — Tahap 2 inti
| Blok | Pekerjaan | Hasil |
|------|-----------|-------|
| 5 | Pengajuan pencabutan FO → `suspend` | Alur 1 |
| 6 | Konfirmasi pejabat (`salah`/`tidak_salah`) + HOLD pengganti | Alur 2 |
| 7 | Halaman verifikasi untuk semua status + riwayat | Tampilan publik |
| 8 | Full test suite, perbaiki regresi, housekeeping repo, commit | Siap review |

## 5. Aturan kerja untuk Cline

1. Satu prompt = satu blok. Jangan lanjut ke blok berikutnya sebelum diminta.
2. Selalu mulai dengan inspeksi read-only dan laporkan temuan sebelum mengubah kode.
3. Migration **hanya** dijalankan pada salinan database, tidak pernah pada data utama.
4. Dilarang `git add .`. Stage file satu per satu. Jangan menyentuh file di bagian housekeeping (lihat bawah).
5. Jangan mengubah aturan bisnis yang tidak ada di dokumen ini. Kalau ada celah, berhenti dan tanya.
6. Jangan mengarang API/kontrak BSrE atau mengklaim tanda tangan terverifikasi.
7. Setiap blok selesai = test terkait hijau + satu commit dengan pesan jelas.
8. Jangan menambah fitur di luar blok.

## 6. Kriteria selesai (akhir Hari 2)

- [ ] Satu permohonan bisa punya beberapa penerbitan; token milik penerbitan.
- [ ] Menghapus/mengosongkan `nomor_surat` tidak menghapus token.
- [ ] Backfill mempertahankan token QR yang sudah ada.
- [ ] Halaman publik tidak menampilkan data warga (diuji otomatis).
- [ ] Status `suspend`, `dicabut`, `digantikan` tampil benar; QR lama tetap bekerja.
- [ ] Alur FO ajukan → suspend → konfirmasi pejabat → dicabut/aktif berjalan, tercatat di audit log.
- [ ] Transisi tidak valid ditolak (diuji).
- [ ] Seluruh test suite lulus (atau kegagalan lama didokumentasikan terpisah dari regresi baru).
- [ ] Migration terbukti jalan di salinan database.

## 7. Housekeeping repo (setelah Blok 8, satu per satu)

| File | Tindakan |
|------|----------|
| `.dockerignore` | Review diff, commit bila memang disengaja |
| `design-reference-aksara-mu.html` | Putuskan: simpan di `docs/` atau hapus |
| `search_results_temp.txt` | Kemungkinan hapus |
| `tatus --short` | Kemungkinan file tak sengaja, hapus |

## 8. Risiko

| Risiko | Mitigasi |
|--------|----------|
| QR yang sudah dicetak tidak cocok dengan token baru | Backfill pakai token lama; verifikasi dulu apakah ada surat tercetak sebelum migration di produksi |
| Aturan non-TTE belum ada | Jalur TTE dulu, flag `is_tte`, tidak ada aturan baru |
| Test suite lama banyak gagal | Catat baseline gagal di Blok 1 supaya regresi baru terlihat |
| Scope creep | Aturan kerja nomor 1, 5, 8 |

# Dokumen Keputusan — QR & Verifikasi Surat (KMU)

**Referensi:** docs/implementationplan.md bagian 0 (Keputusan Desain FINAL)
**Tanggal:** 2026-11-04
**Status:** FINAL — jangan dibuka lagi selama 2 hari (selama tahap 1)

## 1. Keputusan Desain (3 Keputusan Final)

| # | Keputusan | Pilihan Final |
|---|-----------|---------------|
| 1 | Relasi permohonan ↔ penerbitan | Satu permohonan boleh punya banyak penerbitan (riwayat terpisah). Token menempel ke penerbitan_surats, bukan permohonans. |
| 2 | Data halaman publik | Hanya: nomor surat, jenis layanan, tanggal terbit, instansi, status hukum. Tanpa nama, NIK, alamat, kelurahan warga. Detail tambahan didiskusikan dengan kecamatan nanti (ditunda, tidak memblokir). |
| 3 | QR surat lama saat ada pengganti | QR lama tetap aktif, menampilkan status surat lama + info "digantikan oleh surat nomor X". Tidak pernah dialihkan. |

## 2. Aturan Turunan (Binding)

| # | Aturan | Sumber |
|---|--------|--------|
| 2.1 | Token tidak boleh dihapus/diregenerasi karena perubahan data permohonan (termasuk nomor_surat dikosongkan). | Keputusan 1 |
| 2.2 | Token QR yang sudah pernah dicetak harus dipertahankan saat backfill. | Keputusan 1 |
| 2.3 | Status hukum surat hanya berubah lewat service/transisi yang tercatat di audit log. | Keputusan 1 |
| 2.4 | QR pada preview hanya ditampilkan jika ada penerbitan bernomor dan memakai token penerbitan tersebut. | Konfirmasi pemilik produk |

## 3. Implikasi terhadap Spesifikasi Pencabutan Surat (docs/specifications/pencabutan-surat-kmu.md)

Spesifikasi pencabutan saat ini masih menempatkan verifikasi_token pada tabel permohonans. Untuk konsistensi dengan keputusan di atas, tabel tersebut perlu disejajarkan:

- penerbitan_surats harus memiliki kolom verification_token (unique, immutable setelah dibuat).
- permohonans.verifikasi_token tidak boleh lagi menjadi sumber kanonis untuk verifikasi publik.
- Saat nomor_surat di permohonans dikosongkan, token QR pada penerbitan_surats terkait tidak boleh dihapus.

## 4. Perubahan yang Diharapkan pada Implementasi (untuk Blok 2)

| # | File | Perubahan |
|---|------|-----------|
| 4.1 | database/migrations/ | Buat tabel penerbitan_surats dengan verification_token, permohonan_id (FK, tidak unique), status (aktif/suspend/dicabut/digantikan), digantikan_oleh_id, pengganti_dari_id, is_tte, diterbitkan_oleh, timestamps. |
| 4.2 | app/Observers/PermohonanObserver.php | Hapus logika yang null-kan verifikasi_token saat nomor_surat dikosongkan. Token tidak boleh dihapus. |
| 4.3 | app/Http/Controllers/VerifikasiController.php | Ubah lookup dari permohonans.verifikasi_token ke penerbitan_surats.verification_token. Tambahkan suspend dan dicabut ke daftar status yang tetap dapat diakses via token. |
| 4.4 | resources/views/verifikasi/show.blade.php | Untuk status suspend/dicabut, jangan tampilkan nama_lengkap dan kelurahan. Tampilkan hanya nomor surat, jenis layanan, tanggal terbit, dan badge status hukum. |
| 4.5 | resources/views/permohonan/preview.blade.php | Pastikan QR mencetak verification_token dari penerbitan_surats, bukan permohonans. |
| 4.6 | tests/Feature/VerifikasiTokenTest.php | Ubah test_revision_revokes_old_token_and_reissuance_creates_a_different_token agar assert token tidak dihapus saat nomor_surat null. Tambah test untuk status suspend dan dicabut yang tetap bisa diverifikasi via token lama. |

## 5. Hal yang Masih Membutuhkan Konfirmasi (TBD)

| Item | Alasan TBD |
|------|-----------|
| Pejabat berwenang untuk non-TTE | Belum dikonfirmasi instansi. Implementasi jalur TTE dulu, flag is_tte, tidak buat aturan baru untuk non-TTE. |
| Kontrak API BSrE / VerifGW | Belum ada. Tidak mengarang integrasi BSrE. |
| Detail tambahan halaman publik | Ditunda, tidak memblokir tahap 1. |

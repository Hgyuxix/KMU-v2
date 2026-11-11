# Keputusan dan Kondisi Akhir — QR & Verifikasi Surat

**Referensi keputusan:** [implementationplan.md](./implementationplan.md) bagian 0 dan keputusan pencabutan surat.
**Pembaruan kondisi akhir:** 2026-11-11.

## Aturan keputusan

1. Satu permohonan dapat memiliki beberapa record `penerbitan_surats` sebagai riwayat; token kanonis menempel pada record penerbitan.
2. Token penerbitan tidak dihapus atau diregenerasi hanya karena `permohonans.nomor_surat` dikosongkan. Backfill mempertahankan token lama bila ada.
3. Halaman publik menampilkan nomor, layanan, tanggal terbit, instansi, dan status hukum; tidak menampilkan identitas atau data pribadi warga.
4. QR surat lama tidak dialihkan ke penerbitan pengganti. Token surat lama tetap menunjuk pada record surat lama dan statusnya.
5. QR preview seharusnya memakai token dari penerbitan yang bernomor dan **berstatus `aktif`**. Ini adalah aturan yang diinginkan, bukan jaminan yang sudah dipenuhi oleh pemilihan record di preview saat ini.

## Implementasi yang terverifikasi

- Lookup publik dilakukan melalui `penerbitan_surats.verification_token`, menerima status `aktif`, `suspend`, `dicabut`, dan `digantikan`; permohonan berstatus `ditolak` tidak ditampilkan. Lihat `VerifikasiController`.
- Halaman publik tidak memuat nama, NIK, alamat, maupun kelurahan warga. Status suspend, dicabut, dan surat yang digantikan ditampilkan pada token/record suratnya sendiri.
- Backfill penerbitan mempertahankan token permohonan yang sudah ada. `permohonans.verifikasi_token` masih ada sebagai fallback kompatibilitas: observer menulisnya saat nomor berubah, dan penolakan final mengosongkannya. Lookup publik tidak membacanya.
- Test terkait meliputi `VerifikasiTokenTest::test_valid_token_shows_minimal_summary_and_security_headers`, `VerifikasiTokenTest::test_semua_status_publik_tidak_mengandung_data_pribadi_warga`, `VerifikasiTokenTest::test_suspended_revoked_and_replaced_issuance_tokens_remain_verifiable`, `PenerbitanSuratTest::test_backfill_creates_penerbitan_surat_with_preserved_token`, dan `FinalRejectionWorkflowTest::test_each_active_reviewer_role_can_reject_only_at_its_stage_and_audit_is_complete`.

## Batasan dan tindak lanjut yang diketahui

- **QR preview belum membatasi record ke status aktif.** `PermohonanController::preview` memilih penerbitan bernomor dengan token terbaru berdasarkan ID tanpa filter status; record `suspend`, `dicabut`, atau `digantikan` dapat menjadi sumber URL QR. Jadi syarat “aktif dan bernomor” belum sepenuhnya dipenuhi. Perubahan ini belum dilakukan pada penutupan R6.
- Penerbitan dibuat atau diperbarui di `PermohonanObserver::saving`, bukan melalui service penerbitan eksplisit. Observer memperbarui penerbitan terbaru tanpa memeriksa status. Pemindahan ke service tetap backlog.
- `permohonans.verifikasi_token` bukan sumber kanonis, tetapi kolom fallback/kompatibilitas masih digunakan observer dan dikosongkan saat penolakan final.
- Jalur pencabutan untuk penerbitan non-TTE belum diputuskan; spesifikasi/kontrak BSrE belum tersedia. Tidak ada integrasi BSrE yang diklaim.

## Cakupan test dan dokumen terkait

Suite penuh terakhir: **203 passed (2546 assertions), 0 failed**. Detail bukti per kriteria dan celah test tercatat pada [penerimaan.md](./penerimaan.md). Spesifikasi yang lebih luas untuk pencabutan masih ada di [pencabutan-surat-kmu.md](./specifications/pencabutan-surat-kmu.md); catatan kondisi aktual di dokumen ini mengutamakan kode dan test terkini daripada rencana lama di spesifikasi tersebut.

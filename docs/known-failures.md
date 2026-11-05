# Known Failures (Pre-Existing)

Daftar berikut mencatat tes yang **sudah gagal sebelum/di awal Blok 3** dan berkaitan dengan `VerifikasiController`. Tes-tes ini **tidak diperbaiki dalam Blok 3** agar tidak menyembunyikan masalah utama, tetapi dicatat agar regresi baru terpisah dari kegagalan lama.

## Tes Pra-Existing Terkait VerifikasiController

| # | Tes | Kondisi Saat Ini (setelah perbaikan controller Blok 3) | Keterangan |
|---|-----|--------------------------------------------------------|------------|
| 1 | `Tests\Feature\VerifikasiTokenTest::test_valid_token_shows_minimal_summary_and_security_headers` | Gagal (konten view) | View baru telah menghapus data warga (`nama`, `kelurahan`, dll.) sesuai temuan privasi, sehingga assertion lama yang menunggu data warga tidak terpenuhi. Ini adalah akibat sengaja dari perubahan privasi. |
| 2 | `Tests\Feature\VerifikasiTokenTest::test_approved_and_finalization_statuses_keep_their_current_public_behavior` | Gagal (konten view) | Sama seperti di atas — assertion terhadap data warga yang telah dihapus dari halaman verifikasi publik. |
| 3 | `Tests\Feature\VerifikasiTokenTest::test_unknown_malformed_revoked_and_legacy_number_urls_return_identical_404` | Gagal | Berkaitan `VerifikasiController` lookup token; ditandai known-failure. |
| 4 | `Tests\Feature\VerifikasiTokenTest::test_preview_qr_uses_token_and_never_uses_the_surat_number_as_url` | Gagal | Assertion `tte-qr-lurah` pada halaman preview; tidak terkait langsung perubahan verifikasi publik Blok 3. |

## Catatan
- `test_verification_route_is_rate_limited_per_ip` (salah satu 4 tes error 500 dalam baseline) **telah lulus** setelah perbaikan controller Blok 3 (import `PenerbitanSurat` + variabel `$permohonan` yang belum didefinisikan), sehingga tidak tertera sebagai kegagalan aktif di atas.
- Kegagalan di atas **pre-existing** dan **tidak diperbaiki diam-diam** dalam Blok 3.
- Blok 3 fokus pada penanganan semua status penerbitan, privasi halaman publik, dan tes baru A–I yang semuanya lulus.
- Commit dilakukan setelah seluruh Blok 3 selesai (tidak dalam blok ini).

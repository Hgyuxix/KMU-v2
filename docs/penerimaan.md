# Matriks Penerimaan Penutupan R6

Dokumen ini mencatat kriteria dari [implementationplan.md](./implementationplan.md) bagian 6 dan keputusan R2–R5 serta R10 berdasarkan kode dan test yang ada pada 2026-11-12. Status “Terbukti” hanya dipakai jika test yang disebut benar-benar menguji kriteria tersebut. “Sebagian” berarti hanya sebagian lingkup yang diuji; “Belum terbukti” berarti tidak ada test yang cukup membuktikan perilaku penuh.

## Hasil validasi

`php artisan test` lulus: **233 passed (2743 assertions), 0 failed**. Baseline [test-baseline.md](./test-baseline.md) mencatat 116 passed, 31 failed, dan 1860 assertions. Baseline tersebut berasal dari kondisi sebelumnya dan tidak lagi menggambarkan hasil saat ini; semua test yang gagal di baseline lulus pada run penutupan ini.

Pernyataan tidak ada perubahan kode aplikasi, test, migration, atau data berlaku untuk penutupan R6. Pembaruan R10 tidak menambah migration dan tidak mengklaim bahwa migrasi pernah dijalankan pada database produksi.

## Implementation plan — bagian 6

| Kriteria | Status | Test yang membuktikan | Celah yang diketahui |
|---|---|---|---|
| Satu permohonan dapat memiliki beberapa penerbitan terpisah. | Terbukti | `PenerbitanSuratTest::test_one_permohonan_can_have_multiple_penerbitan_surats` | — |
| Mengosongkan `nomor_surat` tidak menghapus atau meregenerasi token. | Terbukti | `VerifikasiTokenTest::test_token_tidak_berubah_saat_nomor_surat_dikosongkan_dan_diisi_lagi` | — |
| Backfill mempertahankan token QR lama. | Terbukti | `PenerbitanSuratTest::test_backfill_creates_penerbitan_surat_with_preserved_token`; `VerifikasiTokenTest::test_backfill_migration_assigns_unique_tokens_only_to_numbered_rows` | Test menjalankan migrasi di database SQLite in-memory, bukan salinan terpisah dari DB produksi. |
| Halaman publik tidak menampilkan data warga. | Terbukti | `VerifikasiTokenTest::test_semua_status_publik_tidak_mengandung_data_pribadi_warga`; `VerifikasiTokenTest::test_valid_token_shows_minimal_summary_and_security_headers` | — |
| Status penerbitan `suspend`, `dicabut`, dan `digantikan` dapat diverifikasi dengan token penerbitan yang sama. | Terbukti | `VerifikasiTokenTest::test_suspended_revoked_and_replaced_issuance_tokens_remain_verifiable`; `PencabutanSuratTest::test_halaman_publik_setelah_suspend_menampilkan_peninjauan`; `PencabutanKonfirmasiTest::test_halaman_publik_setelah_dicabut_menampilkan_sudah_dicabut` | — |
| FO mengajukan pencabutan, pejabat mengonfirmasi, status dan audit tercatat. | Terbukti | `PencabutanSuratTest::test_fo_berwenang_mengajukan_pencabutan_sukses`; `PencabutanSuratTest::test_audit_log_tertangkap_dengan_lengkap`; `PencabutanKonfirmasiTest::test_lurah_kelurahan_terkait_dapat_konfirmasi_salah_penerbitan_dicabut`; `PencabutanKonfirmasiTest::test_audit_log_konfirmasi_tertangkap_lengkap` | — |
| Wewenang konfirmasi mengikuti `layanan.alur_tte` dan scope: Lurah satu kelurahan untuk `lurah_saja`; Lurah atau Camat untuk `lurah_dan_camat`; tanpa konfirmasi pada `tanpa_tte`. | Terbukti | `PencabutanKonfirmasiTest::test_lurah_kelurahan_terkait_dapat_konfirmasi_salah_penerbitan_dicabut`; `PencabutanKonfirmasiTest::test_camat_dapat_mengonfirmasi_alur_lurah_dan_camat`; `PencabutanKonfirmasiTest::test_lurah_dari_kelurahan_lain_ditolak_mengonfirmasi`; `PencabutanKonfirmasiTest::test_camat_ditolak_pada_alur_lurah_saja`; `PencabutanKonfirmasiTest::test_alur_tanpa_tte_tidak_dapat_dikonfirmasi` | — |
| FO tidak dapat mengajukan pencabutan untuk `tanpa_tte`; tombol/form tidak ditampilkan dan pesan menjelaskan alasannya. | Terbukti | `PencabutanSuratTest::test_alur_tanpa_tte_menyembunyikan_form_dan_menolak_pengajuan_fo_di_server` | — |
| Transisi pencabutan yang tidak valid ditolak. | Terbukti | `PencabutanSuratTest::test_dobel_pengajuan_menunggu_konfirmasi_ditolak`; `PencabutanSuratTest::test_pencabutan_pada_penerbitan_suspend_ditolak`; `PencabutanKonfirmasiTest::test_konfirmasi_dobel_ditolak`; `PencabutanKonfirmasiTest::test_hasil_konfirmasi_tidak_valid_ditolak` | — |
| Seluruh test lulus atau kegagalan lama dipisahkan dari regresi baru. | Terbukti | Run penuh `php artisan test`: 233 passed, 0 failed | Baseline yang disimpan tidak diperbarui; hasil aktual dicatat di atas. |
| Migrasi terbukti berjalan pada salinan database. | Sebagian (terbukti manual, belum otomatis) | `PenerbitanSuratTest::test_backfill_creates_penerbitan_surat_with_preserved_token`; `VerifikasiTokenTest::test_backfill_migration_assigns_unique_tokens_only_to_numbered_rows` | Kedua test memakai SQLite in-memory; belum ada test yang menjalankan migrasi pada salinan database file yang terisolasi. Bukti pelaksanaan manual tercatat di bagian berikut. |

## Bukti manual (di luar test otomatis)

Catatan pemilik; bukan hasil verifikasi dokumen ini:

- 6 Nov: tiga migrasi Blok 2 dijalankan pada `dev-copy.sqlite` tanpa error.
- 10 Nov: `migrate:status` di container menunjukkan batch 11 berstatus `Ran`.
- Backup volume 10 Nov: `integrity_check` ok; 40 permohonan bernomor = 40 penerbitan; 0 penerbitan tanpa token; 0 permohonan bernomor tanpa penerbitan; 45 permohonan utuh.
- 11 Nov: migrasi `audit_log_data_master` dijalankan di volume; backup tersedia dan 45 permohonan tetap utuh.

## Bukti test R7–R10

| Perubahan | Test yang benar-benar ada | Cakupan yang belum dibuktikan |
|---|---|---|
| R7 — ganti password mandiri | `AccountPasswordTest::test_active_users_of_every_role_can_open_password_change_form`; `AccountPasswordTest::test_user_can_change_password_and_audit_event_does_not_contain_passwords`; `AccountPasswordTest::test_password_change_invalidates_sessions_using_the_previous_password_hash`; `AccountPasswordTest::test_wrong_current_password_is_rejected`; `AccountPasswordTest::test_password_shorter_than_twelve_characters_is_rejected`; `AccountPasswordTest::test_new_password_must_differ_from_current_password`; `AccountPasswordTest::test_password_change_is_throttled_after_five_attempts_per_minute`; `AccountPasswordTest::test_inactive_users_remain_blocked_from_password_change` | Audit `password_diganti` hanya dicatat pada application log; test tidak membuktikan persistensi audit ke database. |
| R8 — pengelolaan data pejabat kelurahan | `KelurahanPejabatManagementTest::test_admin_can_update_lurah_data_and_audit_changed_values`; `KelurahanPejabatManagementTest::test_non_admin_cannot_manage_lurah_data`; `KelurahanPejabatManagementTest::test_nip_must_contain_exactly_eighteen_ascii_digits` | Camat di `config/penandatangan.php` tidak dapat diubah dari aplikasi; tidak ditemukan test untuk perubahan data Camat melalui aplikasi. |
| R9 — guard cetak/finalisasi pejabat | `KelurahanPejabatManagementTest::test_finalization_print_is_rejected_if_lurah_signature_data_is_missing`; `KelurahanPejabatManagementTest::test_finalization_print_is_allowed_when_lurah_data_is_complete`; `KelurahanPejabatManagementTest::test_finalization_without_lurah_signature_placeholders_does_not_print_fallback_text`; `KelurahanPejabatManagementTest::test_draft_preview_still_shows_its_draft_banner_when_lurah_data_is_missing` | Guard data pejabat hanya berlaku pada `fo_finalisasi` dan pemeriksaan nilai memakai `filled()`. Tombol “Bubuhkan TTE” masih simulasi, bukan tanda tangan elektronik. |
| R10 — kewenangan pencabutan menurut alur TTE | `PencabutanSuratTest::test_fo_berwenang_mengajukan_pencabutan_sukses`; `PencabutanSuratTest::test_alur_tanpa_tte_menyembunyikan_form_dan_menolak_pengajuan_fo_di_server`; `PencabutanKonfirmasiTest::test_lurah_kelurahan_terkait_dapat_konfirmasi_salah_penerbitan_dicabut`; `PencabutanKonfirmasiTest::test_camat_dapat_mengonfirmasi_alur_lurah_dan_camat`; `PencabutanKonfirmasiTest::test_lurah_dari_kelurahan_lain_ditolak_mengonfirmasi`; `PencabutanKonfirmasiTest::test_camat_ditolak_pada_alur_lurah_saja`; `PencabutanKonfirmasiTest::test_alur_tanpa_tte_tidak_dapat_dikonfirmasi` | Tidak ada test yang membuktikan bahwa tombol “Bubuhkan TTE” menandatangani dokumen; tombol itu hanya simulasi alur persetujuan. |

## Keputusan R2 — tanda tangan warga

| Kriteria | Status | Test yang membuktikan | Celah yang diketahui |
|---|---|---|---|
| Tahap TTD warga dipilih dari persyaratan aktif `butuh_ttd_warga` melalui helper layanan; unggahan scan membawa permohonan ke review Kasi. | Sebagian | `WorkflowStageHardeningRegressionTest::test_valid_citizen_signature_upload_moves_application_to_review`; `PermohonanTimelineTest::test_timeline_contains_steps_for_each_tte_flow_and_only_required_citizen_signature` | Test menguji contoh layanan; flag `butuh_ttd_warga` masih 0 baris pada DB volume, sehingga gerbang belum berlaku untuk layanan aktif mana pun di volume tersebut. |
| Lurah/Camat tidak dapat melanjutkan tanpa dokumen TTD warga aktif yang sudah dinyatakan sesuai oleh Kasi; dokumen pengganti lama tidak cukup. | Terbukti | `WorkflowStageHardeningRegressionTest::test_lurah_and_camat_tte_require_citizen_signature_reviewed_sesuai_by_kasi`; `WorkflowStageHardeningRegressionTest::test_tte_gate_requires_a_signature_document_for_each_active_signature_requirement`; `WorkflowStageHardeningRegressionTest::test_tte_gate_does_not_accept_a_superseded_signature_document` | — |
| Persyaratan TTD tetap wajib pada gerbang Kasi, termasuk flag persyaratan opsional dan alur tanpa TTE setelah revisi. | Terbukti | `WorkflowStageHardeningRegressionTest::test_kasi_pemerintahan_must_mark_signature_sesuai_before_tte_stage`; `WorkflowStageHardeningRegressionTest::test_kasi_pemerintahan_must_mark_optional_signature_sesuai_before_tte_stage`; `WorkflowStageHardeningRegressionTest::test_no_tte_revision_resubmission_cannot_pass_kasi_without_signature_document` | — |
| Tidak ada perubahan urutan tahap atau migration khusus R2. | Belum terbukti | `WorkflowStageHardeningRegressionTest::test_valid_citizen_signature_upload_moves_application_to_review`; `WorkflowStageHardeningRegressionTest::test_lurah_and_camat_tte_require_citizen_signature_reviewed_sesuai_by_kasi` | Test alur tidak membuktikan ketiadaan migration; pemeriksaan perubahan menunjukkan R2 tidak menambahkan migration, tetapi bukan bukti dari test. |

## Keputusan R3 — review per dokumen hanya oleh Kasi Pemerintahan

| Kriteria | Status | Test yang membuktikan | Celah yang diketahui |
|---|---|---|---|
| Endpoint perubahan status dokumen hanya menerima Kasi Pemerintahan pada tahap aktif dan dalam cakupan yang benar. | Terbukti | `WorkflowStageHardeningRegressionTest::test_only_kasi_pemerintahan_can_update_document_status`; `WorkflowStageHardeningRegressionTest::test_kasi_pemerintahan_can_update_document_status_and_record_audit`; `WorkflowStageHardeningRegressionTest::test_reviewer_outside_kelurahan_scope_cannot_update_document_review` | — |
| Kasi Umum/Sekcam dapat meneruskan dan Lurah/Camat dapat menyetujui tanpa review per-dokumen di tahap mereka. | Terbukti | `WorkflowStageHardeningRegressionTest::test_kasi_umum_and_sekcam_can_continue_without_document_reviews`; `WorkflowStageHardeningRegressionTest::test_lurah_and_camat_can_approve_without_current_stage_document_reviews` | — |
| Histori review non-Kasi dipertahankan dan tidak menjadi prasyarat alur baru. | Sebagian | `AlurRevisiWorkflowTest::test_complete_revision_workflow_preserves_document_review_history`; `WorkflowStageHardeningRegressionTest::test_only_kasi_pemerintahan_can_update_document_status` | Tidak ada test yang menghitung dan membandingkan semua baris historis pada DB volume sebelum/sesudah perubahan R3. |

## Keputusan R4 — penolakan final

| Kriteria | Status | Test yang membuktikan | Celah yang diketahui |
|---|---|---|---|
| Tiap role reviewer aktif dapat menolak hanya pada tahapnya; role lain dan kelurahan lain ditolak. | Terbukti | `FinalRejectionWorkflowTest::test_each_active_reviewer_role_can_reject_only_at_its_stage_and_audit_is_complete`; `FinalRejectionWorkflowTest::test_reviewer_outside_active_stage_and_other_kelurahan_cannot_reject` | — |
| Alasan wajib; penolakan ditolak jika bernomor atau sudah memiliki penerbitan. | Terbukti | `FinalRejectionWorkflowTest::test_rejection_requires_a_nonblank_reason`; `FinalRejectionWorkflowTest::test_rejection_is_denied_when_number_exists_even_without_publication`; `FinalRejectionWorkflowTest::test_rejection_is_denied_when_revision_cleared_number_but_old_publication_remains` | — |
| Penolakan final menyimpan status/tahap/alasan dan audit lengkap, tanpa nomor, penerbitan, atau penanda selesai; `catatan_revisi` tetap. | Terbukti | `FinalRejectionWorkflowTest::test_each_active_reviewer_role_can_reject_only_at_its_stage_and_audit_is_complete` | — |
| FO dapat membaca status dan alasan; tidak dapat mengedit, mengirim ulang, mencetak, memfinalisasi, atau mengunggah arsip. Detail Ditolak dibatasi pada kelurahannya dan status bukan ditolak menjadi 404. | Terbukti | `FinalRejectionWorkflowTest::test_rejected_application_is_read_only_for_fo_and_denied_by_finalization_surfaces`; `FinalRejectionWorkflowTest::test_rejected_detail_is_scoped_to_the_kelurahan_and_requires_rejected_status` | — |
| Ditolak dikecualikan dari preview dan hitungan selesai, tanpa QR publik. | Sebagian | `FinalRejectionWorkflowTest::test_rejected_application_is_read_only_for_fo_and_denied_by_finalization_surfaces`; `FinalRejectionWorkflowTest::test_rejected_application_is_excluded_from_completion_cards_and_can_be_filtered`; `FinalRejectionWorkflowTest::test_rejected_application_cannot_be_submitted_for_revocation`; `PermohonanTimelineTest::test_rejected_timeline_is_a_red_terminal_event_not_a_completed_step` | Belum ada satu test yang mencakup sekaligus semua permukaan preview/cetak, arsip, finalisasi, kartu hitungan, dan lookup QR publik untuk permohonan ditolak. |

## Keputusan R5 — tracker status

| Kriteria | Status | Test yang membuktikan | Celah yang diketahui |
|---|---|---|---|
| Satu sumber timeline membentuk langkah untuk setiap `alur_tte`, menyertakan TTD warga hanya bila dibutuhkan. | Terbukti | `PermohonanTimelineTest::test_timeline_contains_steps_for_each_tte_flow_and_only_required_citizen_signature` | — |
| State langkah reviewer dan FO memakai aktor/waktu; langkah selesai hanya dianggap selesai bila lebih baru dari revisi terakhir; peristiwa revisi/kirim ulang tampil. | Sebagian | `PermohonanTimelineTest::test_timeline_shows_revision_events_and_only_marks_approvals_newer_than_latest_revision_done`; `PermohonanTimelineTest::test_citizen_signature_step_uses_active_ttd_document_timestamp`; `PermohonanTimelineTest::test_fo_finalization_uses_archive_document_time_until_marked_complete` | Test tidak mencakup setiap kombinasi tahap/alur dan semua sumber waktu/aktor data lama. |
| Ditolak menjadi terminal merah berbasis audit dan tidak ditampilkan sebagai Selesai. | Terbukti | `PermohonanTimelineTest::test_rejected_timeline_is_a_red_terminal_event_not_a_completed_step` | — |
| FO dan reviewer mengikuti cakupan kelurahan; role pejabat memperoleh filter “Sudah saya tangani” berdasarkan approver role. | Sebagian | `PermohonanTimelineTest::test_fo_application_list_keeps_the_existing_kelurahan_scope`; `PermohonanTimelineTest::test_reviewer_handled_filter_uses_role_column_and_kelurahan_scope`; `FinalRejectionWorkflowTest::test_rejected_detail_is_scoped_to_the_kelurahan_and_requires_rejected_status` | Permohonan ditolak tidak muncul di filter “Sudah saya tangani”; penolakan hanya tercatat di `audit_logs`, bukan kolom `*_oleh`. |
| Tracker dipasang pada daftar/detail FO, workflow pejabat, dan dashboard, tidak pada verifikasi publik. | Sebagian | `FinalRejectionWorkflowTest::test_rejected_detail_is_scoped_to_the_kelurahan_and_requires_rejected_status`; `WorkflowStageHardeningRegressionTest::test_reviewer_queue_returns_the_expected_view_and_scoped_queue`; `PermohonanTteBadgeTest::test_authenticated_user_sees_tte_badge_from_application_service` | Test rute/render yang ada tidak memastikan semua permukaan menampilkan komponen tracker; halaman verifikasi publik sengaja tidak menampilkan timeline permohonan. |
| Eager loading menghindari N+1 untuk daftar 20+ permohonan. | Sebagian | `PermohonanTimelineTest::test_dashboard_tracker_list_does_not_issue_per_application_queries` | Batas jumlah query hanya diuji di dashboard, bukan di `kelurahan.index` dan `workflow.index`. Dataset memiliki 25 record, sedangkan daftar dashboard dipaginasi. |
| Verifikasi publik tetap tidak mengungkap data permohonan. | Terbukti | `VerifikasiTokenTest::test_semua_status_publik_tidak_mengandung_data_pribadi_warga`; `VerifikasiTokenTest::test_valid_token_shows_minimal_summary_and_security_headers` | — |
| Tidak ada migration atau tabel baru untuk tracker. | Belum terbukti | Tidak ada test yang membuktikan ketiadaan migration atau tabel baru. | Pemeriksaan diff R5 menunjukkan tidak ada file migration atau skema baru, tetapi bukti itu bukan test otomatis. |

## Celah yang diketahui

- Permohonan ditolak tidak muncul di filter "Sudah saya tangani" (handledBy membaca *_oleh; penolakan hanya tercatat di audit_logs).
- Batas jumlah query hanya diuji di dashboard, bukan di kelurahan.index dan workflow.index.
- Flag butuh_ttd_warga masih 0 baris di DB volume, jadi gerbang TTD warga belum berlaku untuk layanan mana pun.
- QR preview memakai penerbitan bernomor terbaru; aturan "hanya penerbitan aktif" belum diterapkan.
- Penerbitan dibuat di observer (saving), belum di service eksplisit; observer memperbarui penerbitan terbaru tanpa cek status.
- `DummySuratPrintTest` hanya mencetak `MASALAH` (layanan 8, 9, 12, 13 tanpa template di DB hasil seeder) tanpa assert. DB volume punya 16 template, sedangkan seeder menghasilkan 12; seeder bukan sumber kebenaran template produksi.

# Audit read-only dan rancangan revisi alur permohonan

**Tanggal audit:** 2026-11-10
**Batasan:** hanya membaca kode dan menjalankan `SELECT` ke `database/dev-copy.sqlite` dalam mode read-only. Tidak ada perubahan kode, test, migration, atau config; tidak menjalankan migrate maupun test. Rancangan ini belum menetapkan keputusan bisnis.

## Ringkasan

- Jalur persetujuan saat ini: FO mengisi permohonan; berkas persyaratan biasa diunggah bersama input; untuk layanan yang perlu TTD warga, pemohon menandatangani, FO scan dan mengunggahnya sebelum review Kasi Pemerintahan. Setelah itu, urutan reviewer bergantung pada konfigurasi TTE.
- Tahap `fo_ttd_warga` sudah menempatkan tanda tangan warga sebelum upload scan TTD dan sebelum review Kasi. Namun, berkas non-TTD dapat diunggah lebih awal saat input. Jika revisi (2) bermaksud menunda **semua** scan/upload sampai sesudah tanda tangan, perlu pemisahan tahap upload baru.
- Saat ini aturan “per dokumen” diterapkan pada Kasi Pemerintahan, Kasi Umum, dan Sekcam; Lurah dan Camat melihat berkas untuk tugas TTE tanpa menandai satu per satu. Baris review juga dibuat untuk setiap tahap reviewer.
- `dev-copy` memiliki 41 permohonan: 4 di `kasi_pemerintahan_review` (status `diajukan`), 37 di `selesai` (8 `disetujui`, 29 `selesai`). Tidak ada permohonan terbuka di tahap reviewer non-Kasi.
- Tidak ada class Policy khusus yang ditemukan. Otorisasi alur dijalankan oleh middleware role/rute dan `ApprovalStageService::canAct/canView`.

## 1. Alur saat ini

### Tahap, aktor, dan transisi

Tahap yang diizinkan saat ini tercantum di migration enum, termasuk `fo_ttd_warga` yang ditambahkan kemudian: [`2026_09_23_121853_add_current_stage_and_no_kk_to_permohonans_table.php`](../database/migrations/2026_09_23_121853_add_current_stage_and_no_kk_to_permohonans_table.php#L12) dan [`2026_10_15_183000_add_fo_ttd_warga_to_current_stage_enum.php`](../database/migrations/2026_10_15_183000_add_fo_ttd_warga_to_current_stage_enum.php#L8). Pemetaan role ke tahap reviewer ada di [`ApprovalStageService.php`](../app/Services/ApprovalStageService.php#L17).

```text
FO mengisi form + unggah berkas persyaratan biasa
  ├─ layanan perlu TTD warga → fo_ttd_warga (FO cetak; pemohon tanda tangan;
  │                              FO scan dan unggah dokumen TTD)
  │                              └─ uploadTtdWarga → Kasi Pemerintahan
  └─ layanan tidak perlu TTD → submitToReview → Kasi Pemerintahan

Kasi Pemerintahan
  ├─ alur_tte = tanpa_tte → selesai (status selesai)
  └─ alur TTE → Lurah
       ├─ lurah_saja → FO finalisasi
       └─ lurah_dan_camat → Kasi Umum → Sekcam → Camat → FO finalisasi

FO finalisasi → unggah arsip surat (opsi pada UI) → tandai selesai
```

| Tahap | Aktor yang dapat bertindak | Fungsi/transisi |
|---|---|---|
| `fo_input` | FO dari kelurahan yang sama | Isi data permohonan dan unggah berkas non-TTD. Kirim ke review, atau diarahkan ke `fo_ttd_warga` bila persyaratan aktif membutuhkan tanda tangan warga. |
| `fo_ttd_warga` | FO dari kelurahan yang sama | Cetak lembar, pemohon tanda tangan, FO scan lalu upload jenis `ttd_warga`; sesudah upload, lanjut ke Kasi Pemerintahan. |
| `kasi_pemerintahan_review` | Kasi Pemerintahan sesuai cakupan kelurahan | Pemeriksaan dokumen per dokumen dan persetujuan tahap. Tanpa TTE: langsung selesai. Dengan TTE: ke Lurah. |
| `lurah_review` | Lurah sesuai kelurahan | Menandatangani TTE. Ke FO finalisasi untuk `lurah_saja`; ke Kasi Umum untuk `lurah_dan_camat`. |
| `kasi_umum_review` | Kasi Umum | Pemeriksaan dokumen per dokumen dan teruskan ke Sekcam. |
| `sekcam_review` | Sekcam | Pemeriksaan dokumen per dokumen dan teruskan ke Camat. |
| `camat_review` | Camat | Menandatangani TTE, lalu ke FO finalisasi. |
| `fo_finalisasi` | FO dari kelurahan yang sama | Pratinjau/cetak, unggah arsip surat, lalu tandai selesai. Upload arsip bersifat pilihan di UI; tombol selesai terpisah. |
| `selesai` | Tidak ada tindakan alur persetujuan aktif | Terminal untuk pekerjaan workflow. Dapat berstatus `selesai` atau `disetujui` untuk jalur tanpa TTE. |

Alur aktual untuk `approve`, cabang `alur_tte`, review wajib, penetapan nomor, dan revisi ada di [`ApprovalStageService.php`](../app/Services/ApprovalStageService.php#L143). FO submit dan jalur TTD ada di [`PermohonanController.php`](../app/Http/Controllers/PermohonanController.php#L93) dan [`ApprovalStageService.php`](../app/Services/ApprovalStageService.php#L105). Langkah cetak → tanda tangan → scan → upload tertulis pada [`ttd-warga.blade.php`](../resources/views/kelurahan/ttd-warga.blade.php#L117); upload mengirim dokumen ke Kasi pada baris 169–239 di controller.

### Otorisasi

- Middleware membatasi grup rute reviewer menurut role; route approval, revisi, dan status dokumen ada di [`web.php`](../routes/web.php#L119).
- `pendingFor`, `canAct`, dan `canView` memeriksa role/tahap/status dan cakupan kelurahan di [`ApprovalStageService.php`](../app/Services/ApprovalStageService.php#L25).
- `canView` juga dapat memberi akses baca ke approver sebelumnya atau Lurah pada layanan tanpa TTE; akses baca bukan hak untuk bertindak pada tahap aktif.

## 2. Mekanisme yang sudah ada

### Revisi FO, penolakan, dan audit

`catatan_revisi` adalah jalur **koreksi**: reviewer aktif mengisi catatan, status menjadi `revisi`, tahap kembali ke `fo_input`, kolom pemrosesan/selesai dibersihkan, dan `nomor_surat` dikosongkan. `audit_logs` mencatat `revisi_diminta`, status sebelum/sesudah, catatan, dan tahap peminta. FO mengirim perbaikan; permohonan kembali ke `kasi_pemerintahan_review`, sementara tahap peminta dibaca dari audit log untuk menentukan berkas mana yang perlu diganti. Rujukan: [`ApprovalStageService.php`](../app/Services/ApprovalStageService.php#L222), [`PermohonanService.php`](../app/Services/PermohonanService.php#L107), dan [`PermohonanService.php`](../app/Services/PermohonanService.php#L863).

Kolom `alasan_penolakan` sudah ada di tabel dan model, tetapi tidak ditemukan aksi/controller alur penolakan yang menggunakannya. Itu dapat menjadi penyimpanan alasan penolakan baru, tetapi semantiknya perlu diputuskan terpisah dari `catatan_revisi`. `audit_logs` memiliki aksi, status sebelum/sesudah, catatan, user, dan waktu; `stage` nullable ditambahkan kemudian. Rujukan: [`2026_09_08_015720_add_kelurahan_and_workflow_fields_to_permohonans_table.php`](../database/migrations/2026_09_08_015720_add_kelurahan_and_workflow_fields_to_permohonans_table.php#L22), [`2026_09_17_075917_create_audit_logs_table.php`](../database/migrations/2026_09_17_075917_create_audit_logs_table.php#L10), dan [`2026_10_12_120000_add_stage_to_audit_logs_table.php`](../database/migrations/2026_10_12_120000_add_stage_to_audit_logs_table.php#L10).

Observer merekam perpindahan `current_stage` sebagai teks pada `catatan` (`tahap_diperbarui`), bukan mengisi kolom `audit_logs.stage` dengan tahap asal/tujuan terstruktur. Log status dokumen dan log permintaan revisi mengisi `stage` secara eksplisit. Rujukan: [`PermohonanObserver.php`](../app/Observers/PermohonanObserver.php#L111), [`ApprovalWorkflowController.php`](../app/Http/Controllers/ApprovalWorkflowController.php#L219), dan `ApprovalStageService.php` baris 230–254.

### TTD, review, dan jenis dokumen

- `fo_ttd_warga` hanya dipilih bila layanan memiliki persyaratan aktif dengan `butuh_ttd_warga`; setelah input, FO mencetak, pemohon tanda tangan, lalu FO mengunggah scan sebelum review Kasi. Berkas non-TTD dikirim saat input melalui `PermohonanService::createPermohonan/storeRegularRequirementFiles`; persyaratan TTD ditunda dari upload awal. Rujukan: [`PermohonanController.php`](../app/Http/Controllers/PermohonanController.php#L93), [`PermohonanService.php`](../app/Services/PermohonanService.php#L729), dan [`ttd-warga.blade.php`](../resources/views/kelurahan/ttd-warga.blade.php#L117).
- `dokumen_persyaratans.jenis` membedakan antara lain `ttd_warga` dan `arsip_surat`. Controller menandai arsip saat FO mengunggah scan surat pada `fo_finalisasi` dan mencatat `arsip_surat_diunggah`; migration jenis dokumen ada di [`2026_11_02_000000_add_arsip_surat_to_document_type_enum.php`](../database/migrations/2026_11_02_000000_add_arsip_surat_to_document_type_enum.php#L8), dan penyimpanan/audit arsip di [`PermohonanController.php`](../app/Http/Controllers/PermohonanController.php#L272).
- `document_reviews` menyimpan satu baris per dokumen dan `stage`, dengan status `belum_dicek`, `sesuai`, atau `tidak_sesuai`; pasangan dokumen+stage unik. Pada baseline sebelum revisi 3, `ensureStageReviews` membuat baris untuk semua tahap reviewer dan approve mewajibkan review di Kasi Pemerintahan, Kasi Umum, dan Sekcam. Keputusan dan implementasi R3 yang berlaku sekarang dibatasi ke Kasi Pemerintahan; lihat bagian 9. Rujukan skema: [`DocumentReview.php`](../app/Models/DocumentReview.php#L10) dan [`2026_09_30_161554_create_document_reviews_table.php`](../database/migrations/2026_09_30_161554_create_document_reviews_table.php#L12).

### Nomor surat, penerbitan, dan arsip

- `nomor_surat` ditetapkan saat approve berpindah ke `fo_finalisasi` (`ApprovalStageService` sekitar baris 191); jalur tanpa TTE menetapkannya ketika menyelesaikan permohonan (sekitar baris 201); `markComplete` juga memiliki fallback penetapan (sekitar baris 277).
- Ketika revisi diminta, nomor dikosongkan di `ApprovalStageService` baris 241; ketika FO mengirim revisi, `PermohonanService::buildRevisionUpdateData` juga mengosongkannya di sekitar baris 1231.
- `PermohonanObserver::saving` menangani perubahan nomor **sebelum** update permohonan tersimpan: bila belum ada penerbitan, ia membuat `PenerbitanSurat`; jika ada, ia memperbarui penerbitan terbaru tanpa memeriksa statusnya. Nomor kosong tidak menghapus penerbitan. Dampak terhadap riwayat/pengganti dibahas di bagian 7.
- Di `fo_finalisasi`, arsip surat disimpan sebagai `arsip_surat` dan ada audit log tersendiri. Tombol “Selesai” mengubah status/tahap, tetapi tidak memeriksa keberadaan arsip.

Rujukan: [`ApprovalStageService.php`](../app/Services/ApprovalStageService.php#L187), [`ApprovalStageService.php`](../app/Services/ApprovalStageService.php#L222), [`ApprovalStageService.php`](../app/Services/ApprovalStageService.php#L266), [`PermohonanService.php`](../app/Services/PermohonanService.php#L1212), [`PermohonanObserver.php`](../app/Observers/PermohonanObserver.php#L14), dan [`PermohonanController.php`](../app/Http/Controllers/PermohonanController.php#L272).

## 3. Rancangan alur baru untuk tanda tangan/upload dan review dokumen

### Usulan urutan (perlu konfirmasi cakupan “upload”)

Kode saat ini **sudah** meminta tanda tangan basah, scan, lalu upload dokumen TTD sebelum review Kasi. Perbedaannya: berkas persyaratan biasa diunggah pada langkah input awal. Jika perubahan yang dimaksud adalah semua scan/berkas menunggu sampai pemohon selesai tanda tangan, usulan tahap eksplisit:

```text
FO isi data permohonan (tanpa upload berkas persyaratan)
  → fo_ttd_warga: cetak → pemohon tanda tangan
  → fo_upload_dokumen (BARU): FO scan dokumen yang perlu di-scan,
      upload dokumen TTD + berkas persyaratan lain
  → Kasi Pemerintahan (satu-satunya review per dokumen)
  → [alur persetujuan/TTE yang berlaku]
  → FO finalisasi / arsip surat
```

“Scan” adalah kegiatan di luar aplikasi, bukan tahap database saat ini; tahap baru di atas mengatur kapan scan hasilnya diunggah, bukan mengklaim bahwa aplikasi melakukan scan. Jika revisi (2) hanya menyangkut urutan TTD warga dan file `ttd_warga`, tahap baru mungkin tidak diperlukan: urutan tersebut telah ada dan cukup ditegaskan/ditata ulang di UI.

### Pemetaan tahap lama → usulan

| Tahap lama | Usulan | Perubahan/penanganan |
|---|---|---|
| `fo_input` | `fo_input` | Pertahankan input; jika semua dokumen harus menyusul TTD, hentikan upload persyaratan pada tahap ini. |
| `fo_ttd_warga` | `fo_ttd_warga` → `fo_upload_dokumen` (baru) | Tahap ini hanya mencetak/menyelesaikan tanda tangan. Tahap baru mengumpulkan scan dan upload. Bila cakupan (2) hanya file TTD, tahap baru dapat dihindari. |
| `kasi_pemerintahan_review` | sama | Tetap menjadi tahap pertama setelah berkas siap; satu-satunya tempat review per dokumen. |
| `lurah_review` | sama | Tindakan TTE/teruskan saja; bukan review dokumen per dokumen. |
| `kasi_umum_review` | sama | Teruskan saja; tidak membuat/mewajibkan review per dokumen. |
| `sekcam_review` | sama | Teruskan saja; tidak membuat/mewajibkan review per dokumen. |
| `camat_review` | sama | Tindakan TTE/teruskan saja; bukan review dokumen per dokumen. |
| `fo_finalisasi` | sama, tunduk keputusan penerbitan | Tentukan apakah nomor/penerbitan dibuat sebelum atau sesudah arsip final. |
| `selesai` | sama | Terminal; dipertimbangkan bersama opsi status `ditolak`. |

Apabila disetujui, tahap baru perlu ditambahkan ke enum/constraint tahap dan semua guard/controller/view/transisi yang bergantung pada `current_stage`. Dampak terhadap permohonan lama perlu dibatasi pada yang belum selesai:

| `current_stage` di snapshot `dev-copy` | Jumlah | Usulan pemetaan saat cutover |
|---|---:|---|
| `fo_input` | 0 | Tidak ada record untuk dipetakan pada snapshot. |
| `fo_ttd_warga` | 0 | Tidak ada record; ke depannya lanjut ke tahap upload baru bila revisi (2) mencakup semua dokumen. |
| `kasi_pemerintahan_review` | 4 | Tetap di tahap ini; tidak perlu ulang input atau signature. |
| `lurah_review`, `kasi_umum_review`, `sekcam_review`, `camat_review`, `fo_finalisasi` | 0 | Tidak ada record untuk dipetakan pada snapshot. |
| `selesai` | 37 (8 status `disetujui`, 29 status `selesai`) | Tetap selesai; jangan dibuka kembali. |

Angka di atas berasal dari `SELECT current_stage, status, COUNT(*) FROM permohonans GROUP BY current_stage, status` pada `dev-copy.sqlite` yang dibuka dengan `mode=ro`. Snapshot ini tidak membuktikan distribusi database produksi.

### Perubahan aturan review per dokumen

1. Hanya `kasi_pemerintahan_review` yang membuat/menyimpan keputusan `document_reviews` untuk dokumen aktif.
2. `assertRequiredDocumentsReady` tetap memastikan jumlah dan keberadaan dokumen wajib, tetapi status `sesuai` per-dokumen hanya diwajibkan pada Kasi Pemerintahan. Lurah, Kasi Umum, Sekcam, dan Camat dapat melihat dokumen dan meneruskan/menandatangani sesuai peran, tanpa aksi per dokumen.
3. Jangan membuat baris review baru pada tahap non-Kasi setelah perubahan berlaku. Batasi endpoint update review ke role/tahap Kasi, bukan hanya menyembunyikan tombol.
4. Jangan menghapus riwayat `document_reviews` lama. Baris tahap non-Kasi yang sudah ada dipertahankan sebagai histori legacy; jangan mengartikannya sebagai checklist wajib bagi alur baru.

## 4. Penolakan (keputusan belum ditetapkan)

Penolakan tidak sama dengan `catatan_revisi`: revisi meminta perbaikan dengan tujuan melanjutkan permohonan yang sama; penolakan dapat berarti proses berakhir dan tidak ada hak memperbaiki/mengirim ulang permohonan tersebut. Saat ini `requestRevision` dapat dipakai pada tahap aktif, memulangkan ke FO, dan mereset nomor. Belum ditemukan workflow action untuk `alasan_penolakan`, meskipun kolomnya tersedia.

| Opsi | Perilaku/status yang diusulkan | Audit dan hak akses | Konsekuensi |
|---|---|---|---|
| **A. Penolakan final** | Status terminal baru `ditolak`; alasan disimpan di `alasan_penolakan`; tetapkan `current_stage` terminal (butuh keputusan apakah menambah tahap `ditolak` atau mempertahankan tahap penolakan sebagai asal). | Audit action khusus `permohonan_ditolak`, status sebelum → `ditolak`, alasan dan tahap penolak dicatat. Hanya reviewer yang berwenang pada tahap aktif yang dapat menolak. FO dapat membaca hasil, tidak mengedit/mengirim ulang permohonan yang sama. | Jelas final dan berbeda dari revisi. Perlu status/filter/label/dashboard dan keputusan bagaimana tahap terminal di enum. Tidak membuat nomor/penerbitan untuk permohonan yang ditolak sebelum terbit. |
| **B. Kembalikan ke FO** | Status `revisi`, `current_stage=fo_input`; FO boleh mengoreksi dan submit ulang. Simpan alasan penolakan terpisah atau gunakan catatan revisi. | Audit action dapat dibedakan (`penolakan_dikembalikan`) dengan tahap reviewer dan alasan. Reviewer aktif dapat menjalankan aksi; FO memperoleh hak edit sesuai alur revisi. | Secara perilaku hampir sama dengan `catatan_revisi`. Jika tidak ada aturan perbaikan yang berbeda, aksi baru berisiko menduplikasi istilah/semantik yang sudah ada. Perlu aturan apakah retry dibatasi dan apakah nomor/arsip lama dibatalkan. |

Mohon putuskan apakah “tolak” final, kembali ke FO, atau kombinasi dengan kriteria terpisah; juga role mana yang berhak menolak dan apakah permohonan yang telah bernomor boleh ditolak.

## 5. Permohonan berjalan dengan review non-Kasi pending

`dev-copy` memiliki 74 baris `belum_dicek` pada tahap reviewer non-Kasi:

| Tahap review | Baris review pending | Permohonan unik | Status/tahap permohonan pada snapshot |
|---|---:|---:|---|
| `lurah_review` | 43 | 9 | Semua `selesai` / `current_stage=selesai` |
| `sekcam_review` | 1 | 1 | `selesai` / `current_stage=selesai` |
| `camat_review` | 30 | 6 | Semua `selesai` / `current_stage=selesai` |
| **Total** | **74** | **16** | Tidak ada permohonan terbuka pada tahap-tahap tersebut |

Query read-only juga menunjukkan **0** permohonan berstatus `diajukan`/`revisi` dengan review non-Kasi pending; semua 4 permohonan terbuka berada di `kasi_pemerintahan_review`. Dari empat itu, 9 baris review Kasi masih `belum_dicek` di 3 permohonan. Angka permohonan unik dapat tumpang tindih antar-tahap, sehingga total 16 adalah hasil per tahap; baris review total tetap 74.

Perlakuan yang diputuskan:

- Permohonan aktif yang sudah di tahap non-Kasi tetap lanjut dari tahapnya; dokumen dapat dilihat dan review `belum_dicek` lama bukan syarat approve.
- Jangan menghapus atau mengubah 74 baris histori pada `dev-copy`. Semuanya milik permohonan selesai dan tetap menjadi legacy; tidak ada migrasi atau backfill review.
- Baris review lama tidak dipakai sebagai syarat approve di tahap non-Kasi. Review Kasi untuk dokumen `ttd_warga` tetap dibaca oleh gerbang R2; R3 tidak mengubah, menghapus, atau memindahkan review Kasi tersebut.

## 6. Status bar per role

Untuk kebutuhan “permohonan yang pernah saya tangani sudah sampai tahap mana”, `current_stage` cukup menjadi **snapshot tahap global sekarang**. Penanda `kasi_pemerintahan_oleh/at`, `lurah_oleh/at`, `kasi_umum_oleh/at`, `sekcam_oleh/at`, dan `camat_oleh/at` menyimpan approver terakhir yang tercatat untuk tiap role; lihat [`2026_09_23_121929_add_stage_approval_tracking_to_permohonans_table.php`](../database/migrations/2026_09_23_121929_add_stage_approval_tracking_to_permohonans_table.php#L11). `requestRevision` tidak mereset semua penanda role ini, jadi sebelum role menyetujui lagi nilainya dapat berasal dari siklus sebelumnya. Daftar role dapat dibentuk dari kolom approver terkait, kemudian bar menampilkan `current_stage` dan status sekarang.

`audit_logs` berguna untuk aktivitas dan perubahan; namun, log perpindahan tahap dari observer hanya menyimpan teks pada `catatan`, sedangkan `audit_logs.stage` dipakai untuk review dokumen/permintaan revisi. Karena itu:

- **Tidak perlu kolom baru** jika bar hanya menunjukkan tahap/status terkini untuk permohonan yang pernah ditangani role tersebut.
- Jika bar harus menunjukkan riwayat per putaran (termasuk setelah permohonan bolak-balik revisi), kolom `*_oleh/at` tunggal dan `current_stage` tidak cukup sebagai histori lengkap. Simpan transisi terstruktur—minimal tahap asal, tahap tujuan, aktor, waktu, dan identitas siklus—di audit/transition log; jangan parsing teks `catatan`.
- FO tidak punya pasangan `fo_*_oleh/at` untuk tiap langkah; aktivitas FO dapat ditautkan lewat `audit_logs.user_id/aksi` dan metadata transisi apabila bar yang sama harus menghitung pekerjaan FO.

Tidak ditemukan komponen stepper FO yang sudah reusable. [`kelurahan/index.blade.php`](../resources/views/kelurahan/index.blade.php#L41) punya kartu agregat status, badge, dan percabangan tindakan untuk `fo_input`, `fo_ttd_warga`, `fo_finalisasi` (baris 130–169); itu bisa menjadi dasar gaya/tautan, bukan stepper tahapan. [`workflow/show.blade.php`](../resources/views/workflow/show.blade.php#L262) menampilkan badge tahap/status saat ini. Pilihan implementasi nanti: komponen stepper Blade bersama dengan konfigurasi label/tahap, atau salin pola tampilan tersebut tanpa menganggapnya sudah ada.

## 7. Isu desain lanjutan yang perlu diputuskan

### a. QR preview dan surat pengganti

`PermohonanController::preview` saat ini memilih penerbitan bernomor terbaru tanpa filter status (`whereNotNull(nomor_surat)`, `latest(id)`), lihat [`PermohonanController.php`](../app/Http/Controllers/PermohonanController.php#L443). Maka penerbitan berstatus `suspend`, `dicabut`, atau `digantikan` masih dapat menjadi sumber QR preview.

**Usulan:** preview/cetak suatu surat harus menunjuk ke record penerbitan yang memang sedang dicetak, bukan memilih “terbaru” secara implisit. Surat pengganti mendapat record penerbitan dan token baru; QR pada surat lama tetap menunjuk ke record lama dan halaman publik dapat menyatakan bahwa surat itu telah digantikan. Jangan mengganti token atau menautkan cetakan baru ke token penerbitan lama. Untuk aksi “cetak surat yang berlaku”, hanya record aktif yang layak dipilih; jika tidak ada record aktif, jangan fallback diam-diam ke record dicabut/digantikan. Apakah ada kebutuhan untuk mencetak ulang dokumen historis/nonaktif dari layar preview yang sama?

### b. Pergeseran nomor/penerbitan, observer, dan pencabutan

Saat ini transisi ke `fo_finalisasi` menetapkan `nomor_surat`; observer langsung membuat atau memperbarui penerbitan pada event `saving`. Artinya penerbitan/token dapat tersedia sebelum upload arsip final selesai. Revisi mengosongkan nomor permohonan, tetapi tidak menghapus penerbitan. Lebih jauh, observer memilih penerbitan terbaru tanpa memeriksa status (`aktif`, `suspend`, `dicabut`, atau `digantikan`), sehingga perubahan nomor berikutnya dapat mengubah nomor pada record lama dan tidak otomatis membuat record pengganti yang terpisah.

Jika titik penetapan nomor dipindah:

1. Tetapkan dulu peristiwa bisnis yang berarti “surat resmi diterbitkan”: sesudah seluruh persetujuan, sesudah tanda tangan/TTE, atau sesudah arsip scan final diunggah. Ini menentukan kapan nomor menjadi final dan kapan QR dapat dipakai.
2. Jangan memindahkan penetapan nomor ke sebelum persetujuan final tanpa keputusan eksplisit; nomor/QR yang sudah terlihat dapat tertinggal pada surat yang direvisi/ditolak.
3. `PencabutanSuratService` mensyaratkan penerbitan aktif untuk pengajuan FO, lalu mengubah statusnya `suspend`; konfirmasi dapat mengubahnya menjadi `dicabut` atau memulihkan status sebelumnya. Ia beroperasi pada **record penerbitan**, bukan sekadar `current_stage`. Rujukan: [`PencabutanSuratService.php`](../app/Services/PencabutanSuratService.php#L19).
4. Jika penerbitan terjadi lebih awal, aturan kelayakan pencabutan dan status surat yang belum selesai harus dipastikan. Jika nomor ditetapkan sesudahnya, proses pencabutan hanya boleh tersedia untuk record yang sudah sah diterbitkan. Relasi pengganti harus tetap menunjuk record lama yang dicabut/digantikan, bukan memperbarui record itu sebagai surat baru.

### c. Pemindahan pembuatan penerbitan ke service eksplisit

Usulan: setelah urutan tahap dan momen “diterbitkan” disepakati/stabil, pindahkan pembuatan penerbitan dari observer ke service eksplisit yang dipanggil pada satu transisi final. Service sebaiknya membuat record baru untuk penerbitan/pengganti, menjamin token unik, mengunci transisi agar tidak membuat duplikat, dan tidak mengubah record lama yang statusnya nonaktif. Observer sebaiknya tidak menjadi pengganti keputusan bisnis “terbitkan surat”; perubahan itu perlu dirancang dan diuji setelah keputusan alur, bukan bagian dari audit ini.

## 8. Keputusan revisi 2

Tidak ada tahap baru, perubahan urutan tahap, migration, atau perubahan data. Aturan TTD warga ditegakkan di service; pembacaan layanan memakai helper `Layanan::ttdWargaPersyaratans()` yang juga mendasari `requiresTtdWarga()`, pemilihan `fo_ttd_warga`, dan pengecualian upload awal.

Sebelum Lurah atau Camat dapat menyetujui/TTE, setiap persyaratan aktif yang meminta TTD warga harus memiliki dokumen aktif berjenis `ttd_warga` dan review `kasi_pemerintahan_review` berstatus `sesuai`. Dokumen yang telah diganti tidak memenuhi syarat; versi lama tetap menjadi histori. Dokumen hilang atau review belum sesuai menghasilkan validasi yang menyebut persyaratan terkait dan tidak mengubah status/tahap permohonan. `approve` adalah jalur enforcement; tombol TTE di halaman detail dinonaktifkan dan alasan ditampilkan saat syarat belum terpenuhi.

Pada tahap Kasi Pemerintahan, `assertRequiredDocumentsReady` yang sudah ada tetap menjadi gerbang untuk seluruh jalur, termasuk `tanpa_tte`: ia mensyaratkan dokumen dan review Kasi `sesuai` untuk persyaratan wajib serta setiap persyaratan aktif `butuh_ttd_warga`, meskipun flag `wajib`-nya false. Tahap `fo_ttd_warga` juga mewajibkan upload scan untuk persyaratan TTD. Tidak ditambahkan pemeriksaan duplikat di jalur Kasi; test regresi memastikan permohonan yang kembali ke Kasi setelah revisi tidak dapat lolos tanpa dokumen TTD.

Gerbang TTE Lurah/Camat juga berlaku ketika layanan tidak mensyaratkan TTD warga sebagai no-op. TTE tetap terjadi sesudah pemohon menandatangani lembar; TTE elektronik dicetak kemudian pada bagian surat yang telah ditandatangani warga. Tidak ada perubahan pada status legacy maupun review historis.

Keputusan terkait penolakan final, bar tahap/riwayat detail, preview hanya dari penerbitan `aktif`, penerbitan sesudah persetujuan terakhir, dan larangan pencabutan selain penerbitan aktif tetap sebagaimana keputusan pengguna sebelumnya. Pemindahan pembuatan penerbitan dari observer ke service eksplisit masuk backlog setelah R2–R5 stabil; bukan bagian implementasi ini.

## 9. Keputusan revisi 3

Review dan pembaruan status per-dokumen hanya dilakukan pada `kasi_pemerintahan_review`. `ensureStageReviews` hanya membuat baris review untuk tahap tersebut; record lama di tahap lain tidak dihapus atau diperbarui. Pada approve, status dokumen `sesuai` diwajibkan hanya untuk Kasi Pemerintahan. Kasi Umum dan Sekcam cukup meneruskan permohonan; Lurah dan Camat tetap menjalankan TTE, termasuk gerbang tanda tangan warga R2.

Endpoint update status memberi 403 kecuali aktor adalah Kasi Pemerintahan yang sedang berada pada tahap Kasi Pemerintahan dan berwenang atas permohonan itu. Batas kelurahan tetap diberlakukan. Di halaman workflow, kontrol keputusan per dokumen hanya tampak pada tahap Kasi; reviewer tahap lain tetap dapat membuka dokumen tanpa memberi keputusan dokumen.

74 baris review tahap non-Kasi di `dev-copy` tetap dipertahankan utuh sebagai histori legacy dan tidak menjadi prasyarat approve. Tidak ada perubahan urutan tahap, revisi, penolakan, dashboard, atau data.

## 10. Pertanyaan terbuka dan backlog

Belum ada pertanyaan keputusan yang menghalangi R3. Item backlog yang disetujui adalah memindahkan pembuatan penerbitan dari observer ke service eksplisit setelah R2 sampai R5 stabil.

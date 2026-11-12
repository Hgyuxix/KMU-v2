# R12 — Audit gerbang tanda tangan pemohon, nomor surat, dan alur TTE

**Status:** audit read-only, rancangan, dan keputusan pemilik; implementasi belum diterapkan.
**Batas audit awal:** `database/dev-copy.sqlite` hanya dibaca dengan SELECT/PRAGMA. Tidak ada instalasi atau push.

## Ringkasan keputusan dasar

- Kasi Pemerintahan memeriksa data dan berkas sebelum draf dicetak dan ditandatangani pemohon. Penolakan dan pencabutan tetap disediakan.
- Untuk layanan yang meminta tanda tangan pemohon: draf tanpa nomor dan QR → cetak → tanda tangan basah dan materai → scan → unggah. Layanan lain tidak melewati tahap ini.
- Nomor, tanggal penetapan, dan QR ditambahkan setelah scan tersedia.
- Nomor diterbitkan sedekat mungkin dengan tanda tangan pejabat pertama. Persetujuan dan tindakan **Tandatangani** adalah dua aksi berbeda. Satu titik pemicu penomoran harus mudah dipindahkan.
- Ukuran F4 umum dipakai kantor pemerintah; pilihan ukuran cetak draf tidak mengubah ukuran kertas fisik yang tersedia.
- BSrE ditangani Diskominfo. Implementasi aplikasi berhenti pada antarmuka penanda tangan, tiruan, dan kerangka integrasi kosong; target tahap ini adalah *integration-ready*, bukan integrasi BSrE yang diasumsikan.
- Pencabutan hanya oleh pejabat penandatangan; layanan `tanpa_tte` tidak memiliki alur pencabutan (R10).

## B. Gerbang tanda tangan pemohon

### Metode dan temuan `dev-copy`

Template aktif diperiksa untuk penanda `[[DECLARANT_SIGNATURE_*]]`, grid saksi, dan baris tanda tangan ahli waris. Di `dev-copy`, ada 12 layanan aktif; 4 template aktif memuat penanda tanda tangan tersebut. Persyaratan di bawah adalah seluruh persyaratan aktif untuk empat layanan itu, dibaca dari `layanans`, `template_surats`, dan `persyaratans`.

| Layanan aktif | Persyaratan aktif saat ini (urutan ID) | Usulan satu slot tanda tangan (urutan usulan; belum diterapkan) |
|---|---|---|
| **2 — Surat Pernyataan Belum Menikah** (`[[DECLARANT_SIGNATURE_*]]` dan grid saksi) | 5 Fotokopi KTP (`wajib=1`, `butuh_ttd_warga=0`); 6 Fotokopi Kartu Keluarga (`1`, `0`); 7 Surat Pengantar RT/RW (`1`, `0`). | 5 Fotokopi KTP → 6 Fotokopi Kartu Keluarga → 7 Surat Pengantar RT/RW → **slot baru: Surat bertanda tangan dan bermaterai (hasil scan)** (`wajib=1`, `butuh_ttd_warga=1`, satu berkas). |
| **7 — Surat Keterangan Penghasilan Orang Tua** (`[[DECLARANT_SIGNATURE_*]]`) | 29 Fotokopi KTP (`1`, `0`); 111 Fotokopi Kartu Keluarga (`1`, `0`); 112 Surat Pengantar RT/RW (`1`, `0`); **113 Surat Keterangan Penghasilan bermaterai (`1`, `1`)**; 114 Dokumen pendukung sumber penghasilan (`0`, `0`). | 29 → 111 → 112 → **113 dipertahankan (tidak membuat slot duplikat; usulan nama standar: “Surat bertanda tangan dan bermaterai (hasil scan)”)** → 114. ID 113 sudah merupakan gerbang unggah tanda tangan. |
| **10 — Surat Keterangan Beda Nama (Satu Orang yang Sama)** (`[[DECLARANT_SIGNATURE_*]]` dan grid saksi) | 115 KTP (`1`, `0`); 116 Kartu Keluarga (`1`, `0`); 117 Dokumen yang memuat perbedaan nama (`1`, `0`); 118 Surat Pengantar RT/RW (`1`, `0`). | 115 → 116 → 117 → 118 → **slot baru: Surat bertanda tangan dan bermaterai (hasil scan)** (`wajib=1`, `butuh_ttd_warga=1`, satu berkas). |
| **14 — Surat Keterangan Ahli Waris** (`{{ ahli_waris_ttd }}`) | 123 Fotokopi KTP Ahli Waris (`1`, `0`, `multiple=1`); 124 Kartu Keluarga Ahli Waris (`1`, `0`); 125 Surat Keterangan Kematian (`1`, `0`); 126 Dokumen pendukung hubungan keluarga (`1`, `0`); 127 Surat Pengantar RT/RW (`1`, `0`). | 123 → 124 → 125 → 126 → 127 → **slot baru: Surat bertanda tangan dan bermaterai (hasil scan)** (`wajib=1`, `butuh_ttd_warga=1`, satu berkas yang dapat berisi beberapa halaman/tanda tangan). |

`wajib` dan `butuh_ttd_warga` pada tabel menunjukkan nilai sekarang; nilai slot baru yang diusulkan ditulis terpisah. Template ahli waris menampilkan area tanda tangan ahli waris, tetapi cuplikan template aktif tidak menunjukkan teks materai. Slot standar di atas mengikuti keputusan pemilik; perlu dipastikan bahwa syarat materai memang berlaku untuk layanan tersebut. Tidak ada persyaratan atau nama urutan yang diubah pada audit ini.

Layanan aktif lain yang diperiksa (ID 1, 3, 4, 5, 6, 11, 15, 16) tidak memiliki penanda template tanda tangan yang dicari, sehingga tidak diusulkan slot baru berdasarkan kriteria ini.

## C. Keadaan sekarang

### Nomor, riwayat, revisi, dan penolakan

| Pertanyaan | Temuan saat ini |
|---|---|
| Di mana dan bagaimana nomor dibuat? | [`SuratGenerator::buatNomorSurat`](../app/Services/SuratGenerator.php#L17) menghasilkan `470/{ID permohonan dipadding 4 digit}/KMU/{tahun sekarang}`. Urutan efektifnya ID permohonan global, bukan counter per tahun, kelurahan, atau layanan. Tahun diambil saat fungsi dipanggil. |
| Ada pengamanan benturan? | Kolom `permohonans.nomor_surat` memiliki unique index sejak migration workflow ([migration](../database/migrations/2026_09_08_015720_add_kelurahan_and_workflow_fields_to_permohonans_table.php#L23)). Persetujuan mengunci baris permohonan dengan `lockForUpdate` ([service](../app/Services/ApprovalStageService.php#L169)). Tidak ada tabel counter, urutan bernomor terpisah, atau mekanisme retry nomor; format sekarang menghindari counter dengan memakai ID permohonan. `penerbitan_surats.nomor_surat` sendiri tidak memiliki unique index ([migration penerbitan](../database/migrations/2026_11_04_000001_create_penerbitan_surats_table.php#L21)). |
| Kapan nomor terisi sekarang? | Di `approve`, saat tahap berikutnya `fo_finalisasi`, atau saat jalur `tanpa_tte` menyelesaikan permohonan; `markComplete` juga mengisi nomor sebagai fallback ([ApprovalStageService](../app/Services/ApprovalStageService.php#L195), [#L214](../app/Services/ApprovalStageService.php#L214), [#L339](../app/Services/ApprovalStageService.php#L339)). Ini bukan satu titik pemicu abstrak dan berbeda dari target “tepat sebelum tanda tangan pertama”. |
| Apa dampak revisi? | `requestRevision` mengubah tahap ke `fo_input` dan mengosongkan `nomor_surat` ([ApprovalStageService](../app/Services/ApprovalStageService.php#L246)); kirim revisi juga mengosongkan nomor dan kembali ke pemeriksaan Kasi ([PermohonanService](../app/Services/PermohonanService.php#L1227)). Observer tidak menghapus penerbitan/token ketika nomor dikosongkan. |
| Apa dampak penolakan? | `tolak` menolak permohonan yang sudah punya nomor **atau** record penerbitan, lalu mencatat alasan dan mengosongkan token kompatibilitas di permohonan ([ApprovalStageService](../app/Services/ApprovalStageService.php#L282)). Dengan rancangan nomor sebelum tanda tangan, nomor mungkin sudah dipesan ketika tanda tangan belum dilakukan; aturan ini perlu dibedakan dari pencabutan dokumen yang sudah ditandatangani. |
| Bagaimana penerbitan dan QR dibuat? | Observer berjalan saat `nomor_surat` berubah menjadi terisi ([PermohonanObserver](../app/Observers/PermohonanObserver.php#L15)). Ia membuat record pertama atau memperbarui penerbitan terbaru dan mempertahankan token yang ada ([#L31](../app/Observers/PermohonanObserver.php#L31)). **Pemilihan penerbitan terbaru tidak memeriksa status** (`aktif`, `suspend`, `dicabut`, atau `digantikan`) sebelum memperbarui nomor. Preview juga memilih penerbitan bernomor terbaru tanpa filter status ([PermohonanController](../app/Http/Controllers/PermohonanController.php#L507)); batasan QR ini sudah dicatat di [qr-verifikasi.md](./qr-verifikasi.md). |

Perilaku observer tersebut berisiko mengubah nomor pada record penerbitan yang statusnya sudah terminal/suspend, alih-alih membuat riwayat penerbitan baru. Nomor yang dibatalkan atau dokumen bertanda tangan tidak boleh diwakili dengan mengubah penerbitan lama; rancangan target perlu menyimpan setiap reservasi/penerbitan sebagai riwayat tersendiri.

### Dokumen, preview, dan tahap TTE

- Surat dirender menjadi teks oleh `SuratGenerator`, lalu dimasukkan ke Blade ([generator](../app/Services/SuratGenerator.php#L27), [preview](../resources/views/permohonan/preview.blade.php#L650)). Ini **HTML yang dicetak oleh browser** melalui `window.print()`, bukan PDF yang dibuat server. Preview menentukan `@page` ukuran A4 ([baris 8](../resources/views/permohonan/preview.blade.php#L8), [baris 159](../resources/views/permohonan/preview.blade.php#L159)). Untuk tanda tangan pemohon, preview saat ini juga dapat menampilkan placeholder “belum diterbitkan”; perubahan target harus memastikan draf tanpa nomor dan QR.
- QR preview dibuat di sisi browser menggunakan `qrcodejs` dari CDN dan URL token verifikasi ([preview](../resources/views/permohonan/preview.blade.php#L769)). Tidak ada generator PDF/QR server dalam daftar dependensi Composer; [`composer.json`](../composer.json#L9) hanya mewajibkan Laravel dan Tesseract OCR. [`Dockerfile`](../Dockerfile#L1) sudah memakai Node 22 dan PHP 8.2, tetapi tidak memasang Chrome, `wkhtmltopdf`, ekstensi PHP GD, atau pustaka PDF.
- Jalur FO tanda tangan pemohon sekarang membawa permohonan ke `fo_ttd_warga` sebelum pemeriksaan Kasi ([PermohonanController](../app/Http/Controllers/PermohonanController.php#L145)). FO dapat cetak/scan/unggah di tahap itu, kemudian permohonan dikirim ke Kasi ([#L197](../app/Http/Controllers/PermohonanController.php#L197)). Tampilan menawarkan TTE sebagai opsi “Belum Tersedia”; jalur basah menyebut cetak, tanda tangan/materai, scan, dan unggah ([ttd-warga.blade.php](../resources/views/kelurahan/ttd-warga.blade.php#L70)). Upload saat ini menerima PDF/JPG/PNG hingga batas konfigurasi (maksimum aplikasi 10 MB).
- Tombol di tahap Lurah dan Camat berlabel **“Bubuhkan TTE”** dan membuka modal persetujuan, tetapi formulir tetap mengirim ke endpoint `workflow.approve`; pada service, fungsi tersebut memperbarui tahap/approval, bukan menandatangani file. Preview menyebut “Simulasi TTE” ([workflow/show.blade.php](../resources/views/workflow/show.blade.php#L697), [preview.blade.php](../resources/views/permohonan/preview.blade.php#L698)). Tidak ditemukan kontrak atau integrasi BSrE di jalur ini. Karena itu, rancangan tidak mengasumsikan endpoint, format respons, autentikasi, sertifikat, atau protokol BSrE.
- Berkas persyaratan yang diunggah sudah diberi `SHA-256` pada `file_hash` ([PermohonanDocumentService](../app/Services/PermohonanDocumentService.php#L176), [#L385]). Ini berguna sebagai pola, tetapi belum membuat PDF hasil stempel tidak dapat diganti dan belum membentuk hash terpisah bagi file scan asli dan PDF final.

### Opsi pustaka PDF (tidak diinstal)

Perbandingan berikut adalah pilihan untuk evaluasi, bukan keputusan pustaka. Tidak ada pustaka PDF yang dipasang oleh audit ini.

| Opsi | (a) HTML → PDF | (b) Stempel di PDF scan | Lisensi dan kebutuhan server | Dampak potensial pada Docker |
|---|---|---|---|---|
| **Dompdf** | Cocok untuk HTML/CSS surat sederhana; dukungan CSS/JS tidak seluas browser penuh. | Bukan editor/import PDF; perlu dipasangkan dengan FPDI atau alat lain untuk stempel scan. | LGPL-2.1; PHP, DOM/XML dan mbstring; GD lazim diperlukan untuk gambar. Tidak perlu Chrome/wkhtmltopdf. | Tambah paket Composer; tambah `php8.2-gd` bila fitur gambar/font membutuhkannya. Perubahan relatif ringan; uji layout F4 dan QR. |
| **mPDF** | HTML → PDF dengan dukungan CSS dokumen yang cukup luas; tetap perlu uji CSS template. | Dapat dipakai bersama dukungan impor FPDI untuk menambahkan konten pada halaman PDF; validasi dukungan versi/jenis PDF scan sebelum memilih. | GPL-2.0 (atau lisensi komersial); ekstensi PHP umum termasuk mbstring, GD, zlib, bcmath, XML. Tidak perlu browser eksternal. | Tambah paket Composer dan umumnya `php8.2-gd`; perlu mempertimbangkan kewajiban lisensi distribusi aplikasi. |
| **Browsershot / Chromium** | Merender HTML melalui Chromium sehingga paling dekat dengan tampilan browser. | Browsershot sendiri bukan alat stamping; tetap perlu pemroses PDF terpisah. | Paket Browsershot MIT; membutuhkan Node, Puppeteer dan Chrome/Chromium headless serta dependensi sistemnya. | Node 22 sudah ada, tetapi Chromium dan library sistemnya belum. Ukuran image/build, patch browser, sandbox, dan waktu startup Docker bertambah. |
| **FPDI + TCPDF** (lapisan stempel) | TCPDF dapat menghasilkan PDF, tetapi bukan pengganti renderer HTML browser untuk template Blade tanpa lapisan konversi tambahan. | Impor halaman PDF scan lalu gambar teks dan QR di atasnya; halaman sumber dapat dipertahankan. | FPDI Standard MIT; TCPDF LGPL-3.0. Tidak memerlukan Chrome. Edisi FPDI gratis memiliki batas pada sebagian PDF terkompresi/object-stream; uji scan nyata dan evaluasi parser berlisensi bila tidak kompatibel. | Tambah paket Composer; dukungan PHP/ekstensi dan ukuran memori perlu diuji pada PDF multi-halaman. |
| **pdf-lib** (lapisan stempel Node) | Bukan renderer HTML/CSS ke PDF. | Pustaka JavaScript untuk memuat PDF dan menggambar teks/gambar QR pada halaman. | MIT; berjalan di Node tanpa Chrome. Perlu uji PDF terenkripsi/varian hasil scanner yang benar-benar dipakai. | Node 22 tersedia, tetapi perlu menambah dependency npm dan alur pemanggilan/penanganan berkas dari aplikasi PHP. |

Pilihan awal yang paling ringan untuk dievaluasi adalah renderer HTML yang sederhana (Dompdf atau mPDF) ditambah satu alat impor/stempel (FPDI atau `pdf-lib`). Keputusan akhir harus menunggu contoh scan nyata, uji posisi F4/A4/rotasi, ukuran file, dan pemeriksaan lisensi; tidak ada instalasi atau uji pustaka pada R12.

## D. Rancangan target dan konflik yang perlu diputuskan

### 1. Verifikasi Kasi sebelum cetak dan tanda tangan pemohon

**Urutan usulan untuk layanan bertanda tangan pemohon:**

`FO melengkapi data + berkas awal` → `Kasi verifikasi data/berkas pra-cetak` → `FO unduh/cetak draf tanpa nomor/QR` → `pemohon tanda tangan basah + materai` → `FO unggah scan` → `Kasi pemeriksaan cepat scan` → `alur persetujuan/penandatangan pejabat`.

**Untuk layanan tanpa tanda tangan pemohon:** tidak ada `fo_ttd_warga`, cetak/scan, atau pemeriksaan scan. Setelah Kasi memeriksa data dan berkas, permohonan langsung ke tahap pejabat/review berikutnya sesuai alur layanan.

Dampak implementasi yang harus ditangani bersama:

- **`current_stage`:** saat ini `fo_ttd_warga` mendahului Kasi, dan scan dikirim ke `kasi_pemerintahan_review`. Pisahkan pemeriksaan pra-cetak dan pemeriksaan scan, misalnya `kasi_pemerintahan_review` → `fo_ttd_warga` → `kasi_scan_review`, atau nama tahap sejenis. Jangan gunakan satu nama tahap/review untuk dua kejadian karena review dokumen terkait tahap dan harus dapat dibedakan.
- **Gerbang R2:** pertahankan pemeriksaan berkas dan status review Kasi pada pemeriksaan pra-cetak. Setelah scan diunggah, usulan saya adalah tetap mempertahankan gerbang Kasi sebagai pemeriksaan cepat: pastikan scan dapat dibaca, semua halaman/tanda tangan/materai yang diwajibkan ada, dan hash tercatat. Pemeriksaan kedua tidak perlu mengulang verifikasi data isian. Catat tahap, pemeriksa, hasil, dan waktu secara terpisah.
- **Tracker (R5):** tambahkan label dan urutan yang jelas untuk “Verifikasi Kasi pra-cetak”, “Tanda tangan/unggah scan”, “Pemeriksaan scan”, lalu tahap penandatanganan. Tracker saat ini membangun urutan dari status/tahap alur dan perlu mengenali kedua tahap Kasi tanpa menampilkan loncatan atau duplikasi persetujuan.
- **Tolak (R4):** sekarang penolakan final diblokir jika nomor terisi atau ada record penerbitan. Karena nomor target dapat dipesan sebelum tanda tangan pertama, usulan: penolakan tetap boleh sebelum ada tanda tangan pejabat; nomor yang telanjur dipesan harus dibatalkan dengan alasan, disimpan dalam riwayat, dan tidak digunakan ulang. Setelah dokumen benar-benar ditandatangani, jangan mengubahnya menjadi penolakan biasa; gunakan pencabutan hanya pada layanan/alur yang mengizinkan dan oleh pejabat penandatangan. Untuk `tanpa_tte`, tidak menambahkan pencabutan; permohonan harus ditolak sebelum penerbitan/tanda tangan yang tidak dapat dicabut.
- **Revisi:** sebelum tanda tangan pejabat, revisi membatalkan reservasi nomor secara permanen (jika sudah ada), menyimpan sebab dan jejaknya, lalu mengulang verifikasi Kasi pra-cetak. Jangan menghapus riwayat penerbitan atau mengubah token/nomor pada penerbitan lama. Setelah tanda tangan terjadi, revisi tidak boleh mengganti file yang telah ditandatangani; perlukan keputusan pencabutan/penggantian sesuai kewenangan penandatangan. Pada `tanpa_tte`, jangan membuat jalur pencabutan baru.
- **Permohonan berjalan:** snapshot `dev-copy` memuat 45 permohonan: `fo_input=1` (status revisi), `kasi_pemerintahan_review=4` (diajukan), `fo_finalisasi=2` (diajukan), dan `selesai=38` (8 berstatus disetujui, 30 selesai). Migrasi tidak boleh sekadar mengganti nilai tahap aktif; permohonan berjalan perlu dipetakan satu per satu. Untuk empat permohonan di tahap Kasi, perlu diketahui apakah data/berkasnya sudah diperiksa dan apakah scan sudah ada sebelum menentukan tahap transisi.

**Migration `current_stage`:** migration awal mendeklarasikan enum tahap ([migration](../database/migrations/2026_09_23_121853_add_current_stage_and_no_kk_to_permohonans_table.php#L12)); migration berikutnya memperbarui daftar enum MySQL dengan SQL eksplisit ([migration](../database/migrations/2026_10_15_183000_add_fo_ttd_warga_to_current_stage_enum.php#L11)). Di `dev-copy.sqlite`, `current_stage` bertipe `varchar` dan definisi tabel tidak memuat `CHECK`, sehingga nilai tahap baru tidak memerlukan perubahan constraint SQLite. **MySQL memerlukan migration untuk memperluas enum.** Bila audit/review pra-cetak dan pasca-scan perlu kolom pemeriksa/waktu terpisah, atau tabel reservasi/pembatalan nomor, itu juga membutuhkan migration pada semua DB. Jangan menimpa satu pasangan kolom Kasi yang sekarang untuk mewakili dua pemeriksaan berbeda.

### 2. Pemeriksaan scan oleh Kasi

Usulan: **pertahankan** sebagai gerbang cepat R2, tetapi jadikan tahap/event yang berbeda dari verifikasi data pra-cetak. Tanpa tahap terpisah, status `sesuai` dari pemeriksaan berkas awal bisa terbaca seolah-olah scan tanda tangan juga sudah diperiksa. Jika pemeriksaan cepat dilepas, diperlukan keputusan eksplisit mengenai siapa yang memastikan scan, halaman, tanda tangan, materai, orientasi, dan keterbacaan sebelum pejabat melihat PDF final.

### 3. Penomoran aman balapan dan nomor batal

- Buat counter berlingkup yang disepakati, kunci baris counter dalam transaksi saat alokasi, dan pasang unique index pada nomor di riwayat penerbitan. Nomor dibuat satu kali lalu disimpan sebagai reservasi/penerbitan; jangan mengandalkan unique index `permohonans` saja untuk menjamin keunikan seluruh riwayat.
- Usulan cakupan awal: **satu urutan per tahun untuk instansi penerbit (Kecamatan), dibagi seluruh layanan dan kelurahan**, karena pola sekarang berakhiran `/KMU/{tahun}` dan nomor mewakili penerbit kecamatan. Ini usulan teknis, bukan klaim aturan penomoran resmi; harus disahkan pemilik/instansi.
- Titik alokasi berada di satu policy/service: kandidat utama adalah setelah pejabat penandatangan pertama menyetujui, tepat sebelum aksi terpisah **Tandatangani**. Dengan demikian approval belum berarti tanda tangan. Jika dipilih alternatif “setelah Kasi”, pindahkan pemicu tunggal tersebut ke titik itu tanpa menduplikasi logika counter.
- Nomor yang sudah teralokasi tetapi belum ditandatangani dan kemudian batal (revisi, penolakan, kegagalan proses) tidak dipakai ulang. Buat catatan pembatalan bernomor dengan alasan, aktor, waktu, dan relasi ke permohonan. Pembatalan reservasi **bukan pencabutan**.
- Perubahan ini mengubah R4: penolakan tidak lagi bergantung semata-mata pada `nomor_surat` kosong; penolakan dapat dilanjutkan jika nomor hanya reservasi belum ditandatangani dan pembatalannya tercatat. Setelah ada tanda tangan, jangan kosongkan nomor atau menimpa penerbitan; gunakan mekanisme pencabutan oleh pejabat yang berwenang pada alur yang mendukungnya. Untuk `tanpa_tte`, tidak ada pencabutan dan tidak boleh ada penggantian yang diam-diam.
- Perubahan ini juga mengubah revisi: jangan lagi mengosongkan `nomor_surat` dengan tetap memperbarui record penerbitan terbaru. Simpan nomor/penerbitan terdahulu sebagai sejarah tetap, alokasikan nomor baru hanya untuk versi yang benar-benar berlanjut ke tanda tangan, dan tautkan pengganti bila ada.

### 4. Alur dua penandatangan — dua opsi, belum diputuskan

Alur sekarang untuk `lurah_dan_camat`: **Kasi Pemerintahan → Lurah → Kasi Umum → Sekcam → Camat**. Tindakan Lurah pada praktik UI sekarang diberi label TTE, sehingga dengan rancangan aksi yang dipisah Lurah dapat menjadi penandatangan pertama sebelum Kasi Umum/Sekcam meninjau.

| Opsi | Perubahan dan konsekuensi |
|---|---|
| **(a) Pertahankan urutan sekarang** | Kasi Umum/Sekcam masih dapat meminta revisi atau menolak setelah Lurah menandatangani. Nomor dan file bertanda tangan pertama harus tetap tersimpan; sebelum tanda tangan, reservasi dapat dibatalkan. Sesudah tanda tangan, perlu prosedur pembatalan/pencabutan dan penerbitan pengganti dengan kewenangan pejabat penandatangan serta jejak audit. Ini mempertahankan kebiasaan kerja, tetapi lebih banyak kasus pascatanda tangan. |
| **(b) Pindahkan Kasi Umum dan Sekcam sebelum Lurah** | Urutan menjadi **Kasi Pemerintahan → Kasi Umum → Sekcam → Lurah → Camat**. Pemeriksaan administratif selesai sebelum tanda tangan pertama, mengurangi revisi setelah nomor/tanda tangan ada. Ini mengubah urutan kerja, penerima tahap, notifikasi, tracker, dan kebiasaan pejabat. Tetap ada kemungkinan penolakan/revisi pada Camat setelah tanda tangan Lurah, sehingga keputusan pembatalan/pencabutan belum sepenuhnya hilang. |

Tidak ada opsi yang dipilih dalam rancangan ini.

### 5. Stempel pada PDF hasil scan

1. Pertahankan file scan asli tanpa perubahan. Baca ukuran halaman dari PDF (MediaBox/CropBox), jumlah halaman, dan rotasi; jangan menganggap semua scan A4. Dukungan F4 harus mengikuti ukuran nyata/konfigurasi kantor, karena variasi ukuran kertas fisik tidak dikendalikan aplikasi.
2. Tentukan posisi nomor, tanggal penetapan, dan QR sebagai koordinat persentase terhadap area halaman setelah rotasi diperhitungkan. Batasi pada area aman, jangan menimpa tanda tangan/materai/teks, dan pertahankan margin yang dapat dicetak.
3. FO dapat menggeser posisi secara manual untuk scan miring atau layout yang berbeda; simpan konfigurasi posisi sebagai metadata/override dengan audit trail, bukan dengan mengedit gambar asli. Tampilkan PDF bersetempel dalam pratinjau yang benar-benar akan ditandatangani pejabat.
4. Pejabat melihat PDF final dan memilih aksi **Tandatangani** terpisah dari **Setujui**. Setelah tanda tangan, file final tidak dapat diganti; perubahan memerlukan penerbitan/versi baru sesuai keputusan pencabutan.
5. Untuk draf pemohon, sediakan pilihan ukuran cetak A4/F4 sebelum mengunduh/mencetak. Ukuran ini hanya untuk draf; ketika scan diunggah, stempel mengikuti ukuran halaman scan.
6. Untuk layanan tanpa scan, generator PDF langsung menaruh nomor dan QR di PDF hasil generasi (tidak menggunakan proses stempel). QR harus menunjuk token pada record penerbitan, bukan nomor surat sebagai URL.

### 6. Immutability dan QR

- Simpan SHA-256 file scan asli saat unggah dan SHA-256 PDF bersetempel setelah finalisasi; simpan keduanya pada metadata penerbitan/dokumen dan tautkan ke ID permohonan serta versi.
- Simpan file sumber dan PDF bersetempel sebagai objek berbeda. File bersetempel yang sudah ditandatangani tidak ditimpa. Revisi/pengganti membuat versi/penerbitan baru, token baru, serta relasi ke penerbitan sebelumnya.
- QR memakai `verification_token` penerbitan spesifik. Halaman verifikasi menunjukkan status penerbitan itu sendiri; jangan mengalihkan token lama ke nomor/penerbitan pengganti. Preview dan penerbitan harus memilih record yang benar (khususnya jangan mengambil status `suspend`, `dicabut`, atau `digantikan` untuk QR penerbitan aktif).

### 7. Antarmuka penanda tangan dan batas BSrE

Definisikan antarmuka internal penanda tangan pada tingkat dokumen (masukan: byte/file final, identitas pejabat dan konteks penerbitan; hasil: file bertanda tangan dan metadata yang terverifikasi/tersimpan). Sediakan:

- **Mock signer** deterministik untuk pengujian: tidak mengklaim tanda tangan kriptografis/berkekuatan hukum dan tidak memanggil layanan luar.
- **Kerangka `BsreSigner` kosong** yang belum mengirim permintaan atau mengasumsikan endpoint/kontrak. Sampai spesifikasi resmi, autentikasi, sertifikat, format berkas, callback, status, dan lingkungan uji diberikan Diskominfo, adapter harus gagal secara eksplisit sebagai belum dikonfigurasi.
- Pemisahan aksi aplikasi: `approve` merekam persetujuan; `sign` menandatangani artefak final. Jangan menganggap satu klik persetujuan sekarang sebagai TTE.

“Integration-ready” berarti format interface, siklus hidup dokumen, penyimpanan status/hasil, mock, dan batas kegagalan telah tersedia; **bukan** berarti kompatibilitas BSrE atau kontraknya sudah diketahui.

### 8. Fase kerja, ukuran, dan dependensi

Perkiraan kasar untuk satu pengembang yang memahami aplikasi; hari kerja pengembangan, tidak termasuk waktu tunggu pemilik/instansi dan review keamanan/operasional. Tidak ada pekerjaan fase yang dilakukan pada audit ini.

| Fase | Ruang lingkup | Perkiraan | Dependensi dan realistis dalam hitungan hari? |
|---|---|---:|---|
| **C1 — Penomoran aman balapan** | Tetapkan cakupan, counter transaksional/lock, unique index riwayat, reservasi/batal tak dapat dipakai ulang, hubungan penerbitan-token, dan aturan R4/revisi. | 3–5 hari | Dapat dilakukan dalam beberapa hari **setelah cakupan nomor dan perilaku batal disahkan**. |
| **C2 — Urutan tahap dan verifikasi Kasi** | Pindahkan verifikasi ke pra-cetak; pisahkan tahap scan; perbarui izin, approval, penolakan, revisi, tracker R5, review berkas, audit, migration MySQL, serta pemetaan permohonan berjalan. | 4–7 hari | Beberapa hari realistis, tetapi berisiko tinggi karena banyak jalur dan data berjalan; perlu cakupan test alur lengkap. Bergantung keputusan urutan dan tahap C1 untuk titik nomor final. |
| **C3 — Pembuatan PDF dan stempel** | Renderer HTML, draf A4/F4, deteksi ukuran/rotasi scan, stempel nomor/tanggal/QR, posisi aman dan override FO, preview final, penyimpanan/hash sumber dan hasil. | 7–12 hari | Tidak aman dijanjikan selesai dalam beberapa hari untuk produksi. Perlu contoh scan nyata, uji lintas ukuran, hasil cetak, dan pemilihan pustaka/lisensi. Bergantung C1 dan tahap stabil dari C2. |
| **C4 — Interface signer + mock** | Kontrak internal, mock, pemisahan approve/sign, status hasil, penyimpanan artefak dan kegagalan tanpa mengarang kontrak BSrE. | 3–5 hari | Realistis dalam hitungan hari setelah artefak final dan siklus penerbitan C1/C3 disepakati. Dapat mulai desain paralel, tetapi integrasi end-to-end bergantung C3. |
| **C5 — Integrasi BSrE (Diskominfo)** | Implementasi adapter nyata, konfigurasi resmi, pengujian sandbox/sertifikat, verifikasi hasil, operasi dan monitoring. | **Belum dapat diestimasi** | **Tidak realistis dijanjikan dalam hitungan hari sekarang.** Bergantung pada kontrak resmi, akses, kredensial/sertifikat, dukungan Diskominfo, sandbox, dan ketentuan operasional. Tidak dikerjakan sebelum prasyarat tersebut tersedia. |

## Keputusan pemilik (12 Nov)

- Pemicu nomor adalah pejabat pertama yang memilih **Tandatangani**; aksi ini terpisah dari **Setujui**.
- Dua penandatangan tetap dipertahankan.
- Pemeriksaan scan oleh Kasi dipertahankan sebagai gerbang R2.
- Permohonan dengan nomor yang sudah dipesan tetapi belum ditandatangani masih boleh ditolak; nomor dicatat batal dan tidak digunakan kembali.
- Integrasi BSrE dikerjakan paling akhir, setelah alur dan artefak stabil.
- Format dan cakupan nomor menjadi keputusan Kecamatan; default sementara mengikuti format sekarang.
- Materai untuk layanan Ahli Waris: **TBD**.

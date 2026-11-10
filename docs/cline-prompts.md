# Prompt untuk Cline — KMU QR/Verifikasi & Pencabutan

Cara pakai: tempel **satu prompt per sesi**, tunggu laporan, cek, baru lanjut. Pastikan `implementationplan.md` ada di repo (taruh di `docs/`) supaya Cline bisa membacanya.

## Preamble (tempel di awal SETIAP prompt)

```
Konteks: proyek Laravel sistem pelayanan surat Kecamatan Magelang Utara (KMU).
Baca dulu docs/implementationplan.md (jika belum ada, minta saya menaruhnya).
Aturan wajib:
- Kerjakan HANYA blok yang saya minta di bawah ini.
- Mulai dengan inspeksi read-only, ringkas temuan, baru ubah kode.
- Jangan menjalankan migration pada database utama. Hanya pada salinan/DB pengujian.
- Jangan `git add .`. Stage file satu per satu. Jangan menyentuh: .dockerignore, design-reference-aksara-mu.html, search_results_temp.txt, "tatus --short".
- Jangan mengubah aturan bisnis di luar implementationplan.md. Jika ada celah, berhenti dan tanya saya.
- Jangan mengarang API BSrE.
- Akhiri dengan: file yang diubah, hasil test, dan hal yang masih terbuka.
```

---

## Prompt 1 — Audit read-only + dokumen keputusan (Blok 1)

```
Blok 1: audit read-only dan dokumen keputusan. JANGAN ubah kode aplikasi di blok ini.

1. Petakan kondisi saat ini: model/migration/tabel terkait permohonan, penerbitan surat, nomor_surat, token QR/verifikasi, Observer, controller + route verifikasi publik, view halaman verifikasi, dan test QR/verifikasi.
2. Jalankan test suite penuh dan catat BASELINE: berapa lulus/gagal, dan nama test yang gagal. Simpan di docs/test-baseline.md.
3. Konfirmasi atau bantah 5 temuan audit ini dengan menunjuk file dan baris:
   a. Observer menghapus token saat nomor_surat dikosongkan.
   b. Controller belum mengizinkan status suspend dan dicabut.
   c. Test mengharapkan token lama dihapus.
   d. Halaman verifikasi menampilkan nama warga dan kelurahan.
   e. Backfill token tidak menjamin kesesuaian dengan QR yang mungkin sudah tercetak.
4. Beri tahu apakah tabel penerbitan_surats (atau setara) sudah ada, dan relasinya ke permohonans saat ini.
5. Tulis docs/qr-verifikasi.md berisi 3 keputusan final dari implementationplan.md bagian 0 beserta aturan turunannya.

Output: ringkasan temuan, rencana perubahan skema paling minimal untuk Blok 2, dan pertanyaan jika ada. Jangan lanjut ke Blok 2.
```

## Prompt 2 — Skema penerbitan (Blok 2)

```
Blok 2: skema dan model penerbitan surat. Controller dan view belum disentuh.

Berdasarkan hasil Blok 1 dan implementationplan.md bagian 1:
1. Buat/sesuaikan migration untuk penerbitan_surats (status aktif|suspend|dicabut|digantikan, verification_token unique, digantikan_oleh_id, pengganti_dari_id, is_tte, dst.) dengan relasi permohonan_id yang TIDAK unique.
2. Buat migration pencabutan_surats sesuai rencana.
3. Buat model, relasi, enum/konstanta status, dan casting.
4. Backfill: untuk data yang sudah ada, buat penerbitan dari permohonan yang sudah bernomor surat dan PERTAHANKAN token yang sudah ada. Jangan regenerate token. Backfill harus idempoten dan punya down() yang aman.
5. Test migration: jalankan pada salinan/DB pengujian, tunjukkan hasilnya. Tulis test untuk: token terjaga setelah backfill, satu permohonan bisa punya >1 penerbitan.

Jangan jalankan pada database utama. Commit dengan pesan jelas setelah test blok ini hijau.
```

## Prompt 3 — Perbaiki 5 temuan (Blok 3)

```
Blok 3: perbaiki 5 temuan audit QR/verifikasi.

1. Observer: token tidak boleh dihapus atau diregenerasi karena nomor_surat dikosongkan atau data permohonan berubah. Token dibuat sekali saat penerbitan dibuat.
2. Controller verifikasi: cari lewat verification_token pada penerbitan_surats, dan tangani semua status (aktif, suspend, dicabut, digantikan).
3. Ubah test yang salah (yang mengharapkan token dihapus) agar sesuai aturan baru. Jelaskan di pesan commit kenapa test diubah.
4. Halaman publik: hanya tampilkan nomor surat, jenis layanan, tanggal terbit, instansi, status hukum. HAPUS nama, NIK, alamat, kelurahan warga dari HTML, JSON, meta tag. Token tidak ditemukan → pesan generik.
   Untuk status digantikan: tampilkan "Digantikan oleh surat nomor X" dengan tautan ke token pengganti. QR lama tidak pernah dialihkan.
5. Tulis test: privasi (assert tidak ada data warga di response), token tetap setelah nomor_surat dikosongkan, tiap status tampil benar, throttle dan header keamanan masih ada.

Jalankan test terkait + seluruh suite dan bandingkan dengan docs/test-baseline.md. Laporkan regresi baru jika ada. Commit setelah hijau.
```

## Prompt 4 — Pengajuan pencabutan oleh FO (Blok 5)

```
Blok 5: pengajuan pencabutan oleh FO.

Terapkan state machine di implementationplan.md bagian 2 (hanya bagian ajuan):
1. Buat service (mis. PencabutanSuratService) yang memegang SEMUA transisi status; controller dan model tidak boleh mengubah status langsung.
2. FO mengajukan pencabutan untuk penerbitan berstatus aktif → buat record pencabutan_surats (menunggu_konfirmasi), simpan status_sebelumnya, ubah penerbitan menjadi suspend.
3. Validasi: hanya FO yang berwenang (pakai policy/hak akses yang sudah ada, termasuk batas kelurahan), alasan wajib, tidak boleh dobel pengajuan aktif, transisi tidak valid ditolak tanpa mengubah data.
4. Audit log untuk setiap transisi (user, waktu, status lama → baru, alasan).
5. UI minimal: tombol/form ajuan di halaman detail penerbitan/permohonan, sesuai gaya UI yang sudah ada.
6. Test: sukses, role salah, kelurahan lain, dobel ajuan, status tidak valid, audit log tercatat, halaman publik menampilkan "sedang dalam peninjauan".

Jangan implementasi konfirmasi pejabat di blok ini. Commit setelah hijau.
```

## Prompt 5 — Konfirmasi pejabat + HOLD pengganti (Blok 6)

```
Blok 6: konfirmasi pejabat.

Lanjutkan dari Blok 5, masih lewat service yang sama:
1. Pejabat berwenang (gunakan jabatan/policy yang sudah ada; JANGAN membuat aturan jabatan baru, jika tidak jelas berhenti dan tanya) dapat mengonfirmasi pencabutan menunggu_konfirmasi dengan hasil:
   - salah → penerbitan menjadi dicabut (terminal).
   - tidak_salah → penerbitan kembali ke status_sebelumnya (aktif).
2. HOLD surat pengganti: saat salah, lepaskan; saat tidak_salah, ikuti default di implementationplan.md bagian 2 (dilepas) dan taruh sebagai opsi config agar mudah diubah.
3. Jalur TTE dulu. Beri flag is_tte; untuk non-TTE jangan buat aturan baru, cukup tolak/catat sesuai flag dan jelaskan di laporan.
4. Catat dikonfirmasi_oleh, waktu, catatan_konfirmasi, dan audit log.
5. Test: kedua hasil, role tidak berwenang, konfirmasi dobel, transisi dari status yang salah, HOLD, audit log, dicabut tidak bisa diubah lagi.

Commit setelah hijau.
```

## Prompt 6 — Verifikasi publik semua status + riwayat (Blok 7)

```
Blok 7: finalisasi halaman verifikasi dan riwayat.

1. Pastikan halaman publik menampilkan status hukum benar untuk aktif, suspend, dicabut (dengan tanggal), digantikan (tautan ke pengganti). QR lama tetap bekerja untuk semua status.
2. Tambahkan riwayat keputusan/penerbitan di sisi internal (bukan publik): daftar penerbitan per permohonan dan riwayat pencabutan, hanya untuk yang berhak melihat.
3. Test tambahan: QR surat lama setelah ada pengganti, token acak tidak valid, tidak ada data warga di semua status.

Commit setelah hijau.
```

## Prompt 7 — Regresi penuh + housekeeping (Blok 8)

```
Blok 8: regresi dan housekeeping.

1. Jalankan seluruh test suite. Bandingkan dengan docs/test-baseline.md. Perbaiki semua regresi yang kita sebabkan. Untuk kegagalan yang sudah ada di baseline, jangan diperbaiki diam-diam: daftarkan di docs/known-failures.md.
2. Cari sisa jalur lama yang masih memakai token di permohonans atau persetujuan global (grep) dan laporkan; jangan hapus tanpa konfirmasi.
3. Housekeeping: tampilkan `git status` dan diff .dockerignore. JANGAN commit atau hapus apa pun dari 4 file housekeeping tanpa persetujuan saya; beri rekomendasi tiap file.
4. Buat ringkasan akhir: apa yang selesai, apa yang tersisa (Tahap 3-7), risiko yang diketahui.
```

---

## Kalau Cline ngaco

- Menjalankan migration di DB utama → hentikan, restore dari backup, perketat aturan di preamble.
- Mengubah banyak file di luar blok → minta `git diff --stat`, revert yang di luar scope.
- Mengarang aturan bisnis → minta ia menunjuk di bagian mana implementationplan.md aturan itu tertulis.

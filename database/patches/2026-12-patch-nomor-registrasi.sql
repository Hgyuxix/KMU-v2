-- Patch: tambahkan baris Nomor Registrasi Kelurahan & Tanggal Registrasi
-- ke 6 template surat (layanan 1, 4, 5, 6, 7, 11).
--
-- Idempoten: hanya mengubah baris kalau isi_template masih PERSIS sama
-- dengan teks lama (termasuk blok "Nomor : {{ nomor_surat }}" /
-- "Tanggal : {{ tanggal }}" tanpa baris registrasi). Jika template sudah
-- berbeda (misal sudah dipatch sebelumnya, atau sudah diedit manual oleh
-- staf), REPLACE tidak menemukan teks lama dan baris tidak berubah --
-- cek dengan SELECT di bawah sebelum dan sesudah UPDATE untuk memastikan.
--
-- Jalankan di backup/salinan dulu untuk verifikasi sebelum ke production.

-- ===== Layanan 1, 4, 5, 6, 11 =====
-- Pola umum: blok "Nomor : {{ nomor_surat }}\nTanggal : {{ tanggal }}"
-- diikuti baris kosong lalu "Magelang, {{ tanggal }}".
UPDATE template_surats
SET isi_template = REPLACE(
    isi_template,
    'Nomor : {{ nomor_surat }}
Tanggal : {{ tanggal }}',
    'Nomor : {{ nomor_surat }}
Tanggal : {{ tanggal }}
No. Registrasi Kelurahan : {{ nomor_registrasi_kelurahan }}
Tanggal Registrasi : {{ tanggal_registrasi_kelurahan }}'
)
WHERE layanan_id IN (1, 4, 5, 6, 11)
  AND isi_template LIKE '%Nomor : {{ nomor_surat }}
Tanggal : {{ tanggal }}%'
  AND isi_template NOT LIKE '%nomor_registrasi_kelurahan%';

-- ===== Layanan 7 =====
-- Template layanan 7 sudah punya frasa berbeda: "Tercatat di registrasi
-- Kelurahan" sebelum blok Nomor/Tanggal (lihat patch 2026-11-template-layanan7.sql).
-- Tambahkan baris registrasi di blok yang sama.
UPDATE template_surats
SET isi_template = REPLACE(
    isi_template,
    'Tercatat di registrasi Kelurahan
Nomor : {{ nomor_surat }}
Tanggal : {{ tanggal }}',
    'Tercatat di registrasi Kelurahan
Nomor : {{ nomor_surat }}
Tanggal : {{ tanggal }}
No. Registrasi Kelurahan : {{ nomor_registrasi_kelurahan }}
Tanggal Registrasi : {{ tanggal_registrasi_kelurahan }}'
)
WHERE layanan_id = 7
  AND isi_template LIKE '%Tercatat di registrasi Kelurahan
Nomor : {{ nomor_surat }}
Tanggal : {{ tanggal }}%'
  AND isi_template NOT LIKE '%nomor_registrasi_kelurahan%';

-- Verifikasi setelah UPDATE:
-- SELECT layanan_id, isi_template FROM template_surats WHERE layanan_id IN (1,4,5,6,7,11);
-- Pastikan baris baru muncul dan jumlah baris yang terupdate = 6 (cek ROW_COUNT()/affected rows sesuai driver).

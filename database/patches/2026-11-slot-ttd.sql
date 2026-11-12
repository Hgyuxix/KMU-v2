INSERT INTO persyaratans (
    layanan_id,
    nama,
    wajib,
    created_at,
    updated_at,
    tipe_file,
    maks_size,
    butuh_ttd_warga,
    jumlah_file,
    multiple,
    aktif
)
SELECT
    2,
    'Surat bertanda tangan dan bermaterai (hasil scan)',
    1,
    CURRENT_TIMESTAMP,
    CURRENT_TIMESTAMP,
    'pdf,jpg,jpeg,png',
    5120,
    1,
    1,
    0,
    1
WHERE NOT EXISTS (
    SELECT 1
    FROM persyaratans
    WHERE layanan_id = 2
      AND nama = 'Surat bertanda tangan dan bermaterai (hasil scan)'
);

INSERT INTO persyaratans (
    layanan_id,
    nama,
    wajib,
    created_at,
    updated_at,
    tipe_file,
    maks_size,
    butuh_ttd_warga,
    jumlah_file,
    multiple,
    aktif
)
SELECT
    10,
    'Surat bertanda tangan dan bermaterai (hasil scan)',
    1,
    CURRENT_TIMESTAMP,
    CURRENT_TIMESTAMP,
    'pdf,jpg,jpeg,png',
    5120,
    1,
    1,
    0,
    1
WHERE NOT EXISTS (
    SELECT 1
    FROM persyaratans
    WHERE layanan_id = 10
      AND nama = 'Surat bertanda tangan dan bermaterai (hasil scan)'
);

INSERT INTO persyaratans (
    layanan_id,
    nama,
    wajib,
    created_at,
    updated_at,
    tipe_file,
    maks_size,
    butuh_ttd_warga,
    jumlah_file,
    multiple,
    aktif
)
SELECT
    14,
    'Surat bertanda tangan dan bermaterai (hasil scan)',
    1,
    CURRENT_TIMESTAMP,
    CURRENT_TIMESTAMP,
    'pdf,jpg,jpeg,png',
    5120,
    1,
    1,
    0,
    1
WHERE NOT EXISTS (
    SELECT 1
    FROM persyaratans
    WHERE layanan_id = 14
      AND nama = 'Surat bertanda tangan dan bermaterai (hasil scan)'
);

UPDATE persyaratans
SET butuh_ttd_warga = 1,
    updated_at = CURRENT_TIMESTAMP
WHERE id = 113
  AND layanan_id = 7;

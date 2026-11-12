UPDATE template_surats
SET isi_template = 'Yang bertanda tangan di bawah ini:

Nama : {{ nama_lengkap }}
NIK : {{ nik }}
Tempat, Tanggal Lahir : {{ tempat_lahir_orang_tua }}, {{ tanggal_lahir }}
Pekerjaan : {{ pekerjaan }}
Agama : {{ agama_orang_tua }}
Alamat : {{ alamat_orang_tua }}

Adalah Wali dari :

Nama : {{ nama_anak }}
Jenis Kelamin : {{ jenis_kelamin_anak }}
Alamat : {{ alamat_anak }}

Adalah benar berstatus sebagai warga kami yang bekerja sebagai {{ pekerjaan }} dan berpenghasilan per bulan rata-rata Rp {{ penghasilan_per_bulan }}.

Demikian surat keterangan ini dibuat dengan sebenar-benarnya dan data yang diisikan sesuai kondisi yang sesungguhnya berdasarkan keterangan dari yang bersangkutan untuk keperluan {{ keperluan }}.

Apabila di kemudian hari ditemukan perbedaan data, maka yang bersangkutan sanggup bertanggung jawab tanpa melibatkan pihak manapun.

Magelang, {{ tanggal }}

Tercatat di registrasi Kelurahan
Nomor : {{ nomor_surat }}
Tanggal : {{ tanggal }}

[[DECLARANT_SIGNATURE_BEGIN]]
Yang Membuat Pernyataan
[[RUANG_TTD_PERNYATAAN]]
Materai 10000
{{ nama_lengkap }}
[[DECLARANT_SIGNATURE_END]]'
WHERE layanan_id = 7
  AND isi_template = 'Yang bertanda tangan di bawah ini:

Nama : {{ nama_lengkap }}
NIK : {{ nik }}
Tempat, Tanggal Lahir : {{ tempat_lahir_orang_tua }}, {{ tanggal_lahir }}
Pekerjaan : {{ pekerjaan }}
Agama : {{ agama_orang_tua }}
Alamat : {{ alamat_orang_tua }}

Adalah Wali dari :

Nama : {{ nama_anak }}
Jenis Kelamin : {{ jenis_kelamin_anak }}
Alamat : {{ alamat_anak }}

Adalah benar berstatus sebagai warga kami yang bekerja sebagai {{ pekerjaan }} dan berpenghasilan per bulan rata-rata Rp {{ penghasilan_per_bulan }}.

Demikian surat keterangan ini dibuat dengan sebenar-benarnya dan data yang diisikan sesuai kondisi yang sesungguhnya berdasarkan keterangan dari yang bersangkutan untuk keperluan {{ keperluan }}.

Apabila di kemudian hari ditemukan perbedaan data, maka yang bersangkutan sanggup bertanggung jawab tanpa melibatkan pihak manapun.

Magelang, {{ tanggal }}

[[DECLARANT_SIGNATURE_BEGIN]]
Yang Membuat Pernyataan
[[RUANG_TTD_PERNYATAAN]]
Materai 10000
{{ nama_lengkap }}
[[DECLARANT_SIGNATURE_END]]

Tercatat di registrasi Kelurahan
Nomor : {{ nomor_surat }}
Tanggal : {{ tanggal }}';

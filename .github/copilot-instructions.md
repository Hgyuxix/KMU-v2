Proyek Laravel sistem pelayanan surat Kecamatan Magelang Utara (KMU).
Baca docs/implementationplan.md dan docs/qr-verifikasi.md bila relevan.

Aturan wajib:
- Kerjakan HANYA tugas yang diminta. Mulai dengan inspeksi read-only, ringkas temuan,
    baru ubah kode. Jangan ubah aturan bisnis di luar docs/. Jika ada celah, berhenti dan tanya.
- DB dev satu-satunya: database\dev-copy.sqlite. Jangan buka atau ubah file .sqlite lain.
- DILARANG: php artisan migrate, migrate:fresh, migrate:rollback, db:wipe, db:seed,
    perintah docker (exec/cp/volume/compose), dan menulis/menyalin/mengubah .env.
    Saya yang menjalankan migrasi.
- Test hanya lewat php artisan test (sqlite :memory:). Sebelum test, tampilkan baris DB_
    di phpunit.xml dan pastikan :memory:.
- Edit file dengan tool edit bawaan. Dilarang membuat skrip sementara (fix_*.php, dll.)
    untuk mengubah file. Jika satu edit gagal 2 kali, berhenti dan laporkan.
- Test yang bertentangan dengan keputusan desain ditulis ulang, bukan dibiarkan gagal.
- Jangan git add . dan jangan git push. Jangan sentuh .dockerignore,
    design-reference-aksara-mu.html, search_results_temp.txt, "tatus --short".
- Jangan mengarang API BSrE.
- Akhiri dengan: file yang diubah, output test mentah, hal yang masih terbuka.

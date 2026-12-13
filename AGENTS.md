# Petunjuk kerja Codex untuk IMPACT

Instruksi ini berlaku untuk seluruh repository `deploy-area3`. Gunakan Bahasa Indonesia dalam komunikasi proyek kecuali pengguna meminta bahasa lain.

## Orientasi

1. Baca [Arsitektur IMPACT](ARSITEKTUR_IMPACT.md) dan bagian yang terkait pada [Handover IMPACT](HANDOVER_DOMPIS_CONS.md).
2. Untuk audit dan perubahan aplikasi, gunakan [Skill IMPACT](codex-skills/impact/SKILL.md).
3. Periksa `git status --short`, commit terakhir, dan diff pada file terkait sebelum mengedit. Jaga perubahan pengguna dan file di luar cakupan.
4. Gunakan [Audit SOP/Bispro](LAPORAN_AUDIT_SOP_BISPRO_V1_1.md) sebagai referensi proses. Untuk perilaku yang sudah berjalan, cocokkan dengan route, service, model, test, dan schema target. Dokumen Dompis Cons lama memberi konteks histori.

## Invariant domain

- Status operasional PT3 berada pada `lops`. PT2 dan PT2 UNTSEL memakai `pt2_lops`. Gunakan `status_progress`, `sdi_approval_status`, dan `is_golive` pada LOP. Biarkan status di Project induk sebagai kompatibilitas legacy.
- Identifikasi kategori dan LOP yang tepat untuk setiap mutasi. Pada Project dengan beberapa LOP, minta konteks LOP atau hentikan aksi yang ambigu. Pertahankan cakupan role, wilayah, dan assignment pada backend untuk akses langsung, unduh, dan mutasi.
- Jaga keunikan ID IHLD lintas kategori dan hitung hasil impor per LOP. Pertahankan metadata sumber, histori KML, Survey dan redesign, BOQ Survey, kronologi, revisi eviden, serta riwayat tahap. Simpan `status_progress_before_hold` untuk pemulihan dari Hold. Perlakukan DRM sebagai histori PT3.
- Instalasi dan Finishing PT3 memakai BOQ Survey selesai terbaru atau fallback BOQ Plan melalui `Project::materialProgressItems()`. Simpan Volume Survey pada `quantity_survey` dan realisasi Instalasi pada `quantity_actual`.
- Kelengkapan upload membuka akses tahap Mitra. Centang approval dan finalisasi mengikuti hasil review. FI-OGP memakai empat kategori wajib dan dokumen terkunci setelah submit. SDI menyelesaikan GoLive dengan Capture UIM dan Capture IHLD.
- SLA Go Deploy PT3 berjalan dari BOQ pertama yang memenuhi syarat hingga GoLive. SLA Closing berjalan dari GoLive hingga Rekon BAUT. Rekon selesai setelah verifikasi dan kedua dokumen final yang selaras tersedia.

## Database dan perubahan kode

- Untuk pekerjaan yang menyentuh database, mulai dengan `php artisan migrate:status` dan pemeriksaan baca saja seperti `php artisan db:table <tabel>`. Cocokkan ledger, schema fisik, dan data aktual.
- Gunakan migrasi per path setelah audit dan backup sesuai risiko. Untuk backfill atau perubahan destruktif, hitung konflik/orphan dan siapkan pemulihan. Hindari eksekusi massal migrasi pending, `migrate:fresh`, `db:wipe`, serta rollback/reset massal pada basis data bersama. Rekonsiliasi ledger dengan `--apply` mengikuti dry-run, freeze aktif, backup, dan persetujuan pengguna.
- Tempatkan aturan yang dipakai lintas halaman pada service atau model. Gunakan transaksi untuk perubahan lintas tabel dan pertahankan activity log, notifikasi, serta webhook pada titik alur yang relevan. Validasi kepemilikan, tipe berkas, batas ukuran, dan status lock.
- Gunakan query agregat, pagination, eager loading, dan batch write sesuai kebutuhan. Hindari query per baris pada Blade dan pengambilan semua eviden/BOQ untuk KPI sederhana. Ambil metrik sebelum dan sesudah untuk perubahan yang ditujukan pada performa.
- Pertahankan desain existing. Untuk komponen baru dalam area yang sudah distandardisasi, gunakan gaya clean white/slate, `rounded-lg` dan dark mode yang terbaca. Aksi ikon memakai tooltip atau label aksesibel. Ikuti komponen mobile-first yang ada untuk Mitra.
- Simpan dokumen lokal mengikuti aturan `.gitignore`. Jaga kredensial, token, dan URL privat di konfigurasi lingkungan.

## Verifikasi dan penyerahan

- Jalankan test relevan sesuai pemetaan di skill. Untuk perubahan PHP, cek sintaks file yang berubah. Untuk UI, kompilasi Blade dan jalankan build Vite. Untuk perubahan dokumentasi, cek path referensi, konsistensi aturan, dan format Markdown.
- Periksa diff dan sebutkan hasil tes yang dijalankan, dampak database, asumsi, serta kegagalan baseline yang relevan. Klaim migrasi atau deployment hanya jika sudah terverifikasi di lingkungan target.
- Perbarui handover bila fitur mengubah aturan operasional, sumber status, skema, role, event, atau masalah prioritas. Perbarui arsitektur ketika lapisan sistem atau kontrak integrasi berubah.

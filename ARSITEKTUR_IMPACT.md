# Arsitektur IMPACT

**InfraNexia Management Project Administration Control and Tracking**  
**Snapshot kode** `deploy-area3` · `d645749` · 13 Desember 2026

IMPACT mengelola siklus pekerjaan PT3, PT2, dan PT2 UNTSEL mulai dari data IHLD sampai Closing. LOP adalah unit penugasan, progres, eviden, SLA, dan penutupan. Kondisi setiap instalasi bergantung pada skema database, worker, serta konfigurasi storage yang telah diterapkan di lingkungan tersebut.

## 1. Runtime dan batas sistem

| Lapisan | Implementasi |
| --- | --- |
| Aplikasi web | Monolit Laravel 12, PHP minimal 8.2, Blade, Alpine.js, Tailwind CSS, dan Vite. |
| HTTP web | `routes/web.php` memakai sesi login, middleware role, dan pemeriksaan cakupan atau penugasan di backend. Web Mitra adalah tampilan web untuk perangkat mobile. |
| Domain | Controller mengarahkan request ke service dan model Laravel. Aturan readiness, transisi, scope, dan laporan berada pada service atau model terkait. |
| Data | MySQL atau MariaDB pada alur operasional. PHPUnit dikonfigurasi memakai SQLite in-memory untuk fixture pengujian. |
| Antrean | Impor IHLD dan BOQ memakai queue `imports`. Push webhook memakai `webhooks` dan ekspor GIS/CAD memakai `gis-cad`. |
| Berkas | Referensi file dicatat di database. Eviden lapangan web memakai disk `public` pada alur yang sudah ada. Berkas pengajuan Closing dan dokumen PT3 memakai disk privat `local` dengan pemeriksaan akses pada route unduh. |
| Integrasi | API webhook Telegram mendukung pull dan acknowledgement. Push JSON ke penerima eksternal tersedia jika diaktifkan dan worker berjalan. |
| Mobile (PWA) | Layout Mitra/Teknisi dan login memuat `manifest.webmanifest` serta service worker `public/sw.js` (hanya fallback halaman offline, tanpa cache halaman berlogin). Komponen `<x-pwa-install>` menampilkan tombol Install. Foto eviden lapangan diambil lewat Kamera Live (`resources/js/live-camera.js`) dengan watermark dan EXIF metadata capture. Middleware `live.camera` menolak foto non-Kamera Live pada route upload lapangan, diatur `EVIDENCE_LIVE_CAMERA_REQUIRED`. Antrean offline (`public/pwa/evidence-store.js`, `resources/js/evidence-queue.js`) menyimpan foto dan unggahan di IndexedDB HP sebelum dikirim, lalu mengirim ulang saat online (halaman atau Background Sync) dengan `X-Idempotency-Key`. Middleware `evidence.queue` mencatat hasil di `evidence_upload_receipts` sehingga kirim ulang tidak membuat eviden ganda; `GET /pwa/session` memberi token CSRF terbaru. Halaman `/waspang/*` dan `/teknisi/*` yang pernah dibuka disimpan di cache service worker agar bisa dibuka offline, dan dihapus saat logout atau ganti akun. |
| Push notification | FCM HTTP v1 (Web Push). Event tugas dari `TelegramWebhookEventService` dan notifikasi in-app diteruskan oleh `TaskPushNotifications`; `push:sla-reminders` (harian 07:00) mengirim alert tahap H-3/H-1/H/>H (timer per tahap sejak LOP masuk tahap, dari `lop_stage_histories` untuk PT3) dan eskalasi L2–L4 (umur total sejak Go Deploy) sesuai `config/push.php`. Setiap pesan dicatat di `push_messages` + `push_deliveries` (menu Log Push Notifikasi) dan dikirim lewat job `SendPushMessage`. `PUSH_ENABLED=false` = dry-run. Setup: [Firebase](docs/mobile/FIREBASE_PUSH_SETUP.md). |

```mermaid
flowchart LR
    Web["Web administrasi dan web Mitra"] --> Routes["Route web dan middleware"]
    Routes --> Domain["Controller dan layanan domain"]
    Domain --> DB[("Database operasional")]
    Domain --> Files[("Penyimpanan berkas")]
    Domain --> Jobs["Antrean impor, webhook, dan GIS/CAD"]
    Jobs --> DB
    Jobs --> Files
    Jobs --> Receiver["Penerima webhook eksternal"]
    Receiver --> Pull["API pull dan ack webhook"]
    Pull --> DB
```

Sumber kode utama berada di [bootstrap aplikasi](bootstrap/app.php), [route web](routes/web.php), [route API](routes/api.php), dan [jadwal console](routes/console.php).

## 2. Model data dan sumber kebenaran

| Domain | Data utama | Aturan |
| --- | --- | --- |
| Identitas Project dan LOP | PT3 `projects → lops`. PT2/UNTSEL `pt2_projects → pt2_lops`. | Satu Project bisa mempunyai banyak LOP. Impor IHLD baru membuat satu Project dan satu LOP per identitas. PT2 UNTSEL memakai model PT2 dengan program `PT 2 UNTSEL`. |
| Identitas IHLD dan lokasi | `id_ihld`, `lop_ihld_metadata`, `ihld_locations`, `areas`, `regions`, `branches`. | Impor satu ruang ID lintas ketiga kategori. Perbandingan mengabaikan kapitalisasi dan spasi tepi. Impor ulang dalam kategori yang sama menjaga LOP yang sudah terdaftar. Konflik antar kategori masuk riwayat kesalahan impor. Status Order dari workbook adalah metadata sumber. |
| Operasional | `status_progress`, `sdi_approval_status`, `is_golive`, dan `golive_at` pada `lops` atau `pt2_lops`. | Gunakan LOP sebagai acuan setiap aksi dan agregat. PT3 mencatat perpindahan melalui `Lop::advanceStage()`. PT2 memakai `Pt2Lop::advanceStatusProgress()` untuk progres berurutan. Kolom pengembalian dari Hold dan riwayat tahap tetap dipakai. |
| Penugasan | `pt3_preparations` dan `pro_assign` pada PT3, `pt2_assignments` pada PT2/UNTSEL. | Preparation menyimpan status verifikasi dan assignment PT3 per LOP, dengan `pro_assign` untuk kompatibilitas alur web Mitra. Aksi lapangan memeriksa penugasan aktif. |
| BOQ | `boq_items`, `pt2_boq_items`, `boq_survey_rounds`, `boq_survey_round_items`, master designator, package, dan harga. | Instalasi dan Finishing PT3 mengambil Survey selesai terbaru dengan fallback Plan. `quantity_plan` adalah volume rencana, `quantity_survey` volume hasil Survey, `quantity_actual` realisasi kerja. |
| Eviden dan finalisasi | `evidences`, `pt2_evidences`, `lop_golive_submissions`, `lop_golive_verifications`, dan eviden GoLive PT2 pada LOP. | Status unggahan, status review, serta tahap GoLive memiliki arti berbeda. Riwayat bukti, revisi, dan catatan review dipertahankan. |
| Closing | `lop_closings`, `pt3_closing_documents`, serta `baut_generates` dan `lact_generates` untuk PT2/UNTSEL. | Satu kasus Closing terkait satu LOP dan menyimpan waktu serta pelaku per langkah. Rekon selesai setelah BAUT dan LACT final tersedia dan sesuai untuk LOP tersebut. |

Rujuk model [LOP PT3](app/Models/Lop.php), [LOP PT2](app/Models/Pt2Lop.php), [sumber material PT3](app/Models/Project.php), dan [kasus Closing](app/Models/LopClosing.php).

## 3. Alur operasional

### PT3

1. **Preparation.** Impor ID IHLD dari workbook sesuai kategori. Setelah BOQ Plan yang cocok memiliki package dan volume positif pada LOP, aplikasi memasukkan LOP ke Verifikasi Go Deploy. NDE Penunjukan Mitra, Dokumen Survey, dan Dokumen Perizinan tersedia sebagai berkas pendukung. Admin TIF mengelola KML melalui Aksi Project. Penggantian atau penghapusan mempertahankan riwayat. DRM disimpan sebagai histori.
2. **Verifikasi dan penugasan.** Waspang TIF memverifikasi LOP sesuai cakupan. Pengembalian memuat catatan untuk perbaikan dan pengajuan ulang oleh Admin TIF. Penugasan atau reassign menghubungkan LOP ke Mitra. Reset assignment mengembalikan LOP ke antrean penugasan tanpa menghapus eviden maupun progres.
3. **Persiapan Instalasi hingga Finishing.** Mitra mengunggah Material Delivery dan MoS, lalu Instalasi, Pengukuran, serta Pelabelan. Foto Material Delivery pertama memajukan status operasional ke `material_delivery`. Upload wajib yang lengkap membuka tahap berikutnya, sedangkan stepper approval mencerminkan keputusan review. Eviden yang ditolak dapat diperbaiki dan tetap diperhitungkan sebagai pernah diunggah untuk akses tahap berikutnya.
4. **Aturan eviden.** Instalasi memakai item BOQ aktif. Tiang pertama dan terakhir memerlukan Before, Progress, dan After, dengan satu foto untuk setiap tiang di antaranya. ODP memerlukan tiga fase untuk setiap unit. Pengukuran menerima penanda Tidak Ada untuk item yang berlaku. Finishing memakai pilihan item pelabelan atau keputusan **Tidak Ada Item Pelabelan**. Foto Instalasi PT3 memerlukan EXIF. Batas eviden lapangan 10 MB per berkas.
5. **FI-OGP dan GoLive.** Reviewer menyelesaikan persetujuan eviden wajib. Draft FI-OGP dapat diperbarui hingga submit. Empat kategori wajib adalah Capture Valins, PDF ABD & Valid4, File KML, dan Mancore. Submit mengunci dokumen dalam proses SDI. SDI memverifikasi Capture UIM dan Capture IHLD untuk menyelesaikan GoLive.

### PT2 dan PT2 UNTSEL

Keduanya memakai alur lapangan yang sama dengan kategori terpisah. Setelah assignment, Mitra atau Teknisi menjalankan Survey dan eviden sesuai mode A/B/C, Instalasi, Finishing dan Redaman, Dismantle bila diperlukan, serta Mancore. Review PT2 dan pengiriman ke SDI memakai pemeriksaan kelengkapan dari `Pt2GoliveReadiness`. SDI menyelesaikan GoLive dengan Capture UIM dan Capture IHLD.

### Closing dan SLA

| Proses | Pemicu dan hasil |
| --- | --- |
| Permintaan Uji Terima | Mitra atau Teknisi yang berhak mengajukan setelah GoLive. NDE Permintaan Uji Terima bersifat opsional. |
| Persetujuan | Admin TIF meninjau permintaan sesuai cakupan dan menyertakan NDE Penunjukan Tim. |
| CT → UT → LACT → Rekon BAUT | Waspang TIF mengonfirmasi setiap tahap berurutan. Lampiran verifikasi opsional. Setelah UT lolos, BAUT dan LACT tersedia untuk digenerate. Rekon membutuhkan kedua file final. |
| Dokumen Word | PT3 memakai editor per LOP dan template sesuai dokumen PT3. LACT memakai foto final BAUT yang sama. Jika BAUT final diperbarui, LACT perlu dibuat ulang agar sumbernya cocok. Setelah Rekon, dokumen final tetap tersedia melalui unduhan sesuai scope. |
| SLA Go Deploy PT3 | H+35 hari kalender dari pertama kali BOQ siap dan LOP masuk Verifikasi Go Deploy sampai GoLive final. Awal SLA tersimpan di `pt3_preparations.go_deploy_started_at`. |
| SLA Closing ketiga kategori | H+7 hari kalender dari `golive_at` sampai `lop_closings.rekon_at`, dengan zona waktu Asia/Jakarta. |

Layanan utama mencakup [Preparation PT3](app/Services/Pt3PreparationWorkflow.php), [eviden Mitra PT3](app/Services/Pt3MitraEvidenceFlow.php), [readiness PT2](app/Services/Pt2GoliveReadiness.php), [Closing](app/Services/LopClosingWorkflow.php), [generator Word PT3](app/Services/Pt3ClosingDocumentGenerator.php), dan [SLA](app/Services/LopSla.php).

## 4. Otorisasi dan cakupan wilayah

| Role | Tanggung jawab utama |
| --- | --- |
| Superadmin | Pengelolaan akun, role, master data, impor dan monitoring sesuai route. |
| Admin TIF `admin_tif` | Preparation PT3, impor Project dan BOQ untuk PT3, PT2, dan PT2 UNTSEL sesuai cakupan wilayah, serta persetujuan Req Uji Terima. |
| Waspang TIF `waspang_tif` | Verifikasi Go Deploy, penugasan Mitra, review eviden PT3, serta proses Closing sesuai cakupan akun. |
| Mitra `waspang` / Teknisi `teknisi` | Mitra mengerjakan LOP yang ditugaskan pada tiga kategori. Teknisi menjalankan alur lapangan PT2/UNTSEL sesuai assignment. |
| SDI `sdi` | Verifikasi final dan Capture UIM/IHLD untuk GoLive. |
| PM dan TIF | Monitoring dan drill-down sesuai pembatasan route dan cakupan wilayah. |

Admin, Super TIF, Officer, dan SDI Surveyor tetap memiliki akses pada fungsi existing sesuai middleware route masing-masing. Master `roles` mengatur metadata role. Role tambahan memerlukan dukungan route dan otorisasi sebelum bisa digunakan untuk akun. Scope akun berasal dari Area, Region, dan Branch, dengan `users.location_scope` mendukung beberapa Region/Branch. Untuk LOP lama, pencocokan Branch memakai fallback yang ditentukan oleh layanan scope. Hak baca Project, izin review, dan hak mutasi berkas diperiksa secara terpisah. Lihat [scope wilayah](app/Services/AdminTifAreaScope.php), [global scope model](app/Models/Scopes/OperationalLocationScope.php), dan [middleware role](app/Http/Middleware/CheckRole.php).

## 5. Monitoring, impor, dan integrasi

- Dashboard, Main Monitoring, Monitoring Assign, Report Deployment, Timeline, dan Result File adalah tampilan operasional. Summary Deployment memakai log aktivitas untuk menunjukkan LOP yang bergerak, tindakan, dan pelakunya. Detail per Staging dimuat saat dipilih. Kurva-S PT3 dan SLA Go Deploy/Closing memakai perhitungan yang terpisah.
- Impor menerima workbook, menyimpan proses dan hasil validasi per baris, lalu menulis batch melalui job. Status **Menunggu** berarti job masih menunggu pemrosesan. Angka **Created** pada impor IHLD menghitung LOP. Tinjau antrean dan riwayat proses saat impor macet. Lihat [impor IHLD](app/Services/Imports/PidImportService.php) dan [impor BOQ](app/Services/Imports/BoqImportService.php).
- `telegram_webhook_events` menyimpan event. Konsumen memakai daftar/detail event melalui `/api/webhook/telegram-events` dan acknowledgement melalui route `ack` atau `ack-bulk`. Pengiriman push opsional memakai job setelah transaksi. Scheduler mengatur pembersihan impor dan pengingat proyek. Lihat [layanan webhook](app/Services/TelegramWebhookEventService.php).

### Rancangan integrasi native mobile

Web Mitra/Teknisi kini dapat dipasang sebagai PWA dan memakai Kamera Live untuk eviden foto. Metadata capture (waktu, GPS, perangkat, `capture_id`) tersimpan di EXIF berkas, belum di kolom database. Eviden dapat diambil tanpa internet dan tetap tersimpan di HP sampai server menerimanya, termasuk setelah app crash. API native untuk login, daftar penugasan, detail, dan unggah eviden Mitra masih tahap rancangan. Route JSON web menggunakan sesi dan mengikuti kontrak internal halaman. Jika integrasi native disepakati, versi `/api/v1` dapat memakai layanan domain yang sama, autentikasi per perangkat, identitas kategori dan LOP, kontrak OpenAPI, dan kunci idempotensi untuk pengulangan upload. Backend menyediakan checklist, aksi yang diizinkan, dan hasil review agar aplikasi mobile bisa menampilkan kondisi server.

## 6. Operasional pengembangan

- Cocokkan versi aplikasi, ledger migrasi, schema fisik, dan indeks setiap lingkungan sebelum perubahan database. Audit lokal terakhir mencatat ketidaksesuaian ledger dan schema. Ikuti pemeriksaan baca saja dan eksekusi berdasarkan path migrasi yang telah diaudit.
- Pastikan worker mendengarkan antrean yang sesuai, scheduler berjalan pada lingkungan yang dituju, dan konfigurasi unggah di aplikasi, PHP, serta web server mendukung batas efektif yang ditampilkan.
- Untuk pengukuran performa, catat role/scope, jumlah query, durasi, dan ukuran respons. Audit terakhir mengukur 28 halaman utama secara lokal. Detail hasil dan kegagalan tes baseline tersedia di handover.

Panduan kerja tersedia di [AGENTS.md](AGENTS.md), [Skill IMPACT](codex-skills/impact/SKILL.md), [Handover IMPACT](HANDOVER_DOMPIS_CONS.md), dan [Audit SOP/Bispro](LAPORAN_AUDIT_SOP_BISPRO_V1_1.md).

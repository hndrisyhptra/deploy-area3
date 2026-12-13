---
name: impact
description: Audit, diagnosis, implementasi, dan verifikasi fitur IMPACT di repository Laravel deploy-area3. Gunakan untuk alur LOP PT3/PT2/UNTSEL, impor IHLD dan BOQ, eviden dan GoLive, Closing dan Word BAUT/LACT, monitoring, performa query, serta integrasi mobile yang terkait IMPACT.
---

# Pengembangan IMPACT

Mulai dari [AGENTS.md](../../AGENTS.md) untuk instruksi repo, [Arsitektur IMPACT](../../ARSITEKTUR_IMPACT.md) untuk model sistem, dan [Handover IMPACT](../../HANDOVER_DOMPIS_CONS.md) untuk perilaku terbaru. Baca bagian yang terkait dengan tugas. Temukan entry point dengan nama route atau teks UI, lalu ikuti middleware, controller, service/model, data, dan efek samping.

## Pilih cara kerja

- **Audit atau konsep.** Identifikasi kategori, role, scope wilayah, status LOP, dan data yang dibaca. Cocokkan SOP dan handover dengan kode. Laporkan temuan serta keputusan yang belum ditetapkan. Tunggu permintaan eksekusi untuk perubahan yang diminta sebagai analisis saja.
- **Bug atau fitur.** Uji melalui route normal sesuai role. Periksa aksi langsung, akses di luar scope, data legacy, dan Project multi-LOP. Pakai aturan yang sama untuk daftar, detail, penghitung, dan tindakan. Untuk API native, dokumentasikan request, respons, dan status error sesuai lingkup pekerjaan. Gunakan identitas kategori + LOP dan aturan domain web yang sama.
- **Performa.** Ambil sampel lokal yang bisa diulang untuk role dan filter yang sama. Telusuri jumlah query, ukuran respons, query per baris, dan biaya materialisasi relasi. Pertahankan scope, pagination, serta hasil hitung. Untuk indeks atau perubahan SQL yang spesifik mesin, periksa rencana query dan schema fisik terlebih dahulu.
- **Impor atau database.** Tentukan apakah masalah berada pada antrean, mapping header, lokasi IHLD, konflik antar kategori, atau skema. Baca ledger dan skema sesuai AGENTS.md. Pertahankan ID dan histori saat membandingkan data atau mengulang impor.

## Titik masuk dan regresi

| Area | Mulai dari | Test relevan |
| --- | --- | --- |
| IHLD, BOQ, Verifikasi Go Deploy | [impor IHLD](../../app/Services/Imports/PidImportService.php), [impor BOQ](../../app/Services/Imports/BoqImportService.php), [workflow Preparation](../../app/Services/Pt3PreparationWorkflow.php) | `Pt3PreparationWorkflowTest`, `BoqImportPerformanceTest` |
| Wilayah, role, assignment | [scope lokasi](../../app/Services/AdminTifAreaScope.php), [aturan assignment](../../app/Services/MitraAssignments.php) | `UserManagementLocationTest`, `Pt3PreparationWorkflowTest`, `ApprovalCenterTest` |
| Survey, Instalasi, Finishing, FI-OGP | [Survey](../../app/Services/SurveyPreparationService.php), [alur eviden Mitra](../../app/Services/Pt3MitraEvidenceFlow.php), [model pengajuan GoLive](../../app/Models/LopGoliveSubmission.php) | `WaspangSurveyWorkflowTest`, `ConstructionApprovalFlowTest`, `LopGoliveSubmissionTest`, `Pt3ExecutionReviewTest` |
| PT2, UNTSEL, SDI | [readiness PT2](../../app/Services/Pt2GoliveReadiness.php), [verifikasi SDI](../../app/Http/Controllers/SdiController.php), [Timeline PT2](../../app/Services/Pt2TimelineService.php) | `SdiGoliveVerificationTest`, `Pt2TimelineServiceTest`, `Pt3PreparationWorkflowTest` |
| Closing dan BAUT/LACT | [workflow Closing](../../app/Services/LopClosingWorkflow.php), [editor PT3](../../app/Services/Pt3ClosingDocumentEditor.php), [layout LACT PT3](../../app/Services/Pt3LactDocumentLayout.php) | `Pt3PreparationWorkflowTest` |
| Monitoring, reporting, Kurva-S, webhook | [Dashboard](../../app/Services/ProjectDashboard.php), [aging](../../app/Services/OperationalMonitoringService.php), [pergerakan](../../app/Services/DeploymentMovementSummaryService.php), [Kurva-S](../../app/Services/LopSCurveService.php), [webhook](../../app/Services/TelegramWebhookEventService.php) | `ApprovalCenterTest`, `DeploymentMovementSummaryServiceTest`, `ReportDeploymentRouteTest`, `LopSCurveServiceTest`, `StaleProjectReminderCommandTest`, `TelegramWebhookEventServiceTest` |

## Pemeriksaan yang sering terlewat

- **Impor.** Satu ID IHLD menghasilkan satu LOP aktif di satu kategori, angka Created menghitung LOP, dan pengulangan impor menjaga identitas serta tanggal mulai Go Deploy.
- **Eviden.** Pisahkan bukti sudah diunggah, keputusan reviewer, dan status akhir LOP. Uji slot tiang dan ODP, hasil review, pelabelan kosong yang dikonfirmasi, serta akses setelah reassign. Gunakan LOP yang dipilih saat mengambil BOQ dan berkas.
- **GoLive dan Closing.** Verifikasi izin sebelum menyimpan Capture UIM/IHLD, generate, unduh, dan Rekon. Uji kesesuaian BAUT dan LACT final, sumber foto LACT, urutan Closing, lock editor, dan penghentian SLA.
- **Laporan.** Cocokkan angka agregat dengan drill-down untuk kategori, role, wilayah, dan tanggal yang sama. Periksa aktor aktivitas dari sumber log.

Jalankan test terkecil yang bermakna lalu perluas sesuai risiko. Pada hasil akhir, catat perilaku yang terverifikasi, dampak database, dan kegagalan baseline secara terpisah. Bila ada perubahan aturan operasional, perbarui handover agar pekerjaan berikutnya memakai konteks yang sama.

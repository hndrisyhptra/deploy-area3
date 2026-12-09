-- Data referensi awal Dompis Cons — dijalankan MariaDB SETELAH 01-schema.sql
-- (docs/dompis_cons.sql), hanya saat volume database masih kosong.
--
-- Kenapa file ini perlu:
--   * Dump skema tidak berisi data, dan migrasi di repo tidak bisa membangun
--     skema dari nol (tabel inti dibuat di luar migrasi).
--   * Tabel `migrations` di dump kosong; tanpa ledger, `php artisan migrate`
--     akan mencoba membuat ulang tabel yang sudah ada.
--
-- 1. Ledger migrasi: HANYA migrasi yang efeknya sudah ada di dump (diuji satu
--    per satu terhadap dump: gagal karena tabel/kolom/index sudah ada).
--    Migrasi lain sengaja dibiarkan pending supaya dijalankan oleh
--    `migrate --force` saat container app start — termasuk seed roles &
--    customer TIF, drop kolom legacy (users.role, projects.status_project, dll.)
--    dan index performa (*_perf_idx). Hasil akhirnya = skema yang diharapkan kode.
-- 2. Data project_stages, kendala_categories, permit_categories — tabelnya
--    sudah ada di dump (jadi migrasi create_*-nya tidak jalan), datanya diambil
--    dari menjalankan migrasi tersebut di DB kosong (struktur identik dgn dump).
--
-- Generated: 2026-12-09

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
START TRANSACTION;

INSERT INTO `migrations` (`migration`, `batch`) VALUES
('0001_01_01_000000_create_users_table',
 1),
('0001_01_01_000001_create_cache_table',
 1),
('0001_01_01_000002_create_jobs_table',
 1),
('2026_05_19_095335_create_evidence_files_table',
 1),
('2026_05_26_090717_create_notifications_table',
 1),
('2026_05_28_061642_add_redirect_url_to_notifications_table',
 1),
('2026_05_29_042238_add_updated_at_to_evidences_table',
 1),
('2026_05_31_091544_create_evidence_revision_histories_table',
 1),
('2026_06_03_092613_add_status_to_users_table',
 1),
('2026_06_06_132000_add_nik_to_users_table',
 1),
('2026_06_06_134646_add_kml_file_to_projects_table',
 1),
('2026_06_10_092337_add_sp_fields_to_lops_table',
 1),
('2026_07_01_000000_create_customers_table',
 1),
('2026_08_25_000000_create_telegram_webhook_events_table',
 1),
('2026_09_04_063000_add_push_tracking_to_telegram_webhook_events_table',
 1),
('2026_09_06_070000_create_roles_table',
 1),
('2026_09_06_070300_create_role_permissions_table',
 1),
('2026_09_08_090000_create_project_stages_table',
 1),
('2026_09_08_090100_create_kendala_categories_table',
 1),
('2026_09_08_090200_create_permit_categories_table',
 1),
('2026_09_08_090400_add_kendala_category_and_photos_to_project_issues_table',
 1),
('2026_09_08_090500_create_lop_measurement_checks_table',
 1),
('2026_09_08_090600_create_lop_stage_histories_table',
 1),
('2026_09_08_090700_create_lop_golive_submissions_table',
 1),
('2026_09_08_090800_create_lop_golive_verifications_table',
 1),
('2026_09_08_091000_create_lop_kronologis_table',
 1),
('2026_09_08_091100_add_persiapan_baru_columns_to_lops_and_project_issues',
 1),
('2026_09_10_120000_consolidate_regular_lop_statuses',
 1),
('2026_09_11_070000_add_multi_file_columns_to_lop_golive_submissions_table',
 1),
('2026_09_22_090000_add_draft_state_to_lop_golive_submissions_table',
 1)
;

INSERT INTO `project_stages` (`id`, `code`, `label`, `phase_group`, `sequence`, `color`, `is_pause_type`, `is_terminal`, `is_active`, `description`, `created_at`, `updated_at`) VALUES (1,'inisiasi','Inisiasi','persiapan',1,'slate',0,0,1,NULL,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `project_stages` (`id`, `code`, `label`, `phase_group`, `sequence`, `color`, `is_pause_type`, `is_terminal`, `is_active`, `description`, `created_at`, `updated_at`) VALUES (2,'survey','Survey','persiapan',2,'slate',0,0,1,NULL,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `project_stages` (`id`, `code`, `label`, `phase_group`, `sequence`, `color`, `is_pause_type`, `is_terminal`, `is_active`, `description`, `created_at`, `updated_at`) VALUES (3,'drm','Proses DRM','persiapan',3,'slate',0,0,1,NULL,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `project_stages` (`id`, `code`, `label`, `phase_group`, `sequence`, `color`, `is_pause_type`, `is_terminal`, `is_active`, `description`, `created_at`, `updated_at`) VALUES (4,'perizinan','Perizinan','persiapan',4,'amber',0,0,1,NULL,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `project_stages` (`id`, `code`, `label`, `phase_group`, `sequence`, `color`, `is_pause_type`, `is_terminal`, `is_active`, `description`, `created_at`, `updated_at`) VALUES (5,'material_delivery','Material Delivery','persiapan',5,'slate',0,0,1,NULL,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `project_stages` (`id`, `code`, `label`, `phase_group`, `sequence`, `color`, `is_pause_type`, `is_terminal`, `is_active`, `description`, `created_at`, `updated_at`) VALUES (6,'persiapan_instalasi','Persiapan Instalasi','persiapan_instalasi',6,'blue',0,0,1,NULL,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `project_stages` (`id`, `code`, `label`, `phase_group`, `sequence`, `color`, `is_pause_type`, `is_terminal`, `is_active`, `description`, `created_at`, `updated_at`) VALUES (7,'instalasi','Instalasi','instalasi',7,'blue',0,0,1,NULL,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `project_stages` (`id`, `code`, `label`, `phase_group`, `sequence`, `color`, `is_pause_type`, `is_terminal`, `is_active`, `description`, `created_at`, `updated_at`) VALUES (8,'pengukuran','Pengukuran','pengukuran',8,'indigo',0,0,1,NULL,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `project_stages` (`id`, `code`, `label`, `phase_group`, `sequence`, `color`, `is_pause_type`, `is_terminal`, `is_active`, `description`, `created_at`, `updated_at`) VALUES (9,'finishing','Finishing','finishing',9,'emerald',0,0,1,NULL,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `project_stages` (`id`, `code`, `label`, `phase_group`, `sequence`, `color`, `is_pause_type`, `is_terminal`, `is_active`, `description`, `created_at`, `updated_at`) VALUES (10,'fi_ogp_golive','FI-OGP Golive','golive',10,'purple',0,0,1,NULL,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `project_stages` (`id`, `code`, `label`, `phase_group`, `sequence`, `color`, `is_pause_type`, `is_terminal`, `is_active`, `description`, `created_at`, `updated_at`) VALUES (11,'golive','Golive','golive',11,'green',0,0,1,NULL,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `project_stages` (`id`, `code`, `label`, `phase_group`, `sequence`, `color`, `is_pause_type`, `is_terminal`, `is_active`, `description`, `created_at`, `updated_at`) VALUES (12,'hold','Hold','pause',NULL,'orange',1,0,1,NULL,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `project_stages` (`id`, `code`, `label`, `phase_group`, `sequence`, `color`, `is_pause_type`, `is_terminal`, `is_active`, `description`, `created_at`, `updated_at`) VALUES (13,'drop','Drop','pause',NULL,'red',0,1,1,NULL,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (1,'SEWA RECURRING',1,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (2,'ODC FULL',2,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (3,'TERCOVER ALPRO EKSISTING',3,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (4,'CLUSTER BELUM SIAP',4,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (5,'MATERIAL',5,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (6,'PERIZINAN',6,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (7,'CORE FEEDER HABIS',7,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (8,'CORE DISTRIBUSI HABIS',8,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (9,'MINI OLT PENUH',9,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (10,'MENUNGGU PEKERJAAN LAIN',10,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (11,'WAITING MINI OLT CSF',11,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (12,'BENCANA ALAM',12,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (13,'PELANGGAN BATAL',13,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (14,'DUPLIKAT ORDER',14,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (15,'DEMAND RENDAH',15,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (16,'NEED REPAIR CORE EXISTING',16,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (17,'REDESIGN >10%',17,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (18,'PENOLAKAN PERIZINAN',18,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (19,'PERMIT SITE',19,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (20,'KENDALA BUDGET',20,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (21,'CRQ / CRA',21,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (22,'READINESS SITE',22,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (23,'COMMCASE',23,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (24,'BUTUH MINI OLT',24,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (25,'KENDALA TANAM TIANG',25,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (26,'OVER CPP',26,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (27,'PROVIDER LAIN/LOKAL',27,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (28,'CROSSING KAI',28,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (29,'KOMPENSASI TINGGI',29,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (30,'NEED INSERT MODUL OLT',30,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (31,'REDAMAN TINGGI',31,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `kendala_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (32,'BELUM ADA PKS DEVELOPER',32,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `permit_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (1,'NO ISSUE',1,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `permit_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (2,'PERIZINAN PU NASIONAL',2,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `permit_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (3,'PERIZINAN PU PROVINSI',3,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `permit_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (4,'PERIZINAN PU KABUPATEN',4,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `permit_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (5,'PERIZINAN PU KOTA',5,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `permit_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (6,'PERIZINAN WARGA/RT/RW',6,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `permit_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (7,'PERIZINAN KOMPLEK/CLUSTER',7,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `permit_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (8,'PERIZINAN KELURAHAN / KECAMATAN',8,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `permit_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (9,'PERIZINAN ADAT SETEMPAT',9,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `permit_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (10,'PERIZINAN GEDUNG/HRB',10,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `permit_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (11,'PERIZINAN PRIVATE AREA/KAWASAN KHUSUS',11,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');
INSERT INTO `permit_categories` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES (12,'PERIZINAN INSTANSI',12,1,'2026-12-09 11:08:02','2026-12-09 11:08:02');

COMMIT;
SET FOREIGN_KEY_CHECKS = 1;

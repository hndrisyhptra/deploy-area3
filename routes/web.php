<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\DesignatorController;
use App\Http\Controllers\WaspangController;
use App\Http\Controllers\UserManagementController;
use App\Http\Controllers\RoleManagementController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\IhldDataController;
use App\Http\Controllers\MasterDataDeletionController;
use App\Http\Controllers\PackageController;
use App\Http\Controllers\DesignatorPriceController;
use App\Http\Controllers\AssignWaspangController;
use App\Http\Controllers\DashboardPmController;
use App\Http\Controllers\TeknisiPt2Controller;
use App\Http\Controllers\AdminPt2Controller;
use App\Http\Controllers\Pt2AssignmentController;
use App\Http\Controllers\Pt3PreparationController;
use App\Http\Controllers\LopClosingController;
use App\Http\Controllers\Pt3ClosingDocumentController;
use App\Http\Controllers\ResultFileController;
use App\Http\Middleware\CheckPt3EvidenceReview;
use App\Http\Controllers\SdiController;
use App\Http\Controllers\ProgramController;
use App\Http\Controllers\SurveyorController;
use App\Http\Controllers\GisCadController;
use App\Http\Controllers\ProjectStageController;
use App\Http\Controllers\KendalaCategoryController;
use App\Http\Controllers\PermitCategoryController;
use App\Http\Controllers\LopSCurveController;
use App\Http\Controllers\ApprovalCenterController;
use App\Http\Controllers\MonitoringAssignController;
use App\Services\MasterDataDeletion;

/*
|--------------------------------------------------------------------------
| ROLE GROUPS (2026-09-08) -- referensi untuk seluruh ->middleware('role:..')
| di bawah. Ditentukan dari (a) guard manual yang SUDAH ADA di controller
| (DashboardController::index(), GisCadController/SurveyorController::
| guardAccess(), UserManagementController::ensureSuperAdminOrOfficer()), dan
| (b) route mana yang benar-benar dipakai tiap sidebar role (grep
| resources/views/{role}/components/sidebar*.blade.php). Rincian per-grup
| ada di komentar masing-masing section. Lihat ANALISA_REFACTOR_PERSIAPAN.md
| bagian K.6 untuk audit lengkapnya -- MOHON DIREVIEW, karena beberapa
| batasan (terutama exclude officer dari Approval Eviden/Master Designator/
| Bulk Import) diturunkan dari sidebar & komentar migration seed_officer_role,
| bukan dari test langsung (saya tidak bisa live-test perubahan ini).
|
| PENTING: route 'dashboard' SENGAJA TIDAK diberi role gate -- ini dipakai
| SEMUA controller Auth (login/register/verify-email/dst) sebagai target
| redirect universal, lalu DashboardController::index() sendiri yang
| meneruskan tiap role ke dashboard rolenya masing-masing. Kalau route ini
| digembok role tertentu, role lain akan 403 tepat setelah login.
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| WELCOME
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return redirect()->route('login');
});

/*
|--------------------------------------------------------------------------
| DASHBOARD (universal, TANPA role gate -- lihat catatan di atas)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->name('dashboard');

    // PWA: cek sesi + token CSRF terbaru untuk antrean eviden offline di HP.
    Route::get('/pwa/session', \App\Http\Controllers\PwaSessionController::class)
        ->name('pwa.session');

    // Push notification (FCM Web Push): perangkat, uji kirim, dan penanda dibuka.
    Route::post('/pwa/push/devices', [\App\Http\Controllers\PushDeviceController::class, 'store'])
        ->middleware('throttle:30,1')->name('pwa.push.devices.store');
    Route::delete('/pwa/push/devices', [\App\Http\Controllers\PushDeviceController::class, 'destroy'])
        ->name('pwa.push.devices.destroy');
    Route::post('/pwa/push/test', [\App\Http\Controllers\PushDeviceController::class, 'test'])
        ->middleware('throttle:6,1')->name('pwa.push.test');
    Route::get('/pwa/push/{message}/open', [\App\Http\Controllers\PushDeviceController::class, 'open'])
        ->whereNumber('message')->name('pwa.push.open');

    // Log pengiriman push (pemantauan reminder SLA & eskalasi L1–L4).
    Route::get('/admin/push-log', [\App\Http\Controllers\PushLogController::class, 'index'])
        ->middleware('role:superadmin,super_tif,admin_tif')->name('admin.push-log');

    // Profile akun sendiri -- tidak berisiko privilege escalation, dibiarkan
    // terbuka untuk semua role yang sudah login.
    Route::get('/profile', [ProfileController::class, 'edit'])
        ->name('profile.edit');

    Route::patch('/profile', [ProfileController::class, 'update'])
        ->name('profile.update');

    Route::delete('/profile', [ProfileController::class, 'destroy'])
        ->name('profile.destroy');

    // Main Monitoring: approval + operational aging/bottleneck. Akses
    // dibatasi untuk role monitoring/manajemen yang ditetapkan pemilik.
    Route::get('/approval-center', [ApprovalCenterController::class, 'index'])
        ->middleware('role:superadmin,admin,tif,officer,super_tif,pm,admin_tif,waspang_tif')
        ->name('approval-center.index');

    Route::get('/monitoring-assign', [MonitoringAssignController::class, 'index'])
        ->middleware('role:superadmin,admin_tif')->name('monitoring-assign.index');

    // Dokumentasi API interaktif (Swagger UI) dan spesifikasi OpenAPI.
    // Dokumentasi dan spesifikasi hanya untuk superadmin.
    Route::view('/api-docs', 'api-docs')->middleware('role:superadmin')->name('api-docs');
    Route::get('/api-docs/openapi.yaml', function () {
        return response(file_get_contents(resource_path('docs/openapi.yaml')), 200, [
            'Content-Type' => 'application/yaml; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    })->middleware('role:superadmin')->name('api-docs.spec');
});

/*
|--------------------------------------------------------------------------
| ADMIN GENERAL (dashboard, project, BOQ, assign waspang/teknisi)
|--------------------------------------------------------------------------
| Role: admin, superadmin, super_tif, officer -- persis sama dengan guard
| yang SUDAH ADA di DashboardController::index() (baris 52 file itu),
| dipakai untuk gerbang dashboard admin & seluruh menu turunannya. Officer
| ikut di sini karena "menu sama seperti Admin" per migration seed_officer_role
| KECUALI 3 hal yang di-exclude secara eksplisit di section terpisah di
| bawah (Approval Eviden, Master Designator, Bulk Import Data).
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:admin,superadmin,super_tif,officer'])->group(function () {

    Route::get('/admin/dashboard/matrix-detail', [DashboardController::class, 'matrixDetail'])
        ->name('admin.dashboard.matrix-detail');

    Route::get('/admin/map-monitoring', [DashboardController::class, 'mapMonitoring'])
        ->name('admin.map.monitoring');

    Route::get('/admin/inbox', [DashboardController::class, 'adminInbox'])
         ->name('admin.inbox');
    Route::get('/admin/inbox/pt2', [\App\Http\Controllers\DashboardController::class, 'adminInboxPt2'])->name('admin.inbox.pt2');

    Route::get('/admin/history', [DashboardController::class, 'adminHistory'])
        ->name('admin.history');

    Route::get('/admin/projects/{id}', [DashboardController::class, 'show'])
        ->name('admin.projects.show');

    /*
    |--------------------------------------------------------------------------
    | REKAP PROGRESS MENU ROLE ADMIN
    |--------------------------------------------------------------------------
    */

    Route::get('/admin/rekap-progress', [DashboardController::class, 'rekapProgress'])->name('admin.rekap_progress');

    /*
    |--------------------------------------------------------------------------
    | PROJECT / LOP & BOQ
    |--------------------------------------------------------------------------
    */

    Route::get('/projects', [ProjectController::class, 'index'])
        ->name('projects.index');

    Route::post('/projects/{project}/upload-kml', [ProjectController::class, 'uploadKml'])
        ->name('projects.upload-kml');

    Route::get('/projects/{project}/view-kml', [ProjectController::class, 'viewKml'])
        ->name('projects.view-kml');

    /*
    |--------------------------------------------------------------------------
    | DETAIL PROJECT
    |--------------------------------------------------------------------------
    */

    Route::get('/projects/{id}', [ProjectController::class, 'show'])
        ->name('projects.show');

    /*
    |--------------------------------------------------------------------------
    | CRUD PROJECT
    |--------------------------------------------------------------------------
    */

    Route::post('/projects/store', [ProjectController::class, 'store'])
        ->name('projects.store');

    Route::put('/projects/update/{id}', [ProjectController::class, 'update'])
        ->name('projects.update');

    Route::delete('/projects/delete/{id}', [ProjectController::class, 'destroy'])
        ->name('projects.destroy');

    /*
    |--------------------------------------------------------------------------
    | ASSIGN WASPANG & REMOVE
    |--------------------------------------------------------------------------
    */

    Route::post('/projects/assign', [ProjectController::class, 'assignWaspang'])
        ->name('projects.assign');

    Route::delete('/projects/assign/remove/{project}', [ProjectController::class, 'removeAssign'])
        ->name('projects.assign.remove');

    //MENU ASSIGN WASPANG
    Route::get('/assign-waspang', [AssignWaspangController::class, 'index'])
        ->name('assign-waspang.index');

    Route::get('/assign-waspang/{id}/history', [AssignWaspangController::class, 'history'])
        ->name('admin.assign-waspang.history');

    /*
    |--------------------------------------------------------------------------
    | EXPORT & IMPORT
    |--------------------------------------------------------------------------
    */

    //Route::get('/projects/export/csv', [ProjectController::class, 'exportCsv'])
        //->name('projects.export.csv');
    Route::post('/projects/import/csv', [ProjectController::class, 'importCsv'])
    ->name('projects.import.csv');

    /*
    |--------------------------------------------------------------------------
    | BOQ
    |--------------------------------------------------------------------------
    */

    Route::post('/boq/store', [ProjectController::class, 'storeBoq'])
        ->name('boq.store');

    Route::post('/projects/boq/store', [ProjectController::class, 'storeBoq'])
        ->name('projects.boq.store');

    Route::get('/projects/boq/designators', [ProjectController::class, 'boqDesignators'])
        ->name('projects.boq.designators');

    Route::get('/admin/projects/{id}/review-boq', [ProjectController::class, 'reviewBoq'])
        ->name('admin.projects.review_boq');

    Route::get('/admin/projects/{project}/review-finishing', [ProjectController::class, 'reviewFinishing'])
        ->name('admin.projects.review.finishing');

    // Route untuk halaman preview daftar berkas yang akan di-download
    Route::get('/admin/projects/{id}/download-preview', [ProjectController::class, 'downloadPreview'])
        ->name('admin.projects.download_preview');

    // Route API eksekusi generate & stream ZIP file
    Route::get('/admin/projects/{id}/download-zip', [ProjectController::class, 'downloadZip'])
        ->name('admin.projects.download_zip');

    Route::get('/admin/projects/{project}/tracking', [DashboardController::class, 'tracking'])
        ->name('admin.projects.tracking');
});

/*
|--------------------------------------------------------------------------
| TIMELINE PROJECT & KURVA-S PT3 -- role: superadmin, admin, tif,
| super_tif, officer, pm. Fitur read-only, terpisah dari route tracking()
| di atas -- sengaja pakai group middleware SENDIRI (bukan nebeng group
| role:admin,superadmin,super_tif,officer di atas) supaya tif & pm
| eksplisit ikut kebagian akses, sesuai daftar role yg diminta user.
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:superadmin,admin,tif,super_tif,officer,pm'])->group(function () {
    Route::get('/admin/projects/{project}/timeline', [DashboardController::class, 'timeline'])
        ->name('admin.projects.timeline');

    Route::get('/lops/{lop}/s-curve', [LopSCurveController::class, 'show'])
        ->name('lops.s-curve');
});

/*
|--------------------------------------------------------------------------
| TIMELINE PROJECT PT 2 -- satu LOP per timeline karena satu PID PT 2 dapat
| memiliki lebih dari satu LOP. Read-only untuk role monitoring/manajemen.
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:admin,superadmin,super_tif,officer,pm,tif'])
    ->get('/pt2/timeline/{lop}', [\App\Http\Controllers\Pt2TimelineController::class, 'show'])
    ->name('pt2.timeline');

/*
|--------------------------------------------------------------------------
| REPORT DEPLOYMENT -- role admin, superadmin, officer, PM, dan TIF.
| Route admin/superadmin/officer memakai DashboardController, sedangkan PM
| dan TIF memakai DashboardPmController. Semua role melihat tab Report,
| Summary, dan Detail per Staging dengan sumber data yang sama.
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:admin,superadmin,officer'])->group(function () {
    Route::get('/admin/report-deployment', [DashboardController::class, 'reportDeployment'])
        ->name('admin.report_deployment');
});

/*
|--------------------------------------------------------------------------
| APPROVAL EVIDEN (role: admin, superadmin, super_tif -- OFFICER DI-EXCLUDE)
|--------------------------------------------------------------------------
| Sesuai migration seed_officer_role.php: "Menu sama seperti Admin KECUALI
| ... Approval Eviden". Dikonfirmasi juga lewat grep sidebar officer -- nol
| link ke admin.evidences.*.
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:admin,superadmin,super_tif,waspang_tif', CheckPt3EvidenceReview::class])->group(function () {

    Route::get('/admin/evidences/approval', [ProjectController::class, 'approvalIndex'])
    ->name('admin.evidences.approval');

    Route::post('/admin/evidences/{id}/approve', [ProjectController::class, 'approveEvidence'])
    ->name('admin.evidences.approve');

    Route::post('/admin/evidences/{id}/reject', [ProjectController::class, 'rejectEvidence'])
    ->name('admin.evidences.reject');

    Route::post('/admin/evidences/bulk-review', [ProjectController::class, 'bulkReviewEvidence'])
    ->name('admin.evidences.bulkReview');

    Route::get('/admin/evidences/review', [ProjectController::class, 'reviewIndex'])
    ->name('admin.evidences.review');

    Route::get('/admin/evidences/review/{project}', [ProjectController::class, 'reviewProject'])
        ->name('admin.evidences.review.project');

    Route::get('/admin/evidences/review/{project}/persiapan', [ProjectController::class, 'reviewPersiapan'])
        ->name('admin.evidences.review.persiapan');

    Route::post('/admin/evidences/{id}/reset', [ProjectController::class, 'resetEvidence'])
    ->name('admin.evidences.reset');

    Route::get('/admin/evidences/review/{project}/instalasi', [ProjectController::class, 'reviewInstalasi'])
    ->name('admin.evidences.review.instalasi');

    Route::get('/admin/evidences/review/{project}/pengukuran', [ProjectController::class, 'reviewPengukuran'])
    ->name('admin.evidences.review.pengukuran');

    Route::get('/admin/evidences/review/{project}/finishing', [ProjectController::class, 'reviewFinishing'])
    ->name('admin.evidences.review.finishing');

    // Section AF: Stage 5 (dulu "belum dikerjakan", lihat catatan di
    // approveEvidence()) -- Admin upload 4 dokumen FI-OGP Golive
    // (capture valins, PDF ABD & Valid4, KML, Mancore) di sini. Upload
    // parsial disimpan sebagai draft. Setelah empat kategori lengkap,
    // Admin melakukan final submit; submission lalu dikunci dan LOP maju
    // ke status_progress 'fi_ogp_golive'.
    Route::get('/admin/evidences/review/{project}/golive', [ProjectController::class, 'reviewGolive'])
    ->name('admin.evidences.review.golive');

    Route::get('/admin/evidences/review/{project}/golive/files/{key}/{index}', [ProjectController::class, 'downloadGoliveDocument'])
        ->whereNumber('index')->name('admin.evidences.golive.file');

    Route::post('/admin/evidences/review/{project}/golive/draft', [ProjectController::class, 'saveGoliveDraft'])
    ->name('admin.evidences.golive.draft');

    Route::post('/admin/evidences/review/{project}/golive/submit', [ProjectController::class, 'submitGoliveDocuments'])
    ->name('admin.evidences.golive.submit');

    // Revisi (permintaan user): hapus 1 file dokumen FI-OGP Golive yg
    // sudah tersimpan (kategori sekarang multi-file).
    Route::post('/admin/evidences/review/{project}/golive/remove', [ProjectController::class, 'removeGoliveDocument'])
    ->name('admin.evidences.golive.remove');

    Route::post('/admin/evidences/bulk-approve', [\App\Http\Controllers\ProjectController::class, 'bulkApprove'])
    ->name('admin.evidences.bulk-approve');
});

/*
|--------------------------------------------------------------------------
| WASPANG MOBILE (role: waspang -- konfirmasi lewat DashboardController::
| index() yang HANYA redirect role 'waspang' ke sini, & nol sidebar role
| lain yang link ke route waspang.*)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:waspang'])->group(function () {

    Route::get('/waspang/dashboard', [WaspangController::class, 'dashboard'])
        ->name('waspang.dashboard');

    Route::get('/waspang/inbox', [WaspangController::class, 'inbox'])
        ->name('waspang.inbox');

    Route::get('/waspang/projects/{id}', [WaspangController::class, 'show'])
        ->name('waspang.projects.show');

    Route::get('/waspang/profile', [WaspangController::class, 'profile'])
        ->name('waspang.profile');

    Route::get('/waspang/notifications', [WaspangController::class, 'notifications'])
        ->name('waspang.notifications');

    /*
    |--------------------------------------------------------------------------
    | WASPANG STAGE UPLOAD
    |--------------------------------------------------------------------------
    */

    Route::get('/waspang/projects/{id}/persiapan', [WaspangController::class, 'persiapan'])
    ->name('waspang.projects.persiapan');

    // Revisi stepper: Step 2 baru "Persiapan Instalasi" (2 kartu Barang
    // Tiba/Perizinan, persis pola halaman Persiapan sebelum refactor 5
    // sub-step) -- sisipan antara Step 1 Persiapan & Step 3 Instalasi.
    Route::get('/waspang/projects/{id}/persiapan-instalasi', [WaspangController::class, 'persiapanInstalasi'])
        ->name('waspang.projects.persiapan-instalasi');

    Route::get('/waspang/projects/{id}/instalasi', [WaspangController::class, 'instalasi'])
        ->name('waspang.projects.instalasi');

    Route::get('/waspang/projects/{id}/pengukuran', [WaspangController::class, 'pengukuran'])
        ->name('waspang.projects.pengukuran');

    Route::get('/waspang/projects/{id}/finishing', [WaspangController::class, 'finishing'])
        ->name('waspang.projects.finishing');

    Route::get('/waspang/projects/{id}/review-final', [WaspangController::class, 'reviewFinal'])
        ->name('waspang.projects.review_final');

    // Route untuk Replace Eviden (Update)
    Route::post('/waspang/evidence/{id}/replace', [\App\Http\Controllers\WaspangController::class, 'replace'])
        ->name('waspang.evidence.replace')->middleware(['evidence.queue', 'live.camera']);

    /*
    |--------------------------------------------------------------------------
    | UPLOAD EVIDENCE
    |--------------------------------------------------------------------------
    */

    Route::post('/waspang/projects/{id}/evidence/upload', [WaspangController::class, 'uploadEvidence'])
    ->name('waspang.evidence.upload')->middleware(['evidence.queue', 'live.camera']);

    Route::post('/waspang/projects/{project}/finishing/pelabelan', [WaspangController::class, 'storeLabelingSelection'])
        ->name('waspang.projects.labeling.store')->middleware(['evidence.queue', 'live.camera']);

    Route::delete('/waspang/evidence/{id}/delete', [WaspangController::class, 'deleteEvidence'])
    ->name('waspang.evidence.delete');

    Route::get('/waspang/ready-ut', [WaspangController::class, 'readyUt'])
    ->name('waspang.ready-ut');

    Route::delete('/waspang/notifications/clear', [WaspangController::class, 'clearNotifications'])
    ->name('waspang.notifications.clear');

    Route::delete('/waspang/notifications/{id}', [WaspangController::class, 'deleteNotification'])
        ->name('waspang.notifications.delete');

    Route::post('/waspang/projects/{project}/issues', [WaspangController::class, 'storeIssue'])
            ->name('waspang.projects.issues.store')->middleware(['evidence.queue', 'live.camera']);

    Route::post('/waspang/projects/{project}/issues/resume', [WaspangController::class, 'resumeIssue'])
            ->name('waspang.projects.issues.resume')->middleware(['evidence.queue', 'live.camera']);

    // Stage 4: toggle "Tidak Ada" (N/A) per item pengukuran (gate nyata
    // lop_measurement_checks -- lihat Project::progressSummary()).
    Route::post('/waspang/projects/{project}/measurement-check/{itemKey}', [WaspangController::class, 'toggleMeasurementCheck'])
            ->name('waspang.measurement-check.toggle');

    /*
    |--------------------------------------------------------------------------
    | STAGE 4d -- SUB-STEP PERSIAPAN BARU (Survey/Perizinan/Material
    | Delivery) & tombol universal Kronologi. Lihat
    | ANALISA_REFACTOR_PERSIAPAN.md bag. Q.2.
    |--------------------------------------------------------------------------
    */

    // Survey: konfirmasi/desain peta, draf volume, dan finalisasi BOQ.
    Route::post('/waspang/projects/{project}/survey/redesign', [WaspangController::class, 'startSurveyRedesign'])
        ->name('waspang.survey.redesign');

    Route::post('/waspang/projects/{project}/survey/map/confirm', [WaspangController::class, 'confirmSurveyMap'])
        ->name('waspang.survey.map.confirm');

    Route::post('/waspang/projects/{project}/survey/boq/draft', [WaspangController::class, 'saveSurveyBoqDraft'])
        ->name('waspang.survey.boq.draft');

    Route::post('/waspang/projects/{project}/survey/boq/additional', [WaspangController::class, 'addSurveyBoqItem'])
        ->name('waspang.survey.boq.additional.store');

    Route::delete('/waspang/projects/{project}/survey/boq/additional/{boq}', [WaspangController::class, 'deleteSurveyBoqItem'])
        ->name('waspang.survey.boq.additional.delete');

    Route::post('/waspang/projects/{project}/survey/finish', [WaspangController::class, 'finishSurvey'])
        ->name('waspang.survey.finish');

    // Stage 4e: upload bukti persetujuan Redesign (deviasi nominal >10%)
    Route::post('/waspang/projects/{project}/survey/redesign-approval', [WaspangController::class, 'uploadSurveyRedesignApproval'])
        ->name('waspang.survey.redesign-approval.store');

    // Re Survey: buka ronde BOQ Survey baru, histori ronde lama tetap tersimpan
    Route::post('/waspang/projects/{project}/survey/re-survey', [WaspangController::class, 'startReSurvey'])
        ->name('waspang.survey.re-survey.start');

    // Perizinan
    Route::post('/waspang/projects/{project}/perizinan/category', [WaspangController::class, 'updatePerizinanCategory'])
        ->name('waspang.perizinan.category');

    // Stage 4f: "Add Perizinan" -- kategori + kronologi + eviden opsional, bisa berkali-kali
    Route::post('/waspang/projects/{project}/perizinan/add', [WaspangController::class, 'addPerizinan'])
        ->name('waspang.perizinan.add');

    Route::post('/waspang/projects/{project}/perizinan/selesai', [WaspangController::class, 'togglePerizinanSelesai'])
        ->name('waspang.perizinan.selesai');

    // Material Delivery
    Route::post('/waspang/projects/{project}/material-delivery/finish', [WaspangController::class, 'finishMaterialDelivery'])
        ->name('waspang.material-delivery.finish')->middleware(['evidence.queue', 'live.camera']);

    // Tombol final "Lanjut ke Persiapan Instalasi / Step 2 Instalasi" --
    // muncul setelah semua 5 sub-step Persiapan beres.
    Route::post('/waspang/projects/{project}/persiapan-instalasi/finish', [WaspangController::class, 'finishPersiapanInstalasi'])
        ->name('waspang.persiapan-instalasi.finish');

    // Kronologi universal (semua step)
    Route::post('/waspang/projects/{project}/kronologi', [WaspangController::class, 'storeKronologi'])
        ->name('waspang.kronologi.store')->middleware(['evidence.queue', 'live.camera']);
});

/*
|--------------------------------------------------------------------------
| MASTER DESIGNATOR / PACKAGE / PRICE (role: admin, superadmin, super_tif --
| OFFICER DI-EXCLUDE, sesuai migration seed_officer_role "... KECUALI Master
| Designator ..." + nol link di sidebar officer)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:admin,superadmin,super_tif'])->group(function () {

    Route::get('/designators', [DesignatorController::class, 'index'])
        ->name('designators.index');

    Route::post('/designators/store', [DesignatorController::class, 'store'])
        ->name('designators.store');

    Route::put('/designators/update/{id}', [DesignatorController::class, 'update'])
        ->name('designators.update');

    Route::delete('/designators/delete/{id}', [DesignatorController::class, 'destroy'])
        ->name('designators.destroy');

    Route::post('/designators/import', [DesignatorController::class, 'import'])
        ->name('designators.import');

    Route::patch('/designators/{id}/toggle-finishing', [DesignatorController::class, 'toggleFinishing'])
        ->name('designators.toggle-finishing');

    Route::get('/packages', [PackageController::class, 'index'])
        ->name('packages.index');

    Route::post('/packages', [PackageController::class, 'store'])
        ->name('packages.store');

    Route::put('/packages/update/{id}', [PackageController::class, 'update'])
        ->name('packages.update');

    Route::delete('/packages/{id}', [PackageController::class, 'destroy'])
        ->name('packages.destroy');

    Route::post('/packages/import', [PackageController::class, 'import'])
        ->name('packages.import');

    Route::get('/designator-prices', [DesignatorPriceController::class, 'index'])
        ->name('designator-prices.index');

    Route::post('/designator-prices', [DesignatorPriceController::class, 'store'])
        ->name('designator-prices.store');

    Route::put('/designator-prices/update/{id}', [DesignatorPriceController::class, 'update'])
        ->name('designator-prices.update');

    Route::delete('/designator-prices/{id}', [DesignatorPriceController::class, 'destroy'])
        ->name('designator-prices.destroy');

    Route::post('/designator-prices/import', [DesignatorPriceController::class, 'import'])
        ->name('designator-prices.import');

    Route::get('/designator-prices/template', [DesignatorPriceController::class, 'downloadTemplate'])
        ->name('designator-prices.template');
});

/*
|--------------------------------------------------------------------------
| MASTER TAHAPAN, KENDALA & PERIZINAN (Stage 3 refactor flow 11-tahap)
| -- role: superadmin SAJA (dikonfirmasi pemilik project 2026-09-08: menu
| ini khusus superadmin, admin/super_tif/officer TIDAK perlu akses).
| Awalnya sempat disatukan ke grup Master Designator (admin,superadmin,
| super_tif), lalu dipisah ke grup sendiri setelah dikonfirmasi lebih
| sempit dari itu.
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:superadmin'])->group(function () {

    Route::get('/admin/project-stages', [ProjectStageController::class, 'index'])
        ->name('admin.project-stages.index');

    Route::post('/admin/project-stages', [ProjectStageController::class, 'store'])
        ->name('admin.project-stages.store');

    Route::put('/admin/project-stages/{id}', [ProjectStageController::class, 'update'])
        ->name('admin.project-stages.update');

    Route::patch('/admin/project-stages/{id}/toggle-active', [ProjectStageController::class, 'toggleActive'])
        ->name('admin.project-stages.toggle-active');

    Route::delete('/admin/project-stages/{id}', [ProjectStageController::class, 'destroy'])
        ->name('admin.project-stages.destroy');

    Route::get('/admin/kendala-categories', [KendalaCategoryController::class, 'index'])
        ->name('admin.kendala-categories.index');

    Route::post('/admin/kendala-categories', [KendalaCategoryController::class, 'store'])
        ->name('admin.kendala-categories.store');

    Route::put('/admin/kendala-categories/{id}', [KendalaCategoryController::class, 'update'])
        ->name('admin.kendala-categories.update');

    Route::patch('/admin/kendala-categories/{id}/toggle-active', [KendalaCategoryController::class, 'toggleActive'])
        ->name('admin.kendala-categories.toggle-active');

    Route::delete('/admin/kendala-categories/{id}', [KendalaCategoryController::class, 'destroy'])
        ->name('admin.kendala-categories.destroy');

    Route::get('/admin/permit-categories', [PermitCategoryController::class, 'index'])
        ->name('admin.permit-categories.index');

    Route::post('/admin/permit-categories', [PermitCategoryController::class, 'store'])
        ->name('admin.permit-categories.store');

    Route::put('/admin/permit-categories/{id}', [PermitCategoryController::class, 'update'])
        ->name('admin.permit-categories.update');

    Route::patch('/admin/permit-categories/{id}/toggle-active', [PermitCategoryController::class, 'toggleActive'])
        ->name('admin.permit-categories.toggle-active');

    Route::delete('/admin/permit-categories/{id}', [PermitCategoryController::class, 'destroy'])
        ->name('admin.permit-categories.destroy');
});

/*
|--------------------------------------------------------------------------
| USER MANAGEMENT (role: superadmin, officer -- PERSIS sama dengan guard
| yang SUDAH ADA di UserManagementController::ensureSuperAdminOrOfficer())
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:superadmin,officer'])->group(function () {
    Route::get('/admin/users', [UserManagementController::class, 'index'])
        ->name('admin.users.index');

    Route::post('/admin/users', [UserManagementController::class, 'store'])
        ->name('admin.users.store');

    Route::put('/admin/users/{id}', [UserManagementController::class, 'update'])
        ->name('admin.users.update');

    Route::delete('/admin/users/{id}', [UserManagementController::class, 'destroy'])
        ->name('admin.users.destroy');

    Route::post('/admin/users/{user}/activate', [App\Http\Controllers\UserManagementController::class, 'activate'])->name('admin.users.activate');

    // Uji kirim push notification ke perangkat user (hasil tercatat di Log Push).
    Route::post('/admin/users/{id}/push-test', [UserManagementController::class, 'sendTestPush'])
        ->whereNumber('id')->middleware('throttle:10,1')->name('admin.users.push-test');

    Route::post('/users/import', [UserManagementController::class, 'importCsv'])
        ->name('admin.users.import');
});

// Reset password ke default (= username) & hapus permanen -- keduanya
// superadmin-only (dijaga lagi di controller lewat ensureSuperAdmin()).
Route::middleware(['auth', 'role:superadmin'])->group(function () {
    Route::post('/admin/users/{id}/reset-password', [UserManagementController::class, 'resetPassword'])
        ->name('admin.users.reset-password');

    Route::delete('/admin/users/{id}/force-delete', [UserManagementController::class, 'forceDelete'])
        ->name('admin.users.force-delete');
});

Route::middleware(['auth', 'role:superadmin'])->prefix('admin/users/roles')->name('admin.users.roles.')
    ->controller(RoleManagementController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/{role}', 'update')->whereNumber('role')->name('update');
        Route::delete('/{role}', 'destroy')->whereNumber('role')->name('destroy');
    });

/*
|--------------------------------------------------------------------------
| IMPORT PID & BOQ (role: admin, superadmin, super_tif -- OFFICER
| DI-EXCLUDE, sesuai migration seed_officer_role "... KECUALI ... Bulk
| Import Data ...")
|--------------------------------------------------------------------------
*/
Route::prefix('admin/import')
    ->middleware(['auth', 'role:admin,superadmin,super_tif'])
    ->group(function () {

    Route::get('/admin/import/lop', [ImportController::class, 'lopIndex'])
        ->name('admin.import.lop');

    Route::post('/admin/import/lop', [ImportController::class, 'importLop'])
        ->name('admin.import.lop.upload');

    Route::get('/admin/import/lop/mapping', [ImportController::class, 'mappingIndex'])
        ->name('admin.import.lop.mapping');

    Route::post('/admin/import/lop/mapping/{id}', [ImportController::class, 'saveMapping'])
        ->name('admin.import.lop.mapping.save');

    Route::post('/admin/import/lop/mapping/{id}/reset', [ImportController::class, 'resetMapping'])
        ->name('admin.import.lop.mapping.reset');

});

Route::prefix('admin/import')
    ->middleware(['auth', 'role:admin,superadmin,super_tif,admin_tif'])
    ->group(function () {
    Route::get('/pid', [ImportController::class, 'pidIndex'])
        ->name('admin.import.pid');

    Route::post('/pid', [ImportController::class, 'importPid'])
        ->name('admin.import.pid.upload');

    Route::get('/admin/import/pid/template', [ImportController::class, 'downloadPidTemplate'])
        ->name('admin.import.pid.template');

    // Polling status & download error report import PID (dipindah ke sini,
    // lihat catatan di bagian bawah file -- sebelumnya route ini ada DUA
    // KALI: sekali di sini via prefix admin/import (dengan auth), sekali
    // lagi di luar semua group TANPA middleware apapun. Duplikat GET/POST
    // '/admin/import/pid' & '/admin/import/boq' yang benar-benar identik
    // sudah dihapus (dead code, ke-shadow oleh yang di sini); 4 route unik
    // yang cuma ada di versi tanpa-auth itu (status/{uuid} & errors
    // download) DIPINDAH ke sini supaya ikut ter-autentikasi+ter-role-gate.
    Route::get('/admin/import/pid/status/{uuid}', [ImportController::class, 'importPidStatus'])
        ->name('admin.import.pid.status');

    Route::get('/admin/import/pid/errors/{uuid}/download', [ImportController::class, 'downloadPidImportErrors'])
        ->name('admin.import.pid.errors.download');
    Route::get('/admin/import/boq', [ImportController::class, 'boqIndex'])
        ->name('admin.import.boq');

    Route::post('/admin/import/boq/upload', [ImportController::class, 'importBoq'])
        ->name('admin.import.boq.upload');

    Route::post('/admin/import/boq', [ImportController::class, 'importBoq'])
        ->name('admin.import.boq.upload.alt');

    Route::get('/admin/import/boq/status/{uuid}', [ImportController::class, 'importBoqStatus'])
        ->name('admin.import.boq.status');

    Route::get('/admin/import/boq/errors/{uuid}/download', [ImportController::class, 'downloadBoqImportErrors'])
        ->name('admin.import.boq.errors.download');

    Route::get('/admin/import/boq/template', [ImportController::class, 'downloadBoqTemplate'])
        ->name('admin.import.boq.template');
});

/*
|--------------------------------------------------------------------------
| DATA PID & DATA BOQ (role: admin, superadmin, super_tif, officer --
| FIX 2026-09-08: sebelumnya digabung 1 role-gate dengan Bulk Import Data
| di atas (admin,superadmin,super_tif TANPA officer), tapi ternyata sidebar
| officer sendiri MEMANG me-link ke admin.data-pid/admin.data-boq (di bawah
| label "Master Data") -- beda dari admin.import.pid/admin.import.boq (form
| upload) yang memang di-exclude untuk officer per migration
| seed_officer_role. Dipisah jadi role-gate sendiri di sini supaya officer
| bisa lihat data yang sudah diimport tanpa perlu akses ke upload/bulk
| import-nya.
|--------------------------------------------------------------------------
*/
Route::prefix('admin/import')
    ->middleware(['auth', 'role:admin,superadmin,super_tif,officer'])
    ->group(function () {

    Route::get('/admin/data-pid', [IhldDataController::class, 'legacy'])
        ->name('admin.data-pid');

    Route::get('/admin/data-pid/export', [ImportController::class, 'exportPid'])
        ->name('admin.data-pid.export');
});

Route::prefix('admin/data-ihld')
    ->middleware(['auth', 'role:admin,superadmin,super_tif,officer,admin_tif'])
    ->group(function () {
        Route::get('/', [IhldDataController::class, 'index'])->name('admin.data-ihld');
        Route::get('/{category}/{lop}', [IhldDataController::class, 'show'])
            ->whereIn('category', ['pt3', 'pt2', 'pt2_untsel'])->whereNumber('lop')->name('admin.data-ihld.show');
    });

Route::get('/admin/data-ihld/export', [IhldDataController::class, 'export'])
    ->middleware(['auth', 'role:admin,superadmin,super_tif,officer'])->name('admin.data-ihld.export');

Route::prefix('admin/import')
    ->middleware(['auth', 'role:admin,superadmin,super_tif,officer,admin_tif'])
    ->group(function () {
    Route::get('/admin/data-boq', [ImportController::class, 'dataBoq'])
        ->name('admin.data-boq');

    Route::get('/admin/data-boq/export', [ImportController::class, 'exportBoq'])
        ->name('admin.data-boq.export');

    Route::post('/admin/data-boq/items', [ImportController::class, 'addDataBoqItem'])
        ->name('admin.data-boq.items.store');
});

Route::middleware(['auth', 'role:'.implode(',', MasterDataDeletion::ROLES)])->group(function () {
    Route::delete('/admin/data-ihld/{category}/{lop}', [MasterDataDeletionController::class, 'destroyIhld'])
        ->whereIn('category', ['pt3', 'pt2', 'pt2_untsel'])->whereNumber('lop')->name('admin.data-ihld.destroy');
    Route::delete('/admin/import/admin/data-boq/{lop}/{item?}', [MasterDataDeletionController::class, 'destroyBoq'])
        ->whereNumber(['lop', 'item'])->name('admin.data-boq.destroy');
    Route::delete('/projects/boq/{id}', [MasterDataDeletionController::class, 'destroyLegacyBoq'])
        ->whereNumber('id')->name('projects.boq.destroy');
});

Route::prefix('pt3/preparation')->name('pt3.preparation.')->middleware('auth')->group(function () {
    Route::middleware('role:admin_tif,waspang_tif,superadmin')->group(function () {
        Route::get('/', [Pt3PreparationController::class, 'index'])->name('index');
        Route::get('/lop/{lop}', [Pt3PreparationController::class, 'show'])->whereNumber('lop')->name('show');
        Route::get('/lop/{lop}/documents/{document}', [Pt3PreparationController::class, 'download'])
            ->whereNumber(['lop', 'document'])->name('download');
    });

    Route::middleware('role:admin_tif,superadmin')->group(function () {
        Route::get('/osp', [Pt3PreparationController::class, 'index'])->name('osp');
        Route::get('/import', [Pt3PreparationController::class, 'importIndex'])->name('import.index');
        Route::get('/import/template', [Pt3PreparationController::class, 'template'])->name('template');
        Route::post('/import', [ImportController::class, 'importPid'])->name('import');
        Route::get('/import/{uuid}', [ImportController::class, 'importPidStatus'])->name('import.status');
        Route::get('/import/{uuid}/errors', [ImportController::class, 'downloadPidImportErrors'])->name('import.errors');
        Route::get('/lop/{lop}/kml/upload', [Pt3PreparationController::class, 'kmlForm'])->whereNumber('lop')->name('kml-form');
        Route::post('/lop/{lop}/kml', [Pt3PreparationController::class, 'uploadKml'])->whereNumber('lop')->name('kml');
        Route::delete('/lop/{lop}/kml', [Pt3PreparationController::class, 'removeKml'])->whereNumber('lop')->name('kml.destroy');
        Route::post('/lop/{lop}/documents', [Pt3PreparationController::class, 'upload'])->whereNumber('lop')->name('upload');
        Route::post('/lop/{lop}/submit', [Pt3PreparationController::class, 'submit'])->whereNumber('lop')->name('submit');
    });

    Route::middleware('role:waspang_tif')->group(function () {
        Route::get('/lop/{lop}/kml', [Pt3PreparationController::class, 'viewKml'])->whereNumber('lop')->name('view-kml');
        Route::get('/lop/{lop}/timeline', [Pt3PreparationController::class, 'timeline'])->whereNumber('lop')->name('timeline');
        Route::get('/lop/{lop}/boq', [Pt3PreparationController::class, 'boq'])->whereNumber('lop')->name('boq');
        Route::get('/lop/{lop}/action/{action}', [Pt3PreparationController::class, 'actionForm'])
            ->whereNumber('lop')->whereIn('action', ['review', 'assign', 'reassign'])->name('action-form');
        Route::post('/lop/{lop}/review', [Pt3PreparationController::class, 'review'])->whereNumber('lop')->name('review');
        Route::post('/lop/{lop}/assign', [Pt3PreparationController::class, 'assign'])->whereNumber('lop')->name('assign');
        Route::patch('/lop/{lop}/assign', [Pt3PreparationController::class, 'reassign'])->whereNumber('lop')->name('reassign');
        Route::delete('/lop/{lop}/assign', [Pt3PreparationController::class, 'resetAssignment'])->whereNumber('lop')->name('reset-assign');
    });
});

Route::post('/waspang-tif/pt2/lop/{lop}/assign', [Pt2AssignmentController::class, 'assignMitra'])
    ->middleware(['auth', 'role:waspang_tif'])->whereNumber('lop')->name('waspang-tif.pt2.assign');
Route::get('/waspang-tif/pt2/lop/{lop}/assign', [Pt2AssignmentController::class, 'assignForm'])
    ->middleware(['auth', 'role:waspang_tif'])->whereNumber('lop')->name('waspang-tif.pt2.assign-form');
Route::patch('/waspang-tif/pt2/lop/{lop}/assign', [Pt2AssignmentController::class, 'reassignMitra'])
    ->middleware(['auth', 'role:waspang_tif'])->whereNumber('lop')->name('waspang-tif.pt2.reassign');
Route::delete('/waspang-tif/pt2/lop/{lop}/assign', [Pt2AssignmentController::class, 'resetMitra'])
    ->middleware(['auth', 'role:waspang_tif'])->whereNumber('lop')->name('waspang-tif.pt2.reset-assign');
Route::middleware(['auth', 'role:waspang_tif'])->prefix('waspang-tif/pt2/lop/{lop}')->name('waspang-tif.pt2.')->group(function () {
    Route::get('/timeline', [Pt2AssignmentController::class, 'timeline'])->whereNumber('lop')->name('timeline');
    Route::get('/boq', [Pt2AssignmentController::class, 'boq'])->whereNumber('lop')->name('boq');
});

Route::middleware('auth')->prefix('closing')->name('closing.')->group(function () {
    Route::middleware('role:admin_tif')->group(function () {
        Route::get('/requests', [LopClosingController::class, 'index'])->name('admin.index');
        Route::post('/{type}/{lop}/approve', [LopClosingController::class, 'approve'])
            ->whereIn('type', ['pt3', 'pt2'])->whereNumber('lop')->name('admin.approve');
    });
    Route::middleware('role:waspang_tif')->group(function () {
        Route::get('/checklist', [LopClosingController::class, 'index'])->name('waspang.index');
        Route::post('/{type}/{lop}/verify/{step}', [LopClosingController::class, 'verify'])
            ->whereIn('type', ['pt3', 'pt2'])->whereNumber('lop')
            ->whereIn('step', array_keys(\App\Models\LopClosing::VERIFICATIONS))->name('waspang.verify');
    });
    Route::prefix('pt3/{lop}/word')->where(['lop' => '[0-9]+'])->name('pt3.word.')->group(function () {
        Route::middleware('role:waspang_tif')->group(function () {
            Route::get('/photos', [Pt3ClosingDocumentController::class, 'evidence'])->name('evidence');
            Route::get('/{kind}', [Pt3ClosingDocumentController::class, 'edit'])->whereIn('kind', ['baut', 'lact'])->name('edit');
            Route::post('/{kind}', [Pt3ClosingDocumentController::class, 'save'])->whereIn('kind', ['baut', 'lact'])->name('save');
            Route::get('/{kind}/photos/{photo}', [Pt3ClosingDocumentController::class, 'photo'])
                ->whereIn('kind', ['baut', 'lact'])->whereUuid('photo')->name('photo');
        });
        Route::get('/{kind}/download', [Pt3ClosingDocumentController::class, 'download'])
            ->middleware('role:waspang_tif,admin_tif')->whereIn('kind', ['baut', 'lact'])->name('download');
    });
    Route::post('/{type}/{lop}/request', [LopClosingController::class, 'submit'])->middleware('role:waspang,teknisi')
        ->whereIn('type', ['pt3', 'pt2'])->whereNumber('lop')->name('mitra.submit');
    Route::middleware('role:admin_tif,waspang_tif,waspang,teknisi')->group(function () {
        Route::get('/{type}/{lop}', [LopClosingController::class, 'show'])
            ->whereIn('type', ['pt3', 'pt2'])->whereNumber('lop')->name('show');
        Route::get('/{type}/{lop}/documents/{step}', [LopClosingController::class, 'download'])
            ->whereIn('type', ['pt3', 'pt2'])->whereNumber('lop')
            ->whereIn('step', array_keys(\App\Models\LopClosing::STEPS))->name('download');
    });
});

Route::middleware(['auth', 'role:admin_tif,waspang_tif'])->prefix('result-files')->name('result-files.')
    ->where(['kind' => 'baut|lact', 'category' => 'pt3|pt2|pt2_untsel', 'document' => '[0-9]+'])
    ->group(function () {
        Route::get('/{kind}', [ResultFileController::class, 'index'])->name('index');
        Route::get('/{kind}/{category}/{document}', [ResultFileController::class, 'show'])->name('show');
        Route::get('/{kind}/{category}/{document}/file', [ResultFileController::class, 'file'])->name('file');
    });

/*
|--------------------------------------------------------------------------
| DOWNLOAD SEMUA LOP (permintaan user 2026-09-17) -- menu BARU khusus role
| superadmin (bukan admin/super_tif/officer -- lihat AskUserQuestion:
| "Tetap buat fitur baru khusus" utk superadmin, terpisah dari halaman
| Data PID yang sudah ada). Halaman-nya cuma 2 tombol download, endpoint
| filenya reuse ImportController::exportPid() lewat route
| admin.data-pid.export yang SUDAH ADA (di grup role:admin,superadmin,
| super_tif,officer di atas, jadi tetap bisa dipanggil dari sini).
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:superadmin'])->group(function () {
    Route::get('/admin/download-lop', [ImportController::class, 'downloadLopPage'])
        ->name('admin.download-lop');
});

/*
|--------------------------------------------------------------------------
| DASHBOARD PM (role: pm, tif -- DashboardController::index() HANYA
| redirect kedua role ini ke sini; role admin-ish dapat dashboard admin yang
| BEDA. "TIF memakai menu & dashboard yang sama persis dengan PM" per
| komentar asli DashboardController & ProgramController.)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:pm,tif'])->prefix('pm')->name('pm.')->group(function () {

    // 1. Dashboard PM (Ini route yang memicu error saat login tadi)
    Route::get('/dashboard', [DashboardPmController::class, 'index'])->name('dashboard');

    // 1b. Endpoint JSON untuk modal "klik angka pada tabel matrix" Dashboard PM
    Route::get('/dashboard/matrix-detail', [DashboardPmController::class, 'matrixDetail'])->name('dashboard.matrix-detail');

    // 2. Rekap Progress LOP
    Route::get('/rekap-progress', [DashboardPmController::class, 'rekap'])->name('rekap.progress');

    // ---------------------------------------------------------
    //
    // MAP MONITORING CLUSTER PM
    // ---------------------------------------------------------
    // Route Fitur Peta
    Route::get('/map-monitoring', [DashboardPmController::class, 'map'])->name('map.monitoring');
    Route::get('/api/map-data', [DashboardPmController::class, 'mapData'])->name('api.map.data');

    Route::get('/kinerja-waspang', function() {
        return 'Halaman Kinerja Waspang (Under Construction)';
    })->name('kinerja.waspang');

    Route::get('/assign-waspang', function() {
        return 'Halaman Assign Waspang (Under Construction)';
    })->name('assign.waspang');

    // Route untuk Rekap Progress PM (Menggunakan parameter query ?program=...)
    Route::get('/rekap-progress', [DashboardPmController::class, 'rekapProgress'])->name('rekap_progress');

    Route::get('/waspang-performance', [App\Http\Controllers\DashboardPmController::class, 'waspangPerformance'])
        ->name('waspang.performance');
});

/*
|--------------------------------------------------------------------------
| REPORT DEPLOYMENT -- akses lengkap untuk role PM dan TIF.
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:pm,tif'])->prefix('pm')->name('pm.')->group(function () {
    Route::get('/report-deployment', [DashboardPmController::class, 'reportDeployment'])
        ->name('report_deployment');
});

/*
|--------------------------------------------------------------------------
| ROLE TEKNISI (PT2)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:teknisi,waspang', \App\Http\Middleware\CheckPt2FieldAssignment::class])
    ->prefix('teknisi/pt2')->name('teknisi.pt2.')->group(function () {

    // Dashboard & Inbox
    Route::get('/dashboard', [\App\Http\Controllers\TeknisiPt2Controller::class, 'index'])->name('index');
    Route::get('/inbox', [\App\Http\Controllers\TeknisiPt2Controller::class, 'inbox'])->name('inbox');

    // Step 1: Survey & Pilih Mode
    Route::get('/survey/{lop_id}', [\App\Http\Controllers\TeknisiPt2Controller::class, 'step1'])->name('step1');
    Route::post('/survey/{lop_id}', [\App\Http\Controllers\TeknisiPt2Controller::class, 'storeStep1'])->name('storeStep1');
    Route::get('/survey/{lop_id}/eviden', [\App\Http\Controllers\TeknisiPt2Controller::class, 'step1Eviden'])->name('step1Eviden');
    Route::post('/survey/{lop_id}/eviden', [\App\Http\Controllers\TeknisiPt2Controller::class, 'storeStep1Eviden'])->name('storeStep1Eviden')->middleware(['evidence.queue', 'live.camera']);

    // ==========================================
    // MANAJEMEN EVIDEN (HAPUS & REPLACE)
    // ==========================================
    Route::delete('/eviden/{id}', [\App\Http\Controllers\TeknisiPt2Controller::class, 'deleteEvidence'])->name('deleteEvidence');
    Route::post('/eviden/{id}/replace', [\App\Http\Controllers\TeknisiPt2Controller::class, 'replaceEvidence'])->name('replaceEvidence')->middleware(['evidence.queue', 'live.camera']);

    // Step 2: Eviden Progress Instalasi
    Route::get('/survey/{lop_id}/step2', [\App\Http\Controllers\TeknisiPt2Controller::class, 'step2Eviden'])->name('step2Eviden');
    Route::post('/survey/{lop_id}/step2', [\App\Http\Controllers\TeknisiPt2Controller::class, 'storeStep2Eviden'])->name('storeStep2Eviden')->middleware(['evidence.queue', 'live.camera']);

    // Step 3: Eviden Finishing (Redaman ODP)
    Route::get('/survey/{lop_id}/step3', [\App\Http\Controllers\TeknisiPt2Controller::class, 'step3Eviden'])->name('step3Eviden');
    Route::post('/survey/{lop_id}/step3', [\App\Http\Controllers\TeknisiPt2Controller::class, 'storeStep3Eviden'])->name('storeStep3Eviden')->middleware(['evidence.queue', 'live.camera']);

    // Step 4: Dismantle Material
    Route::get('/survey/{lop_id}/step4', [\App\Http\Controllers\TeknisiPt2Controller::class, 'step4Eviden'])->name('step4Eviden');
    Route::post('/survey/{lop_id}/step4', [\App\Http\Controllers\TeknisiPt2Controller::class, 'storeStep4Eviden'])->name('storeStep4Eviden')->middleware(['evidence.queue', 'live.camera']);

    // Step 5: Mancore & Submit Approval
    Route::get('/survey/{lop_id}/step5', [\App\Http\Controllers\TeknisiPt2Controller::class, 'step5'])->name('step5');
    Route::post('/survey/{lop_id}/step5', [\App\Http\Controllers\TeknisiPt2Controller::class, 'storeStep5'])->name('storeStep5');
});

// PROFILE TEKNISI
Route::middleware(['auth', 'role:teknisi,waspang'])->group(function () {
    Route::get('/teknisi/profil', function () {
        return view('teknisi.profile');
    })->name('teknisi.profil');
});

/*
|--------------------------------------------------------------------------
| ROUTE KHUSUS APPROVAL PT2 OLEH ADMIN (role: admin, superadmin, super_tif,
| officer -- dikonfirmasi lewat grep sidebar: admin.pt2.* dilink dari
| sidebar admin, officer, DAN super_tif -- beda dengan Approval Eviden PT3
| yang officer-nya di-exclude)
|--------------------------------------------------------------------------
*/
Route::prefix('admin/pt2')->name('admin.pt2.')->middleware(['auth', 'role:admin,superadmin,super_tif,officer'])->group(function () {

    // List & Detail Review
    Route::get('/approval', [\App\Http\Controllers\AdminPt2Controller::class, 'approvalList'])->name('approval');
    Route::get('/review/{id}', [\App\Http\Controllers\AdminPt2Controller::class, 'review'])->name('review');

    // Review per Step
    Route::get('/{id}/instalasi', [\App\Http\Controllers\AdminPt2Controller::class, 'reviewInstalasi'])->name('instalasi');
    Route::get('/{id}/redaman', [\App\Http\Controllers\AdminPt2Controller::class, 'reviewRedaman'])->name('redaman');
    Route::get('/{id}/dismantle', [\App\Http\Controllers\AdminPt2Controller::class, 'reviewDismantle'])->name('dismantle');
    Route::get('/{id}/mancore', [\App\Http\Controllers\AdminPt2Controller::class, 'reviewMancore'])->name('mancore');

    // BAUT (Berita Acara Uji Terima) - generate dokumen per LOP
    Route::get('/baut', [\App\Http\Controllers\BautController::class, 'index'])->name('baut.index');
    Route::get('/baut/{bautId}', [\App\Http\Controllers\BautController::class, 'show'])->name('baut.show');
    Route::get('/baut/{bautId}/download', [\App\Http\Controllers\BautController::class, 'download'])->name('baut.download');

    // LACT (Laporan Commissioning Test) - generate dokumen per LOP, lanjutan
    // dari BAUT (baru bisa digenerate setelah BAUT LOP ybs berstatus final)
    Route::get('/lact', [\App\Http\Controllers\LactController::class, 'index'])->name('lact.index');
    Route::get('/lact/{lactId}', [\App\Http\Controllers\LactController::class, 'show'])->name('lact.show');
    Route::get('/lact/{lactId}/download', [\App\Http\Controllers\LactController::class, 'download'])->name('lact.download');

    // Aksi Form Survey
    Route::post('/survey/{id}/approve', [\App\Http\Controllers\AdminPt2Controller::class, 'approveSurvey'])->name('survey.approve');
    Route::post('/survey/{id}/reject', [\App\Http\Controllers\AdminPt2Controller::class, 'rejectSurvey'])->name('survey.reject');
    Route::post('/survey/{id}/reset', [\App\Http\Controllers\AdminPt2Controller::class, 'resetSurvey'])->name('survey.reset');

    // Aksi Form Eviden PT2
    Route::post('/eviden/{id}/approve', [\App\Http\Controllers\AdminPt2Controller::class, 'approveEvidencePt2'])->name('evidence.approve');
    Route::post('/eviden/{id}/reject', [\App\Http\Controllers\AdminPt2Controller::class, 'rejectEvidencePt2'])->name('evidence.reject');
    Route::post('/eviden/{id}/reset', [\App\Http\Controllers\AdminPt2Controller::class, 'resetEvidencePt2'])->name('evidence.reset');
    Route::post('/eviden/bulk-approve', [\App\Http\Controllers\AdminPt2Controller::class, 'bulkApprovePt2'])->name('evidence.bulk-approve');

    // Aksi Kirim ke SDI
    Route::post('/{id}/send-to-sdi', [\App\Http\Controllers\AdminPt2Controller::class, 'sendToSdi'])->name('sendToSdi');
});

Route::prefix('admin/pt2')->name('admin.pt2.')
    ->middleware(['auth', 'role:admin,superadmin,super_tif,officer,waspang_tif'])->where(['id' => '[0-9]+'])->group(function () {
        Route::get('/{id}/baut', [\App\Http\Controllers\BautController::class, 'editor'])->name('baut.editor');
        Route::post('/{id}/baut/draft', [\App\Http\Controllers\BautController::class, 'saveDraft'])->name('baut.saveDraft');
        Route::post('/{id}/baut/generate', [\App\Http\Controllers\BautController::class, 'generate'])->name('baut.generate');
        Route::get('/{id}/lact', [\App\Http\Controllers\LactController::class, 'editor'])->name('lact.editor');
        Route::post('/{id}/lact/draft', [\App\Http\Controllers\LactController::class, 'saveDraft'])->name('lact.saveDraft');
        Route::post('/{id}/lact/generate', [\App\Http\Controllers\LactController::class, 'generate'])->name('lact.generate');
    });

/*
|--------------------------------------------------------------------------
| ROLE SDI
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:admin_mitra'])->prefix('admin-mitra')->name('admin-mitra.')->group(function () {
    Route::get('/dashboard', [\App\Http\Controllers\AdminMitraGoliveController::class, 'dashboard'])->name('dashboard');
    Route::prefix('fi-ogp')->name('golive.')->group(function () {
        Route::get('/', [\App\Http\Controllers\AdminMitraGoliveController::class, 'index'])->name('index');
        Route::get('/{lop}', [\App\Http\Controllers\AdminMitraGoliveController::class, 'show'])->whereNumber('lop')->name('show');
        Route::post('/{lop}', [\App\Http\Controllers\AdminMitraGoliveController::class, 'upload'])->whereNumber('lop')->name('upload');
        Route::get('/{lop}/files/{key}/{index}', [\App\Http\Controllers\AdminMitraGoliveController::class, 'download'])
            ->whereNumber(['lop', 'index'])->name('download');
        Route::delete('/{lop}/files/{key}/{index}', [\App\Http\Controllers\AdminMitraGoliveController::class, 'remove'])
            ->whereNumber(['lop', 'index'])->name('remove');
    });
});

Route::middleware(['auth', 'role:sdi'])->prefix('sdi')->name('sdi.')->group(function () {
    Route::get('/dashboard', [\App\Http\Controllers\SdiController::class, 'index'])->name('index');

    // Revisi (permintaan user): menu "Dashboard" baru -- matrix
    // breakdown Region/Branch (Total LOP, Blm Golive, Golive,
    // Persentase) utk PT 2 & PT 3/Reguler, DUA tabel terpisah. Nama
    // route 'sdi.matrix.*' (bukan 'sdi.dashboard.*') supaya tidak
    // bentrok dgn route '/dashboard' di atas (itu nama route-nya
    // 'sdi.index', bukan 'sdi.dashboard.index', tapi URL-nya SUDAH
    // pakai path /dashboard -- jadi menu baru ini pakai path lain).
    Route::get('/matrix-golive', [\App\Http\Controllers\SdiDashboardController::class, 'index'])->name('matrix.index');
    Route::get('/matrix-golive/lops', [\App\Http\Controllers\SdiDashboardController::class, 'lops'])->name('matrix.lops');

    // Route untuk mengeksekusi go-live per LOP PT 2
    Route::post('/golive/{id}', [\App\Http\Controllers\SdiController::class, 'submitGolive'])->name('golive.store');

    // Section AF: verifikasi Golive utk LOP REGULER (model Lop, BUKAN
    // Pt2Lop) -- terpisah dari alur PT2 di atas. SdiGoliveController baru,
    // list LOP yg sudah 'fi_ogp_golive' (submission Admin lengkap),
    // lalu SDI upload Capture UIM dan IHLD untuk menyelesaikan GoLive.
    Route::get('/golive', [\App\Http\Controllers\SdiGoliveController::class, 'index'])->name('golive.index');
    Route::get('/golive/{id}', [\App\Http\Controllers\SdiGoliveController::class, 'show'])->name('golive.show');
    Route::get('/golive/{id}/files/{key}/{index}', [\App\Http\Controllers\SdiGoliveController::class, 'downloadDocument'])
        ->whereNumber(['id', 'index'])->name('golive.file');
    Route::post('/golive/{id}/verify', [\App\Http\Controllers\SdiGoliveController::class, 'verify'])->name('golive.verify');
});

// FIX (2026-09-08): route ini sebelumnya TIDAK berada di dalam group manapun
// -- benar-benar tanpa 'auth' sama sekali. Sekarang digembok auth+role:sdi
// (sama seperti prefix sdi.* di atas, konsisten dengan aksi golive lainnya).
Route::middleware(['auth', 'role:sdi'])->group(function () {
    Route::post('/sdi/pt2/golive/{lop_id}', [App\Http\Controllers\SdiController::class, 'submitGolive'])->name('sdi.eksekusi.golive');
});

/*
|--------------------------------------------------------------------------
| ROLE SDI SURVEYOR - Survey Lapangan (Tagging Tiang, Catuan & Rute Kabel)
|--------------------------------------------------------------------------
| Role: sdi_surveyor, admin, sdi, waspang, superadmin, super_tif, officer --
| PERSIS sama dengan SurveyorController::ALLOWED_ROLES (guard yang sudah ada
| di controller; 'officer' ditambahkan 2026-09-08 setelah ditemukan sidebar
| officer link ke admin.site-surveys.index tapi constant-nya belum diupdate
| saat role officer dibuat). pm/tif/teknisi TIDAK termasuk (konsisten dgn
| guard existing & nol link di sidebar mereka).
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:sdi_surveyor,admin,sdi,waspang,superadmin,super_tif,officer'])->prefix('surveyor')->name('surveyor.')->group(function () {
    Route::get('/', [SurveyorController::class, 'index'])->name('index');
    Route::get('/create', [SurveyorController::class, 'create'])->name('create');
    Route::get('/profile', [SurveyorController::class, 'profile'])->name('profile');
    Route::post('/', [SurveyorController::class, 'store'])->name('store');
    Route::get('/{id}', [SurveyorController::class, 'show'])->name('show');
    Route::delete('/{id}', [SurveyorController::class, 'destroy'])->name('destroy');
    Route::post('/{id}/complete', [SurveyorController::class, 'complete'])->name('complete');
    Route::get('/{id}/kml', [SurveyorController::class, 'downloadKml'])->name('kml');
    Route::post('/{id}/ending-site', [SurveyorController::class, 'setEndingSite'])->name('ending-site.store');

    Route::post('/{id}/points', [SurveyorController::class, 'storePoint'])->name('points.store');
    Route::put('/points/{pointId}', [SurveyorController::class, 'updatePoint'])->name('points.update');
    Route::delete('/points/{pointId}', [SurveyorController::class, 'destroyPoint'])->name('points.destroy');

    Route::post('/{id}/routes', [SurveyorController::class, 'storeRoute'])->name('routes.store');
    Route::put('/routes/{routeId}', [SurveyorController::class, 'updateRoute'])->name('routes.update');
    Route::delete('/routes/{routeId}', [SurveyorController::class, 'destroyRoute'])->name('routes.destroy');
});

/*
|--------------------------------------------------------------------------
| GIS TO CAD GENERATOR - KML/KMZ atau Data Survey Lapangan -> DXF AutoCAD
|--------------------------------------------------------------------------
| Role: sama persis dengan surveyor.* di atas -- GisCadController::
| ALLOWED_ROLES (guard yang sudah ada) identik dengan SurveyorController.
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:sdi_surveyor,admin,sdi,waspang,superadmin,super_tif,officer'])->prefix('gis-cad')->name('gis-cad.')->group(function () {
    Route::get('/', [GisCadController::class, 'index'])->name('index');
    Route::get('/create', [GisCadController::class, 'create'])->name('create');

    Route::post('/upload', [GisCadController::class, 'storeUpload'])->name('upload');
    Route::post('/from-survey/{surveyId}', [GisCadController::class, 'storeFromSurvey'])->name('from-survey');

    Route::get('/{uuid}/review', [GisCadController::class, 'review'])->name('review');
    Route::post('/{uuid}/review', [GisCadController::class, 'updateReview'])->name('review.update');
    Route::post('/{uuid}/confirm', [GisCadController::class, 'confirm'])->name('confirm');

    Route::get('/{uuid}', [GisCadController::class, 'show'])->name('show');
    Route::get('/{uuid}/status', [GisCadController::class, 'status'])->name('status');
    Route::get('/{uuid}/download/dxf', [GisCadController::class, 'downloadDxf'])->name('download.dxf');
    Route::get('/{uuid}/download/bom', [GisCadController::class, 'downloadBom'])->name('download.bom');
    Route::delete('/{uuid}', [GisCadController::class, 'destroy'])->name('destroy');
});

/*
|--------------------------------------------------------------------------
| HASIL SURVEY LAPANGAN - TAMPILAN ADMIN / SDI (DESKTOP)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:sdi_surveyor,admin,sdi,waspang,superadmin,super_tif,officer'])->prefix('admin/site-surveys')->name('admin.site-surveys.')->group(function () {
    Route::get('/', [SurveyorController::class, 'adminIndex'])->name('index');
    Route::get('/{id}', [SurveyorController::class, 'adminShow'])->name('show');
});

/*
|--------------------------------------------------------------------------
| GIS TO CAD GENERATOR - TAMPILAN ADMIN (DESKTOP)
|--------------------------------------------------------------------------
| Route & controller SAMA PERSIS dengan grup 'gis-cad.*' di atas (mobile) -
| lihat GisCadController::isAdminContext()/viewName()/routeName(). Yang beda
| cuma prefix URL & nama route, supaya admin dapat tampilan desktop sendiri.
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:sdi_surveyor,admin,sdi,waspang,superadmin,super_tif,officer'])->prefix('admin/gis-cad')->name('admin.gis-cad.')->group(function () {
    Route::get('/', [GisCadController::class, 'index'])->name('index');
    Route::get('/create', [GisCadController::class, 'create'])->name('create');

    Route::post('/upload', [GisCadController::class, 'storeUpload'])->name('upload');
    Route::post('/from-survey/{surveyId}', [GisCadController::class, 'storeFromSurvey'])->name('from-survey');

    Route::get('/{uuid}/review', [GisCadController::class, 'review'])->name('review');
    Route::post('/{uuid}/review', [GisCadController::class, 'updateReview'])->name('review.update');
    Route::post('/{uuid}/confirm', [GisCadController::class, 'confirm'])->name('confirm');

    Route::get('/{uuid}', [GisCadController::class, 'show'])->name('show');
    Route::get('/{uuid}/status', [GisCadController::class, 'status'])->name('status');
    Route::get('/{uuid}/download/dxf', [GisCadController::class, 'downloadDxf'])->name('download.dxf');
    Route::get('/{uuid}/download/bom', [GisCadController::class, 'downloadBom'])->name('download.bom');
    Route::delete('/{uuid}', [GisCadController::class, 'destroy'])->name('destroy');
});

/*
|--------------------------------------------------------------------------
| ROUTE PT2 YANG SEBELUMNYA BENAR-BENAR TANPA MIDDLEWARE (FIX 2026-09-08)
|--------------------------------------------------------------------------
| Sebelumnya route-route ini berada di luar SEMUA group -- tidak ada 'auth'
| sama sekali, siapapun (bahkan yang belum login) bisa mengaksesnya kalau
| tahu URL-nya. Sekarang digembok sama seperti admin.pt2.* (role: admin,
| superadmin, super_tif, officer). URI, nama route, dan controller/method
| TIDAK diubah sama sekali -- cuma dibungkus middleware.
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:admin,superadmin,super_tif,officer'])->group(function () {
    // Route Upload PID & BOQ Khusus PT 2 (Arahkan ke fungsi yang sama di controller)
    Route::post('/import/pt2/upload-pid', [App\Http\Controllers\ImportController::class, 'importPid'])->name('admin.import.pt2.upload');
    Route::post('/import/pt2/upload-boq', [App\Http\Controllers\ImportController::class, 'importBoq'])->name('admin.import.pt2.upload-boq');

    // ROUTE KHUSUS ASSIGNMENT PT 2
    Route::post('/pt2-assignments/assign', [Pt2AssignmentController::class, 'assignTeknisi'])->name('admin.pt2.assign');
    Route::delete('/pt2-assignments/{pt2_lop_id}/remove', [Pt2AssignmentController::class, 'removeAssign'])->name('admin.pt2.remove_assign');

    // Route Menu Program PT 2
    Route::get('/pt2', [AdminPt2Controller::class, 'index'])->name('admin.pt2.index');
    Route::get('/pt2/tracking/{lop_id}', [\App\Http\Controllers\AdminPt2Controller::class, 'tracking'])->name('admin.pt2.tracking');
    Route::delete('/pt2/destroy-lop/{lop_id}', [\App\Http\Controllers\AdminPt2Controller::class, 'destroyLop'])->name('admin.pt2.destroyLop');

    // Route Assignment PT 2
    Route::post('/pt2/assignments/store', [Pt2AssignmentController::class, 'assignTeknisi'])->name('admin.pt2.assign.store');
    Route::delete('/pt2/assignments/remove/{pt2_lop_id}', [Pt2AssignmentController::class, 'removeAssign'])->name('admin.pt2.assign.remove');
});

/*
|--------------------------------------------------------------------------
| RUTE PROGRAM KHUSUS (Kecuali PT 2)
|--------------------------------------------------------------------------
| Role: pm, tif, admin, superadmin, super_tif, officer -- dikonfirmasi lewat
| grep sidebar: program.* dilink dari sidebar pm, admin, officer, DAN
| super_tif. Exclude project Konstruksi Eksternal untuk role super_tif/tif
| SUDAH dijaga sendiri di ProgramController (baris 171 & 357), jadi tidak
| perlu diduplikasi di middleware ini.
|
| FIX (2026-09-08): group ini sebelumnya TIDAK punya 'auth' SAMA SEKALI --
| artinya seluruh halaman & export program (OSP/Node B/HEM/OLO/Konstruksi
| Eksternal) bisa diakses publik tanpa login. Sekarang digembok auth+role.
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:pm,tif,admin,superadmin,super_tif,officer,admin_tif'])->prefix('program')->name('program.')->group(function () {
    Route::get('/pt3', [ProgramController::class, 'pt3'])->name('pt3');
    Route::get('/pt2', [ProgramController::class, 'pt2'])->name('pt2');
    Route::get('/pt2-untsel', [ProgramController::class, 'pt2Untsel'])->name('pt2-untsel');
});

Route::middleware(['auth', 'role:pm,tif,admin,superadmin,super_tif,officer'])->prefix('program')->name('program.')->group(function () {
    Route::get('/osp', [ProgramController::class, 'osp'])->name('osp');
    Route::get('/node-b', [ProgramController::class, 'nodeb'])->name('nodeb');
    Route::get('/hem', [ProgramController::class, 'hem'])->name('hem');
    Route::get('/olo', [ProgramController::class, 'olo'])->name('olo');
    Route::get('/konstruksi-eksternal', [ProgramController::class, 'konstruk'])->name('konstruk');

    // Download Data LOP per program (menu Project ID role TIF/PM) -- mengikuti
    // filter yang aktif (search/region/branch/status_progress), atau seluruh
    // data kalau tidak ada filter aktif. Lihat ProgramController::exportProgramLop().
    Route::get('/osp/export', [ProgramController::class, 'exportOsp'])->name('osp.export');
    Route::get('/pt3/export', [ProgramController::class, 'exportPt3'])->name('pt3.export');
    Route::get('/node-b/export', [ProgramController::class, 'exportNodeb'])->name('nodeb.export');
    Route::get('/hem/export', [ProgramController::class, 'exportHem'])->name('hem.export');
    Route::get('/olo/export', [ProgramController::class, 'exportOlo'])->name('olo.export');
    Route::get('/konstruksi-eksternal/export', [ProgramController::class, 'exportKonstruk'])->name('konstruk.export');

    Route::get('/pt2/export', [ProgramController::class, 'exportPt2'])->name('pt2.export');
    Route::get('/pt2-untsel/export', [ProgramController::class, 'exportPt2'])->name('pt2-untsel.export');

    // Menu BARU "Download Semua LOP" (permintaan user 2026-09-17) -- 2
    // tombol "Download PT 3" & "Download PT 2" utk role superadmin & tif/pm
    // (ditaruh di Dashboard PM/TIF, lihat pm/dashboard.blade.php), download
    // SELURUH LOP lintas program/region (bukan per-program spt export di
    // atas). SENGAJA reuse ImportController::exportPid() (endpoint yang
    // SAMA dipakai tombol "Download Excel" di halaman Data PID milik admin,
    // permintaan user: "sesuaikan dengan button download di Data PID") --
    // BUKAN diduplikasi, supaya format file & datanya identik 1 sumber
    // kebenaran. Query ?type=regular (PT3, exclude Konstruksi Eksternal
    // utk tif, lihat ImportController::exportPid()) / ?type=pt2.
    Route::get('/download-lop', [ImportController::class, 'exportPid'])->name('download-lop');
});

require __DIR__.'/auth.php';

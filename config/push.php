<?php

/*
|--------------------------------------------------------------------------
| Push notification IMPACT (Firebase Cloud Messaging, Web Push PWA)
|--------------------------------------------------------------------------
|
| Semua notifikasi (tugas, reminder SLA, eskalasi L1–L4) selalu dicatat di
| push_messages + push_deliveries dan dapat dipantau di halaman Log Push.
| Selama PUSH_ENABLED=false pesan tetap tercatat dengan status "disabled"
| (dry-run), tanpa dikirim ke Firebase.
|
| Acuan bispro: docs/mobile/Bispro Konstruksi Deployment FBB.pptx
| (slide 4, 7, 11, 25, 27). Angka anggaran hari masih "usulan" di deck;
| ubah di sini bila pemilik proses menetapkan angka final.
*/

return [

    'enabled' => (bool) env('PUSH_ENABLED', false),

    // Role yang WAJIB mengizinkan notifikasi: selama izin belum diberikan,
    // layar dikunci dengan permintaan izin (di iPhone: install ke Layar Utama
    // dulu). Hanya berlaku saat push aktif. Kosongkan untuk mematikan.
    'required_roles' => array_values(array_filter(array_map('trim', explode(',', (string) env(
        'PUSH_REQUIRED_ROLES',
        'waspang,teknisi,waspang_tif,tif,super_tif,admin_tif,sdi',
    ))))),

    'firebase' => [
        'project_id' => env('FIREBASE_PROJECT_ID'),
        // Nilai web (publik, aman tampil di browser).
        'api_key' => env('FIREBASE_API_KEY'),
        'messaging_sender_id' => env('FIREBASE_MESSAGING_SENDER_ID'),
        'app_id' => env('FIREBASE_APP_ID'),
        'vapid_public_key' => env('FIREBASE_VAPID_PUBLIC_KEY'),
        // Kredensial server (RAHASIA): path file JSON service account, atau
        // isi JSON yang di-base64 (praktis untuk docker env_file).
        'credentials_path' => env('FIREBASE_CREDENTIALS'),
        'credentials_base64' => env('FIREBASE_CREDENTIALS_BASE64'),
    ],

    // Antrean job pengiriman (harus didengar worker; lihat docker-compose.yml).
    'queue' => env('PUSH_QUEUE', 'default'),

    // TTL pesan di server FCM bila HP sedang offline (detik).
    'ttl_seconds' => 86400,

    // Log push disimpan sekian hari (model:prune).
    'retention_days' => 180,

    /*
    |--------------------------------------------------------------------------
    | Reminder SLA (command push:sla-reminders, harian)
    |--------------------------------------------------------------------------
    |
    | Jam SLA dihitung hari kalender sejak Go Deploy (H+0) sampai Go Live.
    | PT3: pt3_preparations.go_deploy_started_at. PT2/UNTSEL: assignment
    | pertama (fallback: tanggal LOP dibuat) karena belum ada tanggal Go
    | Deploy PT2 di Dompis.
    */
    'sla' => [
        'run_at' => env('PUSH_SLA_RUN_AT', '07:00'),

        // Rule 4 (carry over): LOP dengan Go Deploy sebelum tanggal ini tidak
        // dihitung SLA dan tidak diberi reminder.
        'counted_from' => env('PUSH_SLA_COUNTED_FROM', '2026-12-01'),

        // Region IHLD yang dihitung PT3 Non-Jawa (45/65 hari).
        'non_java_regions' => ['BALNUS'],

        // Batas Stage 1 / Stage 2 (hari sejak Go Deploy) — slide 4.
        'stage_limits' => [
            'pt3_jawa' => [35, 55],
            'pt3_non_jawa' => [45, 65],
            'pt2' => [6, 12],
        ],

        // Durasi tiap tahap (hari) — slide 11. Timer alert L1 tiap tahap
        // berjalan sejak LOP MASUK tahap tersebut (lop_stage_histories untuk
        // PT3), bukan sejak Go Deploy: bila Inisiasi selesai dalam 1 hari,
        // timer MoS langsung mulai saat itu. Penjumlahannya = tenggat
        // kumulatif slide 11 (H3/H5, H8/H12, H28/H38, H32/H42, H34/H44).
        // PT2 mengikuti slide 7 & 20 (H0, H1, H3, H4, H5).
        // Batas keseluruhan (stage_limits) tetap dipakai L3/L4.
        'stage_durations' => [
            'pt3_jawa' => ['inisiasi' => 3, 'mos' => 5, 'instalasi' => 20, 'finish_install' => 4, 'golive' => 2],
            'pt3_non_jawa' => ['inisiasi' => 5, 'mos' => 7, 'instalasi' => 26, 'finish_install' => 4, 'golive' => 2],
            'pt2' => ['inisiasi' => 0, 'mos' => 1, 'instalasi' => 2, 'finish_install' => 1, 'golive' => 1],
        ],

        // Alert tahap: H-3, H-1, H (hari ke tenggat) dan >H (lewat).
        'alert_days_before' => [3, 1, 0],
        // Saat lewat tenggat (>H), alert "TERLAMBAT" diulang setiap N hari
        // sampai tahap selesai.
        'overdue_repeat_days' => 1,

        // Eskalasi (slide 25 & 27).
        'escalation' => [
            // L2 TIF District: LOP tidak bergerak / tahap lewat sekian hari.
            'l2_idle_days' => 3,
            'l2_overdue_days' => 3,
            // L3 TIF Region: umur >= 60% batas Stage 1 dan belum Finishing.
            'l3_stage1_ratio' => 0.6,
            // L4 TIF Area: umur >= 80% batas Stage 1, lewat Stage 1, lewat Stage 2.
            'l4_stage1_ratio' => 0.8,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Penerima per level eskalasi
    |--------------------------------------------------------------------------
    |
    | Dompis belum punya role "TIF District/Region/Area". Default di bawah
    | memetakan level ke role yang ada; penerima disaring dengan cakupan
    | wilayah akun (AdminTifAreaScope), jadi user ber-scope Branch hanya
    | menerima LOP di Branch-nya. Ubah bila pemilik proses menetapkan lain.
    |
    | L1 selalu = Mitra/Teknisi yang di-assign + Admin yang meng-assign.
    */
    'levels' => [
        'L2' => ['label' => 'TIF District', 'roles' => ['waspang_tif']],
        'L3' => ['label' => 'TIF Region', 'roles' => ['tif']],
        'L4' => ['label' => 'TIF Area', 'roles' => ['super_tif', 'admin_tif']],
    ],

    // Penerima tambahan untuk alert tahap GoLive (SDI = Accountable, slide 12).
    'golive_extra_roles' => ['sdi'],
];

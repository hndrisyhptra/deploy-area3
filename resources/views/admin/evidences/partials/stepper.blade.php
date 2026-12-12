@if(auth()->user()?->role === 'waspang_tif')
    @include('admin.evidences.go-deploy.stepper')
@else
@php
    // Section AP: ditambahkan step "Persiapan" (baru) di depan supaya
    // stepper Approval Konstruksi selaras dgn stepper Waspang terbaru
    // (Persiapan / Persiapan Instalasi / Instalasi / Pengukuran / Finishing
    // / FI-OGP Golive / Golive -- 7 step). Step 1 "Persiapan" di sini
    // adalah RINGKASAN 4 sub-step (inisiasi/survey/perizinan/material_delivery,
    // sequence 1-5) -- detail & approval eviden (Perizinan/BA KP/Material
    // Delivery) ada di halaman tersendiri (review-persiapan.blade.php, route
    // admin.evidences.review.persiapan). Step 2 "Persiapan Instalasi" adalah
    // step lama yg SEBELUMNYA salah dilabeli "Persiapan" (isinya eviden
    // Barang Tiba & Perizinan, sequence 6) -- kontennya TIDAK berubah,
    // hanya label & nomor urut yg digeser.
    //
    // Section AG: user minta stepper Admin disederhanakan jadi 2 warna
    // murni -- HIJAU kalau sudah di-approve Admin, KUNING kalau belum
    // (apapun alasannya: belum diupload sama sekali, sudah diupload tapi
    // belum di-review, atau sedang dilihat/current step). Sebelumnya ada
    // state ke-3 (biru = "sedang dibuka tapi belum di-approve") yang bikin
    // langkah yang belum disetujui TIDAK selalu kuning -- itu yang diubah
    // di sini. Highlight "sedang dibuka" sekarang cuma berupa ring
    // (border), bukan lagi warna isian lingkaran.
    $route = Route::currentRouteName();
    $isStep1 = $route === 'admin.evidences.review.persiapan';
    $isStep2 = $route === 'admin.evidences.review.project';
    $isStep3 = $route === 'admin.evidences.review.instalasi';
    $isStep4 = $route === 'admin.evidences.review.pengukuran';
    $isStep5 = $route === 'admin.evidences.review.finishing';
    $isStep6 = $route === 'admin.evidences.review.golive';

    $summary = $project->progressSummary();

    // Hijau = sudah DISETUJUI admin (approval-gated, sama seperti definisi
    // di progressSummary()). Kuning = SEMUA state selain itu.
    // Step 1 (Persiapan, ringkasan 4 sub-step) -- "Done" murni dari posisi
    // sequence LOP (sudah lewat sequence 5 = sudah di Persiapan Instalasi
    // atau lebih), sama pola dgn Step 6/7 (FI-OGP/Golive) di bawah.
    $seq = $summary['effectiveStageSequence'] ?? null;
    $step1Done = $seq !== null && $seq > 5;
    $step2Done = $summary['persiapanDone'] ?? false;
    $step3Done = $summary['instalasiDone'] ?? false;
    $step4Done = $summary['pengukuranDone'] ?? false;
    $step5Done = $summary['finishingDone'] ?? false;

    // Step 7 (Golive) BUKAN eviden per-item seperti step 2-5 -- "Done"
    // dibaca dari posisi sequence LOP saat ini (effectiveStageSequence,
    // hold/drop-safe), konsisten dgn tracking.blade.php.
    //
    // Step 6 baru dianggap selesai setelah empat dokumen di-final-submit.
    // Draft lengkap masih kuning karena belum dikunci/dikirim ke SDI.
    $step6Done = (bool) ($project->lop?->goliveSubmission?->isSubmitted());
    $step7Done = (bool) ($project->lop?->is_golive) || ($seq !== null && $seq >= 11);

    $projectId = $project->id_project;
    $steps = [
        ['Persiapan', route('admin.evidences.review.persiapan', $projectId), $step1Done, $isStep1],
        ['Persiapan Instalasi', route('admin.evidences.review.project', $projectId), $step2Done, $isStep2],
        ['Instalasi', route('admin.evidences.review.instalasi', $projectId), $step3Done, $isStep3],
        ['Ukur', route('admin.evidences.review.pengukuran', $projectId), $step4Done, $isStep4],
        ['Finish', route('admin.evidences.review.finishing', $projectId), $step5Done, $isStep5],
        ['FI-OGP', route('admin.evidences.review.golive', $projectId), $step6Done, $isStep6],
        ['Golive', route('admin.evidences.review.golive', $projectId), $step7Done, false],
    ];
@endphp

<div class="bg-white dark:bg-gray-900 rounded-lg border border-gray-200 dark:border-gray-800 p-5 shadow-sm">

    {{-- PROJECT INFO & TOMBOL KEMBALI --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="min-w-0 flex-1">
            <h1 class="text-lg font-black text-gray-900 dark:text-white truncate tracking-tight">
                {{ $project->project_name }}
            </h1>
            <p class="text-xs font-medium text-gray-500 mt-1 flex items-center gap-2 flex-wrap">
                <span class="px-2 py-0.5 bg-gray-100 dark:bg-gray-800 rounded-md text-gray-700 dark:text-gray-300">{{ $project->lop?->branch }}</span>
                <span class="px-2 py-0.5 bg-gray-100 dark:bg-gray-800 rounded-md text-gray-700 dark:text-gray-300">{{ $project->lop?->sto }}</span>
                <span>Waspang: <strong class="text-gray-700 dark:text-gray-300">{{ optional($project->assignment)->waspang->name ?? '-' }}</strong></span>
            </p>
        </div>
        <a href="{{ route('admin.evidences.approval') }}" class="h-10 px-4 rounded-xl bg-gray-50 hover:bg-gray-100 dark:bg-gray-800 dark:hover:bg-gray-700 border border-gray-200 dark:border-gray-700 inline-flex items-center justify-center text-xs font-bold text-gray-700 dark:text-gray-300 transition shrink-0">
            ← Kembali ke Inbox
        </a>
    </div>

    @include('admin.evidences.partials.step-links', ['stepperLabel' => 'Tahapan Approval Konstruksi'])
</div>
@endif

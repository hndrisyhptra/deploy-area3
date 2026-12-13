@extends('layouts.sdi')

@section('content')
<div class="container mx-auto px-4 py-6 max-w-2xl">

    @php
        // Revisi (permintaan user): tiap kategori dokumen sekarang boleh
        // MULTIPLE file -- SDI perlu melihat SEMUA file per kategori
        // sebelum verifikasi GoLive oleh SDI.
        $submission = $lop->goliveSubmission;
        $submitted = $submission?->isSubmitted() ?? false;
        $complete = $submitted && ($submission?->isComplete() ?? false);
        $verification = $lop->goliveVerification;
        $isGolive = $lop->is_golive || $lop->status_progress === 'golive';
        $docs = [
            'Capture Valins' => $submission?->captureValinsFiles() ?? [],
            'PDF ABD & Valid4' => $submission?->abdValid4Files() ?? [],
            'File KML' => $submission?->kmlFiles() ?? [],
            'Mancore' => $submission?->mancoreFiles() ?? [],
        ];
    @endphp

    <a href="{{ route('sdi.golive.index') }}" class="inline-flex items-center gap-1 text-xs font-bold text-gray-500 hover:text-gray-700 mb-4">
        ← Kembali ke Daftar
    </a>

    <div class="bg-white dark:bg-gray-900 rounded-3xl border border-gray-200 dark:border-gray-800 p-6 shadow-sm mb-4">
        <h1 class="text-lg font-black text-gray-900 dark:text-white">{{ $lop->lop_name }}</h1>
        <p class="text-xs text-gray-500 mt-1">{{ $lop->sto }} · {{ $lop->id_ihld }}</p>
    </div>

    @if(session('error'))
        <div class="mb-4 p-4 rounded-2xl bg-red-50 border border-red-200 text-red-700 text-sm font-bold">
            {{ session('error') }}
        </div>
    @endif

    @include('sdi.partials.verification-errors')

    <div class="bg-white dark:bg-gray-900 rounded-3xl border border-gray-200 dark:border-gray-800 p-6 shadow-sm mb-4">
        <div class="flex items-center justify-between mb-3">
            <h2 class="text-sm font-black text-gray-800 dark:text-gray-200">Dokumen FI-OGP Golive (dari Admin)</h2>
            <span class="px-2.5 py-1 rounded-lg text-xs font-bold {{ $complete ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' }}">
                {{ $complete ? 'Submitted & Terkunci' : ($submitted ? 'Submitted Tidak Lengkap' : 'Belum Disubmit') }}
            </span>
        </div>
        <ul class="space-y-2">
            @foreach($docs as $label => $paths)
                <li class="text-sm border-b border-gray-50 dark:border-gray-800 pb-2 last:border-0 last:pb-0">
                    <div class="flex items-center justify-between">
                        <span class="text-gray-600 dark:text-gray-300">{{ $label }}</span>
                        <span class="text-[10px] font-bold px-2 py-0.5 rounded-full {{ count($paths) > 0 ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-400' }}">
                            {{ count($paths) }} file
                        </span>
                    </div>
                    @if(count($paths) > 0)
                        <div class="mt-1.5 flex flex-wrap gap-2">
                            @foreach($paths as $i => $path)
                                <a href="{{ Storage::url($path) }}" target="_blank" class="text-xs font-bold text-blue-600 hover:underline">File {{ $i + 1 }} ↗</a>
                            @endforeach
                        </div>
                    @else
                        <span class="text-xs text-gray-400">Belum ada</span>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>

    <div class="bg-white dark:bg-gray-900 rounded-3xl border border-gray-200 dark:border-gray-800 p-6 shadow-sm">
        <h2 class="text-sm font-black text-gray-800 dark:text-gray-200 mb-3">Verifikasi GoLive SDI</h2>

        @if($isGolive)
            <p class="text-xs text-gray-500 mb-3">
                Sudah GoLive{{ $verification?->verified_at ? ' · '.$verification->verified_at->format('d M Y H:i') : '' }}.
            </p>
            @include('sdi.partials.capture-links', ['uimPath' => $verification?->capture_uim_path, 'ihldPath' => $verification?->capture_ihld_path])
        @elseif($lop->status_progress !== 'fi_ogp_golive')
            <p class="text-xs text-gray-500">LOP belum berada dalam antrean verifikasi GoLive.</p>
        @elseif(! $submitted)
            <p class="text-xs text-gray-500">
                Dokumen FI-OGP Golive masih berstatus draft dan belum dikirim oleh Admin. Verifikasi belum bisa dilakukan.
            </p>
        @elseif(! $complete)
            <p class="text-xs text-gray-500">
                Submission tidak memenuhi empat syarat dokumen. Verifikasi belum bisa dilakukan.
            </p>
        @else
            <form method="POST" action="{{ route('sdi.golive.verify', $lop->id_lop) }}" enctype="multipart/form-data" class="space-y-4" data-sdi-golive-form>
                @csrf
                @include('sdi.partials.capture-fields', [
                    'uimField' => 'capture_uim',
                    'inputPrefix' => 'pt3-detail-golive',
                    'savedUimUrl' => $verification?->capture_uim_path ? Storage::url($verification->capture_uim_path) : null,
                ])
                <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                    <input type="checkbox" data-golive-confirmation required class="rounded border-gray-300">
                    Saya sudah memeriksa Capture UIM dan Capture IHLD.
                </label>
                <button type="submit" disabled class="w-full h-11 rounded-lg bg-emerald-600 hover:bg-emerald-700 disabled:cursor-not-allowed disabled:bg-gray-400 text-white text-sm font-bold transition">
                    Verifikasi & Golive-kan LOP
                </button>
            </form>
        @endif
    </div>

</div>
@include('sdi.partials.capture-script')
@endsection

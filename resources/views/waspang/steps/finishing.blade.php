@extends('layouts.waspang')

@section('content')

<div class="min-h-screen max-w-md mx-auto bg-[#F8FAFC] pb-24">

@php
    $evidences = $project->evidences ?? collect();
    // Section AD: item BOQ Finishing DISAMAKAN dgn Step 3 Instalasi -- ronde
    // BOQ Survey TERBARU yang sudah selesai kalau ada, else fallback BOQ
    // Plan murni (quantity_plan !== null, bag. AC). Sebelumnya filter di
    // sini TIDAK ikut quantity_plan !== null sama sekali (beda dgn 6 lokasi
    // lain yg sudah dibenahi bag. AC) -- item tambahan hasil BOQ Survey
    // (quantity_plan selalu null) jadi ikut nyasar ke checklist Finishing.
    // Lihat Project::materialProgressItems().
    $materialSource = $project->materialProgressItems();
    $materialBoqItems = $materialSource['items']->filter(function ($boq) {
        $designator = $boq->designatorData ?? $boq->designatorDataByCode;

        return (bool) $designator?->requires_finishing_evidence;
    })->values();
    $materialSourceType = $materialSource['source'];
    $materialSourceRound = $materialSource['round'];
    $referenceLabel = $materialSourceType === 'survey_round'
        ? 'Volume BOQ Survey Tahap '.($materialSourceRound?->round_number ?? '-')
        : 'Volume BOQ Plan';
    $finishingBoqItems = $materialBoqItems;

    $finishingEvidences = $evidences->where('stage', 'finishing');
    $approvedEvidence = $finishingEvidences->where('status', 'approved')->count();
    $pendingEvidence = $finishingEvidences->where('status', 'pending')->count();
    $rejectedEvidence = $finishingEvidences->where('status', 'rejected')->count();

    // Section AK: SEBELUMNYA $readyForUt dihitung dari SELURUH eviden
    // project ($project->evidences, lintas SEMUA stage: persiapan/
    // instalasi/pengukuran/finishing sekaligus) yg mensyaratkan NOL
    // pending & NOL rejected di SELURUH RIWAYAT project. Begitu 1 eviden
    // di tahap manapun (termasuk yg sudah lama, sudah diganti/di-reupload)
    // pernah berstatus rejected/pending, baris lama itu TETAP ada di DB
    // (upload ulang = INSERT baris BARU, bukan update baris lama -- lihat
    // WaspangController::uploadEvidence()) sehingga tombol Uji Terima
    // NYANGKUT disabled SELAMANYA walau seluruh eviden yg BENAR-BENAR
    // relevan sekarang sudah di-approve admin. Ganti ke satu sumber
    // kebenaran yg SAMA PERSIS dipakai stepper (Step 5 checklist hijau)
    // & auto-advance status_progress finishing -> fi_ogp_golive
    // (ProjectController::submitGoliveDocuments()) -- Project::
    // progressSummary()['finishingDone'], yg sudah dihitung PER ITEM BOQ
    // yg BENAR-BENAR wajib finishing evidence saat ini (bukan hitungan
    // mentah lintas stage), sekaligus mensyaratkan tahap2 sebelumnya
    // (persiapan/instalasi/pengukuran) sudah selesai juga.
    $readyForUt = $mitraProgress['complete'] ?? $project->progressSummary()['finishingDone'];
@endphp

{{-- HEADER --}}
@include('waspang.partials.stepper')

{{-- Project Info --}}
<div class="px-4 mt-4">
    <div class="bg-white rounded-lg border border-slate-200 p-4 shadow-xs">
        <div class="mb-3">
            <p class="text-xs text-slate-400 font-medium">Nama LOP</p>
            <p class="text-sm font-bold text-slate-900 break-words mt-0.5">{{ $project->project_name }}</p>
        </div>
        <div class="grid grid-cols-2 gap-3 border-t border-slate-50 pt-3">
            <div>
                <p class="text-xs text-slate-400 font-medium">STO</p>
                <p class="text-xs font-bold text-slate-800 font-mono mt-0.5">{{ $project->lop?->sto ?? '-' }}</p>
            </div>
            <div>
                <p class="text-xs text-slate-400 font-medium">Branch</p>
                <p class="text-xs font-bold text-slate-800 mt-0.5">{{ $project->lop?->branch ?? '-' }}</p>
            </div>
            <div class="col-span-2 border-t border-slate-50 pt-2">
                <p class="text-xs text-slate-400 font-medium">Mitra Pelaksana</p>
                <p class="text-xs font-bold text-slate-800 mt-0.5 break-words">{{ $project->lop?->mitra_name ?? '-' }}</p>
            </div>
        </div>
    </div>
</div>

{{-- UT STATUS --}}
<div class="px-4 mt-5">
    <div class="rounded-lg border p-4
        {{ $readyForUt ? 'bg-green-50 border-green-200' : 'bg-yellow-50 border-yellow-200' }}">

        <div class="flex items-start gap-3">
            <div class="w-10 h-10 rounded-xl flex items-center justify-center font-bold shrink-0
                {{ $readyForUt ? 'bg-green-100 text-green-700' : 'bg-yellow-100 text-yellow-700' }}">
                {{ $readyForUt ? '✓' : '!' }}
            </div>

            <div class="min-w-0">
                <h2 class="text-sm font-bold {{ $readyForUt ? 'text-green-800' : 'text-yellow-800' }}">
                    {{ $readyForUt ? 'Berkas Siap Uji Terima' : 'Belum Siap Uji Terima' }}
                </h2>

                <p class="text-xs leading-relaxed mt-1 {{ $readyForUt ? 'text-green-700' : 'text-yellow-800' }}">
                    @if($readyForUt)
                        Semua eviden sudah approved oleh admin. Project siap dibuatkan berkas Uji Terima.
                    @else
                        Tunggu approval admin untuk semua eviden. Jika ada reject, lakukan upload/update ulang.
                    @endif
                </p>
            </div>
        </div>
    </div>
</div>

{{-- APPROVAL SUMMARY --}}
<div class="px-4 mt-4">
    <div class="bg-white rounded-lg border border-slate-200 p-4">
        <h3 class="text-sm font-bold text-slate-900 mb-3">
            Ringkasan Approval Eviden
        </h3>

        <div class="grid grid-cols-3 gap-2 text-center">
            <div class="rounded-lg bg-green-50 p-3">
                <p class="text-lg font-black text-green-700">{{ $approvedEvidence }}</p>
                <p class="text-[11px] text-green-700 font-bold">Approved</p>
            </div>

            <div class="rounded-lg bg-yellow-50 p-3">
                <p class="text-lg font-black text-yellow-700">{{ $pendingEvidence }}</p>
                <p class="text-[11px] text-yellow-700 font-bold">Pending</p>
            </div>

            <div class="rounded-lg bg-red-50 p-3">
                <p class="text-lg font-black text-red-700">{{ $rejectedEvidence }}</p>
                <p class="text-[11px] text-red-700 font-bold">Rejected</p>
            </div>
        </div>
    </div>
</div>

{{-- FINAL EVIDENCE PER MATERIAL ITEM --}}
<div class="px-4 mt-5">
    <div class="flex items-center justify-between gap-2">
        <div>
            <h2 class="text-xs font-bold text-slate-400 uppercase tracking-wider">Step {{ $project->getRelation('pt3Preparation') ? 4 : 5 }} Finishing</h2>
            <p class="text-[11px] text-slate-500">Tap item untuk Upload Eviden Final</p>
        </div>
        @if(($materialSourceType ?? 'plan') === 'survey_round')
            <span class="shrink-0 px-2 py-1 rounded-full bg-indigo-100 text-indigo-700 text-[10px] font-bold">
                BOQ Survey Tahap {{ $materialSourceRound->round_number ?? '-' }}
            </span>
        @else
            <span class="shrink-0 px-2 py-1 rounded-full bg-slate-100 text-slate-500 text-[10px] font-bold">BOQ Plan</span>
        @endif
    </div>

    <div class="space-y-3 mt-3">
        @forelse($materialBoqItems as $boq)

            @php
                $instalasiPhotos = $evidences
                    ->where('stage', 'instalasi')
                    ->where('evidence_type', 'progress_boq')
                    ->where('boq_item_id', $boq->id_boq)
                    ->sortByDesc('created_at');

                $finalBoqPhotos = $evidences
                    ->where('stage', 'finishing')
                    ->where('evidence_type', 'final_boq')
                    ->where('boq_item_id', $boq->id_boq)
                    ->sortByDesc('created_at');

                // Logika Status Group per BOQ Finishing
                $finalStatus = null;
                if ($finalBoqPhotos->count() > 0) {
                    if ($finalBoqPhotos->where('status', 'rejected')->count() > 0) {
                        $finalStatus = 'rejected';
                    } elseif ($finalBoqPhotos->where('status', 'pending')->count() > 0) {
                        $finalStatus = 'pending';
                    } else {
                        $finalStatus = 'approved';
                    }
                }
            @endphp

            <div x-data="{ open: {{ $finalStatus == 'rejected' ? 'true' : 'false' }} }"
                 class="bg-white rounded-lg border border-slate-200 overflow-hidden shadow-xs">

                <button type="button"
                        @click="open = !open"
                        class="w-full p-4 flex items-center justify-between gap-3 text-left">

                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-9 h-9 rounded-xl flex items-center justify-center text-xs font-bold shrink-0 
                            {{ $finalStatus == 'rejected' ? 'bg-red-50 text-red-600' : ($finalBoqPhotos->count() > 0 ? 'bg-green-50 text-green-600' : 'bg-slate-50 text-slate-400') }}">
                            {{ $finalStatus == 'rejected' ? '!' : ($finalBoqPhotos->count() > 0 ? '✓' : $loop->iteration) }}
                        </div>

                        <div class="min-w-0">
                            <h3 class="text-sm font-bold text-slate-900 truncate">
                                {{ $boq->item_name }}
                            </h3>

                            <div class="mt-1 space-y-0.5">
                                <p class="text-xs text-slate-500 font-mono">
                                    {{ $boq->designator ?? '-' }}
                                </p>

                                <div class="flex items-center gap-3 text-[11px]">
                                    <span class="text-[#1565D8] font-semibold">
                                        {{ $materialSourceType === 'survey_round' ? 'Volume Survey' : 'Volume Plan' }}: <span class="font-bold">{{ number_format($boq->quantity_plan) }}</span> {{ $boq->unit }}
                                    </span>
                                    <span class="text-green-600 font-semibold">
                                        Actual: <span class="font-bold">{{ number_format($boq->quantity_actual ?? 0) }}</span> {{ $boq->unit }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <span class="px-2 py-0.5 rounded-md text-[10px] font-bold uppercase tracking-wide
                            {{ !$finalStatus ? 'bg-slate-100 text-slate-500' : '' }}
                            {{ $finalStatus == 'approved' ? 'bg-green-100 text-green-700' : '' }}
                            {{ $finalStatus == 'pending' ? 'bg-amber-100 text-amber-700' : '' }}
                            {{ $finalStatus == 'rejected' ? 'bg-red-100 text-red-700' : '' }}">
                            {{ $finalStatus ? ucfirst($finalStatus) : 'Belum' }}
                        </span>

                        <i class="fa-solid text-[10px] text-slate-400 transition-transform" :class="open ? 'fa-chevron-up' : 'fa-chevron-down'"></i>
                    </div>

                </button>

                <div x-show="open"
                     x-transition
                     x-cloak
                     class="border-t border-slate-50 bg-slate-50/30 p-4 space-y-4">

                    {{-- EVIDEN INSTALASI EXISTING --}}
                    <div>
                        <p class="text-xs font-bold text-slate-700 mb-2">
                            Eviden Instalasi Existing (Referensi)
                        </p>

                        @if($instalasiPhotos->count() > 0)
                            <div class="grid grid-cols-3 gap-2">
                                @foreach($instalasiPhotos as $photo)
                                    <a href="{{ asset('storage/' . $photo->file_path) }}"
                                       target="_blank"
                                       class="relative aspect-square rounded-xl overflow-hidden border border-slate-200 bg-slate-100 group block">
                                        
                                        <div class="absolute top-1 left-1 bg-black/60 text-white text-[9px] font-black px-1.5 py-0.5 rounded flex items-center gap-1 z-10 backdrop-blur-sm">
                                            <i class="fa-solid fa-clock-rotate-left text-blue-300"></i>
                                            ID-{{ $photo->id_evidence }}
                                        </div>

                                        <img src="{{ asset('storage/' . $photo->file_path) }}"
                                             class="w-full h-full object-cover group-hover:scale-105 transition-transform">
                                    </a>
                                @endforeach
                            </div>
                        @else
                            <p class="text-xs text-slate-400 italic">
                                Belum ada eviden instalasi untuk item ini.
                            </p>
                        @endif
                    </div>

                    {{-- EVIDEN FINAL --}}
                    <div class="mt-4">
                        <p class="text-xs font-bold text-slate-700 mb-2">
                            Eviden Final
                        </p>

                        @if($finalStatus == 'rejected')
                            <div class="rounded-lg border border-red-100 bg-red-50/50 p-3 text-xs text-red-700 leading-relaxed flex items-start gap-2 mb-3">
                                <i class="fa-solid fa-circle-exclamation mt-0.5"></i>
                                <div>
                                    <p class="font-bold mb-0.5">Terdapat Eviden Ditolak</p>
                                    <p>Ketuk pada foto bergaris merah di bawah untuk mengunggah ulang (replace) sesuai instruksi Admin.</p>
                                </div>
                            </div>
                        @endif

                        @if($finalBoqPhotos->count() > 0)
                            <div class="grid grid-cols-3 gap-2 mb-3">
                                @foreach($finalBoqPhotos as $photo)
                                    {{-- Wrapper luar ini SENGAJA dipisah dari kartu foto di bawah (yang punya
                                         class hover/group untuk overlay Upload Ulang), supaya tombol Hapus,
                                         walau tampil menempel di pojok foto, tidak dianggap bagian dari
                                         area hover kartu tsb dan tidak ikut memicu overlay Upload Ulang. --}}
                                    <div class="relative">
                                        <div class="relative aspect-square rounded-xl overflow-hidden bg-slate-100 group transition-all
                                            {{ $photo->status == 'rejected' ? 'border-2 border-red-500 ring-2 ring-red-200' : 'border border-slate-200' }}">

                                            {{-- INDIKATOR ID FOTO (PERMANEN) --}}
                                            <div class="absolute top-1 left-1 bg-black/60 text-white text-[9px] font-black px-1.5 py-0.5 rounded flex items-center gap-1 z-20 backdrop-blur-sm">
                                                @if($photo->status == 'rejected')
                                                    <i class="fa-solid fa-circle-exclamation text-red-400"></i>
                                                @elseif($photo->status == 'approved')
                                                    <i class="fa-solid fa-check-circle text-green-400"></i>
                                                @endif
                                                ID-{{ $photo->id_evidence }}
                                            </div>

                                            <img src="{{ asset('storage/' . $photo->file_path) }}"
                                                 class="w-full h-full object-cover {{ $photo->status == 'rejected' ? 'opacity-80 grayscale-[20%]' : '' }}">

                                            {{-- JIKA STATUS REJECTED, TAMPILKAN NOTE & FORM REPLACE --}}
                                            @if($photo->status == 'rejected')
                                                @if(!empty($photo->review_note))
                                                    <div class="absolute bottom-0 left-0 right-0 bg-red-600/95 text-white text-[9px] p-1.5 text-center font-bold z-20 backdrop-blur-sm leading-tight border-t border-red-500 line-clamp-2" title="{{ $photo->review_note }}">
                                                        {{ $photo->review_note }}
                                                    </div>
                                                @endif

                                                {{-- OVERLAY GANTI FOTO --}}
                                                <form method="POST" action="{{ route('waspang.evidence.replace', $photo->id_evidence) }}" enctype="multipart/form-data"
                                                      class="absolute inset-0 z-30 flex items-center justify-center bg-black/60 opacity-0 hover:opacity-100 transition-opacity duration-200">
                                                    @csrf
                                                    <label class="cursor-pointer bg-[#1565D8] text-white text-[10px] font-black px-3 py-2 rounded-xl shadow-lg hover:bg-[#1565D8] transition flex flex-col items-center gap-1">
                                                        <i class="fa-solid fa-camera-rotate text-sm"></i>
                                                        Upload Ulang
                                                        <input type="file" name="file" class="hidden" onchange="handleReplaceFileChange(this)" accept="image/*">
                                                    </label>
                                                </form>
                                            @endif
                                        </div>

                                        {{-- TOMBOL DELETE: sibling dari kartu foto (bukan anak dari elemen ber-group/hover
                                             di atas), tetap tampil menempel di pojok kanan atas foto. --}}
                                        @if($photo->status != 'approved')
                                            <form method="POST" action="{{ route('waspang.evidence.delete', $photo->id_evidence) }}" class="absolute -top-1.5 -right-1.5 z-50" onsubmit="return confirm('Hapus foto eviden ini?')">
                                                @csrf @method('DELETE')
                                                <button type="submit" title="Hapus foto" class="w-7 h-7 rounded-full bg-red-600 hover:bg-red-700 text-white flex items-center justify-center text-sm font-black shadow-lg border-2 border-white transition active:scale-90">×</button>
                                            </form>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <p class="text-xs text-slate-400 italic mb-3">
                                Belum ada eviden final.
                            </p>
                        @endif

                        <button type="button" onclick="openUploadModal('{{ $boq->id_boq }}', @js($boq->item_name), '{{ $boq->designator }}', '{{ $boq->quantity_plan }}', '{{ $boq->unit }}', '{{ $boq->quantity_actual ?? 0 }}')"
                         class="h-9 w-full rounded-xl bg-[#1565D8] hover:bg-[#0F4FAF] text-white text-xs font-bold transition shadow-xs">
                            <i class="fa-solid fa-camera mr-1"></i> + Upload Eviden Final
                        </button>
                    </div>

                </div>

            </div>

        @empty

            <div class="bg-white rounded-lg border border-slate-200 p-4 text-center text-xs text-slate-500">
                Tidak ada item material pada BOQ.
            </div>

        @endforelse

    </div>

</div>

{{-- FINAL ACTION --}}
<div class="px-4 mt-5">
    @if($readyForUt)
        <a href="{{ route('waspang.projects.review_final', $project->id_project) }}"
           class="h-11 w-full rounded-2xl bg-[#1565D8] hover:bg-[#0F4FAF] text-white inline-flex items-center justify-center text-sm font-black transition shadow-md gap-2">
            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-clipboard-check">
                <rect width="8" height="4" x="8" y="2" rx="1" ry="1"/>
                <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/>
                <path d="m9 14 2 2 4-4"/>
            </svg>
            Review BOQ Final
        </a>
    @else
        <button disabled
                class="h-11 w-full rounded-2xl bg-slate-200 text-slate-400 inline-flex items-center justify-center text-sm font-bold cursor-not-allowed">
            Menunggu Semua Eviden Approved
        </button>
    @endif
</div>

@include('waspang.partials.finishing-upload')

@include('waspang.partials.bottom-nav', ['active' => 'inbox'])
</div>
@endsection

@section('scripts')
@stack('finishing-upload-scripts')
@endsection

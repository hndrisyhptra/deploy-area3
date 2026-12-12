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

{{-- MODAL UPLOAD OVERLAY --}}
<div id="uploadModal" class="hidden fixed inset-0 z-[9999] bg-black/60 px-4 flex items-center justify-center backdrop-blur-xs animate-fade-in">
    <div class="bg-white rounded-lg w-full max-w-sm shadow-2xl overflow-hidden flex flex-col max-h-[90vh]">

        <div class="bg-[#1565D8] text-white px-5 py-4 flex items-start justify-between shrink-0">
            <div>
                <h2 class="text-lg font-black tracking-tight">
                    Upload Eviden Final
                </h2>
                <p id="selectedBoqName" class="text-xs text-blue-100 mt-1 font-medium break-all line-clamp-1">
                    Nama komponen item BOQ
                </p>
            </div>

            <button type="button"
                    onclick="closeUploadModal()"
                    class="w-9 h-9 rounded-full bg-white/20 hover:bg-white/30 text-white font-black text-lg flex items-center justify-center transition">
                ×
            </button>
        </div>

        <form id="uploadForm" method="POST" action="{{ route('waspang.evidence.upload', $project->id_project) }}" class="flex flex-col min-h-0 overflow-y-auto p-5 space-y-4">
            @csrf
            <input type="hidden" name="stage" value="finishing">
            <input type="hidden" name="evidence_type" id="evidence_type" value="final_boq">
            <input type="hidden" name="boq_item_id" id="boq_item_id">
            <input type="hidden" name="latitude" id="latitude">
            <input type="hidden" name="longitude" id="longitude">

            <div id="selectedBoqBox" class="hidden grid grid-cols-3 gap-2 bg-slate-50 p-3 rounded-lg border border-slate-100 text-xs shrink-0">
                <div>
                    <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wide">Designator</p>
                    <p id="selectedBoqDesignator" class="text-xs font-black text-slate-900 mt-0.5">-</p>
                </div>
                <div>
                    <p class="text-[10px] font-bold text-blue-500 uppercase tracking-wide">{{ $referenceLabel }}</p>
                    <p class="text-xs font-black text-[#1565D8] mt-0.5">
                        <span id="selectedBoqPlan">0</span> <span class="selectedBoqUnit text-[10px] font-normal text-blue-400"></span>
                    </p>
                </div>
                <div>
                    <p class="text-[10px] font-bold text-emerald-500 uppercase tracking-wide">Qty Actual</p>
                    <p class="text-xs font-black text-emerald-700 mt-0.5">
                        <span id="selectedBoqActual">0</span> <span class="selectedBoqUnit text-[10px] font-normal text-emerald-400"></span>
                    </p>
                </div>
            </div>

            <div class="text-xs">
                <label class="text-xs font-black text-slate-600 block mb-1.5">
                    Pilih/Ambil Eviden Final
                </label>

                <label class="flex flex-col items-center justify-center w-full min-h-[125px] border-2 border-dashed border-blue-300 rounded-lg bg-blue-50/40 cursor-pointer hover:bg-blue-50 transition p-4">
                    <div class="text-center">
                        <div class="mx-auto w-11 h-11 rounded-xl bg-[#1565D8] text-white flex items-center justify-center text-xl font-black shadow-sm">
                           <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-camera-icon lucide-camera">
                                <path d="M13.997 4a2 2 0 0 1 1.76 1.05l.486.9A2 2 0 0 0 18.003 7H20a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2h1.997a2 2 0 0 0 1.759-1.048l.489-.904A2 2 0 0 1 10.004 4z"/><circle cx="12" cy="13" r="3"/>
                            </svg>
                        </div>

                        <p class="mt-2.5 text-xs font-black text-[#0F4FAF]">
                            Pilih Eviden Final
                        </p>

                        <p class="text-[10px] text-slate-400 mt-0.5">
                            JPG, PNG, WEBP · Auto Compress
                        </p>
                    </div>

                    <input type="file" id="photoInput" accept="image/*" multiple class="hidden">
                </label>

                <div id="previewWrapper" class="mt-3 hidden animate-fade-in">
                    <div class="flex items-center justify-between mb-2">
                        <p class="text-[11px] font-bold text-slate-500 uppercase tracking-wide">
                            Preview Foto (<span id="photoCount">0</span>)
                        </p>

                        <button type="button" id="clearAllPhotos" class="text-[11px] font-bold text-red-600 hover:text-red-700 transition">
                            Hapus Semua
                        </button>
                    </div>

                    <div id="previewContainer" class="grid grid-cols-3 gap-2"></div>
                </div>
            </div>

            <div class="text-xs">
                <label class="text-xs font-black text-slate-600 block">
                    Catatan Tambahan Finishing <span class="text-slate-400">(Opsional)</span>
                </label>

                <textarea name="description" rows="3" placeholder="Tulis catatan penutupan progress finishing..." class="mt-1.5 w-full rounded-2xl border border-slate-300 px-3 py-2 text-xs focus:ring-2 focus:ring-blue-100 focus:border-[#1565D8] outline-none transition resize-none"></textarea>
            </div>

            <div class="grid grid-cols-2 gap-2 pt-2 shrink-0">
                <button type="button" onclick="closeUploadModal()" class="h-11 rounded-2xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-sm font-black transition">
                    Batal
                </button>

                <button type="submit" class="h-11 rounded-2xl bg-[#1565D8] hover:bg-[#0F4FAF] text-white text-sm font-black shadow-md transition">
                    Upload
                </button>
            </div>
        </form>
    </div>
</div>

@include('waspang.partials.bottom-nav', ['active' => 'inbox'])
</div>
@endsection

@section('scripts')
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/exif-js@2.3.0/exif.js"></script>
<style>
    /* uploadModal pakai z-[9999], sedangkan SweetAlert2 default z-index-nya
       (1060) lebih rendah -- akibatnya alert (termasuk alert metadata foto)
       muncul di BELAKANG modal upload. Paksa selalu tampil paling depan. */
    .swal2-container { z-index: 10000 !important; }
</style>
<script>
let selectedFiles = [];

// === VALIDASI METADATA FOTO (EXIF) ===============================
// Foto eviden wajib punya metadata (tanggal/lokasi/perangkat) supaya
// terbukti diambil langsung dari kamera HP, bukan screenshot atau
// kiriman ulang dari WhatsApp/Telegram (yang menghapus EXIF).
function checkPhotoMetadata(file) {
    return new Promise((resolve) => {
        if (typeof EXIF === 'undefined') { resolve(true); return; }
        try {
            EXIF.getData(file, function () {
                const tags = EXIF.getAllTags(this) || {};
                const hasMeta = !!(tags.DateTimeOriginal || tags.DateTime || tags.GPSLatitude || tags.Make || tags.Model);
                resolve(hasMeta);
            });
        } catch (err) {
            resolve(true);
        }
    });
}

function alertNoMetadata(fileName) {
    Swal.fire({
        title: 'Foto Tidak Ada Metadata!',
        text: 'Foto "' + fileName + '" tidak memiliki metadata (EXIF) sehingga tidak bisa diunggah. Pastikan foto diambil langsung dari kamera HP, bukan hasil screenshot atau kiriman ulang WhatsApp/Telegram yang menghapus metadata.',
        icon: 'warning',
        confirmButtonColor: '#1565D8',
        customClass: { popup: 'rounded-lg' }
    });
}

// Dipakai oleh input file "Upload Ulang" (replace foto rejected) supaya
// tetap divalidasi metadata-nya sebelum form auto-submit.
async function handleReplaceFileChange(input) {
    const file = input.files[0];
    if (!file) return;

    if (file.type.startsWith('image/')) {
        const hasMetadata = await checkPhotoMetadata(file);
        if (!hasMetadata) {
            alertNoMetadata(file.name);
            input.value = '';
            return;
        }
    }

    input.form.submit();
}

function openUploadModal(boqId, boqName, designator, quantityPlan, unit, quantityActual) {
    document.getElementById('uploadModal').classList.remove('hidden');
    document.getElementById('uploadModal').classList.add('flex');

    document.getElementById('boq_item_id').value = boqId;
    document.getElementById('evidence_type').value = 'final_boq';
    document.getElementById('selectedBoqName').innerText = boqName;

    const infoBox = document.getElementById('selectedBoqBox');
    if (designator && quantityPlan) {
        infoBox.classList.remove('hidden');
        infoBox.classList.add('grid');
        document.getElementById('selectedBoqDesignator').innerText = designator;
        document.getElementById('selectedBoqPlan').innerText = quantityPlan;
        document.getElementById('selectedBoqActual').innerText = quantityActual ?? 0;

        document.querySelectorAll('.selectedBoqUnit').forEach(el => {
            el.innerText = unit ?? '';
        });
    } else {
        infoBox.classList.add('hidden');
        infoBox.classList.remove('grid');
    }

    clearAllPhotosAction();

    if (navigator.geolocation) {
        navigator.geolocation.getCurrentPosition(function(position) {
            document.getElementById('latitude').value = position.coords.latitude;
            document.getElementById('longitude').value = position.coords.longitude;
        }, function(err) {
            console.warn("GPS Lock Bypass: ", err.message);
        }, { enableHighAccuracy: true });
    }
}

function closeUploadModal() {
    document.getElementById('uploadModal').classList.add('hidden');
    document.getElementById('uploadModal').classList.remove('flex');
}

document.getElementById('photoInput').addEventListener('change', async function(e) {
    const files = Array.from(e.target.files);
    for (const file of files) {
        if (!file.type.startsWith('image/')) continue;

        const hasMetadata = await checkPhotoMetadata(file);
        if (!hasMetadata) {
            alertNoMetadata(file.name);
            continue;
        }

        // Eviden diunggah TANPA kompresi supaya metadata (EXIF) foto tidak hilang.
        selectedFiles.push({
            file: file,
            url: URL.createObjectURL(file)
        });
    }
    renderEvidencePreview();
    document.getElementById('photoInput').value = '';
});

function renderEvidencePreview() {
    const container = document.getElementById('previewContainer');
    const wrapper = document.getElementById('previewWrapper');
    const countLabel = document.getElementById('photoCount');
    container.innerHTML = '';

    if (selectedFiles.length === 0) {
        wrapper.classList.add('hidden');
        return;
    }

    wrapper.classList.remove('hidden');
    countLabel.innerText = selectedFiles.length;

    selectedFiles.forEach((item, index) => {
        const card = document.createElement('div');
        card.className = 'relative aspect-square rounded-xl overflow-hidden bg-slate-50 border border-slate-200 shadow-xs';
        card.innerHTML = `
            <img src="${item.url}" class="w-full h-full object-cover">
            <button type="button" onclick="removeEvidencePhoto(${index})" class="absolute top-1 right-1 w-6 h-6 rounded-full bg-black/75 text-white text-xs font-black flex items-center justify-center transition hover:bg-black">×</button>
            <div class="absolute bottom-0 left-0 right-0 bg-black/60 text-white text-[9px] px-1.5 py-0.5 truncate font-medium">${formatFileSize(item.file.size)}</div>
        `;
        container.appendChild(card);
    });
}

function removeEvidencePhoto(index) {
    if (selectedFiles[index]) URL.revokeObjectURL(selectedFiles[index].url);
    selectedFiles.splice(index, 1);
    renderEvidencePreview();
}

function clearAllPhotosAction() {
    selectedFiles.forEach(item => URL.revokeObjectURL(item.url));
    selectedFiles = [];
    renderEvidencePreview();
}

document.getElementById('clearAllPhotos').addEventListener('click', clearAllPhotosAction);

function compressImage(file, maxWidth = 1280, quality = 0.75) {
    return new Promise((resolve) => {
        const reader = new FileReader();
        reader.onload = (event) => {
            const img = new Image();
            img.onload = () => {
                const canvas = document.createElement('canvas');
                let width = img.width, height = img.height;
                if (width > maxWidth) {
                    height = Math.round((height * maxWidth) / width);
                    width = maxWidth;
                }
                canvas.width = width; canvas.height = height;
                const ctx = canvas.getContext('2d');
                ctx.drawImage(img, 0, 0, width, height);
                canvas.toBlob((blob) => {
                    resolve(new File([blob], file.name.replace(/\.[^/.]+$/, '') + '.jpg', { type: 'image/jpeg', lastModified: Date.now() }));
                }, 'image/jpeg', quality);
            };
            img.src = event.target.result;
        };
        reader.readAsDataURL(file);
    });
}

function formatFileSize(bytes) {
    if (bytes < 1024 * 1024) return Math.round(bytes / 1024) + ' KB';
    return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
}

document.getElementById('uploadForm').addEventListener('submit', function(e) {
    e.preventDefault();

    if (selectedFiles.length === 0) {
        Swal.fire({ title: 'Pilih Foto!', text: 'Mohon lampirkan minimal 1 foto fisik sebagai bukti progress finishing.', icon: 'warning', confirmButtonColor: '#1565D8', customClass: { popup: 'rounded-lg' } });
        return;
    }

    const formData = new FormData();
    formData.append('_token', document.querySelector('input[name="_token"]').value);
    formData.append('stage', 'finishing');
    formData.append('evidence_type', document.getElementById('evidence_type').value);
    formData.append('boq_item_id', document.getElementById('boq_item_id').value);
    formData.append('latitude', document.getElementById('latitude').value);
    formData.append('longitude', document.getElementById('longitude').value);
    formData.append('description', document.getElementsByName('description')[0].value);

    selectedFiles.forEach(item => formData.append('photos[]', item.file));

    fetch(e.target.action, {
        method: 'POST',
        body: formData,
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(response => {
        if (response.ok) {
            closeUploadModal();
            Swal.fire({ title: 'Berhasil Disimpan!', text: 'Eviden progress finishing berhasil diperbarui.', icon: 'success', showConfirmButton: false, timer: 1500, timerProgressBar: true, customClass: { popup: 'rounded-lg' } })
            .then(() => window.location.reload());
        } else {
            Swal.fire({ title: 'Gagal Memproses!', text: 'Terjadi kesalahan sistem atau kendala validasi data.', icon: 'error', confirmButtonColor: '#1565D8', customClass: { popup: 'rounded-lg' } });
        }
    })
    .catch(() => {
        Swal.fire({ title: 'Gangguan Jaringan!', text: 'Gagal menghubungi server. Pastikan koneksi internet di lapangan stabil.', icon: 'warning', confirmButtonColor: '#1565D8', customClass: { popup: 'rounded-lg' } });
    });
});
</script>
@endsection

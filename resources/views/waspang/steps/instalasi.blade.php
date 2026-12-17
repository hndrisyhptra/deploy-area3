@extends('layouts.waspang')

@section('content')
<div class="min-h-screen max-w-md mx-auto bg-[#F8FAFC] pb-24">

    @php
        $evidences = $project->evidences ?? collect();
        $instalasiUploadedComplete = $instalasiComplete;
        $referenceLabel = ($materialSourceType ?? 'plan') === 'survey_round'
            ? 'Volume BOQ Survey Tahap '.($materialSourceRound?->round_number ?? '-')
            : 'Volume BOQ Plan';
        $canEditInstallationUnits = $mitraUploads && \App\Services\Pt3InstallationPreparation::canEditEvidence($project->lop);
    @endphp

    {{-- HEADER & STEPPER --}}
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

    {{-- STEP 2 LIST --}}
    <div class="px-4 mt-6">
        <div class="flex items-center justify-between mb-1.5 gap-2">
            <div>
                <h2 class="text-xs font-bold text-slate-400 uppercase tracking-wider">Step {{ $project->getRelation('pt3Preparation') ? 2 : 3 }} Instalasi</h2>
                <p class="text-[11px] text-slate-500">Tap item untuk melihat foto/riwayat & upload</p>
            </div>
            @if($instalasiUploadedComplete ?? false)
                <span class="px-2.5 py-1 rounded-full bg-green-100 text-green-700 text-[10px] font-bold">Complete</span>
            @else
                <span class="px-2.5 py-1 rounded-full bg-amber-100 text-amber-700 text-[10px] font-bold">{{ $boqUploaded ?? 0 }}/{{ $boqTotal ?? 0 }} Item</span>
            @endif
        </div>
        <div class="flex justify-end mb-3">
            @if(($materialSourceType ?? 'plan') === 'survey_round')
                <span class="shrink-0 px-2 py-1 rounded-full bg-indigo-100 text-indigo-700 text-[10px] font-bold">
                    BOQ Survey Tahap {{ $materialSourceRound->round_number ?? '-' }}
                </span>
            @else
                <span class="shrink-0 px-2 py-1 rounded-full bg-slate-100 text-slate-500 text-[10px] font-bold">BOQ Plan</span>
            @endif
        </div>

        <div class="space-y-3">
            @forelse($project->boqItems as $boq)
                @php
                    $checklist = $installationChecklists->get($boq->getKey());
                    $perUnit = $checklist?->perUnit();
                    $showUnitGrid = $perUnit && (int) $selectedUnitItem === (int) $boq->getKey();
                    $photos = $checklist?->history() ?? $evidences->where('stage', 'instalasi')->where('evidence_type', 'progress_boq')->where('boq_item_id', $boq->id_boq)->sortByDesc('created_at');
                    $firstPhoto = $photos->first();
                    
                    // Logika Status Group per BOQ
                    $status = null;
                    if ($photos->count() > 0) {
                        if ($photos->where('status', 'rejected')->count() > 0) {
                            $status = 'rejected';
                        } elseif ($photos->where('status', 'pending')->count() > 0) {
                            $status = 'pending';
                        } else {
                            $status = 'approved';
                        }
                    }

                    $isUploaded = $photos->count() > 0;
                    if ($perUnit) {
                        $isUploaded = $checklist->submitted();
                        $status = match (true) {
                            $checklist->hasRejected() => 'rejected',
                            $checklist->approvedForClose() => 'approved',
                            $isUploaded => 'pending',
                            default => null,
                        };
                    }
                    $rejectedPhoto = $photos->where('status', 'rejected')->sortByDesc('created_at')->first();
                    $reviewNote = optional($rejectedPhoto)->review_note;
                @endphp

                <div id="installation-item-{{ $boq->getKey() }}" x-data="{ open: {{ $showUnitGrid || $status == 'rejected' ? 'true' : 'false' }} }" class="bg-white rounded-lg border border-slate-200 overflow-hidden shadow-xs">
                    {{-- CARD HEADER TRIGGER BUTTON --}}
                    <button type="button" @click="open = !open" class="w-full p-4 flex items-center justify-between gap-3 text-left">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-9 h-9 rounded-xl flex items-center justify-center text-xs font-bold shrink-0 
                                {{ $status == 'rejected' ? 'bg-red-50 text-red-600' : ($isUploaded ? 'bg-green-50 text-green-600' : 'bg-slate-50 text-slate-400') }}">
                                {{ $status == 'rejected' ? '!' : ($isUploaded ? '✓' : $loop->iteration) }}
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-xs font-bold text-slate-900 tracking-tight leading-snug">{{ $boq->item_name ?: $boq->designator }}</h3>
                                <p class="text-[11px] text-slate-500 font-mono mt-0.5">{{ $boq->designator ?? '-' }}</p>
                                <div class="text-[11px] text-slate-400 space-y-0.5 mt-0.5">
                                    <p>{{ ($materialSourceType ?? 'plan') === 'survey_round' ? 'Volume Survey' : 'Volume Plan' }}: <span class="font-semibold text-slate-700">{{ number_format($boq->quantity_plan, 0, ',', '.') }} {{ $boq->unit }}</span></p>
                                    
                                   @php
                                        $designatorUpper = strtoupper($boq->designator);
                                        $relationCategory = strtoupper(trim($boq->progress_category ?? ($boq->designatorData?->progress_category ?? '')));
                                        
                                        $isKpi = in_array($relationCategory, ['KABEL', 'TIANG']) || str_contains($designatorUpper, 'KABEL') || str_contains($designatorUpper, 'TIANG');
                                        
                                        $bgClass = $isKpi ? 'bg-blue-50 text-[#1565D8]' : 'bg-slate-100 text-slate-700';
                                    @endphp

                                    <p class="flex items-center gap-1">
                                        Aktual: 
                                        <span class="font-black px-1.5 py-0.5 rounded-md {{ $bgClass }}">
                                            {{ number_format($boq->quantity_actual ?? 0, 0, ',', '.') }} {{ $boq->unit }}
                                        </span>
                                        @if($boq->actual_reason)
                                            <span class="px-1.5 py-0.5 bg-red-50 border border-red-100 text-red-600 rounded text-[9px] font-bold" title="Lihat Alasan">
                                                <i class="fa-solid fa-info-circle"></i> Reason
                                            </span>
                                        @endif
                                    </p>
                                    
                                    <p class="text-[10px] font-medium text-slate-400">
                                        {{ $perUnit ? $checklist->received().'/'.($checklist->total ?? '—').' Slot foto terisi' : $photos->count().' Eviden' }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center gap-2 shrink-0">
                            <span class="px-2 py-0.5 rounded-md text-[10px] font-bold uppercase tracking-wide
                                {{ !$status ? 'bg-slate-100 text-slate-500' : '' }}
                                {{ $status == 'approved' ? 'bg-green-100 text-green-700' : '' }}
                                {{ $status == 'pending' ? 'bg-amber-100 text-amber-700' : '' }}
                                {{ $status == 'rejected' ? 'bg-red-100 text-red-700' : '' }}">
                                {{ $status ?? 'Belum' }}
                            </span>
                            <i class="fa-solid text-[10px] text-slate-400 transition-transform" :class="open ? 'fa-chevron-up' : 'fa-chevron-down'"></i>
                        </div>
                    </button>

                    {{-- CARD EXPAND AREA --}}
                    <div x-show="open" x-transition x-cloak class="border-t border-slate-50 bg-slate-50/30 p-4 space-y-3">
                        
                        {{-- BLOK INFO REASON ACTUAL 0 --}}
                        @if($boq->actual_reason)
                            <div class="rounded-lg border border-red-100 bg-red-50/80 p-3 text-xs text-red-700 leading-relaxed shadow-sm">
                                <p class="font-black mb-0.5 flex items-center gap-1">
                                    <i class="fa-solid fa-triangle-exclamation"></i> Alasan Kuantitas Aktual (0):
                                </p>
                                <p class="text-red-600 font-medium">{{ $boq->actual_reason }}</p>
                            </div>
                        @endif

                        @if($status == 'rejected')
                            <div class="rounded-lg border border-red-100 bg-red-50/50 p-3 text-xs text-red-700 leading-relaxed flex items-start gap-2">
                                <i class="fa-solid fa-circle-exclamation mt-0.5"></i>
                                <div>
                                    <p class="font-bold mb-0.5">Terdapat Eviden Ditolak</p>
                                    <p>Ketuk pada foto bergaris merah di bawah untuk mengunggah ulang (replace) sesuai instruksi Admin.</p>
                                </div>
                            </div>
                        @endif

                        @include('waspang.partials.revision-history', ['histories' => $revisionHistories[$boq->id_boq] ?? collect()])

                        @if($perUnit)
                            @if($showUnitGrid)
                                @include('waspang.partials.installation-unit-grid', ['units' => $checklist->units(request()->integer('unit_page', 1), (int) $boq->getKey())])
                            @else
                                <a href="{{ route('waspang.projects.instalasi', [$project->getKey(), 'boq_item' => $boq->getKey()]) }}#installation-item-{{ $boq->getKey() }}"
                                   class="flex h-9 items-center justify-center rounded-lg bg-[#1565D8] px-3 text-xs font-bold text-white">
                                    Buka Grid Eviden {{ $checklist->category === 'TIANG' ? 'Tiang' : 'ODP' }}
                                </a>
                            @endif
                            @if($photos->isNotEmpty())
                                <details class="rounded-lg border border-slate-200 bg-white p-3">
                                    <summary class="cursor-pointer text-xs font-semibold text-slate-700">Riwayat foto tanpa slot</summary>
                                    <div class="mt-3">@include('waspang.partials.evidence-photo-grid', ['photos' => $photos, 'readOnly' => true, 'includeReplaceScript' => false])</div>
                                </details>
                            @endif
                        @else
                        @if($photos->count() > 0)
                            <div class="grid grid-cols-3 gap-2">
                                @foreach($photos as $photo)
                                    {{-- Wrapper luar ini SENGAJA dipisah dari kartu foto di bawah (yang punya
                                         class hover/group untuk overlay Upload Ulang), supaya tombol Hapus,
                                         walau tampil menempel di pojok foto, tidak dianggap bagian dari
                                         area hover kartu tsb dan tidak ikut memicu overlay Upload Ulang. --}}
                                    <div class="relative">
                                        <div class="relative aspect-square rounded-xl overflow-hidden bg-slate-100 group transition-all
                                            {{ $photo->status == 'rejected' ? 'border-2 border-red-500 ring-2 ring-red-200' : 'border border-slate-200' }}">

                                            {{-- INDIKATOR ID FOTO (PERMANEN) --}}
                                            <div class="absolute top-1 left-1 bg-black/60 text-white text-[9px] font-black px-1.5 py-0.5 rounded flex items-center gap-1 z-10 backdrop-blur-sm">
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
                                                    <div class="absolute bottom-0 left-0 right-0 bg-red-600/95 text-white text-[9px] p-1.5 text-center font-bold z-10 backdrop-blur-sm leading-tight border-t border-red-500 line-clamp-2" title="{{ $photo->review_note }}">
                                                        {{ $photo->review_note }}
                                                    </div>
                                                @endif

                                                {{-- OVERLAY GANTI FOTO --}}
                                                <form method="POST" action="{{ route('waspang.evidence.replace', $photo->id_evidence) }}" enctype="multipart/form-data"
                                                      class="absolute inset-0 z-20 flex items-center justify-center bg-black/60 opacity-0 hover:opacity-100 transition-opacity duration-200">
                                                    @csrf
                                                    <label class="cursor-pointer bg-[#1565D8] text-white text-[10px] font-black px-3 py-2 rounded-xl shadow-lg hover:bg-[#1565D8] transition flex flex-col items-center gap-1">
                                                        <i class="fa-solid fa-camera-rotate text-sm"></i>
                                                        Upload Ulang
                                                        <input type="file" name="file" class="hidden" onchange="handleReplaceFileChange(this)" accept="image/*,.sor,application/pdf">
                                                    </label>
                                                </form>
                                            @endif
                                        </div>

                                        {{-- TOMBOL HAPUS: sibling dari kartu foto (bukan anak dari elemen ber-group/hover
                                             di atas), tetap tampil menempel di pojok kanan atas foto. --}}
                                        @if($photo->status != 'approved')
                                            <form method="POST" action="{{ route('waspang.evidence.delete', $photo->id_evidence) }}" class="absolute -top-1.5 -right-1.5 z-50" onsubmit="return confirm('Hapus eviden ini?')">
                                                @csrf @method('DELETE')
                                                <button type="submit" title="Hapus foto" class="w-7 h-7 rounded-full bg-red-600 hover:bg-red-700 text-white flex items-center justify-center text-sm font-black shadow-lg border-2 border-white transition active:scale-90">×</button>
                                            </form>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <p class="text-xs text-slate-400 italic">Belum ada lampiran foto eviden.</p>
                        @endif

                        <button type="button" onclick="openUploadModal('{{ $boq->id_boq }}', @js($boq->item_name), '{{ $boq->quantity_plan }}', '{{ $boq->unit }}', '{{ $boq->quantity_actual ?? '' }}')"
                                class="h-9 w-full rounded-xl bg-[#1565D8] hover:bg-[#0F4FAF] text-white text-xs font-bold transition shadow-xs">
                            <i class="fa-solid fa-camera mr-1"></i> Upload Tambahan / Update Qty
                        </button>
                        @endif
                    </div>
                </div>
            @empty
                <div class="bg-white rounded-lg border border-slate-200 p-6 text-center text-xs text-slate-400">Belum ada daftar item BOQ terpetakan.</div>
            @endforelse
        </div>
    </div>

    {{-- BOTTOM ACTION BUTTON --}}
    <div class="px-4 mt-6">
        @if($instalasiUploadedComplete ?? false)
            <a href="{{ route('waspang.projects.pengukuran', $project->id_project) }}" class="h-11 w-full rounded-xl bg-[#1565D8] text-white inline-flex items-center justify-center text-sm font-bold shadow-sm hover:bg-[#0F4FAF] transition">
                Next Step {{ $project->getRelation('pt3Preparation') ? 3 : 4 }} - Pengukuran <i class="fa-solid fa-chevron-right ml-2 text-xs"></i>
            </a>
        @else
            <button disabled class="h-11 w-full rounded-xl bg-slate-200 text-slate-400 inline-flex items-center justify-center text-sm font-bold cursor-not-allowed">
                Lengkapi Seluruh Eviden Instalasi
            </button>
        @endif
    </div>

    {{-- MODAL UPLOAD OVERLAY --}}
    <div id="uploadModal" class="hidden fixed inset-0 z-[9999] bg-black/60 px-4 flex items-center justify-center backdrop-blur-xs animate-fade-in">
        <div class="bg-white rounded-lg w-full max-w-sm shadow-2xl overflow-hidden flex flex-col max-h-[90vh]">

            <div class="bg-[#1565D8] text-white px-5 py-4 flex items-start justify-between shrink-0">
                <div>
                    <h2 class="text-lg font-black tracking-tight">Upload Eviden & Qty Actual</h2>
                    <p id="selectedBoqName" class="text-xs text-blue-100 mt-1 font-medium break-all line-clamp-1">item BOQ</p>
                </div>
                <button type="button" onclick="closeUploadModal()" class="w-9 h-9 rounded-full bg-white/20 hover:bg-white/30 text-white font-black text-lg flex items-center justify-center transition">×</button>
            </div>

            <form id="uploadForm" method="POST" action="{{ route('waspang.evidence.upload', $project->id_project) }}" class="flex flex-col min-h-0 overflow-y-auto p-5 space-y-4">
                @csrf
                <input type="hidden" name="boq_item_id" id="boq_item_id">
                <input type="hidden" name="installation_unit" id="installation_unit">
                <input type="hidden" name="installation_phase" id="installation_phase">
                <input type="hidden" name="stage" value="instalasi">
                <input type="hidden" name="evidence_type" value="progress_boq">
                <input type="hidden" name="latitude" id="latitude">
                <input type="hidden" name="longitude" id="longitude">

                {{-- INFORMASI GRID TARGET DAN AKTUAL --}}
                <div class="grid grid-cols-3 gap-2 bg-slate-50 p-3 rounded-lg border border-slate-100 text-xs shrink-0">
                    <div>
                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wide">{{ $referenceLabel }}</p>
                        <p class="text-sm font-black text-slate-900 mt-0.5"><span id="planQuantity">0</span> <span id="planUnit" class="text-[10px] font-normal text-slate-400"></span></p>
                    </div>
                    <div>
                        <p class="text-[10px] font-bold text-blue-500 uppercase tracking-wide">Aktual Saat ini</p>
                        <p class="text-sm font-black text-[#1565D8] mt-0.5"><span id="currentActualQuantity">0</span> <span class="text-[10px] font-normal text-blue-400 span-unit"></span></p>
                    </div>
                    <div>
                        <label class="text-[10px] font-bold text-slate-500 block uppercase tracking-wide">Input Progress</label>
                        <input type="number" min="0" step="0.01" name="quantity_actual" id="quantity_actual" placeholder="Isi Qty" class="mt-0.5 w-full h-8 rounded-lg border-slate-300 bg-white font-mono font-bold text-xs text-[#1565D8] focus:ring-2 focus:ring-blue-100 focus:border-[#1565D8] outline-none px-2">
                    </div>
                </div>

                {{-- AREA INPUT REASON JIKA ACTUAL = 0 --}}
                <div id="reasonBox" class="hidden text-xs bg-red-50 border border-red-100 rounded-lg p-3 animate-fade-in shadow-inner">
                    <label class="text-xs font-black text-red-700 block mb-2">
                        <i class="fa-solid fa-triangle-exclamation mr-1"></i> Nilai Aktual 0. Pilih Alasan: <span class="text-red-500">*</span>
                    </label>
                    <div class="flex flex-col gap-2">
                        <label class="flex items-center gap-2 p-2 bg-white rounded-xl border border-red-200 cursor-pointer hover:bg-red-50 transition">
                            <input type="radio" name="reason_option" value="Stok Material Kosong" class="accent-red-600 w-3.5 h-3.5">
                            <span class="font-bold text-slate-700">Stok Material Kosong</span>
                        </label>
                        <label class="flex items-center gap-2 p-2 bg-white rounded-xl border border-red-200 cursor-pointer hover:bg-red-50 transition">
                            <input type="radio" name="reason_option" value="Tidak Diperlukan di Lapangan" class="accent-red-600 w-3.5 h-3.5">
                            <span class="font-bold text-slate-700">Tidak Diperlukan di Lapangan</span>
                        </label>
                        <label class="flex items-center gap-2 p-2 bg-white rounded-xl border border-red-200 cursor-pointer hover:bg-red-50 transition">
                            <input type="radio" name="reason_option" value="Perubahan Rute / Desain" class="accent-red-600 w-3.5 h-3.5">
                            <span class="font-bold text-slate-700">Perubahan Rute / Desain</span>
                        </label>
                        <label class="flex items-center gap-2 p-2 bg-white rounded-xl border border-red-200 cursor-pointer hover:bg-red-50 transition">
                            <input type="radio" name="reason_option" value="Lainnya" class="accent-red-600 w-3.5 h-3.5">
                            <span class="font-bold text-slate-700">Lainnya... (Ketik Manual)</span>
                        </label>
                    </div>
                    <textarea id="textReasonLainnya" rows="2" placeholder="Tulis alasan spesifik..." class="hidden mt-2 w-full rounded-xl border border-red-200 px-3 py-2 text-xs focus:ring-2 focus:ring-red-100 focus:border-red-500 outline-none transition resize-none"></textarea>
                </div>

                {{-- AREA DROPZONE SELECT/UPLOAD FOTO --}}
                <div class="text-xs">
                    <label class="text-xs font-black text-slate-600 block mb-1.5">Pilih Eviden / Multiple Select</label>
                    <label class="flex flex-col items-center justify-center w-full min-h-[125px] border-2 border-dashed border-blue-300 rounded-lg bg-blue-50/40 cursor-pointer hover:bg-blue-50 transition p-4">
                        <div class="text-center">
                            <div class="mx-auto w-11 h-11 rounded-xl bg-[#1565D8] text-white flex items-center justify-center text-xl font-black shadow-sm">
                                <i class="fa-solid fa-camera"></i>
                            </div>
                            <p class="mt-2.5 text-xs font-black text-[#0F4FAF]">Pilih Eviden Progress</p>
                            <p class="text-[10px] text-slate-500 mt-0.5">Wajib EXIF kamera · Maks. {{ round($maxPhotoBytes / 1048576, 2) }} MB per foto</p>
                        </div>
                        <input type="file" id="photoInput" accept="image/*" multiple class="hidden">
                    </label>

                    {{-- PREVIEW MULTIPLE FOTO --}}
                    <div id="previewWrapper" class="mt-3 hidden animate-fade-in">
                        <div class="flex items-center justify-between mb-2">
                            <p class="text-[11px] font-bold text-slate-500 uppercase tracking-wide">Preview Foto (<span id="photoCount">0</span>)</p>
                            <button type="button" id="clearAllPhotos" class="text-[11px] font-bold text-red-600 hover:text-red-700 transition">Hapus Semua</button>
                        </div>
                        <div id="previewContainer" class="grid grid-cols-3 gap-2"></div>
                    </div>
                </div>

                <div class="text-xs">
                    <label class="text-xs font-black text-slate-600 block">Catatan Tambahan Progress <span class="text-slate-400">(Opsional)</span></label>
                    <textarea name="description" rows="2" placeholder="Contoh: Penarikan span ke-4 selesai..." class="mt-1.5 w-full rounded-2xl border border-slate-300 px-3 py-2 text-xs focus:ring-2 focus:ring-blue-100 focus:border-[#1565D8] outline-none transition resize-none"></textarea>
                </div>

                <div class="grid grid-cols-2 gap-2 pt-2 shrink-0">
                    <button type="button" onclick="closeUploadModal()" class="h-11 rounded-2xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-sm font-black transition">Batal</button>
                    <button type="submit" class="h-11 rounded-2xl bg-[#1565D8] hover:bg-[#0F4FAF] text-white text-sm font-black shadow-md transition">Upload</button>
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
const maxPhotoBytes = @js($maxPhotoBytes);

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

// Dipakai oleh input file "Upload Ulang" (replace foto/file rejected) supaya
// tetap divalidasi metadata-nya sebelum form auto-submit. File .sor/pdf dilewati.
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

const inputActual = document.getElementById('quantity_actual');
const reasonBox = document.getElementById('reasonBox');
const reasonRadios = document.getElementsByName('reason_option');
const textLainnya = document.getElementById('textReasonLainnya');
const isZeroQuantity = value => value !== '' && Number(value) === 0;

inputActual.addEventListener('input', function() {
    if (isZeroQuantity(this.value)) {
        reasonBox.classList.remove('hidden');
        reasonBox.classList.add('block');
    } else {
        reasonBox.classList.add('hidden');
        reasonBox.classList.remove('block');
        resetReasonForm();
    }
});

reasonRadios.forEach(radio => {
    radio.addEventListener('change', function() {
        if (this.value === 'Lainnya') {
            textLainnya.classList.remove('hidden');
            textLainnya.required = true;
        } else {
            textLainnya.classList.add('hidden');
            textLainnya.required = false;
        }
    });
});

function resetReasonForm() {
    reasonRadios.forEach(r => r.checked = false);
    textLainnya.classList.add('hidden');
    textLainnya.value = '';
}

function openUploadModal(boqId, boqName, quantityPlan, unit, quantityActual, installationUnit = '', phase = '', slotLabel = '') {
    document.getElementById('uploadModal').classList.remove('hidden');
    document.getElementById('uploadModal').classList.add('flex');

    document.getElementById('boq_item_id').value = boqId;
    document.getElementById('installation_unit').value = installationUnit;
    document.getElementById('installation_phase').value = phase;
    document.getElementById('selectedBoqName').innerText = slotLabel || boqName;
    document.getElementById('planQuantity').innerText = quantityPlan;
    document.getElementById('planUnit').innerText = unit;
    
    document.getElementById('currentActualQuantity').innerText = quantityActual ? parseFloat(quantityActual) : '0';
    document.querySelectorAll('.span-unit').forEach(span => span.innerText = unit);
    
    inputActual.value = !slotLabel && quantityActual ? quantityActual : '';

    if (isZeroQuantity(inputActual.value)) {
        reasonBox.classList.remove('hidden');
        reasonBox.classList.add('block');
    } else {
        reasonBox.classList.add('hidden');
        reasonBox.classList.remove('block');
    }
    resetReasonForm();
    clearAllPhotosAction();

    if (navigator.geolocation) {
        navigator.geolocation.getCurrentPosition(function(position) {
            document.getElementById('latitude').value = position.coords.latitude;
            document.getElementById('longitude').value = position.coords.longitude;
        }, function(error) {}, { enableHighAccuracy: true });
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
        selectedFiles.push({ file: file, url: URL.createObjectURL(file) });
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

document.getElementById('uploadForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    const form = e.currentTarget;
    const submitButton = form.querySelector('button[type="submit"]');
    if (submitButton.disabled) return;

    if (selectedFiles.length === 0) {
        Swal.fire({ title: 'Pilih Foto!', text: 'Mohon lampirkan minimal 1 foto fisik sebagai bukti progress lapangan.', icon: 'warning', confirmButtonColor: '#1565D8', customClass: { popup: 'rounded-lg' } });
        return;
    }

    const oversizedPhoto = selectedFiles.find(({ file }) => file.size > maxPhotoBytes);
    if (oversizedPhoto) {
        Swal.fire({ title: 'Foto Terlalu Besar', text: `Ukuran foto ${oversizedPhoto.file.name} melebihi batas ${formatFileSize(maxPhotoBytes)} per foto.`, icon: 'warning', confirmButtonColor: '#1565D8', customClass: { popup: 'rounded-lg' } });
        return;
    }

    let finalReason = '';

    if (isZeroQuantity(inputActual.value)) {
        const checkedOption = document.querySelector('input[name="reason_option"]:checked');
        if (!checkedOption) {
            Swal.fire({ title: 'Alasan Kosong!', text: 'Karena Quantity Actual 0, Anda wajib memilih alasannya.', icon: 'warning', confirmButtonColor: '#1565D8', customClass: { popup: 'rounded-lg' } });
            return; 
        }
        
        finalReason = checkedOption.value;
        if (finalReason === 'Lainnya') {
            finalReason = textLainnya.value.trim();
            if (finalReason === '') {
                Swal.fire({ title: 'Alasan Kosong!', text: 'Silakan ketik alasan spesifik pada kolom teks yang tersedia.', icon: 'warning', confirmButtonColor: '#1565D8', customClass: { popup: 'rounded-lg' } });
                return;
            }
        }
    }

    const formData = new FormData(form);
    formData.delete('reason_option');
    if (finalReason !== '') formData.set('actual_reason', finalReason);

    selectedFiles.forEach((item) => formData.append('photos[]', item.file));

    submitButton.disabled = true;
    try {
        const response = await fetch(form.action, {
            method: 'POST',
            body: formData,
            headers: { Accept: 'application/json' }
        });
        const result = response.headers.get('Content-Type')?.includes('application/json')
            ? await response.json()
            : null;

        if (response.ok && result?.message) {
            closeUploadModal();
            await Swal.fire({ title: 'Berhasil Disimpan!', text: result.message, icon: 'success', showConfirmButton: false, timer: 1500, timerProgressBar: true, customClass: { popup: 'rounded-lg' } });
            window.location.reload();
            return;
        }

        const validationMessage = result?.errors ? Object.values(result.errors).flat()[0] : null;
        const messages = {
            401: 'Sesi login telah berakhir. Silakan login kembali.',
            403: result?.message || 'Anda tidak dapat mengunggah pada tahap LOP ini.',
            413: 'Ukuran total foto melebihi batas server. Unggah foto dalam beberapa kali.',
            419: 'Sesi halaman telah berakhir. Muat ulang halaman dan coba lagi.',
            422: validationMessage || 'Periksa kembali foto dan data Instalasi.',
            503: 'Penyimpanan eviden belum tersedia saat ini. Hubungi pengelola aplikasi.',
        };
        const message = messages[response.status] || 'Server belum dapat menyimpan eviden. Silakan coba lagi.';
        await Swal.fire({ title: 'Unggah Gagal', text: message, icon: 'error', confirmButtonColor: '#1565D8', customClass: { popup: 'rounded-lg' } });
    } catch {
        Swal.fire({ title: 'Gangguan Jaringan!', text: 'Gagal menghubungi server. Periksa kembali koneksi internet di lapangan.', icon: 'warning', confirmButtonColor: '#1565D8', customClass: { popup: 'rounded-lg' } });
    } finally {
        submitButton.disabled = false;
    }
});

async function compressImage(file, maxWidth = 1280, quality = 0.75) {
    // Foto Kamera Live sudah berukuran wajar & membawa EXIF; jangan dikompres ulang (canvas menghapus EXIF).
    if (window.ImpactLiveCamera?.isLiveCapture(file)) return Promise.resolve(file);
    return new Promise((resolve) => {
        const reader = new FileReader();
        reader.onload = (event) => {
            const img = new Image();
            img.onload = () => {
                const canvas = document.createElement('canvas');
                let width = img.width, height = img.height;
                if (width > maxWidth) { height = Math.round((height * maxWidth) / width); width = maxWidth; }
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
</script>
@endsection

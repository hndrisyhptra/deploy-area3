@php
    $isLabelingUpload = $isLabelingUpload ?? false;
    $evidenceLabel = $isLabelingUpload ? 'Eviden Pelabelan' : 'Eviden Final';
@endphp

<div id="uploadModal" role="dialog" aria-modal="true" aria-labelledby="finishingUploadTitle"
     data-capture-location="{{ $isLabelingUpload ? 'false' : 'true' }}"
     class="hidden fixed inset-0 z-[9999] bg-black/60 px-4 flex items-center justify-center backdrop-blur-xs animate-fade-in">
    <div class="bg-white dark:bg-slate-900 rounded-lg w-full max-w-sm shadow-2xl overflow-hidden flex flex-col max-h-[90vh]">

        <div class="bg-[#1565D8] text-white px-5 py-4 flex items-start justify-between shrink-0">
            <div>
                <h2 id="finishingUploadTitle" class="text-lg font-black tracking-tight">
                    Upload {{ $evidenceLabel }}
                </h2>
                <p id="selectedBoqName" class="text-xs text-blue-100 mt-1 font-medium break-all line-clamp-1">
                    Nama komponen item BOQ
                </p>
            </div>

            <button type="button" id="closeFinishingUpload" aria-label="Tutup formulir upload"
                    onclick="closeUploadModal()"
                    class="w-9 h-9 rounded-full bg-white/20 hover:bg-white/30 text-white font-black text-lg flex items-center justify-center transition">
                ×
            </button>
        </div>

        <form id="uploadForm" method="POST" action="{{ route('waspang.evidence.upload', $project->id_project) }}" enctype="multipart/form-data" class="flex flex-col min-h-0 overflow-y-auto p-5 space-y-4">
            @csrf
            <input type="hidden" name="stage" value="finishing">
            <input type="hidden" name="evidence_type" id="evidence_type" value="final_boq">
            <input type="hidden" name="boq_item_id" id="boq_item_id">
            <input type="hidden" name="latitude" id="latitude">
            <input type="hidden" name="longitude" id="longitude">

            <div id="selectedBoqBox" class="hidden grid grid-cols-3 gap-2 bg-slate-50 p-3 rounded-lg border border-slate-100 text-xs shrink-0 dark:border-slate-700 dark:bg-slate-800">
                <div>
                    <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wide">Designator</p>
                    <p id="selectedBoqDesignator" class="text-xs font-black text-slate-900 mt-0.5 dark:text-slate-100">-</p>
                </div>
                <div>
                    <p class="text-[10px] font-bold text-blue-500 uppercase tracking-wide">{{ $referenceLabel }}</p>
                    <p class="text-xs font-black text-[#1565D8] mt-0.5 dark:text-blue-300">
                        <span id="selectedBoqPlan">0</span> <span class="selectedBoqUnit text-[10px] font-normal text-blue-400"></span>
                    </p>
                </div>
                <div>
                    <p class="text-[10px] font-bold text-emerald-500 uppercase tracking-wide">Qty Actual</p>
                    <p class="text-xs font-black text-emerald-700 mt-0.5 dark:text-emerald-300">
                        <span id="selectedBoqActual">0</span> <span class="selectedBoqUnit text-[10px] font-normal text-emerald-400"></span>
                    </p>
                </div>
            </div>

            <div class="text-xs">
                <label for="photoInput" class="text-xs font-black text-slate-600 block mb-1.5 dark:text-slate-300">
                    Pilih/Ambil {{ $evidenceLabel }}
                </label>

                <label class="flex flex-col items-center justify-center w-full min-h-[125px] border-2 border-dashed border-blue-300 rounded-lg bg-blue-50/40 cursor-pointer hover:bg-blue-50 transition p-4">
                    <div class="text-center">
                        <div class="mx-auto w-11 h-11 rounded-xl bg-[#1565D8] text-white flex items-center justify-center text-xl font-black shadow-sm">
                           <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-camera-icon lucide-camera">
                                <path d="M13.997 4a2 2 0 0 1 1.76 1.05l.486.9A2 2 0 0 0 18.003 7H20a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2h1.997a2 2 0 0 0 1.759-1.048l.489-.904A2 2 0 0 1 10.004 4z"/><circle cx="12" cy="13" r="3"/>
                            </svg>
                        </div>

                        <p class="mt-2.5 text-xs font-black text-[#0F4FAF]">
                            Pilih {{ $evidenceLabel }}
                        </p>

                        <p class="text-[10px] text-slate-400 mt-0.5">
                            Maks. {{ \App\Services\EvidenceUploadLimits::effectiveFileMiB() }} MB per foto
                        </p>
                    </div>

                    <input type="file" id="photoInput" accept="image/*" multiple class="sr-only">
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
                <label for="finishingUploadDescription" class="text-xs font-black text-slate-600 block dark:text-slate-300">
                    Catatan Tambahan Finishing <span class="text-slate-400">(Opsional)</span>
                </label>

                <textarea name="description" id="finishingUploadDescription" rows="3" placeholder="{{ $isLabelingUpload ? 'Tulis catatan pelabelan...' : 'Tulis catatan penutupan progress finishing...' }}" class="mt-1.5 w-full rounded-2xl border border-slate-300 px-3 py-2 text-xs focus:ring-2 focus:ring-blue-100 focus:border-[#1565D8] outline-none transition resize-none dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"></textarea>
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

@push('finishing-upload-scripts')
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<style>
    /* uploadModal pakai z-[9999], sedangkan SweetAlert2 default z-index-nya
       (1060) lebih rendah -- akibatnya alert muncul di BELAKANG modal upload. Paksa selalu tampil paling depan. */
    .swal2-container { z-index: 10000 !important; }
</style>
<script>
let selectedFiles = [];
let finishingUploadTrigger;
const finishingUploadModal = document.getElementById('uploadModal');
const finishingUploadForm = document.getElementById('uploadForm');
const maxFinishingPhotoBytes = @js(\App\Services\EvidenceUploadLimits::effectiveFileBytes());

function handleReplaceFileChange(input) {
    const file = input.files[0];
    if (!file) return;

    input.form.submit();
}

function openUploadModal(boqId, boqName, designator, quantityPlan, unit, quantityActual) {
    finishingUploadTrigger = document.activeElement;
    finishingUploadForm.reset();
    finishingUploadModal.classList.remove('hidden');
    finishingUploadModal.classList.add('flex');
    document.getElementById('closeFinishingUpload').focus();

    document.getElementById('boq_item_id').value = boqId;
    document.getElementById('selectedBoqName').textContent = boqName || designator;

    const infoBox = document.getElementById('selectedBoqBox');
    if (designator) {
        infoBox.classList.remove('hidden');
        infoBox.classList.add('grid');
        document.getElementById('selectedBoqDesignator').innerText = designator;
        document.getElementById('selectedBoqPlan').innerText = quantityPlan ?? '—';
        document.getElementById('selectedBoqActual').innerText = quantityActual ?? 0;

        document.querySelectorAll('.selectedBoqUnit').forEach(el => {
            el.innerText = unit ?? '';
        });
    } else {
        infoBox.classList.add('hidden');
        infoBox.classList.remove('grid');
    }

    clearAllPhotosAction();

    if (finishingUploadModal.dataset.captureLocation === 'true' && navigator.geolocation) {
        navigator.geolocation.getCurrentPosition(function(position) {
            document.getElementById('latitude').value = position.coords.latitude;
            document.getElementById('longitude').value = position.coords.longitude;
        }, function(err) {
            console.warn("GPS Lock Bypass: ", err.message);
        }, { enableHighAccuracy: true });
    }
}

function closeUploadModal() {
    finishingUploadModal.classList.add('hidden');
    finishingUploadModal.classList.remove('flex');
    clearAllPhotosAction();
    finishingUploadTrigger?.focus();
}

document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && !finishingUploadModal.classList.contains('hidden') && !window.Swal?.isVisible()) {
        closeUploadModal();
    }
});

document.getElementById('photoInput').addEventListener('change', function(e) {
    const files = Array.from(e.target.files);
    let oversized = false;
    for (const file of files) {
        if (!file.type.startsWith('image/')) continue;
        if (file.size > maxFinishingPhotoBytes) {
            oversized = true;
            continue;
        }

        selectedFiles.push({
            file: file,
            url: URL.createObjectURL(file)
        });
    }
    renderEvidencePreview();
    document.getElementById('photoInput').value = '';
    if (oversized) {
        Swal.fire({ title: 'Foto Terlalu Besar', text: 'Pilih foto hingga ' + formatFileSize(maxFinishingPhotoBytes) + ' per berkas.', icon: 'warning', confirmButtonColor: '#1565D8' });
    }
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
            <button type="button" aria-label="Hapus foto ${index + 1} dari pilihan" onclick="removeEvidencePhoto(${index})" class="absolute top-1 right-1 w-6 h-6 rounded-full bg-black/75 text-white text-xs font-black flex items-center justify-center transition hover:bg-black">×</button>
            <div class="absolute bottom-0 left-0 right-0 bg-black/60 text-white text-[9px] px-1.5 py-0.5 truncate font-medium">${formatFileSize(item.file.size)}</div>
        `;
        card.querySelector('img').alt = item.file.name;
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

function formatFileSize(bytes) {
    if (bytes < 1024 * 1024) return Math.round(bytes / 1024) + ' KB';
    return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
}

finishingUploadForm.addEventListener('submit', async function(e) {
    e.preventDefault();
    const submitButton = finishingUploadForm.querySelector('button[type="submit"]');
    if (submitButton.disabled) return;

    if (selectedFiles.length === 0) {
        Swal.fire({ title: 'Pilih Foto!', text: 'Mohon lampirkan minimal 1 foto fisik sebagai bukti progress finishing.', icon: 'warning', confirmButtonColor: '#1565D8', customClass: { popup: 'rounded-lg' } });
        return;
    }

    const formData = new FormData(finishingUploadForm);
    selectedFiles.forEach(item => formData.append('photos[]', item.file));
    submitButton.disabled = true;
    try {
        const response = await fetch(finishingUploadForm.action, {
            method: 'POST',
            body: formData,
            headers: { Accept: 'application/json' }
        });
        if (response.ok) {
            const result = await response.json();
            closeUploadModal();
            await Swal.fire({ title: 'Berhasil Disimpan!', text: result.message, icon: 'success', showConfirmButton: false, timer: 1500, timerProgressBar: true, customClass: { popup: 'rounded-lg' } });
            window.location.reload();
        } else {
            Swal.fire({ title: 'Unggah Gagal', text: await evidenceUploadError(response), icon: 'error', confirmButtonColor: '#1565D8', customClass: { popup: 'rounded-lg' } });
        }
    } catch {
        Swal.fire({ title: 'Gangguan Jaringan!', text: 'Gagal menghubungi server. Pastikan koneksi internet di lapangan stabil.', icon: 'warning', confirmButtonColor: '#1565D8', customClass: { popup: 'rounded-lg' } });
    } finally {
        submitButton.disabled = false;
    }
});
</script>
@endpush

@extends('layouts.admin')

@section('content')
<div class="max-w-6xl mx-auto space-y-4 px-4 py-6" x-data="lactEditor({
        lopId: {{ (int) $lop->id_pt2_lop }},
        saveUrl: '{{ route('admin.pt2.lact.saveDraft', $lop->id_pt2_lop) }}',
        generateUrl: '{{ route('admin.pt2.lact.generate', $lop->id_pt2_lop) }}',
        fieldValues: @js($fieldValues),
        bautSourceId: @js($bautSourceId),
    })">

    {{-- Header --}}
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-xl font-bold text-gray-900 dark:text-white">Editor Dokumen LACT</h1>
            <p class="text-sm text-gray-500">
                {{ $lop->lop_name }} · PID: <span class="font-bold text-gray-700 dark:text-gray-300">{{ $project->pid ?? '-' }}</span>
                · IHLD: <span class="font-mono text-cyan-600 dark:text-cyan-400">{{ $lop->id_ihld ?? '-' }}</span>
            </p>
        </div>
        <a href="{{ auth()->user()->role === 'waspang_tif' ? route('closing.show', ['pt2', $lop->getKey()]) : route('admin.pt2.baut.index') }}" class="h-10 px-4 rounded-xl border border-gray-300 dark:border-gray-700 inline-flex items-center text-sm font-bold text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-800 transition shrink-0">
            ← Kembali
        </a>
    </div>

    @if(session('error'))
        <div class="p-4 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm font-bold">{{ session('error') }}</div>
    @endif
    @if(session('success'))
        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm font-bold">{{ session('success') }}</div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 lg:items-start">

        {{-- MAIN COLUMN --}}
        <div class="lg:col-span-2 space-y-4">

            {{-- Data Teks LACT --}}
            <div class="bg-white dark:bg-gray-900 rounded-2xl border border-gray-200 dark:border-gray-800 p-5 shadow-sm">
                <h3 class="text-xs font-black uppercase text-gray-400 tracking-wider mb-4">Data Dokumen (Header &amp; Laporan Commissioning Test)</h3>
                <p class="text-xs text-gray-400 mb-4">Kop / letterhead sengaja dikosongkan di template &mdash; isi manual di Word setelah download. Field di bawah ini akan mengisi isi dokumen.</p>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    @foreach([
                        'proyek' => 'Proyek', 'kontrak' => 'Kontrak (No.)', 'surat_pesanan' => 'Surat Pesanan',
                        'witel' => 'Witel', 'lokasi' => 'Lokasi', 'tempat_tanggal' => 'Tempat, Tanggal (ttd)',
                    ] as $key => $label)
                        <div>
                            <label class="text-xs font-black text-slate-500">{{ $label }}</label>
                            <input type="text" x-model="fields.{{ $key }}" class="mt-1 w-full h-11 rounded-xl border-slate-300 text-sm">
                        </div>
                    @endforeach

                    <div class="md:col-span-2">
                        <label class="text-xs font-black text-slate-500">Sehubungan Dengan</label>
                        <input type="text" x-model="fields.sehubungan_dengan" placeholder="cth: pekerjaan ekspansi ODP" class="mt-1 w-full h-11 rounded-xl border-slate-300 text-sm">
                    </div>

                    <div>
                        <label class="text-xs font-black text-slate-500">Status Pelaksanaan</label>
                        <select x-model="fields.status_pelaksanaan" class="mt-1 w-full h-11 rounded-xl border-slate-300 text-sm">
                            <option value="">Pilih...</option>
                            <option value="telah">telah</option>
                            <option value="belum">belum</option>
                        </select>
                    </div>
                    <div>
                        <label class="text-xs font-black text-slate-500">Status Diterima</label>
                        <select x-model="fields.status_diterima" class="mt-1 w-full h-11 rounded-xl border-slate-300 text-sm">
                            <option value="">Pilih...</option>
                            <option value="dapat">dapat</option>
                            <option value="tidak dapat">tidak dapat</option>
                        </select>
                    </div>
                    <div>
                        <label class="text-xs font-black text-slate-500">Status Kelayakan</label>
                        <select x-model="fields.status_kelayakan" class="mt-1 w-full h-11 rounded-xl border-slate-300 text-sm">
                            <option value="">Pilih...</option>
                            <option value="layak">layak</option>
                            <option value="tidak layak">tidak layak</option>
                        </select>
                    </div>

                    <div>
                        <label class="text-xs font-black text-slate-500">Nama Penandatangan (WASPANG)</label>
                        <input type="text" x-model="fields.nama_penandatangan" class="mt-1 w-full h-11 rounded-xl border-slate-300 text-sm">
                    </div>
                    <div>
                        <label class="text-xs font-black text-slate-500">NIK Penandatangan</label>
                        <input type="text" x-model="fields.nik_penandatangan" class="mt-1 w-full h-11 rounded-xl border-slate-300 text-sm">
                    </div>
                    <div>
                        <label class="text-xs font-black text-slate-500">Jabatan Penandatangan</label>
                        <input type="text" x-model="fields.jabatan_penandatangan" placeholder="cth: WASPANG" class="mt-1 w-full h-11 rounded-xl border-slate-300 text-sm">
                    </div>
                </div>
            </div>

            {{-- BOQ (read only, dari data project) --}}
            <div class="bg-white dark:bg-gray-900 rounded-2xl border border-gray-200 dark:border-gray-800 overflow-hidden shadow-sm">
                <div class="p-4 border-b border-gray-100 dark:border-gray-800 flex items-center justify-between">
                    <h3 class="text-xs font-black uppercase text-gray-400 tracking-wider">Lampiran Bill Of Quantity</h3>
                    <span class="text-[11px] font-bold text-gray-400">{{ count($boqItems) }} item</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-800/50 text-[10px] uppercase font-bold text-gray-500">
                            <tr>
                                <th class="p-3">No</th><th class="p-3">Designator</th><th class="p-3">Item Pekerjaan</th><th class="p-3">Satuan</th><th class="p-3 text-center">Qty</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @forelse($boqItems as $i => $item)
                                <tr>
                                    <td class="p-3">{{ $i + 1 }}</td>
                                    <td class="p-3 font-bold">{{ $item['designator'] }}</td>
                                    <td class="p-3">{{ $item['item_name'] }}</td>
                                    <td class="p-3">{{ $item['unit'] }}</td>
                                    <td class="p-3 text-center font-black text-indigo-600">{{ $item['qty'] }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="p-6 text-center text-gray-400 text-sm">Belum ada item BOQ pada LOP ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <section class="rounded-lg border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-gray-900">
                <h2 class="text-base font-bold">Foto Lampiran BAUT</h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">LACT memakai foto dari BAUT final LOP ini.</p>
                <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3">
                    @forelse($attachments as $photo)
                        <figure class="overflow-hidden rounded-lg border border-gray-200 dark:border-gray-800">
                            <img src="{{ $photo['url'] }}" alt="{{ $photo['label'] }}" loading="lazy" class="h-24 w-full object-cover">
                            <figcaption class="p-2 text-xs">{{ $photo['label'] }}{{ filled($photo['caption']) ? ' · '.$photo['caption'] : '' }}</figcaption>
                        </figure>
                    @empty
                        <p class="col-span-full text-sm text-gray-500">BAUT final tidak memuat foto lampiran.</p>
                    @endforelse
                </div>
            </section>
        </div>

        <div class="space-y-4 lg:sticky lg:top-4">
            <div class="bg-white dark:bg-gray-900 rounded-2xl border border-gray-200 dark:border-gray-800 p-5 shadow-sm space-y-2">
                <button type="button" @click="saveDraft()" :disabled="saving"
                        class="w-full h-11 rounded-xl bg-white border border-slate-300 text-slate-700 text-sm font-black hover:bg-slate-50 transition disabled:opacity-50">
                    <span x-show="!saving">💾 Simpan Draft</span>
                    <span x-show="saving">Menyimpan...</span>
                </button>
                <button type="button" @click="generateDoc()" :disabled="saving"
                        class="w-full h-11 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-black transition disabled:opacity-50">
                    📄 Generate &amp; Download
                </button>
            </div>
        </div>
    </div>
</div>

<script>
function lactEditor(cfg) {
    return {
        lopId: cfg.lopId,
        saveUrl: cfg.saveUrl,
        generateUrl: cfg.generateUrl,
        fields: cfg.fieldValues,
        bautSourceId: cfg.bautSourceId,
        saving: false,

        submitForm(url) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = url;
            form.style.display = 'none';

            const addField = (name, value) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                input.value = value ?? '';
                form.appendChild(input);
            };

            addField('_token', document.querySelector('meta[name="csrf-token"]').content);
            Object.keys(this.fields).forEach(k => addField('field[' + k + ']', this.fields[k]));
            addField('baut_source_id', this.bautSourceId);

            document.body.appendChild(form);
            form.submit();
        },
        saveDraft() {
            this.saving = true;
            this.submitForm(this.saveUrl);
        },
        generateDoc() {
            this.saving = true;
            this.submitForm(this.generateUrl);
        },
    };
}
</script>
@endsection

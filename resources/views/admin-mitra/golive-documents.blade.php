@php
    $submitted = $submission?->isSubmitted() ?? false;
    $accept = [
        'capture_valins' => '.jpg,.jpeg,.png,.webp',
        'abd_valid4' => '.pdf',
        'kml' => '.kml,.xml',
        'mancore' => '.jpg,.jpeg,.png,.webp,.xls,.xlsx',
    ];
@endphp

<a href="{{ route('admin-mitra.golive.index') }}" class="mb-4 inline-flex items-center gap-1 text-xs font-bold text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200">
    ← Kembali ke Inbox
</a>

<div class="mb-4 rounded-3xl border border-gray-200 bg-white p-6 shadow-sm dark:border-gray-800 dark:bg-gray-900">
    <h1 class="text-lg font-black text-gray-900 dark:text-white">{{ $lop->lop_name }}</h1>
    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">IHLD {{ $lop->id_ihld ?: '—' }} · {{ $lop->branch ?: '—' }} · STO {{ $lop->sto ?: '—' }}</p>
</div>

<section aria-labelledby="mitra-golive-documents" class="rounded-3xl border border-gray-200 bg-white p-6 shadow-sm dark:border-gray-800 dark:bg-gray-900">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <h2 id="mitra-golive-documents" class="text-sm font-black">Dokumen FI-OGP GoLive</h2>
        <span @class([
            'rounded-lg px-2.5 py-1 text-xs font-bold',
            'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200' => $submitted,
            'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200' => ! $submitted,
        ])>{{ $lop->is_golive ? 'Sudah GoLive' : ($submitted ? 'Menunggu verifikasi SDI' : 'Draft unggahan') }}</span>
    </div>

    @unless($submitted)
        <form id="fi-ogp-upload" method="POST" action="{{ route('admin-mitra.golive.upload', $lop) }}" enctype="multipart/form-data">
            @csrf
        </form>
    @endunless

    <ul class="divide-y divide-gray-200 dark:divide-gray-800">
        @foreach(\App\Models\LopGoliveSubmission::DOCUMENTS as $key => $label)
            @php($paths = $submission?->filesFor($key) ?? [])
            <li class="space-y-2 py-4 first:pt-1">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-sm font-semibold">{{ $label }}</span>
                    <span @class([
                        'rounded-full px-2 py-0.5 text-[10px] font-bold',
                        'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200' => $paths !== [],
                        'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-400' => $paths === [],
                    ])>{{ count($paths) }} berkas</span>
                </div>
                @foreach($paths as $index => $path)
                    <div class="flex items-center justify-between gap-2 text-sm">
                        <a class="font-semibold text-blue-700 hover:underline dark:text-blue-300" href="{{ route('admin-mitra.golive.download', [$lop, $key, $index]) }}">Unduh berkas {{ $index + 1 }}</a>
                        @unless($submitted)
                            <form method="POST" action="{{ route('admin-mitra.golive.remove', [$lop, $key, $index]) }}" onsubmit="return confirm('Hapus berkas dari draft?')">
                                @csrf
                                @method('DELETE')
                                <input type="hidden" name="path" value="{{ $path }}">
                                <button type="submit" class="rounded-lg px-2 py-1 font-semibold text-red-700 hover:bg-red-50 dark:text-red-300 dark:hover:bg-red-950" aria-label="Hapus {{ $label }} {{ $index + 1 }}">Hapus</button>
                            </form>
                        @endunless
                    </div>
                @endforeach
                @unless($submitted)
                    <input form="fi-ogp-upload" type="file" name="{{ $key }}[]" multiple accept="{{ $accept[$key] }}" aria-label="Unggah {{ $label }}" class="block w-full rounded-lg border border-gray-200 text-sm file:mr-3 file:border-0 file:bg-gray-100 file:px-3 file:py-2 dark:border-gray-700 dark:file:bg-gray-800 dark:file:text-white">
                    <p class="text-xs text-gray-500 dark:text-gray-400">Maksimal {{ in_array($key, ['capture_valins', 'kml'], true) ? '5' : '10' }} MB per berkas.</p>
                    @if($key === 'mancore')
                        <label class="block text-sm">Format Mancore
                            <select form="fi-ogp-upload" name="mancore_input_type" class="ml-1 rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-950">
                                <option value="photo" @selected($submission?->mancore_input_type !== 'excel')>Foto</option>
                                <option value="excel" @selected($submission?->mancore_input_type === 'excel')>Excel</option>
                            </select>
                        </label>
                    @endif
                @endunless
            </li>
        @endforeach
    </ul>

    @unless($submitted)
        <p class="mb-3 text-sm text-gray-600 dark:text-gray-400">Setelah keempat kategori lengkap, dokumen otomatis dikunci dan dikirim ke SDI.</p>
        <button type="submit" form="fi-ogp-upload" class="h-11 w-full rounded-lg bg-blue-600 text-sm font-bold text-white transition hover:bg-blue-700">
            {{ $submission?->isComplete() ? 'Kirim draft lengkap ke SDI' : 'Simpan dokumen' }}
        </button>
    @endunless
</section>

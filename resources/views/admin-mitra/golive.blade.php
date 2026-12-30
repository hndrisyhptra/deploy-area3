@extends('layouts.sdi', ['adminMitraPortal' => true])

@section('content')
    <div @class(['container mx-auto px-4 py-6', 'max-w-2xl' => isset($lop)])>
        @include('sdi.partials.verification-errors')

        @isset($items)
            <div class="mb-6 flex flex-col gap-4 rounded-3xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-800 dark:bg-gray-900 md:flex-row md:items-center md:justify-between">
                <div>
                    <h1 class="text-xl font-black text-gray-900 dark:text-white">Inbox FI-OGP GoLive</h1>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Unggah dokumen pendukung GoLive untuk LOP PT 3.</p>
                </div>
                <form method="GET" action="{{ route('admin-mitra.golive.index') }}" class="flex w-full gap-2 md:w-auto">
                    <input type="hidden" name="per_page" value="{{ $perPage }}">
                    <input type="search" name="search" value="{{ $search }}" aria-label="Cari LOP, IHLD, atau STO"
                           placeholder="Cari LOP, IHLD, STO..."
                           class="h-11 min-w-0 flex-1 rounded-xl border-gray-300 bg-gray-50 px-3 text-sm dark:border-gray-700 dark:bg-gray-800 md:w-64">
                    <button type="submit" class="h-11 rounded-xl bg-blue-600 px-4 text-sm font-semibold text-white hover:bg-blue-700">Cari</button>
                </form>
            </div>

            @if(blank(auth()->user()->mitra_name))
                <p class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-200">
                    Hubungi Superadmin untuk mengisi Nama Mitra pada akun Anda.
                </p>
            @endif

            <section aria-labelledby="mitra-golive-queue" class="overflow-hidden rounded-3xl border border-gray-200 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-900">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 px-5 py-4 dark:border-gray-800">
                    <h2 id="mitra-golive-queue" class="text-base font-black text-gray-900 dark:text-white">Antrean Unggah FI-OGP</h2>
                    <label class="flex items-center gap-2 rounded-lg border border-gray-200 bg-gray-50 px-3 py-1.5 text-xs text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400">
                        Tampilkan
                        <select onchange="window.location.href = this.value" class="cursor-pointer border-none bg-transparent p-0 pr-5 text-xs font-bold text-gray-900 focus:ring-0 dark:text-white">
                            @foreach([10, 20, 50, 100] as $size)
                                <option value="{{ request()->fullUrlWithQuery(['per_page' => $size, 'page' => 1]) }}" @selected($perPage === $size)>{{ $size }}</option>
                            @endforeach
                        </select>
                        baris
                    </label>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="border-b border-gray-200 bg-gray-50 text-left text-[11px] font-black uppercase tracking-wider text-gray-500 dark:border-gray-800 dark:bg-gray-950 dark:text-gray-400">
                            <tr>
                                <th scope="col" class="px-5 py-3">Nama LOP</th>
                                <th scope="col" class="px-5 py-3">Lokasi</th>
                                <th scope="col" class="px-5 py-3">Kelengkapan FI-OGP</th>
                                <th scope="col" class="px-5 py-3">Status</th>
                                <th scope="col" class="px-5 py-3 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @forelse($items as $item)
                                @php
                                    $target = $item->lop;
                                    $complete = $target->goliveSubmission?->uploadedCategoryCount() ?? 0;
                                @endphp
                                <tr class="transition hover:bg-gray-50 dark:hover:bg-gray-800/60">
                                    <td class="min-w-[220px] px-5 py-4">
                                        <p class="font-black text-gray-900 dark:text-white">{{ $target->lop_name }}</p>
                                        <p class="mt-1 font-mono text-xs text-gray-500 dark:text-gray-400">PID {{ $target->project?->pid ?: '—' }} · IHLD {{ $target->id_ihld ?: '—' }}</p>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4">
                                        <p class="font-bold">{{ $target->branch ?: '—' }}</p>
                                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">STO {{ $target->sto ?: '—' }}</p>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4">{{ $complete }}/4 kategori</td>
                                    <td class="whitespace-nowrap px-5 py-4">
                                        <span @class([
                                            'rounded-lg px-2.5 py-1 text-xs font-bold',
                                            'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200' => $complete < 4,
                                            'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200' => $complete === 4,
                                        ])>{{ match ($complete) { 0 => 'Siap unggah', 4 => 'Draft lengkap', default => 'Draft' } }}</span>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4 text-center">
                                        <a href="{{ route('admin-mitra.golive.show', $target) }}" class="inline-flex rounded-lg bg-blue-600 px-3 py-2 text-xs font-bold text-white hover:bg-blue-700">Buka dokumen</a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-5 py-10 text-center text-gray-500 dark:text-gray-400">
                                        {{ $search !== '' ? 'LOP tidak ditemukan dalam antrean.' : 'Belum ada LOP yang siap untuk FI-OGP GoLive.' }}
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if($items->hasPages())
                    <div class="border-t border-gray-200 p-4 dark:border-gray-800">{{ $items->links() }}</div>
                @endif
            </section>
        @else
            @include('admin-mitra.golive-documents')
        @endisset
    </div>
@endsection

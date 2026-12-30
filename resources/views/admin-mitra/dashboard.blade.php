@extends('layouts.sdi', ['adminMitraPortal' => true])

@section('content')
    @php
        $statuses = [
            'ready' => ['label' => 'Siap unggah', 'color' => 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-200'],
            'draft' => ['label' => 'Draft dokumen', 'color' => 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200'],
            'waiting' => ['label' => 'Menunggu SDI', 'color' => 'bg-indigo-100 text-indigo-800 dark:bg-indigo-950 dark:text-indigo-200'],
            'golive' => ['label' => 'Sudah GoLive', 'color' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200'],
        ];
    @endphp

    <div class="container mx-auto space-y-6 px-4 py-6">
        <div class="flex flex-wrap items-center justify-between gap-4 rounded-lg border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-800 dark:bg-gray-900">
            <div>
                <h1 class="text-xl font-black text-gray-900 dark:text-white">Rekap FI-OGP GoLive PT 3</h1>
                @if(filled(auth()->user()->mitra_name))
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">{{ auth()->user()->mitra_name }} · {{ number_format(array_sum($counts), 0, ',', '.') }} LOP</p>
                @endif
            </div>
            <a href="{{ route('admin-mitra.golive.index') }}" class="inline-flex rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">
                Buka Inbox FI-OGP
            </a>
        </div>

        @if(blank(auth()->user()->mitra_name))
            <p class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-200">
                Hubungi Superadmin untuk mengisi Nama Mitra pada akun Anda.
            </p>
        @endif

        <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-4" aria-label="Ringkasan status FI-OGP GoLive">
            @foreach($statuses as $key => $status)
                <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-800 dark:bg-gray-900 lg:p-5">
                    <dt class="text-sm font-semibold text-gray-700 dark:text-gray-300">{{ $status['label'] }}</dt>
                    <dd class="mt-3 inline-flex min-w-12 justify-center rounded-xl px-3 py-1 text-2xl font-black {{ $status['color'] }}">
                        {{ number_format($counts[$key], 0, ',', '.') }}
                    </dd>
                </div>
            @endforeach
        </dl>

        <section aria-labelledby="mitra-golive-recent" class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-900">
            <div class="border-b border-gray-200 px-5 py-4 dark:border-gray-800">
                <h2 id="mitra-golive-recent" class="text-base font-black text-gray-900 dark:text-white">Perkembangan LOP terbaru</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="border-b border-gray-200 bg-gray-50 text-left text-[11px] font-black uppercase tracking-wider text-gray-500 dark:border-gray-800 dark:bg-gray-950 dark:text-gray-400">
                        <tr>
                            <th scope="col" class="px-5 py-3">Nama LOP</th>
                            <th scope="col" class="px-5 py-3">Lokasi</th>
                            <th scope="col" class="px-5 py-3">Dokumen</th>
                            <th scope="col" class="px-5 py-3">Status</th>
                            <th scope="col" class="px-5 py-3">Diperbarui</th>
                            <th scope="col" class="px-5 py-3 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse($recent as $item)
                            @php($lop = $item['lop'])
                            <tr class="transition hover:bg-gray-50 dark:hover:bg-gray-800/60">
                                <td class="min-w-[220px] px-5 py-4">
                                    <p class="font-black text-gray-900 dark:text-white">{{ $lop->lop_name }}</p>
                                    <p class="mt-1 font-mono text-xs text-gray-500 dark:text-gray-400">IHLD {{ $lop->id_ihld ?: '—' }}</p>
                                </td>
                                <td class="whitespace-nowrap px-5 py-4">
                                    <p class="font-semibold">{{ $lop->branch ?: '—' }}</p>
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">STO {{ $lop->sto ?: '—' }}</p>
                                </td>
                                <td class="whitespace-nowrap px-5 py-4">{{ $item['documents'] }}/4 kategori</td>
                                <td class="whitespace-nowrap px-5 py-4">
                                    <span class="rounded-lg px-2.5 py-1 text-xs font-bold {{ $statuses[$item['status']]['color'] }}">{{ $statuses[$item['status']]['label'] }}</span>
                                </td>
                                <td class="whitespace-nowrap px-5 py-4 text-xs text-gray-600 dark:text-gray-300">{{ $item['date']?->format('d/m/Y H:i') ?? '—' }}</td>
                                <td class="whitespace-nowrap px-5 py-4 text-center">
                                    <a href="{{ route('admin-mitra.golive.show', $lop) }}" class="rounded-lg bg-blue-600 px-3 py-2 text-xs font-bold text-white hover:bg-blue-700">
                                        {{ in_array($item['status'], ['ready', 'draft'], true) ? 'Buka dokumen' : 'Lihat dokumen' }}
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-5 py-10 text-center text-gray-500 dark:text-gray-400">Belum ada LOP dalam rekap FI-OGP GoLive.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection

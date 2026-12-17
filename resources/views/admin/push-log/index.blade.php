@extends('layouts.admin')

@section('title', 'Log Push Notification')

@section('content')
@php
    $statusMeta = [
        'sent' => ['Terkirim', 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300'],
        'partial' => ['Sebagian', 'bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-300'],
        'pending' => ['Antre', 'bg-blue-50 text-blue-700 dark:bg-blue-500/10 dark:text-blue-300'],
        'failed' => ['Gagal', 'bg-red-50 text-red-700 dark:bg-red-500/10 dark:text-red-300'],
        'no_device' => ['Tanpa perangkat', 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300'],
        'disabled' => ['Dry-run', 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300'],
    ];
    $categoryLabel = ['task' => 'Tugas', 'sla' => 'Reminder SLA', 'escalation' => 'Eskalasi', 'test' => 'Uji'];
    $total = $summary->sum();
@endphp

<div class="space-y-5">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-xl font-bold text-slate-900 dark:text-white">Log Push Notification</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">Tugas, reminder SLA (H-3 · H-1 · H · &gt;H), dan eskalasi L1–L4. Satu baris = satu penerima.</p>
        </div>
        <form method="POST" action="{{ route('pwa.push.test') }}">
            @csrf
            <button type="submit" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800">
                Kirim uji ke perangkat saya
            </button>
        </form>
    </div>

    @if(session('success'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200">{{ session('success') }}</div>
    @endif

    {{-- Status konfigurasi --}}
    <div class="grid gap-3 md:grid-cols-3">
        <div class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Pengiriman</p>
            <p class="mt-1 text-sm font-bold {{ $pushEnabled ? 'text-emerald-600' : 'text-amber-600' }}">
                {{ $pushEnabled ? 'Aktif (PUSH_ENABLED=true)' : 'Dry-run · hanya dicatat' }}
            </p>
            <p class="mt-1 text-xs text-slate-500">Firebase: {{ $firebaseConfigured ? 'terkonfigurasi' : 'belum dikonfigurasi' }}</p>
        </div>
        <div class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Perangkat aktif</p>
            <p class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">{{ number_format($devices['active']) }}</p>
            <p class="text-xs text-slate-500">{{ $devices['users'] }} akun · {{ $devices['revoked_7d'] }} dicabut 7 hari · {{ $devices['failed_24h'] }} gagal kirim 24 jam</p>
        </div>
        <div class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Reminder SLA terakhir</p>
            <p class="mt-1 text-sm font-bold text-slate-900 dark:text-white">{{ $lastSlaRun ? \Carbon\Carbon::parse($lastSlaRun)->translatedFormat('d M Y H:i') : 'Belum pernah' }}</p>
            <p class="text-xs text-slate-500">Terjadwal harian pukul {{ config('push.sla.run_at') }} WIB</p>
        </div>
    </div>

    {{-- Ringkasan periode --}}
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-8">
        <div class="rounded-lg border border-slate-200 bg-white p-3 dark:border-slate-800 dark:bg-slate-900">
            <p class="text-[11px] text-slate-500">Total</p>
            <p class="text-lg font-bold text-slate-900 dark:text-white">{{ number_format($total) }}</p>
        </div>
        @foreach(['sent', 'partial', 'failed', 'no_device', 'disabled'] as $status)
            <a href="{{ request()->fullUrlWithQuery(['status' => $status, 'page' => null]) }}" class="rounded-lg border border-slate-200 bg-white p-3 hover:border-blue-300 dark:border-slate-800 dark:bg-slate-900">
                <p class="text-[11px] text-slate-500">{{ $statusMeta[$status][0] }}</p>
                <p class="text-lg font-bold text-slate-900 dark:text-white">{{ number_format($summary[$status] ?? 0) }}</p>
            </a>
        @endforeach
        <div class="rounded-lg border border-slate-200 bg-white p-3 dark:border-slate-800 dark:bg-slate-900">
            <p class="text-[11px] text-slate-500">Dibuka</p>
            <p class="text-lg font-bold text-slate-900 dark:text-white">{{ number_format($opened) }}</p>
        </div>
        <div class="rounded-lg border border-slate-200 bg-white p-3 dark:border-slate-800 dark:bg-slate-900">
            <p class="text-[11px] text-slate-500">Per level</p>
            <p class="text-xs font-semibold text-slate-700 dark:text-slate-200">
                @foreach(['L1', 'L2', 'L3', 'L4'] as $level){{ $level }}: {{ $byLevel[$level] ?? 0 }}@if(! $loop->last) · @endif @endforeach
            </p>
        </div>
    </div>

    {{-- Filter --}}
    <form method="GET" class="grid gap-3 rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900 md:grid-cols-6">
        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Cari judul, isi, penerima" aria-label="Cari"
               class="rounded-lg border-slate-200 text-sm dark:border-slate-700 dark:bg-slate-950 md:col-span-2">
        <select name="category" aria-label="Kategori" class="rounded-lg border-slate-200 text-sm dark:border-slate-700 dark:bg-slate-950">
            <option value="">Semua kategori</option>
            @foreach($categoryLabel as $value => $label)
                <option value="{{ $value }}" @selected(($filters['category'] ?? '') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <select name="level" aria-label="Level" class="rounded-lg border-slate-200 text-sm dark:border-slate-700 dark:bg-slate-950">
            <option value="">Semua level</option>
            @foreach(['L1', 'L2', 'L3', 'L4'] as $level)
                <option value="{{ $level }}" @selected(($filters['level'] ?? '') === $level)>{{ $level }} · {{ $level === 'L1' ? 'Mitra/Teknisi' : config("push.levels.{$level}.label") }}</option>
            @endforeach
        </select>
        <select name="status" aria-label="Status" class="rounded-lg border-slate-200 text-sm dark:border-slate-700 dark:bg-slate-950">
            <option value="">Semua status</option>
            @foreach($statusMeta as $value => [$label])
                <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <div class="flex gap-2">
            <input type="date" name="from" value="{{ $filters['from'] }}" aria-label="Dari tanggal" class="w-full rounded-lg border-slate-200 text-sm dark:border-slate-700 dark:bg-slate-950">
            <input type="date" name="to" value="{{ $filters['to'] }}" aria-label="Sampai tanggal" class="w-full rounded-lg border-slate-200 text-sm dark:border-slate-700 dark:bg-slate-950">
        </div>
        <div class="flex gap-2 md:col-span-6">
            <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Terapkan</button>
            <a href="{{ route('admin.push-log') }}" class="rounded-lg border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">Reset</a>
        </div>
    </form>

    {{-- Tabel --}}
    <div class="overflow-hidden rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm dark:divide-slate-800">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500 dark:bg-slate-950">
                    <tr>
                        <th class="px-4 py-3">Waktu</th>
                        <th class="px-4 py-3">Penerima</th>
                        <th class="px-4 py-3">Jenis</th>
                        <th class="px-4 py-3">Pesan</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Perangkat</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse($messages as $message)
                        <tr x-data="{ open: false }" class="align-top">
                            <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-500">
                                {{ $message->created_at->translatedFormat('d M H:i') }}
                                @if($message->opened_at)
                                    <span class="mt-1 block text-emerald-600">Dibuka {{ $message->opened_at->translatedFormat('d M H:i') }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-semibold text-slate-800 dark:text-slate-100">{{ $message->user?->name ?? 'User #'.$message->user_id }}</p>
                                <p class="text-xs text-slate-500">{{ $message->user?->role ?? '-' }}</p>
                            </td>
                            <td class="px-4 py-3 text-xs">
                                <span class="font-semibold text-slate-700 dark:text-slate-200">{{ $categoryLabel[$message->category] ?? $message->category }}</span>
                                @if($message->level)<span class="ml-1 rounded bg-slate-100 px-1.5 py-0.5 font-semibold text-slate-700 dark:bg-slate-800 dark:text-slate-200">{{ $message->level }}</span>@endif
                                <p class="mt-1 text-slate-400">{{ $message->event_type }}</p>
                            </td>
                            <td class="max-w-md px-4 py-3">
                                <p class="font-semibold text-slate-800 dark:text-slate-100">{{ $message->title }}</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400">{{ $message->body }}</p>
                                @if($message->lop_type)
                                    <p class="mt-1 text-[11px] text-slate-400">{{ strtoupper($message->lop_type) }} LOP #{{ $message->lop_id }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @php([$label, $class] = $statusMeta[$message->status] ?? [$message->status, 'bg-slate-100 text-slate-600'])
                                <span class="inline-block whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-semibold {{ $class }}">{{ $label }}</span>
                                @if($message->last_error)
                                    <p class="mt-1 max-w-[16rem] text-[11px] text-slate-500">{{ $message->last_error }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-600 dark:text-slate-300">
                                {{ $message->devices_sent }}/{{ $message->devices_total }}
                                @if($message->deliveries->isNotEmpty())
                                    <button type="button" @click="open = !open" :aria-expanded="open" class="ml-1 font-semibold text-blue-600 hover:underline">detail</button>
                                    <div x-show="open" x-cloak style="display: none" class="mt-2 space-y-1">
                                        @foreach($message->deliveries as $delivery)
                                            <p class="rounded bg-slate-50 px-2 py-1 dark:bg-slate-950">
                                                <span class="font-semibold">{{ $delivery->status }}</span>
                                                {{ $delivery->http_status ? '· HTTP '.$delivery->http_status : '' }}
                                                · {{ $delivery->device?->platform ?? 'perangkat #'.$delivery->push_device_id }}
                                                · {{ $delivery->attempted_at->translatedFormat('d M H:i:s') }}
                                                @if($delivery->error)<span class="block text-red-600">{{ $delivery->error }}</span>@endif
                                            </p>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-sm text-slate-500">Belum ada push pada periode ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-4 py-3 dark:border-slate-800">{{ $messages->links() }}</div>
    </div>
</div>
@endsection

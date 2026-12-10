@extends('layouts.admin')

@section('content')
@php
    $field = 'w-full rounded-lg border-slate-300 bg-white text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-white';
    $container = 'rounded-lg border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900';
    $button = 'rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-50';
@endphp
<div class="mx-auto max-w-screen-2xl space-y-5 text-slate-900 dark:text-slate-100" x-data="{ action: '', lopName: '' }">
    <header>
        <h1 class="text-2xl font-black">Inbox Waspang TIF</h1>
        <p class="text-sm text-slate-500 dark:text-slate-400">
            Area {{ auth()->user()->area_id ?: '—' }} · {{ auth()->user()->region ?: '—' }} · {{ auth()->user()->branch ?: '—' }}
        </p>
    </header>
    @include('admin.preparation.inbox-tabs')
    @if(session('success') || $errors->any())
        <p role="status" class="{{ $container }} p-4 text-sm">{{ session('success') ?? $errors->first() }}</p>
    @endif

    <form method="get" action="{{ route('pt3.preparation.index') }}" class="{{ $container }} flex flex-wrap items-end gap-3 p-4">
        <input type="hidden" name="category" value="{{ $category }}">
        <label class="w-full text-xs font-bold sm:w-72">Cari ID IHLD atau Nama Proyek
            <input name="search" value="{{ $search }}" class="mt-1 {{ $field }}">
        </label>
        <label class="w-full text-xs font-bold sm:w-60">Penugasan
            <select name="assignment" class="mt-1 {{ $field }}">
                <option value="">Semua penugasan</option>
                <option value="unassigned" @selected($assignment === 'unassigned')>Belum ditugaskan</option>
                <option value="assigned" @selected($assignment === 'assigned')>Sudah ditugaskan</option>
            </select>
        </label>
        <button class="{{ $button }}">Terapkan</button>
    </form>

    <div class="{{ $container }} overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                <tr>
                    <th scope="col" class="px-4 py-3">iHLD LoP ID</th>
                    <th scope="col" class="px-4 py-3">Nama Proyek</th>
                    <th scope="col" class="px-4 py-3">Telkomsel Branch</th>
                    <th scope="col" class="px-4 py-3">Status Order</th>
                    <th scope="col" class="px-4 py-3">Penugasan</th>
                    <th scope="col" class="px-4 py-3">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
                @forelse($lops as $lop)
                    <tr>
                        <td class="px-4 py-3 font-semibold">{{ $lop->id_ihld }}</td>
                        <td class="min-w-56 px-4 py-3">
                            {{ $lop->project?->project_name ?? $lop->lop_name }}
                            <details class="mt-1">
                                <summary class="cursor-pointer text-xs font-semibold text-blue-700 dark:text-blue-400">Rincian IHLD</summary>
                                <div class="pt-2">
                                    @include('admin.preparation.ihld-metadata', ['metadata' => $lop->ihldMetadata, 'batch' => $lop->batch, 'sto' => $lop->sto])
                                </div>
                            </details>
                        </td>
                        <td class="px-4 py-3">{{ $lop->branch }}</td>
                        <td class="px-4 py-3">{{ $lop->ihldMetadata->status_order ?? '—' }}</td>
                        <td class="px-4 py-3">{{ $lop->assignment?->teknisi?->name ?? 'Belum ditugaskan' }}</td>
                        <td class="px-4 py-3">
                            @if($lop->canAssignImportedMitra())
                                <button type="button" @click="action = @js(route('waspang-tif.pt2.assign', $lop)); lopName = @js($lop->lop_name)"
                                        class="whitespace-nowrap text-sm font-bold text-blue-700 hover:underline dark:text-blue-400">Assign Mitra</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">Belum ada LOP pada daftar ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $lops->links() }}

    <div x-cloak x-show="action !== ''" @keydown.escape.window="action = ''" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4" @click.self="action = ''">
        <section role="dialog" aria-modal="true" aria-labelledby="assign-pt2-title" class="{{ $container }} w-full max-w-md p-5 shadow-lg">
            <h2 id="assign-pt2-title" class="text-lg font-bold">Assign Mitra</h2>
            <p class="mb-4 text-sm text-slate-500 dark:text-slate-400" x-text="lopName"></p>
            <form method="post" :action="action" class="space-y-4">
                @csrf
                <label class="block text-sm font-semibold">PIC Mitra
                    <select name="mitra_id" required class="mt-1 {{ $field }}">
                        <option value="">Pilih akun Mitra</option>
                        @foreach($mitraOptions as $mitra)
                            <option value="{{ $mitra->getKey() }}">{{ $mitra->name }}{{ $mitra->branch ? ' · '.$mitra->branch : '' }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="flex items-center justify-end gap-3">
                    <button type="button" class="text-sm font-semibold" @click="action = ''">Batal</button>
                    <button class="{{ $button }}" @disabled($mitraOptions->isEmpty())>Assign Mitra</button>
                </div>
            </form>
        </section>
    </div>
</div>
@endsection

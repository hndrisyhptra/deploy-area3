@extends('layouts.admin')

@section('content')
@php
    $field = 'mt-1 w-full rounded-lg border-gray-300 bg-white text-sm focus:border-blue-500 focus:ring-blue-500 dark:border-gray-700 dark:bg-gray-950 dark:text-white';
    $button = 'inline-flex h-10 items-center justify-center gap-2 rounded-lg px-4 text-sm font-semibold';
    $primaryButton = $button.' bg-blue-600 text-white hover:bg-blue-700';
    $secondaryButton = $button.' border border-gray-300 text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-200 dark:hover:bg-gray-800';
    $dialog = 'fixed inset-0 m-auto h-fit max-h-[90dvh] w-[calc(100%-2rem)] max-w-lg rounded-lg border border-gray-200 bg-white p-0 text-gray-900 shadow-xl backdrop:bg-gray-950/50 dark:border-gray-700 dark:bg-gray-900 dark:text-white';
    $addForm = [
        'id' => null, 'code' => '', 'name' => '', 'description' => '', 'codeLocked' => false,
        'url' => route('admin.users.roles.store'),
    ];
    $retryRole = $errors->hasAny(['code', 'name', 'description']) && is_scalar(old('role_editor_id'))
        ? $roles->getCollection()->find(old('role_editor_id'))
        : null;
    $formForRole = fn ($role) => [
        'id' => $role->getKey(), 'code' => $role->code, 'name' => $role->name,
        'description' => $role->description ?? '', 'codeLocked' => $role->isSystemRole() || $role->users_count > 0,
        'url' => route('admin.users.roles.update', $role),
    ];
    $retryForm = null;
    if ($errors->hasAny(['code', 'name', 'description'])) {
        $retryForm = $retryRole ? $formForRole($retryRole) : $addForm;
        foreach (['code', 'name', 'description'] as $key) {
            if (is_string(old($key)) && ($key !== 'code' || ! $retryForm['codeLocked'])) {
                $retryForm[$key] = old($key);
            }
        }
    }
@endphp

<div class="space-y-5" x-data="roleEditor()" x-init="const retry = @js($retryForm); if (retry) $nextTick(() => openEditor(retry, true))">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-900 dark:text-white">User Management</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400">Kelola akun dan hak akses pengguna sistem</p>
        </div>
        <button type="button" @click="openEditor(@js($addForm))" class="{{ $primaryButton }}">
            <svg aria-hidden="true" class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
            </svg>
            Tambah Role
        </button>
    </header>

    @include('admin.users.partials.tabs')

    <form method="get" action="{{ route('admin.users.roles.index') }}"
          class="flex flex-wrap items-end gap-3 rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
        <label class="min-w-48 flex-1 text-sm font-semibold text-gray-700 dark:text-gray-200">
            Cari Role
            <input type="search" name="search" value="{{ $search }}" maxlength="100" placeholder="Nama atau kode role" class="{{ $field }}">
        </label>
        <button class="{{ $primaryButton }}">Cari</button>
        @if($search !== '')
            <a href="{{ route('admin.users.roles.index') }}" class="{{ $secondaryButton }}">Reset</a>
        @endif
    </form>

    <section class="overflow-hidden rounded-lg border border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900">
        <div class="border-b border-gray-200 px-4 py-3 dark:border-gray-800">
            <h2 class="text-sm font-bold">Daftar Role</h2>
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Pengguna hanya dapat diberi role dengan akses yang sudah tersedia di aplikasi.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-gray-50 text-gray-700 dark:bg-gray-800 dark:text-gray-200">
                    <tr>
                        <th scope="col" class="px-4 py-3">Nama Role</th>
                        <th scope="col" class="px-4 py-3">Kode</th>
                        <th scope="col" class="px-4 py-3">Akses</th>
                        <th scope="col" class="px-4 py-3 text-center">Pengguna</th>
                        <th scope="col" class="px-4 py-3 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 dark:divide-gray-800">
                    @forelse($roles as $role)
                        @php
                            $system = $role->isSystemRole();
                            $canDelete = ! $system && (int) $role->users_count === 0;
                            $icon = 'inline-flex h-8 w-8 items-center justify-center rounded-lg border transition focus-visible:outline-2 focus-visible:outline-blue-600';
                        @endphp
                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50">
                            <td class="min-w-56 px-4 py-3">
                                <p class="font-bold">{{ $role->name }}</p>
                                @if($role->description)
                                    <p class="mt-0.5 max-w-xl break-words text-xs text-gray-500 dark:text-gray-400">{{ $role->description }}</p>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 font-mono text-xs text-gray-600 dark:text-gray-300">{{ $role->code }}</td>
                            <td class="whitespace-nowrap px-4 py-3">
                                <span class="inline-flex rounded-lg px-2.5 py-1 text-xs font-semibold
                                    {{ $system ? 'bg-blue-50 text-blue-700 dark:bg-blue-950/60 dark:text-blue-300' : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300' }}">
                                    {{ $system ? 'Role sistem' : 'Belum dikonfigurasi' }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-center tabular-nums">{{ $role->users_count }}</td>
                            <td class="px-4 py-3">
                                <div class="flex items-center justify-center gap-2">
                                    <button type="button" @click="openEditor(@js($formForRole($role)))" title="Edit role" aria-label="Edit role {{ $role->name }}"
                                            class="{{ $icon }} border-gray-200 text-gray-600 hover:bg-gray-100 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">
                                        <svg aria-hidden="true" class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                        </svg>
                                    </button>
                                    @if($canDelete)
                                        <button type="button" @click="openDelete(@js(route('admin.users.roles.destroy', $role)), @js($role->name))" title="Hapus role" aria-label="Hapus role {{ $role->name }}"
                                                class="{{ $icon }} border-red-200 bg-red-50 text-red-700 hover:bg-red-100 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300 dark:hover:bg-red-950">
                                            <svg aria-hidden="true" class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                            </svg>
                                        </button>
                                    @else
                                        <span class="{{ $icon }} border-transparent text-gray-400" title="{{ $system ? 'Kode role sistem dilindungi' : 'Role masih digunakan' }}">
                                            <svg aria-hidden="true" class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 11V8a4 4 0 018 0v3m-9 0h10a2 2 0 012 2v5a2 2 0 01-2 2H7a2 2 0 01-2-2v-5a2 2 0 012-2z"/>
                                            </svg>
                                        </span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-8 text-center text-gray-500 dark:text-gray-400">Belum ada role yang cocok.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($roles->hasPages())
            <div class="border-t border-gray-200 px-4 py-3 dark:border-gray-800">{{ $roles->links() }}</div>
        @endif
    </section>

    @include('admin.users.partials.role-dialogs')
</div>
@endsection

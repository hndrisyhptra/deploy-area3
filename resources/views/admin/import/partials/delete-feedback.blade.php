@if(session('master_delete_error'))
    <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200">
        {{ session('master_delete_error') }}
    </div>
@elseif(session('master_delete_success'))
    <div role="status" class="rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm font-medium text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
        {{ session('master_delete_success') }}
    </div>
@endif

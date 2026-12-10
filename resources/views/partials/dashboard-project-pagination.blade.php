<div x-show="!loading && !error && lastPage > 1"
     class="flex items-center justify-between gap-3 border-t border-slate-200 px-4 py-3 text-xs font-semibold dark:border-slate-700">
    <button type="button" :disabled="page <= 1" @click="show(current, page - 1)"
            class="rounded-lg border border-slate-300 px-3 py-1.5 disabled:opacity-40 dark:border-slate-700">Sebelumnya</button>
    <span x-text="page + ' / ' + lastPage"></span>
    <button type="button" :disabled="page >= lastPage" @click="show(current, page + 1)"
            class="rounded-lg border border-slate-300 px-3 py-1.5 disabled:opacity-40 dark:border-slate-700">Berikutnya</button>
</div>

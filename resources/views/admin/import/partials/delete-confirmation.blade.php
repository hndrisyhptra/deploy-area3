<dialog x-data="{ target: {}, submitting: false }"
        @master-data-delete.window="target = $event.detail; submitting = false; $el.showModal()"
        aria-labelledby="master-delete-title" aria-describedby="master-delete-description"
        data-master-delete-dialog
        class="m-auto w-[calc(100%-2rem)] max-w-md rounded-lg border border-slate-200 bg-white p-0 text-slate-900 shadow-xl backdrop:bg-slate-900/60 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
    <form method="POST" :action="target.url" @submit="submitting = true" class="space-y-5 p-6">
        @csrf
        @method('DELETE')
        <div>
            <h2 id="master-delete-title" class="text-lg font-bold" x-text="target.title"></h2>
            <p class="mt-1 break-words text-sm font-semibold" x-text="target.label"></p>
            <p id="master-delete-description" class="mt-3 text-sm text-slate-600 dark:text-slate-300">
                <span x-text="target.description"></span> Tindakan ini tidak dapat dibatalkan.
            </p>
        </div>
        <div class="flex justify-end gap-2">
            <button type="button" autofocus @click="$el.closest('dialog').close()"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">
                Batal
            </button>
            <button type="submit" :disabled="submitting"
                    class="rounded-lg bg-red-700 px-4 py-2 text-sm font-semibold text-white hover:bg-red-800 disabled:opacity-60">
                Ya, hapus
            </button>
        </div>
    </form>
</dialog>

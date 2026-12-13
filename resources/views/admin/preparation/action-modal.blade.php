<div x-data="preparationActionModal(@js($wide ?? false))" @preparation-action.window="show($event.detail)">
    <dialog x-ref="dialog" @click.self="$refs.dialog.close()" @close="requestId++"
            aria-labelledby="preparation-action-title"
            class="m-auto max-h-[90dvh] w-[calc(100%-2rem)] rounded-lg border border-slate-200 bg-white p-0 text-slate-900 shadow-xl backdrop:bg-slate-950/50 dark:border-slate-700 dark:bg-slate-900 dark:text-white"
            :class="['Timeline', 'View BOQ'].includes(title) ? 'max-w-6xl' : (wide && title === 'Detail LOP' ? 'max-w-4xl' : 'max-w-lg')">
        <div>
            <header class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-700">
                <h2 id="preparation-action-title" class="text-lg font-bold" x-text="title"></h2>
                <button type="button" autofocus @click="$refs.dialog.close()" aria-label="Tutup modal"
                        class="flex h-9 w-9 items-center justify-center rounded-lg text-xl hover:bg-slate-100 dark:hover:bg-slate-800">×</button>
            </header>
            <p x-show="loading" role="status" class="p-5 text-sm text-slate-500 dark:text-slate-400">Memuat data LOP…</p>
            <p x-show="error" role="alert" x-text="error" class="p-5 text-sm text-slate-600 dark:text-slate-300"></p>
            <div x-html="content" @click="paginate($event)"></div>
        </div>
    </dialog>
</div>

@once
    @push('scripts')
        <script>
            function positionPreparationMenu(button) {
                const menu = document.getElementById(button.getAttribute('popovertarget'));
                requestAnimationFrame(() => {
                    if (!menu.matches(':popover-open')) return;
                    const rect = button.getBoundingClientRect();
                    const left = Math.max(8, rect.right - menu.offsetWidth);
                    const top = rect.bottom + menu.offsetHeight + 12 <= window.innerHeight
                        ? rect.bottom + 4
                        : Math.max(8, rect.top - menu.offsetHeight - 4);
                    menu.style.left = left + 'px';
                    menu.style.top = top + 'px';
                });
            }

            function preparationActionModal(wide) {
                return {
                    wide,
                    requestId: 0,
                    title: '',
                    content: '',
                    error: '',
                    loading: false,

                    paginate(event) {
                        const link = event.target.closest('[data-modal-pagination] a[href]');
                        if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
                        event.preventDefault();
                        this.show({ url: link.href, title: this.title });
                    },

                    async show({ url, title }) {
                        const requestId = ++this.requestId;
                        this.title = title;
                        this.content = '';
                        this.error = '';
                        this.loading = true;
                        if (!this.$refs.dialog.open) this.$refs.dialog.showModal();

                        try {
                            const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                            if (!response.ok || response.redirected) {
                                throw new Error(response.status === 409
                                    ? 'Status LOP sudah berubah. Muat ulang daftar untuk melihat aksi yang tersedia.'
                                    : 'Data LOP gagal dimuat. Muat ulang halaman dan coba lagi.');
                            }
                            const html = await response.text();
                            if (requestId === this.requestId) this.content = html;
                        } catch (error) {
                            if (requestId === this.requestId) this.error = error.message;
                        } finally {
                            if (requestId === this.requestId) this.loading = false;
                        }
                    },
                };
            }
        </script>
    @endpush
@endonce

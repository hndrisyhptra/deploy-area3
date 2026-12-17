<dialog x-ref="approvalDialog" aria-labelledby="closing-approval-title"
        @click.self="close()" @cancel="if (saving) $event.preventDefault()"
        class="m-auto max-h-[90dvh] w-[calc(100%-2rem)] max-w-2xl overflow-y-auto rounded-lg border border-slate-200 bg-white p-0 text-slate-900 shadow-xl backdrop:bg-slate-950/60 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
    <header class="sticky top-0 z-10 flex items-center justify-between gap-4 border-b border-slate-200 bg-white px-5 py-4 dark:border-slate-700 dark:bg-slate-900 sm:px-6">
        <div class="flex min-w-0 items-center gap-3">
            <span aria-hidden="true" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-blue-700 dark:bg-blue-950 dark:text-blue-300">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 22s7-3 7-9V5l-7-3-7 3v8c0 6 7 9 7 9zM9 12l2 2 4-4"/>
                </svg>
            </span>
            <h2 id="closing-approval-title" class="text-base font-bold sm:text-lg" x-text="request?.title"></h2>
        </div>
        <button type="button" autofocus @click="close()" :disabled="saving" aria-label="Tutup modal" title="Tutup modal"
                class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-500 disabled:opacity-50 dark:text-slate-300 dark:hover:bg-slate-800">
            <svg aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                <path d="m6 6 12 12M18 6 6 18"/>
            </svg>
        </button>
    </header>

    <div class="space-y-4 px-5 py-5 sm:px-6">
        <section aria-label="Ringkasan LOP" class="rounded-lg border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-800/60">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <h3 class="min-w-0 break-words text-sm font-bold" x-text="request?.name"></h3>
                <span class="rounded-lg bg-blue-50 px-2 py-1 text-xs font-semibold text-blue-700 dark:bg-blue-950 dark:text-blue-300" x-text="request?.status"></span>
            </div>
            <dl class="mt-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-3">
                @foreach(['ID IHLD' => 'ihld', 'Kategori' => 'program', 'Branch' => 'branch', 'Diajukan oleh' => 'requester', 'Waktu pengajuan' => 'requestedAt'] as $label => $fieldKey)
                    <div class="min-w-0">
                        <dt class="text-xs text-slate-500 dark:text-slate-400">{{ $label }}</dt>
                        <dd class="break-words font-medium" x-text="request?.{{ $fieldKey }} || '—'"></dd>
                    </div>
                @endforeach
                @foreach(['Disetujui oleh' => 'approver', 'Waktu persetujuan' => 'approvedAt'] as $label => $fieldKey)
                    <template x-if="request?.approvedAt">
                        <div class="min-w-0">
                            <dt class="text-xs text-slate-500 dark:text-slate-400">{{ $label }}</dt>
                            <dd class="break-words font-medium" x-text="request.{{ $fieldKey }}"></dd>
                        </div>
                    </template>
                @endforeach
            </dl>
        </section>

        <template x-if="request?.sla">
            <section aria-labelledby="closing-sla-title" class="rounded-lg border border-slate-200 p-4 dark:border-slate-700">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 id="closing-sla-title" class="text-sm font-bold">SLA Closing · 7 hari</h3>
                    <span class="rounded-lg px-2 py-1 text-xs font-semibold"
                          :class="request.sla.overdue ? 'bg-amber-50 text-amber-800 dark:bg-amber-950 dark:text-amber-200' : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200'"
                          x-text="request.sla.status"></span>
                </div>
                <dl class="mt-3 grid grid-cols-2 gap-3 text-xs sm:grid-cols-3">
                    @foreach(['GoLive' => 'startedAt', 'Tenggat' => 'due', 'Rekon BAUT' => 'finishedAt'] as $label => $fieldKey)
                        <div>
                            <dt class="text-slate-500 dark:text-slate-400">{{ $label }}</dt>
                            <dd class="mt-1 font-semibold" x-text="request.sla.{{ $fieldKey }} ?? '—'"></dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        </template>

        <section aria-labelledby="closing-documents-title" class="rounded-lg border border-slate-200 p-4 dark:border-slate-700">
            <h3 id="closing-documents-title" class="text-sm font-bold">Dokumen Uji Terima</h3>
            <ul class="mt-2 divide-y divide-slate-200 dark:divide-slate-700">
                <template x-for="(url, label) in (request?.documents ?? {})" :key="label">
                    <li class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 py-2.5 last:pb-0">
                        <span class="text-sm font-medium" x-text="label"></span>
                        <template x-if="url">
                            <a :href="url" :aria-label="'Unduh ' + label"
                               class="inline-flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-blue-700 hover:bg-blue-50 dark:border-slate-700 dark:text-blue-300 dark:hover:bg-slate-800">
                                <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12m-4-4 4 4 4-4M5 16v4h14v-4"/></svg>
                                Unduh
                            </a>
                        </template>
                        <span x-show="!url" class="text-xs text-slate-500 dark:text-slate-400">Tanpa lampiran</span>
                    </li>
                </template>
            </ul>
        </section>

        <template x-if="request?.wordActions?.length">
            <section class="rounded-lg border border-slate-200 p-4 dark:border-slate-700">
                <h3 class="mb-2 text-sm font-bold">Dokumen Word</h3>
                <ul class="divide-y divide-slate-200 dark:divide-slate-700">
                    <template x-for="document in request.wordActions" :key="document.kind">
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2 last:pb-0">
                            <div>
                                <p class="text-sm font-semibold" x-text="document.title"></p>
                                <p class="text-xs text-slate-500 dark:text-slate-400" x-text="document.generatedAt ?? 'Belum dibuat'"></p>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <template x-if="document.editUrl">
                                    <a :href="document.editUrl" class="rounded-lg bg-blue-600 px-3 py-2 text-xs font-semibold text-white hover:bg-blue-700"
                                       x-text="'Generate ' + document.kind"></a>
                                </template>
                                <template x-if="document.downloadUrl">
                                    <a :href="document.downloadUrl" class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-blue-700 dark:border-slate-700 dark:text-blue-300"
                                       :aria-label="'Unduh ' + document.kind">Unduh Word</a>
                                </template>
                            </div>
                        </li>
                    </template>
                </ul>
            </section>
        </template>

        <p x-show="request?.reconciliationIssue" x-text="request?.reconciliationIssue" role="status"
           class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200"></p>

        <section x-show="request?.steps?.length" aria-labelledby="closing-stages-title">
            <h3 id="closing-stages-title" class="mb-2 text-sm font-bold">Tahapan Closing</h3>
            <ol class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                <template x-for="step in (request?.steps ?? [])" :key="step.code">
                    <li class="rounded-lg border p-3"
                        :class="step.status === 'Dalam proses' ? 'border-blue-300 bg-blue-50 dark:border-blue-800 dark:bg-blue-950/60' : 'border-slate-200 dark:border-slate-700'"
                        :aria-current="step.status === 'Dalam proses' ? 'step' : null">
                        <p class="text-sm font-semibold" x-text="step.label"></p>
                        <p class="mt-1 text-xs text-slate-600 dark:text-slate-300" x-text="step.status"></p>
                        <p x-show="step.completedAt" class="mt-1 text-xs text-slate-500 dark:text-slate-400" x-text="step.completedAt"></p>
                        <template x-if="step.document">
                            <a :href="step.document" :aria-label="'Unduh ' + step.documentLabel"
                               class="mt-2 inline-block text-xs font-semibold text-blue-700 underline dark:text-blue-300" x-text="step.documentLabel"></a>
                        </template>
                    </li>
                </template>
            </ol>
        </section>

        <form id="closing-case-form" x-ref="approvalForm" x-show="request?.action" :action="request?.action?.url"
              method="POST" enctype="multipart/form-data" @submit.prevent="submit()" class="space-y-4">
            @csrf
            <label x-show="request?.action?.confirmation"
                   class="flex cursor-pointer items-start gap-3 rounded-lg border border-slate-200 bg-slate-50 p-4 text-sm font-medium dark:border-slate-700 dark:bg-slate-800/60">
                <input name="confirmed" type="checkbox" value="1" x-model="confirmed"
                       :required="Boolean(request?.action?.confirmation)" :disabled="!request?.action?.confirmation || saving"
                       class="mt-0.5 rounded border-slate-300 text-blue-600 focus:ring-blue-500 dark:border-slate-600 dark:bg-slate-900">
                <span x-text="request?.action?.confirmation"></span>
            </label>
            <section aria-labelledby="closing-upload-title">
                <h3 id="closing-upload-title" class="text-sm font-semibold">
                    <span x-text="request?.action?.documentLabel"></span>
                    <span class="ml-1 text-xs font-medium text-slate-500 dark:text-slate-400" x-text="request?.action?.fileRequired ? 'Wajib' : 'Opsional'"></span>
                </h3>
                <input id="closing-approval-document" name="document" type="file" data-live-camera="off" :required="request?.action?.fileRequired ?? false"
                       accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png,.webp" aria-describedby="closing-upload-hint"
                       class="peer sr-only" @change="selectFile($event.target)" :disabled="!request?.action || saving">
                <label for="closing-approval-document"
                       class="mt-2 flex min-w-0 cursor-pointer items-center gap-3 rounded-lg border border-dashed border-slate-300 bg-slate-50 p-4 text-sm font-semibold hover:border-blue-400 hover:bg-blue-50 peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-blue-500 peer-disabled:cursor-wait dark:border-slate-600 dark:bg-slate-800/60 dark:hover:border-blue-400 dark:hover:bg-slate-800">
                    <svg aria-hidden="true" class="h-5 w-5 shrink-0 text-blue-700 dark:text-blue-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4m-4 4 4-4 4 4M5 16v4h14v-4"/></svg>
                    <span class="min-w-0 break-all" x-text="fileName || 'Pilih berkas'"></span>
                </label>
                <p id="closing-upload-hint" class="mt-2 text-xs text-slate-500 dark:text-slate-400">
                    PDF, Word, Excel, JPG, PNG, atau WEBP · Maksimal {{ \App\Services\EvidenceUploadLimits::effectiveFileMiB() }} MB
                </p>
            </section>

            <template x-if="error">
                <p role="alert" class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/50 dark:text-red-200" x-text="error"></p>
            </template>
        </form>
    </div>

    <footer class="flex flex-wrap justify-end gap-2 border-t border-slate-200 bg-slate-50 px-5 py-4 dark:border-slate-700 dark:bg-slate-900 sm:px-6">
        <button type="button" @click="close()" :disabled="saving"
                class="rounded-lg border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold hover:bg-slate-100 disabled:opacity-50 dark:border-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700"
                x-text="request?.action ? 'Batal' : 'Tutup'"></button>
        <button type="submit" form="closing-case-form" x-show="request?.action" disabled :disabled="!canSubmit" :aria-busy="saving"
                class="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50"
                x-text="saving ? 'Mengirim…' : request?.action?.submitLabel"></button>
    </footer>
</dialog>

export default function closingCaseModal(fileLimit) {
    return {
        request: null,
        fileName: '',
        confirmed: false,
        error: '',
        saving: false,

        get canSubmit() {
            const action = this.request?.action;
            return Boolean(action && !this.saving
                && (!action.fileRequired || this.fileName)
                && (!action.confirmation || this.confirmed));
        },

        open(request) {
            this.request = request;
            this.fileName = '';
            this.confirmed = false;
            this.error = '';
            this.$refs.approvalForm.reset();
            this.$refs.approvalDialog.showModal();
        },

        close() {
            if (!this.saving) {
                this.$refs.approvalDialog.close();
            }
        },

        selectFile(input) {
            const file = input.files[0];
            this.error = '';
            this.fileName = file?.name ?? '';

            if (file && file.size > fileLimit) {
                this.error = 'Ukuran berkas melebihi batas unggahan. Pilih berkas yang lebih kecil.';
                this.fileName = '';
                input.value = '';
            }
        },

        async submit() {
            if (!this.canSubmit) return;

            const body = new FormData(this.$refs.approvalForm);
            this.error = '';
            this.saving = true;
            try {
                const response = await fetch(this.request.action.url, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    body,
                });
                const data = await response.json().catch(() => null);
                if (!response.ok || response.redirected || !data?.message) {
                    const validationError = Object.values(data?.errors ?? {}).flat()[0];
                    if (response.status === 413) {
                        throw new Error('Ukuran berkas melebihi batas unggahan server.');
                    }
                    if (response.status === 401 || response.status === 419 || response.redirected) {
                        throw new Error('Sesi berakhir. Muat ulang halaman dan masuk kembali.');
                    }
                    throw new Error(validationError ?? 'Permintaan belum berhasil diproses. Coba lagi atau muat ulang daftar.');
                }

                window.location.reload();
            } catch (error) {
                this.error = error instanceof TypeError
                    ? 'Koneksi terputus. Periksa status permintaan sebelum mencoba kembali.'
                    : error.message;
                this.saving = false;
            }
        },
    };
}

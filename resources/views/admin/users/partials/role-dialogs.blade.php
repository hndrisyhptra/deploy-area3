<dialog x-ref="editor" aria-labelledby="role-editor-title" @click.self="$refs.editor.close()" class="{{ $dialog }}">
    <form method="post" :action="form.url">
        @csrf
        <template x-if="form.id">
            <input type="hidden" name="_method" value="PUT">
        </template>
        <input type="hidden" name="role_editor_id" :value="form.id ?? ''">

        <header class="flex items-center justify-between gap-4 border-b border-gray-200 px-5 py-4 dark:border-gray-800">
            <h2 id="role-editor-title" class="text-lg font-bold" x-text="form.id ? 'Edit Role' : 'Tambah Role'"></h2>
            <button type="button" @click="$refs.editor.close()" aria-label="Tutup modal"
                    class="h-9 w-9 rounded-lg text-xl hover:bg-gray-100 dark:hover:bg-gray-800">×</button>
        </header>
        <div class="space-y-4 p-5">
            <label class="block text-sm font-semibold">
                Nama Role
                <input name="name" x-model="form.name" required maxlength="255" autofocus class="{{ $field }}">
                @error('name')
                    <span role="alert" x-show="showErrors" class="mt-1 block text-xs text-red-700 dark:text-red-300">{{ $message }}</span>
                @enderror
            </label>
            <label class="block text-sm font-semibold">
                Kode Role
                <input name="code" x-model="form.code" required :readonly="form.codeLocked"
                       :maxlength="form.codeLocked ? 255 : 64" autocomplete="off"
                       class="{{ $field }} read-only:bg-gray-100 dark:read-only:bg-gray-800">
                <span class="mt-1 block text-xs font-normal text-gray-500 dark:text-gray-400"
                      x-text="form.codeLocked ? 'Kode dilindungi karena digunakan oleh aplikasi atau akun pengguna.' : 'Awali dengan huruf. Gunakan huruf kecil, angka, atau garis bawah.'"></span>
                @error('code')
                    <span role="alert" x-show="showErrors" class="mt-1 block text-xs text-red-700 dark:text-red-300">{{ $message }}</span>
                @enderror
            </label>
            <label class="block text-sm font-semibold">
                Deskripsi
                <textarea name="description" x-model="form.description" maxlength="2000" rows="3" class="{{ $field }}"></textarea>
                @error('description')
                    <span role="alert" x-show="showErrors" class="mt-1 block text-xs text-red-700 dark:text-red-300">{{ $message }}</span>
                @enderror
            </label>
        </div>
        <footer class="flex justify-end gap-2 border-t border-gray-200 px-5 py-4 dark:border-gray-800">
            <button type="button" @click="$refs.editor.close()" class="{{ $secondaryButton }}">Batal</button>
            <button type="submit" class="{{ $primaryButton }}">Simpan Role</button>
        </footer>
    </form>
</dialog>

<dialog x-ref="confirmation" aria-labelledby="role-delete-title" @click.self="$refs.confirmation.close()" class="{{ $dialog }}">
    <form method="post" :action="deletion.url">
        @csrf
        @method('DELETE')
        <header class="border-b border-gray-200 px-5 py-4 dark:border-gray-800">
            <h2 id="role-delete-title" class="text-lg font-bold">Hapus Role</h2>
        </header>
        <p class="p-5 text-sm text-gray-700 dark:text-gray-200">
            Role <strong class="break-words" x-text="deletion.name"></strong> akan dihapus dari User Management.
        </p>
        <footer class="flex justify-end gap-2 border-t border-gray-200 px-5 py-4 dark:border-gray-800">
            <button type="button" autofocus @click="$refs.confirmation.close()" class="{{ $secondaryButton }}">Batal</button>
            <button type="submit" class="{{ $button }} bg-red-700 text-white hover:bg-red-800">Hapus Role</button>
        </footer>
    </form>
</dialog>

@push('scripts')
<script>
    function roleEditor() {
        return {
            form: {},
            deletion: {},
            showErrors: false,

            openEditor(data, retry = false) {
                this.form = { ...data };
                this.showErrors = retry;
                this.$refs.editor.showModal();
            },

            openDelete(url, name) {
                this.deletion = { url, name };
                this.$refs.confirmation.showModal();
            },
        };
    }
</script>
@endpush

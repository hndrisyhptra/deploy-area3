<form method="post" action="{{ route('pt3.preparation.review', $lopId) }}" class="space-y-3">
    @csrf
    <label class="block text-sm font-semibold">Catatan verifikasi (wajib saat dikembalikan)
        <textarea class="mt-1 w-full rounded-lg border-slate-300 bg-white text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-white"
                  rows="3" maxlength="3000" name="note">{{ old('note') }}</textarea>
    </label>
    <div class="flex flex-wrap justify-end gap-2">
        <button type="submit" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold dark:border-slate-700"
                name="decision" value="return">Kembalikan untuk Perbaikan</button>
        <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-50"
                name="decision" value="approve" @disabled(!$boqReady)>Setujui Go Deploy</button>
    </div>
</form>

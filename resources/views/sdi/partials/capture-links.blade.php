<div class="flex flex-wrap justify-center gap-2">
    @foreach(['Capture UIM' => $uimPath, 'Capture IHLD' => $ihldPath] as $label => $path)
        @if($path)
            <a href="{{ Storage::url($path) }}" target="_blank" rel="noopener"
               class="inline-flex items-center rounded-lg border border-gray-200 px-3 py-2 text-xs font-bold text-blue-700 hover:bg-gray-50 dark:border-gray-700 dark:text-blue-300 dark:hover:bg-gray-800">
                {{ $label }} ↗
            </a>
        @endif
    @endforeach
    @if(!$uimPath && !$ihldPath)
        <span class="text-xs text-gray-500 dark:text-gray-400">Eviden belum tersedia</span>
    @endif
</div>

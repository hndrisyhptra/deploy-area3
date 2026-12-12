@php
    $itemClass = 'flex w-full items-center gap-3 px-4 py-2 text-left text-sm font-semibold text-slate-700 hover:bg-blue-50 dark:text-slate-200 dark:hover:bg-slate-800';
@endphp
<button type="button" popovertarget="{{ $menuId }}" onclick="positionPreparationMenu(this)"
        aria-label="Aksi LOP" title="Aksi LOP"
        class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-slate-600 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800">
    <svg aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor">
        <circle cx="12" cy="5" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="12" cy="19" r="1.6"/>
    </svg>
</button>
<div id="{{ $menuId }}" popover="auto"
     class="fixed inset-auto m-0 w-56 max-w-[calc(100vw-1rem)] rounded-lg border border-slate-200 bg-white py-1 shadow-xl dark:border-slate-700 dark:bg-slate-900">
    @if(!empty($detailUrl))
        <a href="{{ $detailUrl }}" class="{{ $itemClass }}">Detail LOP</a>
    @elseif(!empty($detailsId))
        <button type="button" class="{{ $itemClass }}"
                @click="const details = document.getElementById(@js($detailsId)); details.open = true; details.querySelector('summary').focus(); $el.closest('[popover]').hidePopover()">
            Rincian IHLD
        </button>
    @endif
    @if(!empty($kmlUrl))
        <a href="{{ $kmlUrl }}" class="{{ $itemClass }}">View KML</a>
    @endif
    @if(!empty($evidenceReviewUrl))
        <a href="{{ $evidenceReviewUrl }}" class="{{ $itemClass }}">Review Eviden Go Deploy</a>
    @endif
    @foreach([
        'Detail LOP' => [$detailModalUrl ?? null, 'M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12zm13 0a3 3 0 11-6 0 3 3 0 016 0z'],
        ($kmlActionLabel ?? 'Upload KML') => [$uploadKmlUrl ?? null, 'M12 16.5V9.75m0 0l3 3m-3-3l-3 3M6.75 19.5a4.5 4.5 0 01-1.41-8.775 5.25 5.25 0 0110.233-2.33 3 3 0 013.758 3.848A3.752 3.752 0 0118 19.5H6.75z'],
    ] as $label => [$url, $icon])
        @if($url)
            <button type="button" class="{{ $itemClass }}"
                    @click="$el.closest('[popover]').hidePopover(); $dispatch('preparation-action', { url: @js($url), title: @js($label) })">
                <svg aria-hidden="true" class="h-4 w-4 shrink-0 text-gray-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/>
                </svg>
                {{ $label }}
            </button>
        @endif
    @endforeach
    @foreach([
        'Verifikasi Go Deploy' => $verifyUrl ?? null,
        'Assign Mitra' => $assignUrl ?? null,
        'Reassign Mitra' => $reassignUrl ?? null,
    ] as $label => $actionUrl)
        @if($actionUrl)
            <button type="button" class="{{ $itemClass }}"
                    @click="$el.closest('[popover]').hidePopover(); $dispatch('preparation-action', { url: @js($actionUrl), title: @js($label) })">
                {{ $label }}
            </button>
        @endif
    @endforeach
</div>

@php
    $itemClass = 'block w-full px-4 py-2 text-left text-sm font-semibold text-slate-700 hover:bg-blue-50 dark:text-slate-200 dark:hover:bg-slate-800';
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
    @foreach([
        'Verifikasi Go Deploy' => $verifyUrl ?? null,
        'Assign Mitra' => $assignUrl ?? null,
    ] as $label => $actionUrl)
        @if($actionUrl)
            <button type="button" class="{{ $itemClass }}"
                    @click="$el.closest('[popover]').hidePopover(); $dispatch('preparation-action', { url: @js($actionUrl), title: @js($label) })">
                {{ $label }}
            </button>
        @endif
    @endforeach
</div>

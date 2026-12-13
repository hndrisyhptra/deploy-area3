@php
    $itemClass = 'flex w-full items-center gap-3 px-4 py-2 text-left text-sm font-semibold text-slate-700 hover:bg-blue-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-500 dark:text-slate-200 dark:hover:bg-slate-800';
    $detailIcon = 'M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12zm13 0a3 3 0 11-6 0 3 3 0 016 0z';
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
    @if(empty($detailUrl) && !empty($detailsId))
        <button type="button" class="{{ $itemClass }}"
                @click="const details = document.getElementById(@js($detailsId)); details.open = true; details.querySelector('summary').focus(); $el.closest('[popover]').hidePopover()">
            @include('admin.preparation.row-action-icon', ['icon' => 'M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8m-6-6v6h6l-6-6zM8 13h8m-8 4h6'])
            Rincian IHLD
        </button>
    @endif
    @foreach([
        ['Detail LOP', $detailUrl ?? null, $detailIcon],
        ['View KML', $kmlUrl ?? null, 'M20 10c0 5-8 10-8 10S4 15 4 10a8 8 0 1116 0zM15 10a3 3 0 11-6 0 3 3 0 016 0z'],
        ['Review Eviden Go Deploy', $evidenceReviewUrl ?? null, 'M4 7h4l2-3h4l2 3h4a2 2 0 012 2v9a2 2 0 01-2 2H4a2 2 0 01-2-2V9a2 2 0 012-2zM15 13a3 3 0 11-6 0 3 3 0 016 0z'],
    ] as [$label, $url, $icon])
        @if($url)
            <a href="{{ $url }}" class="{{ $itemClass }}">
                @include('admin.preparation.row-action-icon')
                {{ $label }}
            </a>
        @endif
    @endforeach
    @foreach([
        ['Detail LOP', $detailModalUrl ?? null, $detailIcon],
        ['Timeline', $timelineUrl ?? null, 'M12 8v4l2.5 2.5M21 12a9 9 0 11-18 0 9 9 0 0118 0z'],
        ['View BOQ', $boqUrl ?? null, 'M9 5H6a1 1 0 00-1 1v14a1 1 0 001 1h12a1 1 0 001-1V6a1 1 0 00-1-1h-3M9 5V4a1 1 0 011-1h4a1 1 0 011 1v1M9 5h6M9 10h6m-6 4h6m-6 4h4'],
        [$kmlActionLabel ?? 'Upload KML', $uploadKmlUrl ?? null, 'M12 16.5V9.75m0 0l3 3m-3-3l-3 3M6.75 19.5a4.5 4.5 0 01-1.41-8.775 5.25 5.25 0 0110.233-2.33 3 3 0 013.758 3.848A3.752 3.752 0 0118 19.5H6.75z'],
        ['Verifikasi Go Deploy', $verifyUrl ?? null, 'M12 22s7-3 7-9V5l-7-3-7 3v8c0 6 7 9 7 9zM9 12l2 2 4-4'],
        ['Assign Mitra', $assignUrl ?? null, 'M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2M13 7a4 4 0 11-8 0 4 4 0 018 0zM19 8v6m-3-3h6'],
        ['Reassign Mitra', $reassignUrl ?? null, 'M4 8h16m-4-4 4 4-4 4m4 4H4m4-4-4 4 4 4'],
    ] as [$label, $url, $icon])
        @if($url)
            <button type="button" class="{{ $itemClass }}"
                    @click="$el.closest('[popover]').hidePopover(); $dispatch('preparation-action', { url: @js($url), title: @js($label) })">
                @include('admin.preparation.row-action-icon')
                {{ $label }}
            </button>
        @endif
    @endforeach
</div>

@if(($compact ?? false) && $items->isEmpty())
    <div class="rounded-lg border border-gray-200 bg-white px-4 py-3 dark:border-gray-800 dark:bg-gray-900">
        <h3 class="text-sm font-semibold text-slate-900 dark:text-white">{{ $title }}</h3>
        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Menunggu unggahan Mitra</p>
    </div>
@else
    @include('admin.evidences.partials.review-item', [
        'description' => '',
        'subtitle_item_name' => $subtitle_item_name ?? null,
        'emptySummary' => 'Menunggu unggahan Mitra',
    ])
@endif

@php
    $items = $materialSource['items'];
    $search = request()->query('designator');
    $search = is_string($search) ? trim($search) : '';
    $searchQuery = $search === '' ? [] : ['designator' => $search];
    $searchTerm = \Illuminate\Support\Str::lower($search);
    $visibleItems = $search === '' ? $items : $items->filter(
        fn ($item) => str_contains(\Illuminate\Support\Str::lower($item->designator.' '.$item->item_name), $searchTerm)
    );
    $selected = $visibleItems->firstWhere('id_boq', request()->integer('boq_item'))
        ?? ($visibleItems->count() === 1 ? $visibleItems->first() : null);
    $reviewFilter = request()->query('foto');
    $reviewFilter = in_array($reviewFilter, ['pending', 'rejected'], true) ? $reviewFilter : null;
    $installationUrl = route('admin.evidences.review.instalasi', $project->getKey());
@endphp

@if($items->count() > 1)
    <form method="get" action="{{ $installationUrl }}" role="search" class="flex flex-wrap items-end gap-2">
        <label for="installation-designator-search" class="min-w-40 flex-1 text-sm font-semibold">
            Cari designator
            <input id="installation-designator-search" type="search" name="designator" value="{{ $search }}"
                   placeholder="Kode atau nama item" class="mt-1 block w-full rounded-lg border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-950">
        </label>
        <button type="submit" class="h-10 rounded-lg border border-slate-300 px-4 text-sm font-semibold hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800">Cari</button>
        @if($search !== '')
            <a href="{{ $installationUrl }}" class="inline-flex h-10 items-center px-2 text-sm font-semibold underline">Hapus pencarian</a>
        @endif
    </form>
@endif

@forelse($visibleItems as $item)
    @php
        $isSelected = $item->getKey() === $selected?->getKey();
        $anchor = 'installation-item-'.$item->getKey();
    @endphp

    <section id="{{ $anchor }}" class="{{ $card }} scroll-mt-6" @if($isSelected) x-data="{ open: true }" @endif>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h3 class="break-words font-bold">{{ $item->designator }}</h3>
                @if($item->item_name)
                    <p class="{{ $muted }}">{{ $item->item_name }}</p>
                @endif
                <p class="mt-1 {{ $muted }}">Volume acuan {{ $item->quantity_plan }} {{ $item->unit }} · Aktual {{ $item->quantity_actual ?? '—' }}</p>
            </div>
            @if($isSelected)
                <button type="button" aria-expanded="true" :aria-expanded="open" aria-controls="{{ $anchor }}-photos"
                        @click="open = !open" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800">
                    <span x-text="open ? 'Sembunyikan eviden' : 'Lihat eviden'">Sembunyikan eviden</span>
                </button>
            @else
                <a href="{{ route('admin.evidences.review.instalasi', [$project->getKey(), 'boq_item' => $item->getKey()] + $searchQuery) }}#{{ $anchor }}"
                   aria-label="Lihat eviden {{ $item->designator }}"
                   class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800">Lihat eviden</a>
            @endif
        </div>

        @if($isSelected)
            @php
                $group = $review->installation($item, request()->integer('unit_page', 1), $reviewFilter);
                $group['units']->appends($searchQuery)->fragment($anchor);
            @endphp
            <div id="{{ $anchor }}-photos" x-show="open" class="mt-4 space-y-4">
                @if($group['perUnit'])
                    <p class="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-semibold dark:bg-slate-800">
                        {{ $group['received'] }}/{{ $group['total'] }} terunggah · {{ $group['approved'] }} disetujui
                    </p>
                @endif
                @if($group['perUnit'] && $group['volume'] === null)
                    <p class="{{ $muted }}">Volume acuan harus berupa jumlah unit bulat.</p>
                @elseif($group['perUnit'] && $group['category'] === 'TIANG')
                    @include('admin.evidences.go-deploy.pole-grid')
                @elseif($group['perUnit'])
                    @foreach($group['units'] as $number => $slots)
                        <div class="space-y-2 rounded-lg border border-slate-200 bg-slate-50 p-3 dark:border-slate-800 dark:bg-slate-950/50">
                            <h4 class="text-sm font-bold">ODP {{ $number }}</h4>
                            <div class="grid gap-2 {{ $slots->count() > 1 ? 'lg:grid-cols-3' : '' }}">
                                @foreach($slots as $slot)
                                    @include('admin.evidences.go-deploy.slot', ['title' => $slot['label'], 'items' => $slot['files'], 'compact' => true])
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                    {{ $group['units']->links() }}
                @else
                    @include('admin.evidences.go-deploy.slot', ['title' => 'Eviden Instalasi', 'items' => $group['history']])
                @endif

                @if($group['perUnit'] && $group['history']->isNotEmpty())
                    <details class="border-t border-slate-200 pt-3 dark:border-slate-800">
                        <summary class="cursor-pointer text-sm font-semibold">Eviden tanpa pemetaan unit</summary>
                        <div class="mt-3">
                            @include('admin.evidences.go-deploy.slot', ['title' => 'Riwayat Eviden Instalasi', 'items' => $group['history']])
                        </div>
                    </details>
                @endif
            </div>
        @endif
    </section>
@empty
    <p class="{{ $card }} {{ $muted }}">
        {{ $search === '' ? 'Belum ada item BOQ material untuk LOP ini.' : 'Tidak ada designator yang cocok dengan pencarian.' }}
    </p>
@endforelse

@include('admin.evidences.partials.review-navigation', [
    'previous' => [route('admin.evidences.review.project', $project->getKey()), 'Persiapan Instalasi'],
    'next' => [route('admin.evidences.review.pengukuran', $project->getKey()), 'Pengukuran'],
])

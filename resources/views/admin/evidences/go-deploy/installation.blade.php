@php
    $items = $materialSource['items'];
    $selected = $items->firstWhere('id_boq', request()->integer('boq_item')) ?? $items->first();
    $reviewFilter = request()->query('foto');
    $reviewFilter = in_array($reviewFilter, ['pending', 'rejected'], true) ? $reviewFilter : null;
    $group = $selected ? $review->installation($selected, request()->integer('unit_page', 1), $reviewFilter) : null;
    $itemLabel = fn ($item) => $item->designator.($item->item_name ? ' · '.$item->item_name : '');
@endphp

@if($selected)
    <form method="get" action="{{ route('admin.evidences.review.instalasi', $project->getKey()) }}" class="{{ $card }} flex flex-wrap items-end gap-3">
        <label for="go-deploy-boq" class="w-full min-w-0 text-sm font-semibold sm:flex-1">
            Designator
            <select id="go-deploy-boq" name="boq_item" class="mt-1 w-full rounded-lg border-slate-300 text-sm dark:border-slate-700 dark:bg-slate-950">
                @foreach($items as $item)
                    <option value="{{ $item->getKey() }}" @selected($item->getKey() === $selected->getKey())>{{ $itemLabel($item) }}</option>
                @endforeach
            </select>
        </label>
        <button class="h-10 rounded-lg border border-gray-300 px-4 text-sm font-semibold hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-gray-800">Tampilkan</button>
    </form>

    <section class="{{ $card }} space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h3 class="font-bold">{{ $itemLabel($selected) }}</h3>
                <p class="mt-1 {{ $muted }}">Volume acuan {{ $selected->quantity_plan }} {{ $selected->unit }} · Aktual {{ $selected->quantity_actual ?? '—' }}</p>
            </div>
            @if($group['perUnit'])
                <p class="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-semibold dark:bg-slate-800">
                    {{ $group['received'] }}/{{ $group['total'] }} terunggah · {{ $group['approved'] }} disetujui
                </p>
            @endif
        </div>

        @if($group['perUnit'] && $group['volume'] === null)
            <p class="{{ $muted }}">Volume acuan harus berupa jumlah unit bulat.</p>
        @elseif($group['perUnit'] && $group['category'] === 'TIANG')
            @include('admin.evidences.go-deploy.pole-grid')
        @elseif($group['perUnit'])
            @foreach($group['units'] as $number => $slots)
                <div class="space-y-2 rounded-lg border border-slate-200 bg-slate-50 p-3 dark:border-slate-800 dark:bg-slate-950/50">
                    <h4 class="text-sm font-bold">{{ $group['category'] === 'TIANG' ? 'Tiang' : 'ODP' }} {{ $number }}</h4>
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
    </section>

    @if($group['perUnit'] && $group['history']->isNotEmpty())
        <details class="{{ $card }}">
            <summary class="cursor-pointer text-sm font-semibold">Eviden tanpa pemetaan unit</summary>
            <div class="mt-3">
                @include('admin.evidences.go-deploy.slot', ['title' => 'Riwayat Eviden Instalasi', 'items' => $group['history']])
            </div>
        </details>
    @endif
@else
    <p class="{{ $card }} {{ $muted }}">Belum ada item BOQ material untuk LOP ini.</p>
@endif

@include('admin.evidences.partials.review-navigation', [
    'previous' => [route('admin.evidences.review.project', $project->getKey()), 'Persiapan Instalasi'],
    'next' => [route('admin.evidences.review.pengukuran', $project->getKey()), 'Pengukuran'],
])

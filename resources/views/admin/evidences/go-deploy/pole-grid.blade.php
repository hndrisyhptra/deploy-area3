@php
    $photoCounts = $group['photoCounts'];
    $filters = [
        '' => 'Semua tiang',
        'pending' => 'Menunggu review ('.$photoCounts->get('pending', 0).')',
        'rejected' => 'Ditolak ('.$photoCounts->get('rejected', 0).')',
    ];
@endphp

<div class="space-y-4">
    <nav aria-label="Filter eviden tiang" class="flex flex-wrap gap-2 border-y border-slate-100 py-3 dark:border-slate-800">
        @foreach($filters as $key => $label)
            @php $isActive = $key === ($reviewFilter ?? ''); @endphp
            <a href="{{ route('admin.evidences.review.instalasi', [$project->getKey(), 'boq_item' => $item->getKey()] + $searchQuery + ($key === '' ? [] : ['foto' => $key])) }}#{{ $anchor }}"
               @if($isActive) aria-current="true" @endif
               class="rounded-lg border border-gray-300 px-3 py-2 text-xs font-semibold hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-gray-800 {{ $isActive ? 'bg-gray-100 text-slate-900 dark:bg-gray-800 dark:text-white' : 'bg-white text-slate-700 dark:bg-gray-900 dark:text-slate-200' }}">
                {{ $label }}
            </a>
        @endforeach
    </nav>

    <div class="space-y-3">
        @forelse($group['units'] as $number => $slots)
            @php
                $unitPhotos = collect();
                $phaseLabels = [];
                $missing = [];
                foreach ($slots as $slot) {
                    if ($slot['files']->isEmpty()) {
                        $missing[] = $slot['label'];
                    }
                    foreach ($slot['files'] as $photo) {
                        $unitPhotos->push($photo);
                        $phaseLabels[$photo->getKey()] = $slot['label'];
                    }
                }
            @endphp
            @include('admin.evidences.go-deploy.slot', [
                'title' => 'Tiang '.$number,
                'items' => $unitPhotos,
                'number' => $number,
                'subtitle_item_name' => $missing ? 'Belum diunggah · '.implode(', ', $missing) : null,
                'phaseLabels' => $phaseLabels,
            ])
        @empty
            <p class="rounded-lg border border-slate-200 p-4 text-sm text-slate-600 dark:border-slate-700 dark:text-slate-300">
                {{ $reviewFilter === 'pending' ? 'Tidak ada foto yang menunggu review.' : 'Tidak ada foto yang ditolak.' }}
            </p>
        @endforelse
    </div>

    {{ $group['units']->links() }}
</div>

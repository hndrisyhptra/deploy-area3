@php($labeling = $review->labeling($materialSource['items']))

@if($labeling['notRequired'])
    <section class="{{ $card }}" role="status">
        <h3 class="font-bold text-emerald-800 dark:text-emerald-300">Tidak Ada Item Pelabelan</h3>
        <p class="mt-1 {{ $muted }}">Mitra mengonfirmasi bahwa LOP ini tidak membutuhkan eviden pelabelan.</p>
    </section>
@elseif($labeling['groups']->isEmpty())
    <p class="{{ $card }} {{ $muted }}">Menunggu pilihan item pelabelan dari Mitra.</p>
@else
    <section class="space-y-4" aria-label="Item pelabelan pilihan Mitra">
        @foreach($labeling['groups'] as $group)
            @include('admin.evidences.go-deploy.slot', [
                'title' => $group['item']->designator.($group['item']->item_name ? ' · '.$group['item']->item_name : ''),
                'items' => $group['files'],
                'number' => $loop->iteration,
            ])
        @endforeach
    </section>
@endif

@if($labeling['history']->isNotEmpty())
    <details class="{{ $card }}">
        <summary class="cursor-pointer text-sm font-semibold">Riwayat Eviden Finishing</summary>
        <div class="mt-3 space-y-3">
            @foreach($labeling['history'] as $items)
                @include('admin.evidences.go-deploy.slot', ['title' => 'Eviden Finishing Terdahulu', 'items' => $items, 'reviewReadOnly' => true])
            @endforeach
        </div>
    </details>
@endif

@include('admin.evidences.partials.review-navigation', [
    'previous' => [route('admin.evidences.review.pengukuran', $project->getKey()), 'Pengukuran'],
    'next' => [route('admin.evidences.review.golive', $project->getKey()), 'FI-OGP'],
])

@php($groups = $review->preparation())

<section aria-label="Eviden wajib Persiapan Instalasi" class="space-y-4">
    @include('admin.evidences.go-deploy.slot', ['title' => 'Eviden Material Delivery', 'items' => $groups['delivery'], 'number' => 1])
    @include('admin.evidences.go-deploy.slot', ['title' => 'Eviden MoS (Material on Site)', 'items' => $groups['mos'], 'number' => 2])
</section>

@if($groups['history']->isNotEmpty())
    <details class="{{ $card }}">
        <summary class="cursor-pointer text-sm font-semibold">Riwayat Eviden Persiapan</summary>
        <div class="mt-3 space-y-3">
            @foreach($groups['history'] as $type => $photos)
                @include('admin.evidences.go-deploy.slot', ['title' => \Illuminate\Support\Str::headline($type) ?: 'Eviden Persiapan', 'items' => $photos])
            @endforeach
        </div>
    </details>
@endif

@include('admin.evidences.partials.review-navigation', [
    'next' => [route('admin.evidences.review.instalasi', $project->getKey()), 'Instalasi'],
])

@php($groups = $review->preparation())

<section aria-label="Eviden wajib Persiapan Instalasi" class="space-y-4">
    @include('admin.evidences.go-deploy.slot', ['title' => 'Eviden Material Delivery', 'items' => $groups['delivery'], 'number' => 1])
    @include('admin.evidences.go-deploy.slot', ['title' => 'Eviden MoS (Material on Site)', 'items' => $groups['mos'], 'number' => 2])
</section>

@include('admin.evidences.partials.review-navigation', [
    'next' => [route('admin.evidences.review.instalasi', $project->getKey()), 'Instalasi'],
])

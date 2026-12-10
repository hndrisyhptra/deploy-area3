<nav aria-label="Kategori Inbox Waspang TIF" class="flex flex-wrap gap-2">
    @foreach(['internal' => 'PT3', 'pt2' => 'PT2', 'pt2_untsel' => 'PT2 UNTSEL'] as $value => $label)
        <a href="{{ route('pt3.preparation.index', ['category' => $value]) }}" @if($category === $value) aria-current="page" @endif
           @class([
               'rounded-lg border px-4 py-2 text-sm font-semibold',
               'border-blue-600 bg-blue-600 text-white' => $category === $value,
               'border-slate-200 bg-white hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800' => $category !== $value,
           ])>{{ $label }}</a>
    @endforeach
</nav>

@props(['heading', 'description' => null, 'status' => null, 'complete' => false])

<section {{ $attributes->class('space-y-4 rounded-lg border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-800 dark:bg-gray-900') }}>
    <header>
        <div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-2">
            <h2 class="text-base font-bold text-gray-900 dark:text-white">{{ $heading }}</h2>
            @if($status)
                <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $complete
                    ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300'
                    : 'bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300' }}">
                    {{ $status }}
                </span>
            @endif
        </div>
        @if($description)
            <p class="mt-1 text-xs leading-relaxed text-gray-600 dark:text-gray-400">{{ $description }}</p>
        @endif
    </header>

    {{ $slot }}
</section>

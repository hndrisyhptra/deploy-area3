<nav aria-label="Navigasi tahap review" class="flex flex-wrap justify-between gap-2 pt-2">
    @isset($previous)
        <a href="{{ $previous[0] }}" class="inline-flex min-h-10 items-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-bold text-gray-800 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800">
            <span class="mr-2" aria-hidden="true">←</span> {{ $previous[1] }}
        </a>
    @endisset

    @isset($next)
        <a href="{{ $next[0] }}" class="ml-auto inline-flex min-h-10 items-center rounded-lg bg-gray-900 px-4 py-2 text-sm font-bold text-white hover:bg-gray-800 dark:bg-white dark:text-gray-900 dark:hover:bg-gray-200">
            {{ $next[1] }} <span class="ml-2" aria-hidden="true">→</span>
        </a>
    @endisset
</nav>

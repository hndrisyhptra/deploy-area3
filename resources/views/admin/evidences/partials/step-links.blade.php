<nav aria-label="{{ $stepperLabel }}" class="mt-6 flex items-start justify-between overflow-x-auto px-1 pt-1 pb-2">
    @foreach($steps as $step)
        @php
            [$label, $url, $done, $active] = $step;
            $status = $step[4] ?? ($done ? 'Disetujui' : 'Belum selesai');
        @endphp
        @unless($loop->first)
            <div aria-hidden="true" class="mx-1 mt-[17px] h-0.5 min-w-[12px] flex-1 rounded-full bg-gray-200 dark:bg-gray-800"></div>
        @endunless

        <a href="{{ $url }}" @if($active) aria-current="page" @endif
           title="{{ $status }}" aria-label="{{ $label }}. {{ $status }}"
           class="flex w-14 shrink-0 flex-col items-center text-center sm:w-16">
            <span class="flex h-9 w-9 items-center justify-center rounded-full text-sm font-black text-white shadow-sm
                {{ $done ? 'bg-emerald-500' : 'bg-amber-400' }}
                {{ $active ? ($done ? 'ring-4 ring-emerald-100 dark:ring-emerald-900/30' : 'ring-4 ring-amber-100 dark:ring-amber-900/30') : '' }}">
                @if($done)
                    <span aria-hidden="true">✓</span><span class="sr-only">Tahap selesai</span>
                @else
                    {{ $loop->iteration }}
                @endif
            </span>
            <span class="mt-2 text-[10px] font-bold uppercase tracking-wider {{ $done ? 'text-emerald-600 dark:text-emerald-500' : 'text-amber-600 dark:text-amber-400' }}">
                {{ $label }}
            </span>
        </a>
    @endforeach
</nav>

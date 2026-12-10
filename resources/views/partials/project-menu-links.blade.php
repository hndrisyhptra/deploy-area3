@php
    $projectLinks = [['PT 3', 'program.pt3']];
    if (! ($pt3Only ?? false)) {
        $projectLinks[] = ['PT 2', 'program.pt2'];
        $projectLinks[] = ['PT 2 UNTSEL', 'program.pt2-untsel'];
    }
@endphp

@foreach($projectLinks as [$label, $routeName])
    @php($active = request()->routeIs($routeName, $routeName.'.*') || ($routeName === 'program.pt2' && request()->routeIs('admin.pt2.index')))
    <a href="{{ route($routeName) }}" @if($active) aria-current="page" @endif
       @class([
           'flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold transition',
           'bg-blue-50 text-blue-700 dark:bg-blue-950 dark:text-blue-300' => $active,
           'text-gray-600 hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-gray-800' => ! $active,
       ])>
        <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-blue-500" aria-hidden="true"></span>
        {{ $label }}
    </a>
@endforeach

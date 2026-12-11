<div
    class="bg-white dark:bg-slate-900
           {{ request()->routeIs('pm.dashboard') ? 'rounded-2xl' : (auth()->user()->role === 'super_tif' ? 'rounded-[2rem]' : 'rounded-lg') }}
           border border-slate-200 dark:border-slate-800
           p-5
           shadow-sm" >
    <form
        method="GET"
        action="{{ route(request()->route()->getName()) }}"
        id="filterForm" >

        <div
            class="grid grid-cols-1
                   sm:grid-cols-2
                   lg:grid-cols-5
                   gap-4
                   items-end" >

            @unless($branchDashboard ?? false)
            {{-- REGION --}}
            <div class="space-y-1.5">

                <label
                    for="regionSelect"
                    class="block text-[11px]
                           font-bold uppercase
                           text-slate-500 dark:text-slate-400" >
                    Region
                </label>

                <select
                    name="region"
                    id="regionSelect"
                    onchange="this.form.elements.branch.value = ''; this.form.submit()"
                    class="w-full h-10 px-3
                           rounded-lg
                           bg-slate-50 dark:bg-slate-950
                           border border-slate-200 dark:border-slate-700
                           text-sm font-medium
                           text-slate-800 dark:text-slate-200
                           outline-none
                           focus:ring-2
                           focus:ring-blue-100 dark:focus:ring-blue-500/20
                           focus:border-blue-500 dark:focus:border-blue-500
                           transition" >

                    <option value="">
                        Semua Region
                    </option>

                    @foreach(array_keys($regionMapping) as $region)

                        <option
                            value="{{ $region }}"
                            {{ request('region') === $region ? 'selected' : '' }}>
                            {{ $region }}
                        </option>
                    @endforeach
                </select>
            </div>
            {{-- BRANCH --}}
            <div class="space-y-1.5">
                <label
                    for="branchSelect"
                    class="block text-[11px]
                           font-bold uppercase
                           text-slate-500 dark:text-slate-400" >
                    Branch
                </label>

                <select
                    name="branch"
                    id="branchSelect"
                    onchange="document.getElementById('filterForm').submit()"
                    class="w-full h-10 px-3
                           rounded-lg
                           bg-slate-50 dark:bg-slate-950
                           border border-slate-200 dark:border-slate-700
                           text-sm font-medium
                           text-slate-800 dark:text-slate-200
                           outline-none
                           focus:ring-2
                           focus:ring-blue-100 dark:focus:ring-blue-500/20
                           focus:border-blue-500
                           transition" >
                    <option value="">
                        Semua Branch
                    </option>
                    @foreach(request('region') ? ($regionMapping[request('region')] ?? []) : collect($regionMapping)->flatten()->sort()->values() as $branch)
                        <option value="{{ $branch }}" @selected(request('branch') === $branch)>
                            {{ $branch === '—' ? 'Tanpa branch' : $branch }}
                        </option>
                    @endforeach
                </select>
            </div>
            @endunless
            {{-- PROGRAM --}}
            <div class="space-y-1.5">
                <label
                    class="block text-[11px]
                           font-bold uppercase
                           text-slate-500 dark:text-slate-400" >
                    Kategori Project
                </label>

                <select
                    name="category"
                    onchange="document.getElementById('filterForm').submit()"
                    class="w-full h-10 px-3
                           rounded-lg
                           bg-slate-50 dark:bg-slate-950
                           border border-slate-200 dark:border-slate-700
                           text-sm font-medium
                           text-slate-800 dark:text-slate-200
                           outline-none
                           focus:ring-2
                           focus:ring-blue-100 dark:focus:ring-blue-500/20
                           focus:border-blue-500
                           transition" >
                    <option value="">
                        Semua Kategori
                    </option>
                    @foreach($allPrograms as $program)
                        <option
                            value="{{ $program }}"
                            {{ request('category') == $program ? 'selected' : '' }}>
                            {{ $program }}
                        </option>
                    @endforeach
                </select>
            </div>
            {{-- STATUS --}}
            <div class="space-y-1.5">
                <label
                    class="block text-[11px]
                           font-bold uppercase
                           text-slate-500 dark:text-slate-400">
                    Status LOP
                </label>

                <select
                    name="status"
                    onchange="document.getElementById('filterForm').submit()"
                    class="w-full h-10 px-3
                           rounded-lg
                           bg-slate-50 dark:bg-slate-950
                           border border-slate-200 dark:border-slate-700
                           text-sm font-medium
                           text-slate-800 dark:text-slate-200
                           outline-none
                           focus:ring-2
                           focus:ring-blue-100 dark:focus:ring-blue-500/20
                           focus:border-blue-500
                           transition">

                    <option value="">
                        Semua Status
                    </option>
                    @foreach($statusOptions as $statusCode => $statusLabel)

                        <option
                            value="{{ $statusCode }}"
                            @selected(request('status') === $statusCode)>
                            {{ $statusLabel }}
                        </option>

                    @endforeach
                </select>
            </div>
            {{-- RESET --}}
            @if(
                request('category') ||
                request('branch') ||
                request('region') ||
                request('status')
            )

                <div>
                    <a
                        href="{{ route(request()->route()->getName()) }}"
                        class="flex items-center justify-center
                               h-10 px-4
                               rounded-lg
                               border border-dashed
                               border-red-300 dark:border-red-500/40
                               text-xs font-bold
                               text-red-600 dark:text-red-400
                               hover:bg-red-50 dark:hover:bg-red-500/10
                               transition w-full">
                        Reset Filter
                    </a>
                </div>

            @endif

        </div>
    </form>
</div>

@php
    $stageColumns = $statusOptions + ['total' => 'Grand Total'];
    if ($reportCategory !== 'PT 3') {
        $stageColumns = array_diff_key($stageColumns, array_flip(['perizinan', 'drm', 'go_deploy', 'material_delivery', 'persiapan_instalasi']));
    }
@endphp
    <div x-data="dashboardDeploymentTable(@js($stageCube->where('program', $reportCategory)->values()), @js(array_keys($stageColumns)), @js($reportCategory))" class="bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 rounded-2xl overflow-hidden shadow-sm">
        <div class="px-6 py-5 border-b border-gray-200 dark:border-gray-800 bg-gray-50/50 dark:bg-gray-950/50">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                <div>
                    <h2 class="text-sm font-black uppercase tracking-wider text-gray-800 dark:text-gray-200">Report Deployment {{ $reportCategory }}</h2>
                    <p class="text-xs text-gray-400 mt-1">Klik nama Region untuk detail per Branch. Klik angka untuk melihat daftar LOP.</p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <select x-model="stageFilterRegion"
                            @change="if (!stageBranchOptions().includes(stageFilterBranch)) stageFilterBranch = ''"
                            class="text-xs font-semibold rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="">Semua Region</option>
                        <template x-for="r in stageRegions()" :key="'region-'+r">
                            <option :value="r" x-text="r"></option>
                        </template>
                    </select>

                    <select x-model="stageFilterBranch"
                            class="text-xs font-semibold rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="">Semua Branch</option>
                        <template x-for="b in stageBranchOptions()" :key="'branch-'+b">
                            <option :value="b" x-text="b"></option>
                        </template>
                    </select>

                    <button type="button" @click="stageResetFilters()"
                            x-show="stageFilterRegion || stageFilterBranch"
                            class="text-xs font-bold text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 px-2 py-2">
                        Reset
                    </button>
                </div>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-xs border-collapse">
                <thead class="bg-gray-100/60 dark:bg-gray-950/60 text-gray-400 font-bold uppercase tracking-wider text-[10px]">
                    <tr>
                        <th class="px-6 py-3 text-left whitespace-nowrap">Breakdown (Region / Branch)</th>
                        @foreach($stageColumns as $metric => $label)
                            <th scope="col" class="px-3 py-3 text-center whitespace-nowrap {{ $stageColors[$metric] ?? 'text-gray-500 dark:text-gray-300' }}">{{ $label }}</th>
                        @endforeach
                    </tr>
                </thead>
                <template x-for="reg in stageGroupedRows()" :key="reg.region">
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            <tr class="cursor-pointer bg-white dark:bg-gray-900 hover:bg-gray-50 dark:hover:bg-gray-800/50 transition" @click="stageToggle(reg.region)">
                                <td class="px-6 py-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-5 h-5 flex items-center justify-center rounded bg-blue-100 dark:bg-blue-950/50 text-blue-600 dark:text-blue-400">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" class="transition-transform duration-200" :class="stageExpanded[reg.region] ? 'rotate-90' : ''"><path d="m9 18 6-6-6-6"/></svg>
                                        </div>
                                        <span class="font-black text-gray-800 dark:text-gray-200 text-sm whitespace-nowrap" x-text="reg.region"></span>
                                    </div>
                                </td>
                                @foreach($stageColumns as $metric => $label)
                                    <td class="px-3 py-4 text-center">
                                        <button type="button" class="px-3 py-1 rounded-lg bg-slate-50 dark:bg-slate-800/50 font-black hover:underline {{ $stageColors[$metric] ?? 'text-slate-700 dark:text-slate-300' }}"
                                                @click.stop="stageShow(reg.region, '', @js($metric))" x-text="reg[@js($metric)]"></button>
                                    </td>
                                @endforeach
                            </tr>

                            <template x-for="br in reg.branches" :key="reg.region + '-' + br.name">
                                <tr class="bg-gray-50/50 dark:bg-gray-950/50 hover:bg-gray-100/50 transition" x-show="stageExpanded[reg.region]">
                                    <td class="px-6 py-3 pl-[3.25rem]">
                                        <span class="font-bold text-gray-600 dark:text-gray-400 whitespace-nowrap" x-text="'• ' + br.name"></span>
                                    </td>
                                    @foreach($stageColumns as $metric => $label)
                                        <td class="px-3 py-3 text-center">
                                            <button type="button" class="font-bold hover:underline {{ $stageColors[$metric] ?? 'text-slate-600 dark:text-slate-300' }}"
                                                    @click.stop="stageShow(reg.region, br.name, @js($metric))" x-text="br[@js($metric)]"></button>
                                        </td>
                                    @endforeach
                                </tr>
                            </template>
                    </tbody>
                </template>

                <tbody x-show="stageGroupedRows().length === 0">
                    <tr>
                        <td colspan="{{ count($stageColumns) + 1 }}" class="px-6 py-10 text-center text-gray-400 font-medium">Tidak ada data statistik tersedia.</td>
                    </tr>
                </tbody>
                <tfoot x-show="stageGroupedRows().length > 0">
                    <tr class="bg-gray-100/80 dark:bg-gray-950/80 border-t-2 border-gray-300 dark:border-gray-700">
                        <td class="px-6 py-4 font-black text-gray-900 dark:text-white uppercase text-xs tracking-wide">Grand Total</td>
                        @foreach($stageColumns as $metric => $label)
                            <td class="px-3 py-4 text-center font-black {{ $stageColors[$metric] ?? 'text-slate-700 dark:text-slate-300' }}" x-text="stageGrandTotal()[@js($metric)]"></td>
                        @endforeach
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

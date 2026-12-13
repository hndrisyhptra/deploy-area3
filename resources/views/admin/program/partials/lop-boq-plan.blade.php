<div class="overflow-x-auto">
    <table class="w-full text-left text-sm">
        <thead class="bg-slate-50 text-xs dark:bg-slate-800">
            <tr>
                <th scope="col" class="px-4 py-3">Designator</th>
                <th scope="col" class="px-4 py-3">Item</th>
                <th scope="col" class="px-4 py-3">Satuan</th>
                <th scope="col" class="px-4 py-3 text-right">Volume Plan</th>
                @if($showSurvey ?? false)
                    <th scope="col" class="px-4 py-3 text-right">Volume Survey</th>
                @endif
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
            @forelse($items as $item)
                <tr>
                    <td class="px-4 py-3">{{ $item->designator }}</td>
                    <td class="px-4 py-3">{{ $item->item_name }}</td>
                    <td class="px-4 py-3">{{ $item->unit }}</td>
                    <td class="px-4 py-3 text-right">{{ $item->quantity_plan ?? '—' }}</td>
                    @if($showSurvey ?? false)
                        <td class="px-4 py-3 text-right">{{ $item->quantity_survey ?? '—' }}</td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ ($showSurvey ?? false) ? 5 : 4 }}" class="px-4 py-8 text-center text-slate-500 dark:text-slate-400">Belum ada {{ ($showSurvey ?? false) ? 'BOQ Survey' : 'BOQ Plan' }} untuk LOP ini.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@if($items->hasPages())
    <div data-modal-pagination class="p-4">{{ $items->links() }}</div>
@endif

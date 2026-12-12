@if($checklist->volume === null)
    <p class="text-xs text-slate-500">Volume BOQ harus berupa jumlah unit bulat untuk menyiapkan slot foto.</p>
@else
    @foreach($units as $number => $slots)
        @php $unitLabel = ($checklist->category === 'TIANG' ? 'Tiang' : 'ODP').' '.$number; @endphp
        <section class="space-y-2 rounded-lg border border-slate-200 bg-white p-3">
            <h4 class="text-xs font-bold text-slate-900">{{ $unitLabel }}</h4>
            <div class="grid gap-2 {{ $slots->count() > 1 ? 'grid-cols-3' : 'grid-cols-1' }}">
                @foreach($slots as $phase => $slot)
                    <div class="min-w-0 space-y-2 rounded-lg border border-slate-200 p-2">
                        <h5 class="break-words text-[10px] font-bold text-slate-700">{{ $slot['label'] }}</h5>
                        @if($slot['files']->isNotEmpty())
                            @include('waspang.partials.evidence-photo-grid', [
                                'photos' => $slot['files'], 'readOnly' => ! $canEditInstallationUnits,
                                'photoOnly' => true, 'includeReplaceScript' => false, 'gridClass' => 'grid-cols-1',
                            ])
                        @endif
                        @if($canEditInstallationUnits)
                            <button type="button" title="Unggah foto {{ $unitLabel }} {{ $slot['label'] }}"
                                    onclick="openUploadModal({{ $boq->getKey() }}, @js($boq->item_name), @js($boq->quantity_plan), @js($boq->unit), @js($boq->quantity_actual), {{ $number }}, @js($phase), @js($unitLabel.' · '.$slot['label']))"
                                    class="flex min-h-8 w-full items-center justify-center gap-1 rounded-lg bg-blue-50 px-1.5 text-[10px] font-bold text-[#1565D8] hover:bg-blue-100">
                                <i aria-hidden="true" class="fa-solid fa-camera"></i> Upload
                            </button>
                        @elseif($slot['files']->isEmpty())
                            <p class="text-[10px] text-slate-500">Belum diunggah</p>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
    @endforeach
    {{ $units->fragment('installation-item-'.$boq->getKey())->links() }}
@endif

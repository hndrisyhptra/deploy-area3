@foreach($items as $item)
    <a href="{{ route('closing.show', [$type, $item->getKey()]) }}"
       class="col-span-full inline-flex min-h-10 w-full items-center justify-center rounded-lg bg-[#1565D8] px-3 py-2 text-center text-xs font-bold text-white hover:bg-blue-800">
        Permintaan Uji Terima{{ $items->count() > 1 ? ' · '.$item->lop_name : '' }}
    </a>
@endforeach

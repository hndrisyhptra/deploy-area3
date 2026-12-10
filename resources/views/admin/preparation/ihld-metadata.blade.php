<dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
    @foreach([
        'Status Order' => $metadata->status_order,
        'Tipe Desain' => $metadata->tipe_desain,
        'Nama CFU' => $metadata->nama_cfu,
        'Jenis Program' => $metadata->jenis_program,
        'Batch Program' => $batch,
        'Regional' => $metadata->regional,
        'Witel' => $metadata->witel,
        'Witel Lama' => $metadata->witel_lama,
        'STO' => $sto,
        'Capex per Port' => $metadata->capex_per_port,
        'Port Plan' => $metadata->port_plan,
        'Telkomsel Area' => 'AREA '.$metadata->location->area_id,
        'Telkomsel Regional' => $metadata->location->region,
        'Telkomsel Branch' => $metadata->location->branch,
    ] as $label => $value)
        <div>
            <dt class="font-semibold text-slate-500 dark:text-slate-400">{{ $label }}</dt>
            <dd class="break-words">{{ $value ?? '—' }}</dd>
        </div>
    @endforeach
</dl>

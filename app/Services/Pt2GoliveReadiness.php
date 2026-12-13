<?php

namespace App\Services;

use App\Models\Pt2Lop;
use Illuminate\Validation\ValidationException;

final class Pt2GoliveReadiness
{
    public const PREPARATION_PHOTOS = [
        'A' => ['power_in' => 'Foto Eviden Power IN', 'power_out' => 'Foto Eviden Power OUT'],
        'B' => [
            'base_tray_feeder' => 'Foto Eviden Base Tray Feeder',
            'base_tray_distribusi' => 'Foto Eviden Base Tray Distribusi',
            'power_in_feeder' => 'Foto Power IN Feeder',
            'power_out_splitter' => 'Foto Power OUT Splitter Ex',
        ],
        'C' => [
            'base_tray_feeder' => 'Foto Eviden Base Tray Feeder',
            'base_tray_distribusi' => 'Foto Eviden Base Tray Distribusi',
        ],
    ];

    public const INSTALLATION_PHOTOS = [
        'material' => 'Foto Material / Barang Tiba',
        'progress_instalasi' => 'Foto Progress Instalasi',
    ];

    public static function issue(Pt2Lop $lop): ?string
    {
        if (! in_array($lop->status_progress, ['fi_ogp_golive', 'mancore', 'done', 'complete'], true)
            || ! $lop->mancores()->exists()) {
            return 'Lengkapi data Mancore sebelum proses GoLive.';
        }

        $survey = $lop->surveys()->first();
        $preparation = self::PREPARATION_PHOTOS[$survey?->mode] ?? [];
        if ($preparation === [] || $survey->pm_approval_status !== 'approved') {
            return 'Survey PT2 harus lengkap dan disetujui sebelum proses GoLive.';
        }

        $counts = $lop->evidences()->getQuery()->toBase()
            ->selectRaw('stage, evidence_type, status, COUNT(*) as total')
            ->groupBy('stage', 'evidence_type', 'status')->get();
        if ($counts->contains(fn ($row) => $row->status !== 'approved')) {
            return 'Selesaikan review semua eviden, termasuk koreksi eviden yang ditolak.';
        }

        $byStage = $counts->groupBy('stage')->map(fn ($rows) => $rows->pluck('total', 'evidence_type'));
        foreach (['persiapan' => $preparation, 'instalasi' => self::INSTALLATION_PHOTOS] as $stage => $required) {
            foreach ($required as $type => $label) {
                if (! $byStage->get($stage)?->has($type)) {
                    return $label.' wajib tersedia dan disetujui.';
                }
            }
        }

        $minimumPorts = $survey->mode === 'A' ? 16 : 8;
        if ((int) $byStage->get('finishing')?->get('redaman_port') < $minimumPorts) {
            return "Setujui foto Redaman untuk minimal {$minimumPorts} port sesuai mode Survey.";
        }

        return null;
    }

    public static function ensure(Pt2Lop $lop): void
    {
        if ($issue = self::issue($lop)) {
            throw ValidationException::withMessages(['verification' => $issue]);
        }
    }
}

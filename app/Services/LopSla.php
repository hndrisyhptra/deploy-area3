<?php

namespace App\Services;

use App\Models\Lop;
use App\Models\LopClosing;
use App\Models\Pt2Lop;
use Carbon\CarbonInterface;

final class LopSla
{
    public const GO_DEPLOY_DAYS = 35;

    public const CLOSING_DAYS = 7;

    public static function goDeploy(?CarbonInterface $verifiedBoqAt, Lop $lop): array
    {
        $golive = LopClosingWorkflow::isGolive($lop);

        return self::summarize(
            self::GO_DEPLOY_DAYS,
            $verifiedBoqAt,
            $golive ? $lop->golive_at : null,
            $golive || $lop->status_progress !== Pt3PreparationWorkflow::VERIFICATION_STAGE
                ? 'Tanggal BOQ siap Go Deploy belum tercatat'
                : 'Menunggu BOQ yang cocok dengan ID IHLD',
            $golive,
        );
    }

    public static function closing(Lop|Pt2Lop $lop, ?LopClosing $closing): array
    {
        $golive = LopClosingWorkflow::isGolive($lop);

        return self::summarize(
            self::CLOSING_DAYS,
            $golive ? $lop->golive_at : null,
            $closing?->rekon_at,
            $golive ? 'Tanggal GoLive belum tercatat' : 'Menunggu GoLive',
        );
    }

    private static function summarize(
        int $limit,
        ?CarbonInterface $start,
        ?CarbonInterface $end,
        string $missingStart,
        bool $endExpected = false,
    ): array {
        $summary = [
            'status' => $missingStart,
            'due' => null,
            'startedAt' => $start?->format('d M Y H:i'),
            'finishedAt' => $end?->format('d M Y H:i'),
            'overdue' => false,
        ];
        if ($start === null) {
            return $summary;
        }

        $startDate = $start->toImmutable()->startOfDay();
        $summary['due'] = $startDate->addDays($limit)->format('d M Y');
        if ($end === null && $endExpected) {
            $summary['status'] = 'Tanggal GoLive belum tercatat';

            return $summary;
        }

        $reference = ($end ?? now())->toImmutable()->startOfDay();
        $elapsed = (int) $startDate->diffInDays($reference);
        if ($elapsed < 0) {
            $summary['status'] = 'Periksa urutan tanggal SLA';

            return $summary;
        }

        $remaining = $limit - $elapsed;
        $summary['overdue'] = $remaining < 0;
        $summary['status'] = match (true) {
            $remaining < 0 => 'Terlambat '.abs($remaining).' hari',
            $end !== null => "Tepat waktu · {$elapsed}/{$limit} hari",
            $remaining === 0 => 'Tenggat hari ini',
            default => "Sisa {$remaining} hari",
        };

        return $summary;
    }
}

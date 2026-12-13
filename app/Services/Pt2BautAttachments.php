<?php

namespace App\Services;

use App\Models\BautGeneratePt2;
use App\Models\Pt2Evidence;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class Pt2BautAttachments
{
    public const LABELS = [
        'eviden_a' => 'Eviden Uji Terima 1',
        'eviden_b' => 'Eviden Uji Terima 2',
        'otdr' => 'OTDR',
        'distribusi_odc' => 'Distribusi ODC',
        'mancore' => 'Mancore',
    ];

    public static function fromBaut(BautGeneratePt2 $baut): array
    {
        $slots = collect($baut->photo_slots ?? [])->only([
            ...array_keys(self::LABELS),
            ...array_map(fn ($i) => 'opm_'.$i, range(1, max(1, (int) $baut->opm_slot_count))),
        ])->filter(fn ($entry) => is_array($entry) && filled($entry['evidence_id'] ?? null));
        $snapshotDirectory = $baut->isFinal() && $baut->generated_file_path
            ? substr($baut->generated_file_path, 0, -strlen('.docx')).'/attachments/' : null;
        $evidenceIds = $slots->reject(fn ($slot) => $snapshotDirectory && filled($slot['snapshot_path'] ?? null))
            ->pluck('evidence_id')->unique()->all();
        $files = $evidenceIds === [] ? collect() : Pt2Evidence::where('pt2_lop_id', $baut->pt2_lop_id)->where('status', 'approved')
            ->whereKey($evidenceIds)->pluck('file_path', 'id_pt2_evidence');
        $disk = Storage::disk('public');

        return $slots->map(function (array $slot, string $key) use ($disk, $files, $snapshotDirectory): array {
            $snapshot = $slot['snapshot_path'] ?? '';
            $file = $snapshotDirectory && is_string($snapshot) && str_starts_with($snapshot, $snapshotDirectory)
                ? $snapshot : $files->get($slot['evidence_id']);
            if (! $file || ! $disk->exists($file)) {
                throw ValidationException::withMessages(['photos' => 'Salah satu foto BAUT tidak tersedia atau belum disetujui. Periksa lampiran di editor BAUT.']);
            }

            return [
                'path' => $disk->path($file),
                'disk_path' => $file,
                'evidence_id' => (int) $slot['evidence_id'],
                'url' => $disk->url($file),
                'caption' => $slot['caption'] ?? '',
                'label' => self::LABELS[$key] ?? 'OPM Port '.substr($key, 4),
            ];
        })->all();
    }

    public static function snapshot(array $photos, string $documentPath): array
    {
        $disk = Storage::disk('public');
        $directory = substr($documentPath, 0, -strlen('.docx')).'/attachments';
        $result = [];
        try {
            foreach ($photos as $key => $photo) {
                $path = $directory.'/'.$photo['evidence_id'].'.'.pathinfo($photo['disk_path'], PATHINFO_EXTENSION);
                if (! $disk->exists($path) && ! $disk->copy($photo['disk_path'], $path)) {
                    throw ValidationException::withMessages(['photos' => 'Foto lampiran BAUT gagal disimpan.']);
                }
                $result[$key] = [
                    'evidence_id' => $photo['evidence_id'],
                    'snapshot_path' => $path,
                    'url' => $disk->url($path),
                    'caption' => $photo['caption'],
                ];
            }
        } catch (\Throwable $exception) {
            $disk->deleteDirectory($directory);

            throw $exception;
        }

        return $result;
    }
}

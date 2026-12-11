<?php

namespace App\Services;

use App\Models\Project;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProjectKml
{
    public function upload(int $projectId, ?int $lopId, UploadedFile $file): bool
    {
        $coordinates = $this->coordinates($file);
        $originalName = $file->getClientOriginalName();
        $baseName = Str::slug(pathinfo($originalName, PATHINFO_FILENAME));
        $name = (substr($baseName, 0, 80) ?: 'desain').'-'.Str::uuid().'.kml';
        $path = $file->storeAs('kml', $name, 'public');
        if (! $path) {
            throw ValidationException::withMessages(['kml_file' => 'File KML gagal disimpan. Coba unggah kembali.']);
        }

        try {
            return DB::transaction(function () use ($projectId, $lopId, $path, $coordinates, $originalName): bool {
                $project = $this->lockProject($projectId, $lopId);
                $replaced = (bool) $project->kml_file;
                if ($replaced) {
                    $this->archive($project, $lopId, false);
                }

                $project->forceFill(['kml_file' => $path] + $coordinates)->save();
                ProjectActivityService::log([
                    'project_id' => $projectId,
                    'lop_id' => $lopId,
                    'activity_type' => 'survey_admin_kml_uploaded',
                    'title' => 'Desain KML Admin Diunggah',
                    'description' => 'Admin mengunggah desain KML untuk referensi Survey.',
                    'stage' => 'survey',
                    'meta' => ['kml_path' => $path, 'original_name' => $originalName],
                ]);

                return $replaced;
            }, 3);
        } catch (Throwable $error) {
            Storage::disk('public')->delete($path);

            throw $error;
        }
    }

    public function remove(int $projectId, int $lopId, string $expectedVersion): void
    {
        DB::transaction(function () use ($projectId, $lopId, $expectedVersion): void {
            $project = $this->lockProject($projectId, $lopId);
            if (! $project->kml_file) {
                return;
            }

            if (! hash_equals(hash('sha256', $project->kml_file), $expectedVersion)) {
                throw ValidationException::withMessages(['kml_version' => 'KML aktif sudah berubah. Buka kembali Kelola KML untuk melihat file terbaru.']);
            }

            $this->archive($project, $lopId, true);
            $project->forceFill(['kml_file' => null, 'kml_lat' => null, 'kml_lng' => null])->save();
        }, 3);
    }

    private function lockProject(int $projectId, ?int $lopId): Project
    {
        $project = Project::query()->lockForUpdate()->findOrFail($projectId);
        if ($lopId !== null) {
            $lops = $project->lops()->limit(2)->pluck('id_lop');
            abort_if($lops->count() !== 1 || (int) $lops->sole() !== $lopId, 409,
                'KML Preparation hanya bisa diubah pada project yang memiliki satu LOP.');
        }

        return $project;
    }

    private function archive(Project $project, ?int $lopId, bool $removed): void
    {
        ProjectActivityService::log([
            'project_id' => $project->getKey(),
            'lop_id' => $lopId,
            'activity_type' => 'survey_admin_kml_archived',
            'title' => $removed ? 'KML Admin Dihapus dari Desain Aktif' : 'Desain KML Admin Diarsipkan',
            'description' => 'Versi KML Admin sebelumnya disimpan sebagai histori Survey.',
            'stage' => 'survey',
            'meta' => ['kml_path' => $project->kml_file, 'reason' => $removed ? 'removed' : 'replaced'],
        ]);
    }

    /** @return array{kml_lng: ?float, kml_lat: ?float} */
    private function coordinates(UploadedFile $file): array
    {
        $xml = simplexml_load_file($file->getPathname(), options: LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        if ($xml === false || $xml->getName() !== 'kml') {
            throw ValidationException::withMessages(['kml_file' => 'File berisi XML yang bukan dokumen KML yang valid.']);
        }

        $coordinates = $xml->xpath('(//*[local-name()="coordinates"])[1]');
        $firstPoint = preg_split('/\s+/', trim((string) ($coordinates[0] ?? '')), 2)[0];
        [$longitude, $latitude] = array_pad(explode(',', $firstPoint, 3), 2, null);
        if (! is_numeric($longitude) || ! is_numeric($latitude) || abs((float) $longitude) > 180 || abs((float) $latitude) > 90) {
            return ['kml_lng' => null, 'kml_lat' => null];
        }

        return ['kml_lng' => (float) $longitude, 'kml_lat' => (float) $latitude];
    }
}

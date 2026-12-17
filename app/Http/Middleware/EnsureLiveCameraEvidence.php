<?php

namespace App\Http\Middleware;

use App\Services\LiveCameraPhoto;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route lapangan Mitra/Teknisi: setiap berkas GAMBAR yang diunggah wajib
 * berasal dari Kamera Live IMPACT. Berkas non-gambar (PDF, .sor) dan
 * unggahan gagal diteruskan ke validasi controller seperti biasa.
 *
 * Dapat dinonaktifkan dengan EVIDENCE_LIVE_CAMERA_REQUIRED=false.
 */
final class EnsureLiveCameraEvidence
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('evidence.live_camera_required', true)) {
            return $next($request);
        }

        $errors = [];
        foreach ($this->uploadedFiles($request->allFiles()) as $field => $file) {
            if (! $file->isValid() || ! LiveCameraPhoto::isImage($file)) {
                continue;
            }
            if (! LiveCameraPhoto::isLiveCapture($file)) {
                $errors[$field] = LiveCameraPhoto::REJECTION_MESSAGE;
            }
        }

        if ($errors === []) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            throw ValidationException::withMessages($errors);
        }

        return back()
            ->withErrors($errors)
            ->with('error', LiveCameraPhoto::REJECTION_MESSAGE)
            ->withInput($request->except(array_keys($request->allFiles())));
    }

    /**
     * Ratakan struktur berkas bersarang menjadi [field.dot.path => UploadedFile].
     *
     * @return iterable<string, UploadedFile>
     */
    private function uploadedFiles(array $files, string $prefix = ''): iterable
    {
        foreach ($files as $key => $value) {
            $field = $prefix === '' ? (string) $key : "{$prefix}.{$key}";
            if ($value instanceof UploadedFile) {
                yield $field => $value;
            } elseif (is_array($value)) {
                yield from $this->uploadedFiles($value, $field);
            }
        }
    }
}

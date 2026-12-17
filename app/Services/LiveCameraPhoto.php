<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;

/**
 * Pembaca metadata foto dari Kamera Live IMPACT (resources/js/live-camera.js).
 *
 * Foto kamera aplikasi membawa EXIF Software "IMPACT Live Camera ...",
 * DateTimeOriginal, GPS (bila tersedia), dan UserComment berisi JSON
 * metadata capture (capture_id, captured_at, gps, device). Penanda ini
 * membedakan foto kamera aplikasi dari foto galeri, screenshot, atau
 * kiriman ulang aplikasi chat. Penanda dibuat di sisi klien sehingga
 * bukan bukti kriptografis; penguatan integritas ada di roadmap mobile.
 */
final class LiveCameraPhoto
{
    public const SOFTWARE_PREFIX = 'IMPACT Live Camera';

    public const REJECTION_MESSAGE = 'Foto eviden wajib diambil langsung dari kamera aplikasi IMPACT. Foto dari galeri, screenshot, atau kiriman ulang aplikasi chat tidak diterima.';

    /**
     * Metadata capture bila berkas adalah foto Kamera Live yang sah, atau null.
     *
     * @return array<string, mixed>|null
     */
    public static function metadata(UploadedFile|string $file): ?array
    {
        $path = $file instanceof UploadedFile ? $file->getRealPath() : $file;
        if (! is_string($path) || $path === '' || ! is_file($path) || ! function_exists('exif_read_data')) {
            return null;
        }

        $exif = @exif_read_data($path, 'IFD0,EXIF', true);
        if (! is_array($exif)) {
            return null;
        }

        $software = trim((string) ($exif['IFD0']['Software'] ?? ''));
        if (! str_starts_with($software, self::SOFTWARE_PREFIX)) {
            return null;
        }
        if (empty($exif['EXIF']['DateTimeOriginal'])) {
            return null;
        }

        $comment = self::decodeUserComment($exif['EXIF']['UserComment'] ?? null);
        $metadata = $comment === null ? null : json_decode($comment, true);
        if (! is_array($metadata)
            || ($metadata['source'] ?? null) !== 'live_camera'
            || ! is_string($metadata['capture_id'] ?? null)
            || ! preg_match('/^[0-9a-f-]{36}$/i', $metadata['capture_id'])) {
            return null;
        }

        return $metadata;
    }

    public static function isLiveCapture(UploadedFile|string $file): bool
    {
        return self::metadata($file) !== null;
    }

    public static function isImage(UploadedFile $file): bool
    {
        return str_starts_with((string) $file->getMimeType(), 'image/');
    }

    private static function decodeUserComment(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        // PHP biasanya sudah membuang prefiks kode karakter 8 byte; tangani
        // juga bila prefiks masih ada.
        if (str_starts_with($value, "ASCII\0\0\0")) {
            $value = substr($value, 8);
        }

        $value = rtrim($value, "\0 ");

        return $value === '' ? null : $value;
    }
}

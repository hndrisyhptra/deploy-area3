<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;

final class EvidenceUploadLimits
{
    public const FILE_MIB = 10;

    public const FILE_KIB = self::FILE_MIB * 1024;

    public const FILE_LIMIT_MESSAGE = 'Ukuran setiap berkas eviden maksimal '.self::FILE_MIB.' MB.';

    public const UPLOAD_FAILED_MESSAGE = 'Berkas gagal diterima server. Periksa batas unggah lalu coba kembali.';

    public static function effectiveFileBytes(): int
    {
        return (int) min(self::FILE_KIB * 1024, UploadedFile::getMaxFilesize());
    }

    public static function effectiveFileMiB(): float
    {
        return round(self::effectiveFileBytes() / 1048576, 2);
    }
}

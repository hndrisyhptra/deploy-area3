<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

final class InstallationPhotoExif implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $metadata = $value instanceof UploadedFile && function_exists('exif_read_data')
            ? @exif_read_data($value->getPathname(), 'IFD0,EXIF,GPS', true)
            : false;

        if (empty($metadata['EXIF']['DateTimeOriginal']) && empty($metadata['IFD0']['DateTime'])
            && empty($metadata['GPS']['GPSLatitude']) && empty($metadata['IFD0']['Make']) && empty($metadata['IFD0']['Model'])) {
            $fail('Foto Instalasi wajib memiliki metadata EXIF kamera. Unggah foto asli dari kamera.');
        }
    }
}

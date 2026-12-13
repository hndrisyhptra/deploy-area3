<?php

namespace App\Services;

use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

final class SdiGoliveCaptures
{
    private array $newPaths = [];

    public static function rules(bool $required = true): array
    {
        return [$required ? 'required' : 'nullable', 'image', 'mimes:jpeg,png,webp', 'max:'.EvidenceUploadLimits::FILE_KIB];
    }

    public function store(UploadedFile $file, string $directory): string
    {
        $path = $file->store($directory, 'public');
        if (! $path) {
            throw ValidationException::withMessages(['verification' => 'Bukti GoLive gagal disimpan. Silakan coba lagi.']);
        }

        $this->newPaths[] = $path;

        return $path;
    }

    public function transaction(Closure $callback): mixed
    {
        try {
            return DB::transaction($callback);
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($this->newPaths);

            throw $exception;
        } finally {
            $this->newPaths = [];
        }
    }
}

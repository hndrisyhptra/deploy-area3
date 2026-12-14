<?php

namespace App\Support;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

final class BuildVersion
{
    private const FILE = 'impact-build.version';

    private const FORMAT = 'Ymd.His';

    public static function current(string $directory): ?string
    {
        $path = $directory.'/'.self::FILE;
        if (! is_file($path)) {
            return null;
        }

        $contents = @file_get_contents($path);
        $number = $contents === false ? '' : trim($contents);
        if (! preg_match('/\A[0-9]{8}\.[0-9]{6}\z/', $number)) {
            return null;
        }

        $time = DateTimeImmutable::createFromFormat('!'.self::FORMAT, $number, new DateTimeZone('Asia/Jakarta'));

        return $time && $time->format(self::FORMAT) === $number ? $number : null;
    }

    public static function stamp(string $directory, ?DateTimeImmutable $now = null): string
    {
        $destination = $directory.'/'.self::FILE;
        $lock = fopen($destination.'.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('Gagal membuka pengunci nomor build.');
        }

        $temporary = null;
        try {
            if (! flock($lock, LOCK_EX)) {
                throw new RuntimeException('Gagal mengunci nomor build.');
            }

            $timezone = new DateTimeZone('Asia/Jakarta');
            $time = $now?->setTimezone($timezone) ?? new DateTimeImmutable('now', $timezone);
            $previous = self::current($directory);
            if ($previous !== null && strcmp($time->format(self::FORMAT), $previous) <= 0) {
                $time = DateTimeImmutable::createFromFormat('!'.self::FORMAT, $previous, $timezone)->modify('+1 second');
            }

            $number = $time->format(self::FORMAT);
            $contents = $number.PHP_EOL;
            $temporary = tempnam($directory, 'impact-build-');
            if ($temporary === false || file_put_contents($temporary, $contents) !== strlen($contents)
                || ! chmod($temporary, 0644) || ! rename($temporary, $destination)) {
                throw new RuntimeException('Gagal menyimpan nomor build.');
            }

            return $number;
        } finally {
            if (is_string($temporary) && is_file($temporary)) {
                unlink($temporary);
            }
            fclose($lock);
        }
    }
}

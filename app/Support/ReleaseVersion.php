<?php

namespace App\Support;

final class ReleaseVersion
{
    public static function label(string $packagePath): ?string
    {
        if (! is_file($packagePath)) {
            return null;
        }

        $contents = @file_get_contents($packagePath);
        $package = $contents === false ? null : json_decode($contents, true);
        $version = $package['version'] ?? null;
        if (! is_string($version) || ! preg_match('/\A([0-9]+\.[0-9]+\.[0-9]+(?:-[0-9A-Za-z.-]+)?)(?:\+[0-9A-Za-z.-]+)?\z/', $version, $match)) {
            return null;
        }

        return 'v'.$match[1];
    }
}

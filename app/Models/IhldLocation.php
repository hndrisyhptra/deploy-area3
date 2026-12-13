<?php

namespace App\Models;

use App\Services\AdminTifAreaScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class IhldLocation extends Model
{
    public $timestamps = false;

    public function scopeForUser(Builder $query, User $user): Builder
    {
        $scope = app(AdminTifAreaScope::class);
        $scope->applyLocations($query, $scope->selection($user));

        return $query;
    }

    public static function key(?string $value): string
    {
        return mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) $value) ?? ''));
    }

    public static function regionKey(?string $value): string
    {
        $key = preg_replace('/^REGION\s+/', '', self::key(str_replace(['-', '–'], ' ', (string) $value)));

        return match ($key) {
            'BALI NUSRA', 'BALI NUSA TENGGARA' => 'BALNUS',
            'JATENGDIY' => 'JATENG DIY',
            default => $key,
        };
    }

    public static function branchKey(?string $value): string
    {
        $key = self::key($value);

        return $key === 'SOLO' ? 'SURAKARTA' : $key;
    }

    public static function locationKey(string|int|null $area, ?string $region, ?string $branch): string
    {
        $areaKey = preg_replace('/^AREA\s*/', '', self::key((string) $area));

        return implode('|', [$areaKey, self::regionKey($region), self::branchKey($branch)]);
    }
}

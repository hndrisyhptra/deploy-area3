<?php

namespace App\Services;

use App\Models\Lop;
use App\Models\Pt2Lop;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

final class MitraAssignments
{
    private const CLOSED_STAGES = ['golive', 'drop'];

    public static function isOpen(Lop|Pt2Lop $lop): bool
    {
        return ! $lop->is_golive && ! in_array($lop->status_progress, self::CLOSED_STAGES, true);
    }

    public static function openLops(Builder $query): void
    {
        $query->where(fn (Builder $flag) => $flag->where('is_golive', false)->orWhereNull('is_golive'))
            ->where(fn (Builder $stage) => $stage->whereNotIn('status_progress', self::CLOSED_STAGES)->orWhereNull('status_progress'));
    }

    public static function lockActiveMitra(int $mitraId, ?int $currentMitraId = null): User
    {
        if ($mitraId === $currentMitraId) {
            throw ValidationException::withMessages(['mitra_id' => 'Pilih akun Mitra yang berbeda.']);
        }

        return User::roleCode('waspang')->where('status', 'active')->lockForUpdate()->find($mitraId)
            ?? throw ValidationException::withMessages(['mitra_id' => 'Pilih akun Mitra yang aktif.']);
    }

    public static function assertCurrentMitra(?int $currentId, int $expectedId): void
    {
        if ($currentId !== $expectedId) {
            throw ValidationException::withMessages(['mitra_id' => 'Penugasan sudah berubah. Muat ulang daftar dan coba lagi.']);
        }
    }

    public static function assertMitraLocation(User $mitra, Lop|Pt2Lop $lop): void
    {
        if ($mitra->location_scope === null) {
            return;
        }

        $query = $lop->newQuery()->withoutGlobalScopes()->whereKey($lop->getKey());
        app(AdminTifAreaScope::class)->apply($query, $mitra, $lop->getTable(), $lop instanceof Pt2Lop);
        if (! $query->exists()) {
            throw ValidationException::withMessages(['mitra_id' => 'Branch LOP berada di luar cakupan akun pelaksana yang dipilih.']);
        }
    }
}

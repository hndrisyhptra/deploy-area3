<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pt3Preparation extends Model
{
    public const DOCUMENTS = [
        'nde_mitra' => 'NDE Penunjukan Mitra',
        'survey' => 'Dokumen Survey',
        'perizinan' => 'Dokumen Perizinan',
    ];

    public const STATUSES = [
        'draft' => 'Persiapan Data',
        'pending' => 'Menunggu Verifikasi',
        'returned' => 'Perlu Perbaikan',
        'verified' => 'Terverifikasi · Belum Assign',
        'assigned' => 'Sudah Assign Mitra',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'drm_at' => 'datetime',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'assigned_at' => 'datetime',
        ];
    }

    public static function districtKey(?string $branch): string
    {
        return mb_strtoupper(trim((string) $branch));
    }

    public function scopeForDistrict(Builder $query, User $user): Builder
    {
        $district = self::districtKey($user->branch);

        return $district === '' ? $query->whereRaw('1 = 0') : $query->where('district', $district);
    }

    public function lop(): BelongsTo
    {
        return $this->belongsTo(Lop::class, 'lop_id', 'id_lop');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Pt3PreparationDocument::class, 'preparation_id');
    }

    public function mitra(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mitra_id', 'id_user');
    }
}

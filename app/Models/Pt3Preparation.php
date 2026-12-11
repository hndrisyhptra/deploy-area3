<?php

namespace App\Models;

use App\Services\DatabaseSchemaInspector;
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
        $location = $user->ihldDistrict();
        $district = $location['branch'] ?? '';

        if ($district === '') {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn('district', $district === 'SURAKARTA' ? [$district, 'SOLO'] : [$district])
            ->when(app(DatabaseSchemaInspector::class)->hasTable('lop_ihld_metadata'),
                fn (Builder $items) => $items->where(fn (Builder $scope) => $scope->whereDoesntHave('ihldMetadata')
                    ->orWhereHas('ihldMetadata.location', fn (Builder $location) => $location->forUser($user))));
    }

    public function canAssignMitra(): bool
    {
        return $this->mitra_id === null && in_array($this->review_status, ['pending', 'verified'], true);
    }

    public function lop(): BelongsTo
    {
        return $this->belongsTo(Lop::class, 'lop_id', 'id_lop');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Pt3PreparationDocument::class, 'preparation_id');
    }

    public function ihldMetadata()
    {
        return $this->hasOne(LopIhldMetadata::class, 'lop_id', 'lop_id');
    }

    public function mitra(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mitra_id', 'id_user');
    }
}

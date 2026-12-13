<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Capture UIM dan IHLD yang dipakai SDI saat verifikasi GoLive per LOP.
 */
class LopGoliveVerification extends Model
{
    protected $fillable = [
        'lop_id',
        'capture_uim_path',
        'capture_ihld_path',
        'verified_by',
        'verified_at',
    ];

    protected $casts = [
        'verified_at' => 'datetime',
    ];

    public function lop()
    {
        return $this->belongsTo(Lop::class, 'lop_id', 'id_lop');
    }

    public function verifiedBy()
    {
        return $this->belongsTo(User::class, 'verified_by', 'id_user');
    }
}

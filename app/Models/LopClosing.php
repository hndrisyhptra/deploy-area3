<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LopClosing extends Model
{
    public const STEPS = [
        'request' => ['Permintaan Uji Terima', 'NDE Permintaan Uji Terima'],
        'appointment' => ['Persetujuan Admin TIF', 'NDE Penunjukan Tim'],
        'ct' => ['Commissioning Test (CT)', 'Bukti Commissioning Test'],
        'ut' => ['Uji Terima (UT)', 'Bukti Uji Terima'],
        'lact' => ['LACT', 'Dokumen LACT'],
        'rekon' => ['Rekon BAUT', 'Dokumen BAUT Hasil Rekon'],
    ];

    public const VERIFICATIONS = [
        'ct' => ['CT', 'Verifikasi Lolos CT', 'Saya memverifikasi bahwa LOP ini lolos Commissioning Test.'],
        'ut' => ['UT', 'Verifikasi Lolos UT', 'Saya memverifikasi bahwa LOP ini lolos Uji Terima.'],
        'lact' => ['LACT', 'Selesaikan LACT', 'Saya mengonfirmasi bahwa LACT untuk LOP ini sudah selesai.'],
        'rekon' => ['Rekon BAUT', 'Selesaikan Rekon BAUT', 'Saya mengonfirmasi bahwa BAUT untuk LOP ini sudah direkonsiliasi.'],
    ];

    protected function casts(): array
    {
        return [
            'request_at' => 'datetime',
            'appointment_at' => 'datetime',
            'ct_at' => 'datetime',
            'ut_at' => 'datetime',
            'lact_at' => 'datetime',
            'rekon_at' => 'datetime',
        ];
    }

    public function lop(): BelongsTo
    {
        return $this->belongsTo(Lop::class, 'lop_id');
    }

    public function pt2Lop(): BelongsTo
    {
        return $this->belongsTo(Pt2Lop::class, 'pt2_lop_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'request_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'appointment_by');
    }

    public function nextStep(): ?string
    {
        foreach (array_keys(self::STEPS) as $step) {
            if ($this->{$step.'_at'} === null) {
                return $step;
            }
        }

        return null;
    }

    public function statusLabel(): string
    {
        return match ($this->nextStep()) {
            'request' => 'Belum Diajukan',
            'appointment' => 'Menunggu Persetujuan Admin TIF',
            'ct' => 'Menunggu CT',
            'ut' => 'Menunggu UT',
            'lact' => 'Menunggu LACT',
            'rekon' => 'Menunggu Rekon BAUT',
            null => 'Closing Selesai',
        };
    }
}

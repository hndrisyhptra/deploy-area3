<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pt3PreparationDocument extends Model
{
    protected $guarded = ['id'];

    public function preparation(): BelongsTo
    {
        return $this->belongsTo(Pt3Preparation::class, 'preparation_id');
    }
}

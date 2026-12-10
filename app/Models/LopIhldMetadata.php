<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LopIhldMetadata extends Model
{
    protected $table = 'lop_ihld_metadata';

    public $timestamps = false;

    protected $casts = ['capex_per_port' => 'decimal:2', 'port_plan' => 'integer'];

    public function location(): BelongsTo
    {
        return $this->belongsTo(IhldLocation::class, 'ihld_location_id');
    }
}

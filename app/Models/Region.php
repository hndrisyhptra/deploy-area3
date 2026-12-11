<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Region extends Model
{
    use SoftDeletes;

    protected $primaryKey = 'id_region';

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class, 'region_id');
    }
}

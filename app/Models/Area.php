<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Area extends Model
{
    use SoftDeletes;

    protected $primaryKey = 'id_area';

    public function regions(): HasMany
    {
        return $this->hasMany(Region::class, 'area_id');
    }
}

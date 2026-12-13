<?php

namespace App\Models;

use App\Models\Scopes\OperationalLocationScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;

#[ScopedBy(OperationalLocationScope::class)]
class Evidence extends Model
{
    protected $table = 'evidences';

    protected $primaryKey = 'id_evidence';

    public $timestamps = true;

    protected $fillable = [
        'project_id',
        'lop_id',
        'boq_item_id',
        'installation_unit',
        'installation_phase',
        'lop_kronologi_id',
        'uploaded_by',
        'stage',
        'evidence_type',
        'file_path',
        'latitude',
        'longitude',
        'description',
        'status',
        'created_at',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class, 'project_id', 'id_project');
    }

    public function lop()
    {
        return $this->belongsTo(Lop::class, 'lop_id', 'id_lop');
    }

    public function boqItem()
    {
        return $this->belongsTo(BoqItem::class, 'boq_item_id', 'id_boq');
    }

    /** Entri "Add Perizinan" (lop_kronologis) yang menyertakan eviden ini, kalau ada. */
    public function kronologi()
    {
        return $this->belongsTo(LopKronologi::class, 'lop_kronologi_id');
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by', 'id_user');
    }

    public function revisionHistories()
    {
        return $this->hasMany(EvidenceRevisionHistory::class, 'evidence_id', 'id_evidence');
    }


}

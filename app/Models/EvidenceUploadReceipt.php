<?php

namespace App\Models;

use App\Http\Middleware\IdempotentEvidenceUpload;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * Tanda terima idempotensi untuk unggahan eviden dari antrean HP.
 *
 * @see IdempotentEvidenceUpload
 */
class EvidenceUploadReceipt extends Model
{
    use MassPrunable;

    public const PROCESSING = 'processing';

    public const COMPLETED = 'completed';

    /** Antrean HP bisa tertahan lama di lokasi tanpa sinyal; simpan 90 hari. */
    public const RETENTION_DAYS = 90;

    protected $fillable = [
        'user_id',
        'idempotency_key',
        'route_name',
        'status',
        'response_status',
        'response_body',
        'locked_until',
    ];

    protected function casts(): array
    {
        return [
            'response_body' => 'array',
            'locked_until' => 'datetime',
        ];
    }

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(self::RETENTION_DAYS));
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tabel master role — pengganti kolom users.role yang sebelumnya ENUM.
 * Lihat migration create_roles_table & seed_roles_table untuk daftar awal
 * 9 role, dan App\Models\User::role() untuk cara pemakaian di kode lama
 * yang masih membaca $user->role sebagai string.
 */
class Role extends Model
{
    /** Codes used by the application's route and workflow guards. */
    public const SYSTEM_CODES = [
        'superadmin', 'admin', 'admin_tif', 'admin_mitra', 'officer', 'waspang', 'waspang_tif',
        'teknisi', 'sdi', 'sdi_surveyor', 'pm', 'tif', 'super_tif',
    ];

    public const SUPERADMIN_ONLY_ASSIGNMENTS = ['superadmin', 'admin_tif', 'waspang_tif', 'admin_mitra'];

    protected $table = 'roles';

    protected $primaryKey = 'id_roles';

    protected $fillable = [
        'code',
        'name',
        'description',
    ];

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'role_id', 'id_roles');
    }

    public function isSystemRole(): bool
    {
        return in_array($this->code, self::SYSTEM_CODES, true);
    }

    public function permissions(): HasMany
    {
        return $this->hasMany(RolePermission::class, 'role_id', 'id_roles');
    }
}

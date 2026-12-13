<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Services\MitraAssignments;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;


class User extends Authenticatable
{
    protected $table = 'users';

    protected $primaryKey = 'id_user';

    protected $fillable = [
        'nik',
        'name',
        'username',
        'phone_number',
        'mitra_name',
        'password',
        'role',
        'role_id',
        'area_id',
        'region_id',
        'branch_id',
        'legacy_area_code',
        'location_scope',
        'branch',
        'region',
        'status'
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'phone_number',
        'mitra_name',
    ];

    protected $casts = [
        'password' => 'hashed',
        'location_scope' => 'array',
        'last_login_at' => 'datetime',
        'last_activity_at' => 'datetime',
    ];

    public function assignments()
        {
            return $this->hasMany(
                ProjectAssignment::class,
                'waspang_id',
                'id_user'
            );
        }

    public function notifications()
    {
        return $this->hasMany(Notification::class, 'user_id');
    }

    public function siteSurveys()
    {
        return $this->hasMany(SiteSurvey::class, 'surveyor_id', 'id_user');
    }

    /**
     * Relasi ke tabel roles (pengganti kolom role ENUM lama).
     */
    public function roleRef(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id', 'id_roles');
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'area_id');
    }

    public function regionMaster(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'region_id');
    }

    public function branchMaster(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public static function activeMitraOptions(?int $excludeMitraId = null): \Illuminate\Database\Eloquent\Collection
    {
        $mitra = self::roleCode('waspang')->where('status', 'active')
            ->when($excludeMitraId, fn ($query) => $query->whereKeyNot($excludeMitraId))
            ->orderBy('name')->get(['id_user', 'name', 'branch', 'mitra_name']);
        if ($mitra->isEmpty()) {
            return $mitra;
        }

        $ids = $mitra->modelKeys();
        $pt3 = ProjectAssignment::query()->whereIntegerInRaw('waspang_id', $ids)
            ->whereHas('project.lops', MitraAssignments::openLops(...))
            ->selectRaw('waspang_id, COUNT(DISTINCT project_id) AS total')
            ->groupBy('waspang_id')->pluck('total', 'waspang_id');
        $pt2 = Pt2Assignment::query()->whereIntegerInRaw('teknisi_id', $ids)
            ->whereHas('lop', MitraAssignments::openLops(...))
            ->selectRaw('teknisi_id, COUNT(DISTINCT pt2_project_id) AS total')
            ->groupBy('teknisi_id')->pluck('total', 'teknisi_id');

        return $mitra->each(fn (User $user) => $user->setAttribute('active_projects_count',
            (int) $pt3->get($user->getKey(), 0) + (int) $pt2->get($user->getKey(), 0)));
    }

    public function ihldAreaCode(): ?int
    {
        if (! $this->area_id) {
            return null;
        }

        // Accounts read from the schema before the master-area migration store the IHLD code directly.
        if (! array_key_exists('region_id', $this->attributes)) {
            return (int) $this->area_id;
        }

        $this->loadMissing('area');
        $code = (string) $this->area?->code;

        return $this->area?->is_active && ctype_digit($code) ? (int) $code : null;
    }

    /** @return array{area_id: int|string|null, region: string, branch: string}|null */
    public function ihldDistrict(): ?array
    {
        if (! array_key_exists('region_id', $this->attributes)) {
            return [
                'area_id' => $this->area_id,
                'region' => IhldLocation::regionKey($this->region),
                'branch' => IhldLocation::branchKey($this->branch),
            ];
        }

        if (! $this->area_id || ! $this->region_id || ! $this->branch_id) {
            return null;
        }

        $this->loadMissing(['area', 'regionMaster', 'branchMaster']);
        if (! $this->area?->is_active || ! $this->regionMaster?->is_active || ! $this->branchMaster?->is_active
            || (int) $this->regionMaster->area_id !== (int) $this->area_id
            || (int) $this->branchMaster->region_id !== (int) $this->region_id) {
            return null;
        }

        return [
            'area_id' => $this->area->code,
            'region' => IhldLocation::regionKey($this->regionMaster->name),
            'branch' => IhldLocation::branchKey($this->branchMaster->name),
        ];
    }

    /**
     * Accessor/mutator kompatibilitas: SELURUH kode lama (controller, Blade,
     * command) yang membaca $user->role sebagai string kode role (mis.
     * 'waspang', 'super_tif') TETAP BERFUNGSI tanpa perubahan, karena secara
     * transparan dialihkan ke relasi roleRef.
     *
     * - GET: ambil kode dari roleRef; fallback ke kolom `role` ENUM lama
     *   kalau role_id belum ke-set (mis. untuk baris lama yang belum sempat
     *   di-backfill, atau environment yang migration-nya belum jalan).
     * - SET: assignment seperti `$user->role = 'waspang'` atau mass-assign
     *   lewat $fillable (`User::create(['role' => 'waspang', ...])`) akan
     *   dicari role_id yang cocok lalu HANYA role_id yang ditulis -- kolom
     *   `role` ENUM fisik SENGAJA tidak disentuh lagi mulai sekarang (lihat
     *   catatan di migration add_role_id_to_users_table).
     *
     * Query builder (User::where('role', 'x'), whereIn('role', [...])) TIDAK
     * ikut lewat accessor ini karena beroperasi di level SQL -- titik-titik
     * itu sudah diganti eksplisit memakai scopeRole()/whereHas('roleRef', ...)
     * di seluruh controller yang bersangkutan.
     */
    protected function role(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $this->roleRef?->code ?? $value,
            set: function ($value) {
                if ($value === null || $value === '') {
                    return ['role_id' => null];
                }

                return ['role_id' => Role::where('code', $value)->value('id_roles')];
            },
        );
    }

    /**
     * Query scope: User::roleCode('waspang') atau User::roleCode(['admin','pm']).
     * Pengganti User::where('role', ...)/whereIn('role', [...]) yang query
     * langsung ke kolom ENUM lama.
     *
     * CATATAN PENTING: scope ini SENGAJA TIDAK dinamai "role" (yang akan
     * dipanggil sebagai User::role(...)) -- itu bentrok dengan method
     * accessor role() di atas. Static call User::xxx(...) yang tidak
     * dikenali diteruskan Eloquent langsung ke method instance bernama sama
     * (lihat Model::__callStatic), BUKAN ke sistem local scope (yang baru
     * jalan lewat Model::__call/Builder::__call). Karena User sudah punya
     * method asli bernama role() (accessor di atas), User::role(...) akan
     * memanggil method itu langsung -- bukan scopeRole() -- dan mengembalikan
     * objek Attribute, bukan query builder (ini yang menyebabkan error
     * "Call to undefined method Attribute::where()" / "Attribute::get()"
     * saat scope masih bernama scopeRole).
     */
    public function scopeRoleCode($query, $codes)
    {
        return $query->whereHas('roleRef', function ($q) use ($codes) {
            $q->whereIn('code', (array) $codes);
        });
    }
}

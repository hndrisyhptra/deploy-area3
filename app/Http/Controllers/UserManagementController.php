<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\Branch;
use App\Models\IhldLocation;
use App\Models\PushDevice;
use App\Models\PushMessage;
use App\Models\Role;
use App\Models\User;
use App\Services\Push\PushNotifier;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserManagementController extends Controller
{
    /**
     * Halaman User Management bisa diakses superadmin & officer. Beberapa
     * aksi di dalamnya (lihat method masing-masing) tetap dibatasi hanya
     * untuk superadmin -- lihat ensureSuperAdmin().
     */
    private function ensureUserManagementAccess(): void
    {
        if (!in_array(auth()->user()?->role, ['superadmin', 'officer'], true)) {
            abort(403, 'Anda tidak memiliki akses ke User Management.');
        }
    }

    /**
     * Beberapa aksi (reset password, hapus permanen, edit username/password
     * user lain, bulk import) SENGAJA dibatasi hanya untuk superadmin --
     * officer hanya bisa edit nama & role (lihat update()).
     */
    private function ensureSuperAdmin(): void
    {
        if (auth()->user()?->role !== 'superadmin') {
            abort(403, 'Hanya Super Admin yang dapat melakukan aksi ini.');
        }
    }

    public function index(Request $request)
    {
        $this->ensureUserManagementAccess();

        $search = $request->search;

        // Query dirubah tanpa membatasi hanya status active
        $users = User::with('roleRef')
            ->when($search, function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('nik', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%")
                    ->orWhere('phone_number', 'like', "%{$search}%")
                    ->orWhere('mitra_name', 'like', "%{$search}%")
                    ->orWhereHas('roleRef', function ($rq) use ($search) {
                        $rq->where('code', 'like', "%{$search}%")
                           ->orWhere('name', 'like', "%{$search}%");
                    });
                });
            })
            ->latest('id_user')
            ->paginate(10)
            ->withQueryString();

        $isSuperAdmin = auth()->user()?->role === 'superadmin';
        $roles = Role::whereIn('code', Role::SYSTEM_CODES)
            ->when(! $isSuperAdmin, fn ($query) => $query->whereNotIn('code', Role::SUPERADMIN_ONLY_ASSIGNMENTS))
            ->orderBy('name')->get();

        $locations = $isSuperAdmin
            ? Area::where('is_active', 1)->orderBy('name')
                ->with([
                    'regions' => fn ($query) => $query->where('is_active', 1)->orderBy('name')
                        ->select(['id_region', 'area_id', 'name']),
                    'regions.branches' => fn ($query) => $query->where('is_active', 1)->orderBy('name')
                        ->select(['id_branch', 'region_id', 'name']),
                ])->get(['id_area', 'name'])
                ->keyBy('id_area')
            : collect();

        // Perangkat push aktif per user di halaman ini (satu query agregat).
        $pushDevices = Schema::hasTable('push_devices')
            ? PushDevice::active()->whereIn('user_id', $users->pluck('id_user'))
                ->selectRaw('user_id, COUNT(*) AS total, MAX(last_seen_at) AS last_seen_at')
                ->groupBy('user_id')->get()->keyBy('user_id')
            : collect();

        return view('admin.users.index', compact('users', 'search', 'roles', 'isSuperAdmin', 'locations', 'pushDevices'));
    }

    /** Uji kirim push notification ke semua perangkat aktif milik user. */
    public function sendTestPush($id, PushNotifier $notifier)
    {
        $this->ensureUserManagementAccess();

        $user = User::where('id_user', $id)->firstOrFail();
        if ($user->status !== 'active') {
            return back()->with('error', "{$user->name} nonaktif, uji notifikasi tidak dikirim.");
        }

        $devices = PushDevice::active()->where('user_id', $user->getKey())->count();
        $notifier->notify([$user], [
            'category' => PushMessage::CATEGORY_TEST,
            'event_type' => 'admin_test',
            'title' => 'Tes notifikasi IMPACT',
            'body' => 'Uji kirim dari '.auth()->user()->name.'. Jika pesan ini muncul dan berbunyi, notifikasi di perangkat Anda sudah benar.',
            'url' => url('/dashboard'),
        ]);

        return match (true) {
            ! config('push.enabled') => back()->with('error', 'Push belum diaktifkan di server (PUSH_ENABLED=false). Pesan uji hanya dicatat di Log Push.'),
            $devices === 0 => back()->with('error', "{$user->name} belum mengaktifkan notifikasi di perangkat mana pun. Minta user login dari HP lalu izinkan notifikasi."),
            default => back()->with('success', "Notifikasi uji dikirim ke {$devices} perangkat milik {$user->name}. Hasilnya bisa dipantau di Log Push Notifikasi."),
        };
    }

    public function store(Request $request)
    {
        $this->ensureUserManagementAccess();
        $this->authorizeRoleAssignment($request);
        $phone = $this->validatedPhoneNumber($request);

        $validated = $request->validate([
            'nik' => 'required|string|max:30|unique:users,nik',
            'name' => 'required|string|max:255',
            'username' => 'required|string|max:100|unique:users,username',
            'mitra_name' => 'required_if:role,admin_mitra|nullable|string|max:255',
            'role' => $this->assignableRoleRules(),
            'password' => 'required|string|min:6',
        ]);

        $location = auth()->user()->role === 'superadmin' ? $this->validatedLocation($request) : [];

        User::create([
            'nik' => $request->nik,
            'name' => $request->name,
            'username' => $request->username,
            'phone_number' => $phone,
            'mitra_name' => $validated['mitra_name'] ?? null,
            'role' => $request->role,
            'status' => 'active',
            // Update: Pastikan password di-hash agar user bisa login
            'password' => Hash::make($request->password),
        ] + $location);

        return back()->with('success', 'User berhasil ditambahkan');
    }

    public function update(Request $request, $id)
    {
        $this->ensureUserManagementAccess();

        $user = User::where('id_user', $id)->firstOrFail();
        $this->authorizeRoleAssignment($request, $user);

        $isSuperAdmin = auth()->user()?->role === 'superadmin';

        if (!$isSuperAdmin) {
            // Officer HANYA boleh ubah nama & role -- nik/username/password
            // sengaja diabaikan di sini walau ikut terkirim dari request,
            // supaya tidak bisa "dipaksa" lewat request mentah dari luar UI.
            $request->validate([
                'name' => 'required|string|max:255',
                'role' => $this->assignableRoleRules(),
            ]);

            $user->update([
                'name' => $request->name,
                'role' => $request->role,
            ]);

            return back()->with('success', 'User berhasil di Update');
        }

        $validated = $request->validate([
            'nik' => 'required|string|max:30|unique:users,nik,' . $user->id_user . ',id_user',
            'name' => 'required|string|max:255',
            'username' => 'required|string|max:100|unique:users,username,' . $user->id_user . ',id_user',
            'mitra_name' => 'required_if:role,admin_mitra|nullable|string|max:255',
            'role' => $this->assignableRoleRules(),
            'password' => 'nullable|string|min:6',
        ]);

        $data = [
            'nik' => $request->nik,
            'name' => $request->name,
            'username' => $request->username,
            'role' => $request->role,
        ];

        if ($request->filled('password')) {
            // Update: Pastikan password baru di-hash
            $data['password'] = Hash::make($request->password);
        }

        if ($request->has('phone_number')) {
            $data['phone_number'] = $this->validatedPhoneNumber($request);
        }

        if (array_key_exists('mitra_name', $validated)) {
            $data['mitra_name'] = $validated['mitra_name'];
        }

        $user->update($data + $this->validatedLocation($request, $user));

        return back()->with('success', 'User berhasil di Update');
    }

    private function assignableRoleRules(): array
    {
        return ['bail', 'required', 'string', Rule::exists('roles', 'code')->whereIn('code', Role::SYSTEM_CODES)];
    }

    private function authorizeRoleAssignment(Request $request, ?User $target = null): void
    {
        if (auth()->user()->role !== 'superadmin') {
            abort_if(in_array($request->input('role'), Role::SUPERADMIN_ONLY_ASSIGNMENTS, true)
                || in_array($target?->role, Role::SUPERADMIN_ONLY_ASSIGNMENTS, true), 403);
        }
    }

    private function validatedLocation(Request $request, ?User $user = null): array
    {
        $role = $request->input('role');
        if ($user && $role === $user->role
            && ($request->input('area_id') === 'legacy'
                || ! $request->hasAny(['area_id', 'region_id', 'branch_id', 'region_ids', 'branch_ids']))) {
            return [];
        }

        $multiple = $request->hasAny(['edit_location_scope', 'region_ids', 'branch_ids']);
        $data = $request->validate([
            'area_id' => 'required_if:role,waspang_tif,admin_tif|required_with:region_id,branch_id|nullable|integer|min:1',
            'region_id' => $multiple ? 'prohibited' : 'required_if:role,waspang_tif|required_with:branch_id|prohibited_if:role,admin_tif|nullable|integer|min:1',
            'branch_id' => $multiple ? 'prohibited' : 'required_if:role,waspang_tif|prohibited_if:role,admin_tif|nullable|integer|min:1',
            'region_ids' => 'sometimes|array|max:200',
            'region_ids.*' => 'required|integer|min:1|distinct',
            'branch_ids' => 'sometimes|array|max:500',
            'branch_ids.*' => 'required|integer|min:1|distinct',
        ]);
        $area = isset($data['area_id']) ? Area::where('is_active', 1)->find($data['area_id']) : null;

        $regionIds = $multiple ? array_values(array_map('intval', $data['region_ids'] ?? [])) : array_filter([$data['region_id'] ?? null]);
        $branchIds = $multiple ? array_values(array_map('intval', $data['branch_ids'] ?? [])) : array_filter([$data['branch_id'] ?? null]);

        if (! $area && (isset($data['area_id']) || $regionIds || $branchIds)) {
            throw ValidationException::withMessages([
                'area_id' => 'Pilih Area yang aktif dari master wilayah.',
            ]);
        }
        $regions = $regionIds && $area
            ? $area->regions()->where('is_active', 1)->whereKey($regionIds)->get()
            : collect();
        if ($regions->count() !== count($regionIds)) {
            throw ValidationException::withMessages([
                ($multiple ? 'region_ids' : 'region_id') => 'Pilih Region aktif yang berada di Area tersebut.',
            ]);
        }
        $branches = $branchIds && $area ? Branch::query()->where('is_active', 1)->whereKey($branchIds)
            ->whereIn('region_id', $area->regions()->where('is_active', 1)
                ->when($regionIds, fn ($query) => $query->whereKey($regionIds))->select('id_region'))
            ->get() : collect();
        if ($branches->count() !== count($branchIds) || ($multiple && $role === 'waspang_tif' && ! $regionIds && ! $branchIds)) {
            throw ValidationException::withMessages([
                ($multiple ? 'branch_ids' : 'branch_id') => 'Pilih Branch aktif sesuai Area dan Region, atau pilih Region untuk mencakup semua Branch di dalamnya.',
            ]);
        }

        $branch = $branches->count() === 1 ? $branches->first() : null;
        $region = $regions->count() === 1 ? $regions->first() : null;
        if ($branch && ! $region) {
            $region = $area->regions()->find($branch->region_id);
        }

        $location = [
            'area_id' => $area?->getKey(),
            'region_id' => $region?->getKey(),
            'branch_id' => $branch?->getKey(),
            'legacy_area_code' => ctype_digit((string) $area?->code) ? $area->code : null,
            'region' => $region ? IhldLocation::regionKey($region->name) : null,
            'branch' => $branch ? IhldLocation::branchKey($branch->name) : null,
        ];
        if ($multiple || $user?->location_scope !== null) {
            $location['location_scope'] = $area ? ['region_ids' => $regionIds, 'branch_ids' => $branchIds] : null;
        }

        return $location;
    }

    private function validatedPhoneNumber(Request $request): ?string
    {
        $phone = $request->input('phone_number');
        if (is_string($phone)) {
            $phone = preg_replace('/[\s()\-]+/', '', $phone) ?: null;
        }

        return Validator::make(
            ['phone_number' => $phone],
            ['phone_number' => ['nullable', 'string', 'regex:/^\+?[0-9]{7,15}$/D']],
            ['phone_number.regex' => 'Nomor HP harus 7–15 digit. Tanda + dapat digunakan di awal.'],
        )->validate()['phone_number'];
    }

    /**
     * Reset password user ke default (= username user itu sendiri).
     * Superadmin only -- password adalah data sensitif.
     */
    public function resetPassword($id)
    {
        $this->ensureSuperAdmin();

        $user = User::where('id_user', $id)->firstOrFail();

        $user->update([
            'password' => Hash::make($user->username),
        ]);

        return back()->with('success', "Password {$user->name} berhasil direset. Password baru sama dengan username: {$user->username}");
    }

    public function destroy($id)
    {
        $this->ensureUserManagementAccess();

        $user = User::where('id_user', $id)->firstOrFail();
        if ($user->role === 'superadmin') {
            $this->ensureSuperAdmin();
        }

        $user->update([
            'status' => 'inactive',
        ]);

        return back()->with('success', 'User berhasil dinonaktifkan');
    }

    public function activate($id)
    {
        $this->ensureUserManagementAccess();

        $user = User::where('id_user', $id)->firstOrFail();
        if ($user->role === 'superadmin') {
            $this->ensureSuperAdmin();
        }

        $user->update([
            'status' => 'active',
        ]);

        return back()->with('success', 'User berhasil diaktifkan kembali!');
    }

    /**
     * Hapus PERMANEN dari database (beda dengan destroy() di atas yang cuma
     * menonaktifkan). Superadmin only -- aksi ini tidak bisa dibatalkan.
     *
     * Kalau user ini masih punya riwayat terkait (pernah di-assign project,
     * upload eviden, dsb -- semua tabel itu punya foreign key ke users),
     * MySQL akan menolak DELETE-nya (integrity constraint violation). Itu
     * ditangkap di sini dan diberi pesan yang jelas, bukan error 500 mentah.
     */
    public function forceDelete($id)
    {
        $this->ensureSuperAdmin();

        $user = User::where('id_user', $id)->firstOrFail();
        $name = $user->name;

        try {
            $user->delete();
        } catch (QueryException $e) {
            return back()->with(
                'error',
                "User {$name} tidak bisa dihapus permanen karena masih punya riwayat data terkait " .
                "(pernah di-assign project, upload eviden, atau sejenisnya). " .
                "Gunakan tombol Nonaktifkan saja untuk user ini."
            );
        }

        return back()->with('success', "User {$name} berhasil dihapus permanen.");
    }

    public function importCsv(Request $request)
    {
        // Bulk import tetap superadmin-only (beda dengan store() satuan) --
        // sekali proses bisa buat banyak akun baru sekaligus lengkap dengan
        // password, jadi tetap dianggap aksi sensitif.
        $this->ensureSuperAdmin();

        $request->validate([
            'file' => 'required|file|mimes:csv,txt|max:5120',
        ]);

        $file = $request->file('file');
        $handle = fopen($file->getRealPath(), 'r');

        if (!$handle) {
            return back()->with('error', 'File CSV tidak bisa dibaca.');
        }

        $imported = 0;
        $skipped = 0;
        $errors = [];

        /*
        |--------------------------------------------------------------------------
        | Format CSV
        |--------------------------------------------------------------------------
        | Kolom:
        | A = nik
        | B = name
        | C = username
        | D = role
        | E = password
        |--------------------------------------------------------------------------
        */

        $rowNumber = 0;

        while (($row = fgetcsv($handle, 10000, ',')) !== false) {
            $rowNumber++;

            // Skip header baris pertama
            if ($rowNumber == 1) {
                continue;
            }

            $nik = trim((string) ($row[0] ?? ''));
            $name = trim((string) ($row[1] ?? ''));
            $username = trim((string) ($row[2] ?? ''));
            $role = strtolower(trim((string) ($row[3] ?? '')));
            $password = trim((string) ($row[4] ?? ''));

            if (!$nik && !$name && !$username && !$role && !$password) {
                continue;
            }

            $validator = Validator::make([
                'nik' => $nik,
                'name' => $name,
                'username' => $username,
                'role' => $role,
                'password' => $password,
            ], [
                'nik' => 'required|string|max:30',
                'name' => 'required|string|max:255',
                'username' => 'required|string|max:100',
                'role' => $this->assignableRoleRules(),
                'password' => 'required|string|min:6',
            ]);

            if ($validator->fails()) {
                $skipped++;
                $errors[] = 'Baris ' . $rowNumber . ': ' . implode(', ', $validator->errors()->all());
                continue;
            }

            // Jika NIK sudah ada, skip
            $nikExists = User::where('nik', $nik)->exists();

            if ($nikExists) {
                $skipped++;
                $errors[] = "Baris {$rowNumber}: NIK {$nik} sudah ada, data dilewati.";
                continue;
            }

            // Jika username sudah ada, skip
            $usernameExists = User::where('username', $username)->exists();

            if ($usernameExists) {
                $skipped++;
                $errors[] = "Baris {$rowNumber}: Username {$username} sudah ada, data dilewati.";
                continue;
            }

            User::create([
                'nik' => $nik,
                'name' => $name,
                'username' => $username,
                'role' => $role,
                'status' => 'active',
                'password' => Hash::make($password),
            ]);

            $imported++;
        }

        fclose($handle);

        $message = "Import CSV selesai. Baru: {$imported}, Skip: {$skipped}.";

        if (!empty($errors)) {
            return back()
                ->with('success', $message)
                ->with('import_errors', array_slice($errors, 0, 10));
        }

        return back()->with('success', $message);
    }
}

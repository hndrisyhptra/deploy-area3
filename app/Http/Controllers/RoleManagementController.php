<?php

namespace App\Http\Controllers;

use App\Models\Role;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RoleManagementController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['search' => 'nullable|string|max:100']);
        $search = trim($filters['search'] ?? '');
        $roles = Role::withCount('users')
            ->when($search !== '', fn ($query) => $query->where(fn ($match) => $match
                ->where('name', 'like', "%{$search}%")
                ->orWhere('code', 'like', "%{$search}%")))
            ->orderBy('name')->orderBy('id_roles')->paginate(10)->withQueryString();

        return view('admin.users.roles', compact('roles', 'search'));
    }

    public function store(Request $request)
    {
        $this->save($request, new Role);

        return redirect()->route('admin.users.roles.index')
            ->with('success', 'Role berhasil ditambahkan.');
    }

    public function update(Request $request, Role $role)
    {
        DB::transaction(function () use ($request, $role): void {
            $this->save($request, Role::query()->lockForUpdate()->findOrFail($role->getKey()));
        });

        return back()->with('success', 'Role berhasil diperbarui.');
    }

    public function destroy(Role $role)
    {
        $error = DB::transaction(function () use ($role): ?string {
            $role = Role::query()->lockForUpdate()->findOrFail($role->getKey());
            if ($role->isSystemRole()) {
                return 'Role sistem digunakan oleh aplikasi dan tidak bisa dihapus.';
            }
            if ($role->users()->exists()) {
                return 'Pindahkan pengguna ke role lain sebelum menghapus role ini.';
            }

            $role->delete();

            return null;
        });

        return $error
            ? back()->with('error', $error)
            : back()->with('success', 'Role berhasil dihapus.');
    }

    private function save(Request $request, Role $role): void
    {
        $codeLocked = $role->isSystemRole() || ($role->exists && $role->users()->exists());
        $unique = Rule::unique('roles', 'code');
        if ($role->exists) {
            $unique->ignore($role);
        }

        if (is_string($request->input('code'))) {
            $request->merge(['code' => strtolower(trim($request->input('code')))]);
        }

        $data = $request->validate([
            'code' => $codeLocked
                ? ['sometimes', 'required', 'string', Rule::in([$role->code])]
                : ['required', 'string', 'max:64', 'regex:/\A[a-z][a-z0-9_]*\z/', Rule::notIn(Role::SYSTEM_CODES), $unique],
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
        ], [
            'code.in' => 'Kode role sistem atau role yang masih digunakan tidak bisa diubah.',
            'code.not_in' => 'Kode ini sudah ditetapkan untuk role sistem.',
            'code.regex' => 'Kode harus diawali huruf dan hanya boleh berisi huruf kecil, angka, dan garis bawah.',
            'code.unique' => 'Kode role sudah digunakan.',
            'code.required' => 'Isi kode role.',
            'name.required' => 'Isi nama role.',
        ]);

        try {
            $role->fill($data)->save();
        } catch (UniqueConstraintViolationException $error) {
            throw ValidationException::withMessages(['code' => 'Kode role sudah digunakan.']);
        }
    }
}

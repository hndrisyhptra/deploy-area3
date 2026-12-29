<?php

namespace App\Http\Controllers;

use App\Services\MasterDataDeletion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MasterDataDeletionController extends Controller
{
    public function __construct(private MasterDataDeletion $deletion) {}

    public function destroyIhld(Request $request, string $category, int $lop): RedirectResponse
    {
        try {
            $this->deletion->deleteIhld($request->user(), $category, $lop);
        } catch (ValidationException $error) {
            return back()->with('master_delete_error', $error->getMessage());
        }

        return back()->with('master_delete_success', 'LOP dan data terkait berhasil dihapus permanen.');
    }

    public function destroyBoq(Request $request, int $lop, ?int $item = null): RedirectResponse
    {
        $redirect = back()->with('reopen_lop', $item !== null ? $lop : null);
        try {
            $count = $this->deletion->deleteBoq($request->user(), $lop, $item);
        } catch (ValidationException $error) {
            return $redirect->with('master_delete_error', $error->getMessage());
        }

        return $redirect->with('master_delete_success', $count > 0
            ? "Berhasil menghapus {$count} item BOQ Plan."
            : 'BOQ Plan pada LOP ini sudah kosong.');
    }

    public function destroyLegacyBoq(Request $request, int $id): RedirectResponse
    {
        $item = DB::table('boq_items')->where('id_boq', $id)->first(['lop_id', 'project_id']);
        abort_unless($item, 404);
        if ($item->lop_id !== null) {
            return $this->destroyBoq($request, (int) $item->lop_id, $id);
        }

        $lops = DB::table('lops')->where('project_id', $item->project_id)->limit(2)->pluck('id_lop');
        abort_unless($lops->count() === 1, 404);

        return $this->destroyBoq($request, (int) $lops->first(), $id);
    }
}

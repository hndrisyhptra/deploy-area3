<?php

namespace App\Http\Controllers;

use App\Services\MasterDataDeletion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        return back()->with('master_delete_success', 'LOP dan data master terkait berhasil dihapus.');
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
}

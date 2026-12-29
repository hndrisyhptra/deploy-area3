<?php

namespace App\Http\Controllers;

use App\Models\Designator;
use App\Models\Package;
use App\Models\Customer;
use App\Models\DesignatorPackagePrice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DesignatorPriceController extends Controller
{
    private const CSV_HEADER = ['designator', 'price', 'type'];

    public function index(Request $request)
    {
        $search = $request->search;
        $customerId = $request->customer_id;

        $query = DesignatorPackagePrice::with(['designator.customer', 'package.customer'])
            ->when($search, function ($q) use ($search) {
                $q->where(function ($matches) use ($search) {
                    $matches->whereHas('designator', function ($designator) use ($search) {
                        $designator->where('designator', 'like', "%{$search}%")
                            ->orWhere('item_name', 'like', "%{$search}%")
                            ->orWhere('type', 'like', "%{$search}%");
                    })->orWhereHas('package', function ($package) use ($search) {
                        $package->where('package_code', 'like', "%{$search}%")
                            ->orWhere('package_name', 'like', "%{$search}%");
                    });
                });
            })
            ->when($customerId, function ($q) use ($customerId) {
                // Filter harga berdasarkan package yang dimiliki customer tersebut
                $q->whereHas('package', function ($subQ) use ($customerId) {
                    $subQ->where('customer_id', $customerId);
                });
            })
            ->when($request->filled('package_id'), fn ($q) => $q->where('package_id', $request->integer('package_id')));

        $prices = $query->latest('updated_at')->orderByDesc('id_price')->paginate(10)->withQueryString();

        // Data master untuk modal tambah/edit manual
        $customers = Customer::active()->get();
        $packages = Package::orderBy('customer_id')->orderBy('package_code')
            ->get(['id_package', 'customer_id', 'package_code', 'package_name']);

        return view('admin.designator-prices.index', compact(
            'prices',
            'packages',
            'customers',
            'search'
        ));
    }

    public function store(Request $request)
    {
        $request->validate([
            'designator_id' => 'required|exists:designators,id_designator',
            'package_id'    => 'required|exists:packages,id_package',
            'price'         => 'required|digits_between:1,18',
        ]);

        DesignatorPackagePrice::updateOrCreate(
            [
                'designator_id' => $request->designator_id,
                'package_id'    => $request->package_id,
            ],
            [
                'price' => $request->price,
            ]
        );

        return back()->with('success', 'Harga designator berhasil disimpan');
    }

    public function update(Request $request, $id)
    {
        $price = DesignatorPackagePrice::findOrFail($id);

        $request->validate([
            'designator_id' => 'required|exists:designators,id_designator',
            'package_id'    => 'required|exists:packages,id_package',
            'price'         => 'required|digits_between:1,18',
        ]);

        $price->update([
            'designator_id' => $request->designator_id,
            'package_id'    => $request->package_id,
            'price'         => $request->price,
        ]);

        return back()->with('success', 'Harga designator berhasil diperbarui');
    }

    public function destroy($id)
    {
        $price = DesignatorPackagePrice::findOrFail($id);
        $price->delete();

        return back()->with('success', 'Harga designator berhasil dihapus');
    }

    public function downloadTemplate()
    {
        return response()->streamDownload(function () {
            $output = fopen('php://output', 'w');
            fputcsv($output, self::CSV_HEADER, ',', '"', '');
            fclose($output);
        }, 'template-khs.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function import(Request $request)
    {
        $validated = $request->validate([
            'file' => 'required|file|mimes:csv,txt',
            'customer_id' => 'required|exists:customers,id_customer',
            'package_id' => [
                'required',
                Rule::exists('packages', 'id_package')->where('customer_id', $request->integer('customer_id')),
            ],
        ], ['package_id.exists' => 'Pilih paket KHS milik customer yang dipilih.']);

        $file = fopen($request->file('file')->getRealPath(), 'r');
        if ($file === false) {
            return back()->withErrors(['file' => 'File CSV tidak dapat dibaca.']);
        }

        try {
            $headerOffset = fread($file, 3) === "\xEF\xBB\xBF" ? 3 : 0;
            fseek($file, $headerOffset);
            $firstLine = fgets($file) ?: '';
            $headerRow = 1;
            if (preg_match('/^sep=([,;])$/iD', trim($firstLine), $separator)) {
                $delimiter = $separator[1];
                $headerRow++;
            } else {
                $delimiter = str_contains($firstLine, ';') ? ';' : ',';
                fseek($file, $headerOffset);
            }
            $header = fgetcsv($file, null, $delimiter, '"', '') ?: [];
            $header = array_map(static fn ($column) => strtolower(trim($column ?? '')), $header);

            if (count($header) !== count(array_unique($header)) || array_diff(['designator', 'price'], $header)) {
                return back()->withErrors(['file' => 'Header CSV wajib memiliki kolom designator dan price. Kolom type bersifat opsional.']);
            }

            [$imported, $updated, $unchanged] = DB::transaction(function () use ($file, $header, $headerRow, $delimiter, $validated) {
                $imported = 0;
                $updated = 0;
                $unchanged = 0;
                $rowNumber = $headerRow;

                while (($row = fgetcsv($file, null, $delimiter, '"', '')) !== false) {
                    $rowNumber++;
                    if ($row === [null] || (count($row) === 1 && trim($row[0]) === '')) {
                        continue;
                    }

                    if (count($row) !== count($header)) {
                        throw ValidationException::withMessages(['file' => "Baris {$rowNumber}: jumlah kolom berbeda dari header."]);
                    }

                    $data = array_combine($header, $row);
                    $code = trim($data['designator']);
                    $priceValue = $this->wholeRupiah($data['price']);
                    $type = strtolower(trim($data['type'] ?? ''));

                    if ($code === '' || $priceValue === null) {
                        throw ValidationException::withMessages(['file' => "Baris {$rowNumber}: isi kode designator dan harga dalam rupiah bulat, misalnya 12500."]);
                    }

                    if ($type !== '' && ! in_array($type, ['material', 'jasa'], true)) {
                        throw ValidationException::withMessages(['file' => "Baris {$rowNumber}: type harus material atau jasa."]);
                    }

                    $designators = Designator::forCustomer($validated['customer_id'])
                        ->whereRaw('UPPER(designator) = ?', [strtoupper($code)])
                        ->when($type !== '', fn ($query) => $query->where('type', $type))
                        ->limit(2)
                        ->pluck('id_designator');

                    if ($designators->count() !== 1) {
                        $message = $designators->isEmpty()
                            ? "Designator \"{$code}\" tidak ditemukan untuk customer dan tipe yang dipilih."
                            : "Designator \"{$code}\" cocok dengan beberapa data master. Isi type atau periksa duplikat pada master.";
                        throw ValidationException::withMessages(['file' => "Baris {$rowNumber}: {$message}"]);
                    }

                    $price = DesignatorPackagePrice::updateOrCreate([
                        'designator_id' => $designators->first(),
                        'package_id' => $validated['package_id'],
                    ], ['price' => $priceValue]);

                    if ($price->wasRecentlyCreated) {
                        $imported++;
                    } elseif ($price->wasChanged('price')) {
                        $updated++;
                    } else {
                        $unchanged++;
                    }
                }

                if ($imported + $updated + $unchanged === 0) {
                    throw ValidationException::withMessages(['file' => 'CSV belum berisi baris harga.']);
                }

                return [$imported, $updated, $unchanged];
            });
        } finally {
            fclose($file);
        }

        return redirect()->route('designator-prices.index', [
            'customer_id' => $validated['customer_id'],
            'package_id' => $validated['package_id'],
        ])->with('success', "Impor KHS selesai. {$imported} data baru, {$updated} diperbarui, {$unchanged} tetap.");
    }

    private function wholeRupiah(string $value): ?string
    {
        $value = preg_replace('/^Rp\s*/i', '', trim($value));

        if (preg_match('/^([0-9]{1,3}(?:\.[0-9]{3})+)(?:,0+)?$/D', $value, $matches)) {
            $digits = str_replace('.', '', $matches[1]);
        } elseif (preg_match('/^([0-9]{1,3}(?:,[0-9]{3})+)(?:\.0+)?$/D', $value, $matches)) {
            $digits = str_replace(',', '', $matches[1]);
        } elseif (preg_match('/^([0-9]+)(?:[.,]0{1,2})?$/D', $value, $matches)) {
            $digits = $matches[1];
        } else {
            return null;
        }

        $digits = ltrim($digits, '0') ?: '0';

        return strlen($digits) <= 18 ? $digits : null;
    }
}

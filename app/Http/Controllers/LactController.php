<?php

namespace App\Http\Controllers;

use App\Models\LactGeneratePt2;
use App\Models\Pt2BoqItem;
use App\Models\Pt2Evidence;
use App\Models\Pt2Lop;
use App\Services\LactDocumentGenerator;
use App\Services\LopClosingWorkflow;
use App\Services\Pt2BautAttachments;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class LactController extends Controller
{
    private const SIMPLE_FIELDS = [
        'proyek', 'kontrak', 'surat_pesanan', 'witel', 'lokasi',
        'tempat_tanggal', 'nama_penandatangan', 'nik_penandatangan',
        'jabatan_penandatangan', 'sehubungan_dengan', 'status_pelaksanaan',
        'status_diterima', 'status_kelayakan',
    ];

    /**
     * Halaman editor LACT untuk 1 LOP. $id = id_pt2_lop.
     *
     * LACT baru bisa digenerate SETELAH BAUT untuk LOP ybs sudah final --
     * tombol "Generate LACT" muncul di baris final pada Hasil Generate BAUT,
     * jadi editor ini mensyaratkan record BautGeneratePt2 berstatus final.
     */
    public function editor($id)
    {
        $lop = Pt2Lop::with(['project', 'boqItems'])->findOrFail($id);
        app(LopClosingWorkflow::class)->authorizePt2WordEditor(auth()->user(), $lop);

        $gate = $this->checkGates($lop);
        if (!$gate['allowed']) {
            return redirect()
                ->route('admin.pt2.baut.editor', $lop->id_pt2_lop)
                ->with('error', $gate['message']);
        }

        $baut = $lop->finalBautDocument;
        $attachments = Pt2BautAttachments::fromBaut($baut);
        $draft = LactGeneratePt2::where('pt2_lop_id', $lop->id_pt2_lop)->latest('id_lact_generate')->first();

        $boqItems = $lop->boqItems->map(function ($item) {
            return [
                'designator' => $item->designator,
                'item_name' => $item->item_name,
                'unit' => $item->unit,
                'qty' => $item->quantity_plan,
            ];
        })->values();

        $fieldValues = $draft->field_values ?? [];
        $fieldValues = array_merge(
            [
                'proyek' => $lop->project->project_name ?? '',
                'witel' => $lop->branch ?? '',
                'lokasi' => $lop->sto ?? '',
            ],
            array_fill_keys(self::SIMPLE_FIELDS, ''),
            $fieldValues
        );

        return view('admin.pt2.lact-editor', [
            'lop' => $lop,
            'project' => $lop->project,
            'draft' => $draft,
            'fieldValues' => $fieldValues,
            'boqItems' => $boqItems,
            'attachments' => $attachments,
            'bautSourceId' => $baut->getKey(),
            'simpleFields' => self::SIMPLE_FIELDS,
        ]);
    }

    public function saveDraft(Request $request, $id)
    {
        $lop = Pt2Lop::findOrFail($id);
        app(LopClosingWorkflow::class)->authorizePt2WordEditor($request->user(), $lop);
        $gate = $this->checkGates($lop);
        if (!$gate['allowed']) {
            return back()->with('error', $gate['message']);
        }

        $draft = $this->upsertDraft($request, $lop);

        return back()->with('success', 'Draft LACT berhasil disimpan.')->with('lact_id', $draft->id_lact_generate);
    }

    public function generate(Request $request, $id)
    {
        $lop = Pt2Lop::with('project')->findOrFail($id);
        app(LopClosingWorkflow::class)->authorizePt2WordEditor($request->user(), $lop);
        $gate = $this->checkGates($lop);
        if (!$gate['allowed']) {
            return back()->with('error', $gate['message']);
        }

        $baut = $lop->finalBautDocument;
        if ($request->integer('baut_source_id') !== $baut->getKey()) {
            return back()->with('error', 'BAUT final telah diperbarui. Buka ulang editor LACT.');
        }
        $attachments = Pt2BautAttachments::fromBaut($baut);
        $draft = $this->upsertDraft($request, $lop);

        $templatePath = storage_path('app/lact-templates/lact_template.docx');
        if (!is_file($templatePath)) {
            return back()->with('error', 'Template LACT belum tersedia di server (storage/app/lact-templates/lact_template.docx).');
        }

        $genData = $draft->field_values;
        $genData['boq_items'] = $draft->boq_snapshot ?? [];
        $genData['opm_slot_count'] = $draft->opm_slot_count;

        $genData['eviden_pekerjaan_photos'] = array_values(array_filter([
            $attachments['eviden_a'] ?? null, $attachments['eviden_b'] ?? null,
        ]));
        $genData['otdr_photo'] = $attachments['otdr'] ?? null;
        $genData['distribusi_odc_photo'] = $attachments['distribusi_odc'] ?? null;
        $genData['mancore_photo'] = $attachments['mancore'] ?? null;

        $genData['opm_photos'] = [];
        for ($i = 1; $i <= $draft->opm_slot_count; $i++) {
            $genData['opm_photos'][] = $attachments['opm_'.$i] ?? null;
        }

        $relativePath = 'lact/'.$lop->getKey().'/'.Str::uuid().'.docx';
        (new LactDocumentGenerator())->generate($templatePath, Storage::disk('public')->path($relativePath), $genData);

        $draft->update([
            'status' => 'final',
            'generated_file_path' => $relativePath,
            'generated_at' => now(),
            'generated_by' => auth()->id(),
        ]);

        if ($request->user()->role === 'waspang_tif') {
            return redirect()->route('closing.show', ['pt2', $lop->getKey()])->with('success', 'Dokumen LACT berhasil dibuat.');
        }

        return redirect()
            ->route('admin.pt2.lact.show', ['lactId' => $draft->id_lact_generate, 'autodownload' => 1])
            ->with('success', 'Dokumen LACT berhasil digenerate.');
    }

    public function index(Request $request)
    {
        $query = LactGeneratePt2::with(['lop.project', 'generatedBy'])
            ->orderByDesc('updated_at');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->whereHas('lop', function ($q) use ($search) {
                $q->where('lop_name', 'like', "%{$search}%")
                  ->orWhere('id_ihld', 'like', "%{$search}%")
                  ->orWhereHas('project', function ($qp) use ($search) {
                      $qp->where('pid', 'like', "%{$search}%")
                         ->orWhere('project_name', 'like', "%{$search}%");
                  });
            });
        }

        $records = $query->paginate(12)->withQueryString();

        return view('admin.pt2.lact-results', compact('records'));
    }

    public function show($lactId)
    {
        $record = LactGeneratePt2::with(['lop.project'])->findOrFail($lactId);

        if ($record->status !== 'final') {
            return redirect()->route('admin.pt2.lact.editor', $record->pt2_lop_id);
        }

        $docxUrl = $record->generated_file_path
            ? Storage::disk('public')->url($record->generated_file_path)
            : null;

        return view('admin.pt2.lact-preview', compact('record', 'docxUrl'));
    }

    public function download($lactId)
    {
        $record = LactGeneratePt2::findOrFail($lactId);

        if (!$record->generated_file_path || !Storage::disk('public')->exists($record->generated_file_path)) {
            abort(404, 'File LACT tidak ditemukan.');
        }

        $downloadName = 'LACT_' . ($record->lop->lop_name ?? $record->pt2_lop_id) . '.docx';

        return Storage::disk('public')->download($record->generated_file_path, $downloadName);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * 2 syarat sebelum LACT bisa diedit/di-generate:
     *  1) semua eviden PT2 LOP ybs sudah approved (sama seperti gate BAUT)
     *  2) BAUT untuk LOP ybs sudah di-generate final (LACT adalah dokumen
     *     lanjutan yang tombolnya muncul di baris final Hasil Generate BAUT)
     */
    private function checkGates(Pt2Lop $lop): array
    {
        $lopId = $lop->getKey();
        $total = Pt2Evidence::where('pt2_lop_id', $lopId)->count();

        if ($total === 0) {
            return ['allowed' => false, 'message' => 'Belum ada eviden yang diupload untuk LOP ini.'];
        }

        $notApproved = Pt2Evidence::where('pt2_lop_id', $lopId)
            ->where('status', '!=', 'approved')
            ->count();

        if ($notApproved > 0) {
            return [
                'allowed' => false,
                'message' => "Generate LACT belum bisa dilakukan: masih ada {$notApproved} eviden yang belum berstatus approved.",
            ];
        }

        $bautPath = $lop->finalBautDocument?->generated_file_path;

        if (! $bautPath || ! Storage::disk('public')->exists($bautPath)) {
            return [
                'allowed' => false,
                'message' => 'Generate LACT belum bisa dilakukan: dokumen BAUT untuk LOP ini belum di-generate (final). Generate BAUT terlebih dahulu.',
            ];
        }

        return ['allowed' => true, 'message' => ''];
    }

    private function upsertDraft(Request $request, Pt2Lop $lop): LactGeneratePt2
    {
        $fieldValues = [];
        foreach (self::SIMPLE_FIELDS as $field) {
            $fieldValues[$field] = (string) $request->input("field.{$field}", '');
        }

        $baut = $lop->finalBautDocument;

        $boqSnapshot = Pt2BoqItem::where('pt2_lop_id', $lop->id_pt2_lop)
            ->get(['designator', 'item_name', 'unit', 'quantity_plan'])
            ->map(fn ($i) => [
                'designator' => $i->designator,
                'item_name' => $i->item_name,
                'unit' => $i->unit,
                'qty' => $i->quantity_plan,
            ])->values()->all();

        $draft = LactGeneratePt2::where('pt2_lop_id', $lop->id_pt2_lop)
            ->where('status', 'draft')
            ->orderByDesc('id_lact_generate')
            ->first();

        $attrs = [
            'pt2_lop_id' => $lop->id_pt2_lop,
            'pt2_project_id' => $lop->pt2_project_id,
            'field_values' => $fieldValues,
            'boq_snapshot' => $boqSnapshot,
            'opm_slot_count' => $baut->opm_slot_count,
            'photo_slots' => $baut->photo_slots ?? [],
            'baut_source_id' => $baut->getKey(),
            'updated_by' => auth()->id(),
        ];

        if ($draft) {
            $draft->update($attrs);
            return $draft->fresh();
        }

        $attrs['status'] = 'draft';
        return LactGeneratePt2::create($attrs);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Evidence;
use App\Models\Lop;
use App\Models\Pt3ClosingDocument;
use App\Services\EvidenceUploadLimits;
use App\Services\Pt3ClosingDocumentEditor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class Pt3ClosingDocumentController extends Controller
{
    public function __construct(private readonly Pt3ClosingDocumentEditor $editor) {}

    public function edit(Request $request, int $lop, string $kind)
    {
        $item = $this->editor->visibleLop($request->user(), $lop);
        $item->loadMissing(['project:id_project,project_name', 'preparation.mitra:id_user,mitra_name', 'closing']);
        $document = $this->editor->document($item, $kind);
        $fields = ($document?->field_values ?? []) + $this->editor->defaults($item, $item->closing, $kind);
        $baut = $kind === 'lact' ? $this->editor->document($item, 'baut') : null;
        $bautSignature = $this->editor->bautSignature($baut);
        $savedOrder = array_column($document?->photos ?? [], 'id');
        $order = (array) $request->old('photo_order', $savedOrder);
        $photos = $kind === 'baut'
            ? $this->photoRows($request, $item, $document?->photos ?? [])
            : $this->photoRows($request, $item, $this->editor->orderedBautPhotos($baut, $order)
                ?? $this->editor->orderedBautPhotos($baut), true);
        $bautUpdated = $baut?->generated_photos === null && $baut?->generated_at && $baut->updated_at?->gt($baut->generated_at);
        $boq = $this->editor->boq($item);

        return view('closing.pt3-document-editor', compact('item', 'kind', 'document', 'fields', 'photos', 'boq', 'bautSignature', 'bautUpdated'));
    }

    public function save(Request $request, int $lop, string $kind)
    {
        $item = $this->editor->visibleLop($request->user(), $lop);
        $generate = $request->input('intent') === 'generate';
        $fields = $kind === 'lact' ? Pt3ClosingDocument::FIELDS + Pt3ClosingDocument::LACT_FIELDS : Pt3ClosingDocument::FIELDS;
        $rules = [
            'intent' => ['required', Rule::in(['draft', 'generate'])],
            'revision' => ['required', 'integer', 'min:0'],
            'baut_signature' => ['nullable', 'string', 'size:64'],
            'fields' => ['required', 'array:'.implode(',', array_keys($fields))],
            'photos' => ['nullable', 'array', 'max:'.Pt3ClosingDocument::MAX_PHOTOS],
            'photos.*' => ['required', 'array:retained,category,caption,evidence_id,file'],
            'photos.*.retained' => ['nullable', 'uuid'],
            'photos.*.category' => ['required', Rule::in(array_keys(Pt3ClosingDocument::ATTACHMENTS))],
            'photos.*.caption' => ['nullable', 'string', 'max:240'],
            'photos.*.evidence_id' => ['nullable', 'integer', 'min:1'],
            'photos.*.file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.EvidenceUploadLimits::FILE_KIB],
        ];
        if ($kind === 'lact') {
            $rules['photos'] = ['prohibited'];
            $rules['photo_order'] = ['nullable', 'array', 'list', 'max:'.Pt3ClosingDocument::MAX_PHOTOS];
            $rules['photo_order.*'] = ['required', 'uuid', 'distinct'];
        }
        $requiredFields = ['project', 'mitra', 'place', 'date'];
        foreach ($fields as $key => $label) {
            $required = $generate && in_array($key, $requiredFields, true) ? 'required' : 'nullable';
            $rules['fields.'.$key] = match (true) {
                in_array($key, ['date', 'redesign_date'], true) => [$required, 'date_format:Y-m-d'],
                isset(Pt3ClosingDocument::LACT_CHOICES[$key]) => ['nullable', Rule::in(array_keys(Pt3ClosingDocument::LACT_CHOICES[$key]))],
                default => [$required, 'string', in_array($key, ['notes', 'changes', 'redesign'], true) ? 'max:4000' : 'max:240'],
            };
        }
        $labels = collect($fields)->mapWithKeys(fn ($label, $key) => ['fields.'.$key => $label])->all();
        $data = $request->validate($rules, [], $labels + [
            'photos.*.file' => 'foto lampiran',
            'photos.*.category' => 'kategori lampiran',
        ]);

        $this->editor->save($request->user(), $item, $kind, $data);

        return redirect()->route('closing.pt3.word.edit', [
            $lop, $kind, ...($generate ? ['autodownload' => 1] : []),
        ])->with('success', $generate ? 'Dokumen Word berhasil dibuat.' : 'Draf disimpan.');
    }

    public function evidence(Request $request, int $lop)
    {
        $item = $this->editor->visibleLop($request->user(), $lop);
        $filters = $request->validate(['search' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1']);
        $search = trim($filters['search'] ?? '');
        $evidence = $this->editor->photoEvidence($item)
            ->when($search !== '', fn (Builder $rows) => $rows->where(fn (Builder $match) => $match
                ->where('evidence_type', 'like', '%'.$search.'%')
                ->orWhere('description', 'like', '%'.$search.'%')
                ->orWhere('stage', 'like', '%'.$search.'%')))
            ->orderByDesc('id_evidence')
            ->simplePaginate(24, ['id_evidence', 'file_path', 'stage', 'evidence_type', 'description']);

        return response()->json([
            'items' => $evidence->getCollection()->map(fn (Evidence $photo) => [
                'id' => $photo->getKey(),
                'url' => asset('storage/'.$photo->file_path),
                'stage' => str_replace('_', ' ', $photo->stage ?? ''),
                'label' => Str::limit($photo->description ?: str_replace('_', ' ', $photo->evidence_type ?? 'Foto'), 120),
            ]),
            'more' => $evidence->hasMorePages(),
        ]);
    }

    public function download(Request $request, int $lop, string $kind)
    {
        $item = $this->editor->visibleLop($request->user(), $lop);
        $path = $this->editor->document($item, $kind)?->generated_path;
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404);
        $name = Str::limit(Str::slug($item->id_ihld ?? $item->lop_name), 100, '') ?: $lop;

        return $disk->download($path, strtoupper($kind).'-'.$name.'.docx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ]);
    }

    public function photo(Request $request, int $lop, string $kind, string $photo)
    {
        $item = $this->editor->visibleLop($request->user(), $lop);
        $document = $this->editor->document($item, $kind);
        $entry = collect($document?->photos ?? [])->concat($document?->generated_photos ?? [])->last(fn (array $entry) => $entry['id'] === $photo);
        $path = $entry['path'] ?? null;
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404);

        return $disk->response($path, null, ['Cache-Control' => 'private, no-cache']);
    }

    private function photoRows(Request $request, Lop $lop, array $selection, bool $fromBaut = false): array
    {
        $saved = collect($selection)->keyBy('id');
        $rows = $fromBaut ? null : $request->old('photos');
        if (is_array($rows)) {
            $photos = collect($rows)->take(Pt3ClosingDocument::MAX_PHOTOS)->filter(fn ($row) => is_array($row))
                ->map(function (array $row) use ($saved, $lop): array {
                    $retained = $row['retained'] ?? '';
                    $existing = is_string($retained) ? $saved->get($retained, []) : [];

                    return $this->photoRow($row, $existing, $lop->getKey());
                });
        } else {
            $photos = $saved->map(fn (array $row) => $this->photoRow($row, $row, $lop->getKey()));
        }

        $ids = $photos->pluck('evidenceId')->filter()->unique()->values();
        $urls = $ids->isNotEmpty()
            ? $this->editor->photoEvidence($lop)->whereKey($ids->all())->pluck('file_path', 'id_evidence')
            : collect();

        return $photos->map(function (array $photo) use ($urls): array {
            if (isset($urls[$photo['evidenceId']])) {
                $photo['preview'] = asset('storage/'.$urls[$photo['evidenceId']]);
            }

            return $photo;
        })->values()->all();
    }

    private function photoRow(array $row, array $saved, int $lop): array
    {
        $hasUpload = isset($saved['path']) && empty($row['evidence_id']);

        return [
            'retained' => $saved['id'] ?? '',
            'category' => is_string($row['category'] ?? null) ? $row['category'] : 'work',
            'caption' => is_string($row['caption'] ?? null) ? $row['caption'] : '',
            'evidenceId' => is_numeric($row['evidence_id'] ?? null) ? (int) $row['evidence_id'] : '',
            'name' => $hasUpload ? ($saved['name'] ?? '') : '',
            'preview' => $hasUpload ? route('closing.pt3.word.photo', [$lop, 'baut', $saved['id']]) : '',
        ];
    }
}

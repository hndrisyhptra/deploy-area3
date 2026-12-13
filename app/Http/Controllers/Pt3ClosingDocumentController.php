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
        $photos = $this->photoRows($request, $item, $kind, $document);
        $boq = $this->editor->boq($item);

        return view('closing.pt3-document-editor', compact('item', 'kind', 'document', 'fields', 'photos', 'boq'));
    }

    public function save(Request $request, int $lop, string $kind)
    {
        $item = $this->editor->visibleLop($request->user(), $lop);
        $generate = $request->input('intent') === 'generate';
        $rules = [
            'intent' => ['required', Rule::in(['draft', 'generate'])],
            'revision' => ['required', 'integer', 'min:0'],
            'fields' => ['required', 'array:'.implode(',', array_keys(Pt3ClosingDocument::FIELDS))],
            'photos' => ['nullable', 'array', 'max:'.Pt3ClosingDocument::MAX_PHOTOS],
            'photos.*' => ['required', 'array:retained,category,caption,evidence_id,file'],
            'photos.*.retained' => ['nullable', 'uuid'],
            'photos.*.category' => ['required', Rule::in(array_keys(Pt3ClosingDocument::ATTACHMENTS))],
            'photos.*.caption' => ['nullable', 'string', 'max:240'],
            'photos.*.evidence_id' => ['nullable', 'integer', 'min:1'],
            'photos.*.file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.EvidenceUploadLimits::FILE_KIB],
        ];
        $requiredFields = ['project', 'mitra', 'place', 'date'];
        foreach (Pt3ClosingDocument::FIELDS as $key => $label) {
            $required = $generate && in_array($key, $requiredFields, true) ? 'required' : 'nullable';
            $rules['fields.'.$key] = $key === 'date'
                ? [$required, 'date_format:Y-m-d']
                : [$required, 'string', in_array($key, ['notes', 'changes', 'redesign'], true) ? 'max:4000' : 'max:240'];
        }
        $labels = collect(Pt3ClosingDocument::FIELDS)->mapWithKeys(fn ($label, $key) => ['fields.'.$key => $label])->all();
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
        $entry = collect($this->editor->document($item, $kind)?->photos ?? [])->firstWhere('id', $photo);
        $path = $entry['path'] ?? null;
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404);

        return $disk->response($path, null, ['Cache-Control' => 'private, no-cache']);
    }

    private function photoRows(Request $request, Lop $lop, string $kind, ?Pt3ClosingDocument $document): array
    {
        $saved = collect($document?->photos ?? [])->keyBy('id');
        $rows = $request->old('photos');
        if (is_array($rows)) {
            $photos = collect($rows)->take(Pt3ClosingDocument::MAX_PHOTOS)->filter(fn ($row) => is_array($row))
                ->map(function (array $row) use ($saved, $lop, $kind): array {
                    $retained = $row['retained'] ?? '';
                    $existing = is_string($retained) ? $saved->get($retained, []) : [];

                    return $this->photoRow($row, $existing, $lop->getKey(), $kind);
                });
        } else {
            $photos = $saved->map(fn (array $row) => $this->photoRow($row, $row, $lop->getKey(), $kind));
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

    private function photoRow(array $row, array $saved, int $lop, string $kind): array
    {
        $hasUpload = isset($saved['path']) && empty($row['evidence_id']);

        return [
            'retained' => $saved['id'] ?? '',
            'category' => is_string($row['category'] ?? null) ? $row['category'] : 'work',
            'caption' => is_string($row['caption'] ?? null) ? $row['caption'] : '',
            'evidenceId' => is_numeric($row['evidence_id'] ?? null) ? (int) $row['evidence_id'] : '',
            'name' => $hasUpload ? $saved['name'] : '',
            'preview' => $hasUpload ? route('closing.pt3.word.photo', [$lop, $kind, $saved['id']]) : '',
        ];
    }
}

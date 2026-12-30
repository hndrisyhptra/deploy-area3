<?php

namespace App\Http\Controllers;

use App\Models\Lop;
use App\Models\LopGoliveSubmission;
use App\Models\Pt3Preparation;
use App\Models\User;
use App\Services\ProjectActivityService;
use App\Services\Pt3MitraEvidenceFlow;
use App\Services\TelegramWebhookEventService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class AdminMitraGoliveController extends Controller
{
    public function dashboard(Request $request)
    {
        $actor = $request->user();
        $counts = ['ready' => 0, 'draft' => 0, 'waiting' => 0, 'golive' => 0];
        $recent = collect();
        $candidates = $this->assigned($actor)->whereHas('lop', fn (Builder $lop) => $lop
            ->whereIn('status_progress', ['finishing', 'fi_ogp_golive', 'golive']))
            ->with(['mitra', 'lop.project', 'lop.goliveSubmission'])->lazyById(50, column: 'id');

        foreach ($candidates as $item) {
            $lop = $item->lop;
            if (! $lop || ! $this->sameMitra($item->mitra, $actor)) {
                continue;
            }

            $status = $this->queueStatus($item, $lop);
            if ($status === null) {
                continue;
            }

            $counts[$status]++;
            $submission = $lop->goliveSubmission;
            $date = match ($status) {
                'golive' => $lop->golive_at ?? $lop->updated_at,
                'waiting' => $submission->submitted_at ?? $lop->updated_at,
                default => $submission?->draft_saved_at ?? $lop->updated_at,
            };
            $recent = $recent->push([
                'lop' => $lop,
                'status' => $status,
                'documents' => $submission?->uploadedCategoryCount() ?? 0,
                'date' => $date,
            ])->sortByDesc(fn (array $row) => $row['date']?->getTimestamp() ?? 0)->take(8)->values();
        }

        return view('admin-mitra.dashboard', compact('counts', 'recent'));
    }

    public function index(Request $request)
    {
        $actor = $request->user();
        $page = Paginator::resolveCurrentPage();
        $search = trim($request->string('search')->value());
        $perPage = $request->integer('per_page', 10);
        $perPage = in_array($perPage, [10, 20, 50, 100], true) ? $perPage : 10;
        $ready = $this->assigned($actor)->whereHas('lop', function (Builder $lop) use ($search): void {
            $lop->where('status_progress', 'finishing')->where('is_golive', false)
                ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                    ->where('lop_name', 'like', "%{$search}%")
                    ->orWhere('id_ihld', 'like', "%{$search}%")
                    ->orWhere('sto', 'like', "%{$search}%")));
        })
            ->with(['mitra', 'lop.project', 'lop.goliveSubmission'])
            ->lazyById(50, column: 'id')
            ->filter(fn (Pt3Preparation $item) => $item->lop && $this->sameMitra($item->mitra, $actor)
                && in_array($this->queueStatus($item, $item->lop), ['ready', 'draft'], true));

        $items = new Paginator($ready->skip(($page - 1) * $perPage)->take($perPage + 1)->values()->all(), $perPage, $page, [
            'path' => $request->url(),
        ]);
        $items->withQueryString();

        return view('admin-mitra.golive', compact('items', 'search', 'perPage'));
    }

    public function show(Request $request, int $lop)
    {
        $preparation = $this->assigned($request->user())->with(['mitra', 'lop.project', 'lop.goliveSubmission'])
            ->where('lop_id', $lop)->firstOrFail();
        abort_unless($preparation->lop && $this->sameMitra($preparation->mitra, $request->user()), 404);
        $target = $preparation->lop;
        $submission = $target->goliveSubmission;
        abort_unless($submission?->isSubmitted() || $this->ready($preparation, $target), 404);

        return view('admin-mitra.golive', ['lop' => $target, 'submission' => $submission]);
    }

    public function upload(Request $request, int $lop)
    {
        $actor = $request->user();
        $data = $request->validate(LopGoliveSubmission::uploadRules());
        $newPaths = [];

        try {
            $result = DB::transaction(function () use ($actor, $lop, $data, &$newPaths): array {
                [$preparation, $target, $submission] = $this->lockDraft($actor, $lop);
                $submission ??= new LopGoliveSubmission(['lop_id' => $lop]);
                $directory = "evidences/golive/{$lop}/admin-mitra";

                foreach (LopGoliveSubmission::DOCUMENTS as $key => $label) {
                    if (empty($data[$key])) {
                        continue;
                    }
                    $paths = $submission->filesFor($key);
                    foreach ($data[$key] as $file) {
                        $path = $file->store($directory, 'local');
                        if (! $path) {
                            throw ValidationException::withMessages([$key => "Berkas {$label} gagal disimpan."]);
                        }
                        $paths[] = $newPaths[] = $path;
                    }
                    $submission->{$key.'_paths'} = $paths;
                    $submission->{$key.'_path'} = end($paths);
                }

                $complete = $submission->isComplete();
                if ($complete) {
                    foreach (LopGoliveSubmission::DOCUMENTS as $key => $label) {
                        if (! collect($submission->filesFor($key))->contains(
                            fn (string $path) => Storage::disk(LopGoliveSubmission::documentDisk($path))->exists($path)
                        )) {
                            throw ValidationException::withMessages([$key => "Berkas {$label} tidak tersedia. Unggah ulang sebelum dikirim ke SDI."]);
                        }
                    }
                }
                if ($newPaths === [] && ! $complete) {
                    throw ValidationException::withMessages(['documents' => 'Pilih setidaknya satu dokumen untuk diunggah.']);
                }

                $now = now();
                $submission->fill([
                    'mancore_input_type' => $data['mancore_input_type'] ?? $submission->mancore_input_type,
                    'draft_saved_by' => $actor->getKey(),
                    'draft_saved_at' => $now,
                    'submission_status' => $complete ? LopGoliveSubmission::STATUS_SUBMITTED : LopGoliveSubmission::STATUS_DRAFT,
                ]);
                if ($complete) {
                    $submission->fill([
                        'fi_completed_at' => $submission->fi_completed_at ?? $now,
                        'submitted_by' => $actor->getKey(),
                        'submitted_at' => $now,
                    ]);
                }
                $submission->save();

                if ($complete) {
                    $target->advanceStage('fi_ogp_golive', $actor->getKey());
                }
                ProjectActivityService::log([
                    'project_id' => $preparation->project_id,
                    'lop_id' => $lop,
                    'user_id' => $actor->getKey(),
                    'activity_type' => $complete ? 'golive_submission_submitted' : 'golive_submission_draft_upload',
                    'title' => $complete ? 'Dokumen FI-OGP GoLive Dikirim ke SDI' : 'Draft FI-OGP GoLive Disimpan',
                    'stage' => 'fi_ogp_golive',
                    'status_after' => $complete ? 'fi_ogp_golive' : 'draft_partial',
                ]);

                return [$target, $submission];
            });
        } catch (Throwable $error) {
            Storage::disk('local')->delete($newPaths);

            throw $error;
        }

        [$target, $submission] = $result;
        if ($submission->isSubmitted()) {
            TelegramWebhookEventService::publishSdiVerificationRequested(
                'PT3', $target->project_id, $target->getKey(), $target->project->project_name,
                $target->lop_name, $actor, ['submitted_at' => $submission->submitted_at->toIso8601String()],
            );
        }

        return redirect()->route('admin-mitra.golive.show', $lop)->with('success', $submission->isSubmitted()
            ? 'Dokumen lengkap, terkunci, dan sudah masuk antrean SDI.'
            : 'Dokumen tersimpan sebagai draft.');
    }

    public function remove(Request $request, int $lop, string $key, int $index)
    {
        abort_unless(isset(LopGoliveSubmission::DOCUMENTS[$key]), 404);
        $expected = $request->validate(['path' => 'required|string'])['path'];
        DB::transaction(function () use ($request, $lop, $key, $index, $expected): void {
            [, , $submission] = $this->lockDraft($request->user(), $lop);
            $paths = $submission?->filesFor($key) ?? [];
            abort_unless(isset($paths[$index]) && $paths[$index] === $expected, 404);
            unset($paths[$index]);
            $submission->update([
                $key.'_paths' => array_values($paths),
                $key.'_path' => end($paths) ?: null,
                'draft_saved_by' => $request->user()->getKey(),
                'draft_saved_at' => now(),
            ]);
            DB::afterCommit(fn () => Storage::disk(LopGoliveSubmission::documentDisk($expected))->delete($expected));
        }, 3);

        return back()->with('success', 'Dokumen draft dihapus.');
    }

    public function download(Request $request, int $lop, string $key, int $index)
    {
        $preparation = $this->assigned($request->user())->with(['mitra', 'lop.project', 'lop.goliveSubmission'])
            ->where('lop_id', $lop)->firstOrFail();
        abort_unless($preparation->lop && $this->sameMitra($preparation->mitra, $request->user()), 404);
        abort_unless($preparation->lop->goliveSubmission?->isSubmitted() || $this->ready($preparation, $preparation->lop), 404);

        return $this->downloadDocument($preparation->lop, $key, $index);
    }

    public function downloadDocument(Lop $lop, string $key, int $index, bool $preview = false)
    {
        abort_unless(isset(LopGoliveSubmission::DOCUMENTS[$key]), 404);
        $path = $lop->goliveSubmission?->filesFor($key)[$index] ?? null;
        abort_unless($path, 404);
        $disk = Storage::disk(LopGoliveSubmission::documentDisk($path));
        abort_unless($disk->exists($path), 404);

        if ($preview) {
            $mime = $disk->mimeType($path);
            if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true)) {
                return $disk->response($path, basename($path), [
                    'Content-Type' => $mime,
                    'X-Content-Type-Options' => 'nosniff',
                    'Cache-Control' => 'private, no-store',
                ]);
            }
        }

        return $disk->download($path);
    }

    private function assigned(User $actor): Builder
    {
        $name = $this->mitraKey($actor);
        return Pt3Preparation::query()->where('review_status', 'assigned')
            ->whereHas('mitra', fn (Builder $mitra) => $mitra->whereRaw('LOWER(TRIM(mitra_name)) = ?', [$name]))
            ->whereHas('lop')->when($name === '', fn (Builder $rows) => $rows->whereRaw('1 = 0'));
    }

    private function lockDraft(User $actor, int $lop): array
    {
        $preparation = $this->assigned($actor)->where('lop_id', $lop)->lockForUpdate()->firstOrFail();
        $target = $preparation->lop()->lockForUpdate()->firstOrFail();
        $currentActor = User::whereKey($actor->getKey())->lockForUpdate()->firstOrFail();
        abort_unless($currentActor->role === 'admin_mitra'
            && $this->sameMitra($preparation->mitra()->lockForUpdate()->first(), $currentActor), 404);
        $submission = $target->goliveSubmission()->lockForUpdate()->first();
        if ($submission?->isLocked() || ! $this->ready($preparation, $target)) {
            throw ValidationException::withMessages(['documents' => 'Dokumen sudah terkunci atau approval Finishing belum lengkap.']);
        }

        return [$preparation, $target, $submission];
    }

    private function ready(Pt3Preparation $preparation, Lop $lop): bool
    {
        if ($lop->status_progress !== 'finishing' || $lop->is_golive
            || preg_match('/PT[\s-]*2/i', (string) $lop->program_sap)) {
            return false;
        }
        $project = $lop->project;
        if (! $project || (int) $project->getKey() !== (int) $preparation->project_id) {
            return false;
        }
        $soleLop = ! DB::table('lops')->where('project_id', $project->getKey())
            ->where('id_lop', '!=', $lop->getKey())->exists();
        $evidences = $project->evidences()->where(fn ($query) => $query->where('lop_id', $lop->getKey())
            ->when($soleLop, fn ($rows) => $rows->orWhereNull('lop_id')))->get();
        $project->setRelation('lop', $lop)->setRelation('pt3Preparation', $preparation)
            ->setRelation('evidences', $evidences);
        $project->load(['boqItems' => fn ($items) => $items
            ->where(fn ($rows) => $rows->where('lop_id', $lop->getKey())
                ->when($soleLop, fn ($legacy) => $legacy->orWhereNull('lop_id')))
            ->with(['designatorData', 'designatorDataByCode'])]);
        $flow = new Pt3MitraEvidenceFlow($project);

        return $flow->approvedForFinalization() && $flow->labelingApproved();
    }

    private function queueStatus(Pt3Preparation $preparation, Lop $lop): ?string
    {
        $submission = $lop->goliveSubmission;
        if ($submission?->isSubmitted()) {
            return match ($lop->status_progress) {
                'golive' => 'golive',
                'fi_ogp_golive' => $lop->is_golive ? 'golive' : 'waiting',
                default => null,
            };
        }
        if (! $this->ready($preparation, $lop)) {
            return null;
        }

        return ($submission?->uploadedCategoryCount() ?? 0) > 0 ? 'draft' : 'ready';
    }

    private function mitraKey(?User $user): string
    {
        return mb_strtolower(trim((string) $user?->mitra_name));
    }

    private function sameMitra(?User $assignee, User $actor): bool
    {
        return $this->mitraKey($actor) !== '' && $this->mitraKey($assignee) === $this->mitraKey($actor);
    }
}

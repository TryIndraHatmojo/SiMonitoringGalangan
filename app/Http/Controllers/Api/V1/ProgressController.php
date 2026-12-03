<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreMeasurementRequest;
use App\Http\Resources\Api\V1\PeriodDetailResource;
use App\Http\Resources\Api\V1\PeriodResource;
use App\Http\Resources\Api\V1\ProjectResource;
use App\Http\Resources\Api\V1\SubmissionResource;
use App\Support\ProgressEntry;
use App\Support\RealizationSubmission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use stdClass;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProgressController extends Controller
{
    public function projects(Request $request): AnonymousResourceCollection
    {
        $this->ensureCanBrowse();

        return ProjectResource::collection(ProgressEntry::accessibleProjects($request->user())->orderBy('name')->get());
    }

    public function periods(Request $request, int $project): AnonymousResourceCollection
    {
        $this->ensureCanBrowse();
        $this->project($request, $project);
        $periods = ProgressEntry::periods($project)->orderBy('p.end')->get();
        ProgressEntry::summarize($periods);

        return PeriodResource::collection($periods);
    }

    public function showPeriod(Request $request, int $project, int $period): PeriodDetailResource
    {
        $this->project($request, $project);

        return $this->detail($project, $period);
    }

    /** Submit one stage's value with notes and attachments. It counts in the reports once a reviewer approves it. */
    public function storeSubmission(StoreMeasurementRequest $request, int $project, int $period): JsonResponse
    {
        $data = $request->validated();
        $id = ProgressEntry::withPeriod($request->user(), $project, $period, fn (stdClass $row): int => RealizationSubmission::submit($row, $project, $request->user(), $data));

        $detail = $this->detail($project, $period);

        return response()->json(['data' => [
            'period' => Arr::except($detail->toArray($request), 'groups'),
            'item' => $detail->findItem($data['item']),
            'submission' => SubmissionResource::make(Arr::first(
                RealizationSubmission::forPeriod($period, $this->attachmentUrl(...)),
                fn (array $submission): bool => $submission['id'] === $id,
            )),
        ]], 201);
    }

    public function submissions(Request $request, int $project, int $period): AnonymousResourceCollection
    {
        $this->project($request, $project);
        ProgressEntry::periods($project)->where('p.id', $period)->firstOrFail();
        $submissions = RealizationSubmission::forPeriod($period, $this->attachmentUrl(...));
        foreach (['item', 'stage'] as $filter) {
            if ($request->filled($filter)) {
                $submissions = array_values(array_filter($submissions, fn (array $submission): bool => $submission[$filter] === $request->string($filter)->toString()));
            }
        }

        return SubmissionResource::collection($submissions);
    }

    public function pendingSubmissions(Request $request): AnonymousResourceCollection
    {
        return SubmissionResource::collection(RealizationSubmission::pendingFor($request->user(), $this->attachmentUrl(...)));
    }

    public function approveSubmission(Request $request, int $project, int $submission): SubmissionResource
    {
        RealizationSubmission::approve($request->user(), $project, $submission);

        return $this->submission($project, $submission);
    }

    public function rejectSubmission(Request $request, int $project, int $submission): SubmissionResource
    {
        $data = $request->validate(['review_note' => 'required|string|max:1000'], [
            'review_note.required' => 'Tulis alasan penolakan.',
            'review_note.max' => 'Alasan penolakan maksimal 1000 karakter.',
        ]);
        RealizationSubmission::reject($request->user(), $project, $submission, $data['review_note']);

        return $this->submission($project, $submission);
    }

    public function showAttachment(Request $request, int $attachment): StreamedResponse
    {
        $file = RealizationSubmission::attachmentFor($request->user(), $attachment);
        abort_unless(Storage::disk('local')->exists($file->path), 404);

        return Storage::disk('local')->response($file->path, $file->original_name);
    }

    public function closePeriod(Request $request, int $project, int $period): PeriodDetailResource
    {
        ProgressEntry::withPeriod($request->user(), $project, $period, fn (stdClass $row) => ProgressEntry::close($row));

        return $this->detail($project, $period);
    }

    public function summary(Request $request, int $project): JsonResponse
    {
        $row = $this->project($request, $project);
        $periods = ProgressEntry::periods($project)->orderBy('p.end')->get();
        ProgressEntry::summarize($periods);
        $current = $periods->whereNotNull('actual')->last() ?? $periods->last();

        return response()->json(['data' => [
            'project' => ProjectResource::make($row),
            'current' => $current ? PeriodResource::make($current) : null,
            'history' => PeriodResource::collection($periods),
        ]]);
    }

    /** The project list and its periods feed both the input and the summary screens. */
    private function ensureCanBrowse(): void
    {
        abort_unless(Gate::any(['realisasi.manage', 'ringkasan.view']), 403);
    }

    /** Find a project the user owns or belongs to, or answer 404. */
    private function project(Request $request, int $project): stdClass
    {
        return ProgressEntry::accessibleProjects($request->user())->where('id', $project)->firstOrFail();
    }

    private function attachmentUrl(stdClass $file): string
    {
        return route('api.v1.submissions.attachments.show', $file->id);
    }

    private function submission(int $project, int $submission): SubmissionResource
    {
        $row = RealizationSubmission::find($project, $submission);

        return SubmissionResource::make(Arr::first(
            RealizationSubmission::forPeriod($row->period_id, $this->attachmentUrl(...)),
            fn (array $entry): bool => $entry['id'] === $row->id,
        ));
    }

    /** Callers must have checked that the project belongs to the user. */
    private function detail(int $project, int $period): PeriodDetailResource
    {
        $row = ProgressEntry::periods($project)->where('p.id', $period)->firstOrFail();
        $reports = ProgressEntry::summarize(new Collection([$row]));

        $report = $reports[$row->id];
        $report['groups'] = ProgressEntry::withPrevious($report['groups'], ProgressEntry::previousValues($project, $row));

        return new PeriodDetailResource($row, $report, RealizationSubmission::latestByStage($period, $this->attachmentUrl(...)));
    }
}

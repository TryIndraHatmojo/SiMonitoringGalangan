<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreMeasurementRequest;
use App\Http\Resources\Api\V1\PeriodDetailResource;
use App\Http\Resources\Api\V1\PeriodResource;
use App\Http\Resources\Api\V1\ProjectResource;
use App\Support\ProgressEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use stdClass;

class ProgressController extends Controller
{
    public function projects(Request $request): AnonymousResourceCollection
    {
        $this->ensureCanBrowse();

        return ProjectResource::collection(ProgressEntry::projects($request->user())->orderBy('name')->get());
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

    public function storeMeasurements(StoreMeasurementRequest $request, int $project, int $period): JsonResponse
    {
        $data = $request->validated();
        ProgressEntry::withPeriod($request->user(), $project, $period, fn (stdClass $row) => ProgressEntry::saveMeasurements($row, $data));

        $detail = $this->detail($project, $period);

        return response()->json(['data' => [
            'period' => Arr::except($detail->toArray($request), 'groups'),
            'item' => $detail->findItem($data['item']),
        ]]);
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

    /** Find one of the user's own projects, or answer 404. */
    private function project(Request $request, int $project): stdClass
    {
        return ProgressEntry::projects($request->user())->where('id', $project)->firstOrFail();
    }

    /** Callers must have checked that the project belongs to the user. */
    private function detail(int $project, int $period): PeriodDetailResource
    {
        $row = ProgressEntry::periods($project)->where('p.id', $period)->firstOrFail();
        $reports = ProgressEntry::summarize(new Collection([$row]));

        $report = $reports[$row->id];
        $report['groups'] = ProgressEntry::withPrevious($report['groups'], ProgressEntry::previousValues($project, $row));

        return new PeriodDetailResource($row, $report);
    }
}

<?php

namespace App\Support;

use App\Models\User;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

/** Progress realization rules shared by the web workspace and the mobile API. */
class ProgressEntry
{
    public const array MEASUREMENT_RULES = [
        'item' => 'required|uuid',
        'values' => 'present|array',
        'values.*' => 'nullable|numeric|between:0,100|decimal:0,4',
    ];

    public const array STAGE_RULES = [
        'item' => 'required|uuid',
        'stage' => 'required|uuid',
        'value' => 'present|nullable|numeric|between:0,100|decimal:0,4',
    ];

    public static function projects(User $user): Builder
    {
        return DB::table('projects')->where('user_id', $user->id);
    }

    /** The projects the user owns or was added to as a member. */
    public static function accessibleProjects(User $user): Builder
    {
        return DB::table('projects')->where(fn (Builder $query) => $query
            ->where('user_id', $user->id)
            ->orWhereIn('id', DB::table('project_members')->where('user_id', $user->id)->select('project_id')));
    }

    public static function periods(int $project): Builder
    {
        return DB::table('report_periods as p')->join('baselines as b', 'b.id', '=', 'p.baseline_id')
            ->where('b.project_id', $project)->select('p.*', 'b.revision', 'b.structure');
    }

    /**
     * Run a write against one report period while the project is locked. Members may write unless
     * the change is reserved for the owner.
     *
     * @template TResult
     *
     * @param  Closure(stdClass): TResult  $callback
     * @return TResult
     */
    public static function withPeriod(User $user, int $project, int $period, Closure $callback, bool $ownerOnly = false): mixed
    {
        return DB::transaction(function () use ($user, $project, $period, $callback, $ownerOnly): mixed {
            ($ownerOnly ? self::projects($user) : self::accessibleProjects($user))->lockForUpdate()->where('id', $project)->firstOrFail();

            return $callback(self::periods($project)->where('p.id', $period)->firstOrFail());
        });
    }

    public static function ensureOpen(stdClass $period): void
    {
        if ($period->closed_at) {
            throw ValidationException::withMessages(['period' => 'Periode telah ditutup.']);
        }
    }

    public static function close(stdClass $period): void
    {
        self::ensureOpen($period);
        DB::table('report_periods')->where('id', $period->id)->update(['closed_at' => now()]);
    }

    /**
     * Store one item's stage values. A null value removes the measurement.
     *
     * @param  array<string, mixed>  $data  validated against MEASUREMENT_RULES
     */
    public static function saveMeasurements(stdClass $period, array $data): void
    {
        self::ensureEntryAllowed($period, $data);
        foreach ($data['values'] as $stage => $value) {
            $key = ['period_id' => $period->id, 'item' => $data['item'], 'stage' => $stage];
            if ($value === null) {
                DB::table('measurements')->where($key)->delete();
            } else {
                DB::table('measurements')->updateOrInsert($key, ['value' => $value]);
            }
        }
    }

    /**
     * Reject an entry for a closed period, an unknown item or stage, or a cancelled item.
     *
     * @param  array<string, mixed>  $data  validated against MEASUREMENT_RULES
     */
    public static function ensureEntryAllowed(stdClass $period, array $data): void
    {
        self::ensureOpen($period);
        $groups = json_decode($period->structure, true, flags: JSON_THROW_ON_ERROR);
        $group = array_find($groups, fn (array $group): bool => in_array($data['item'], array_column($group['items'], 'id'), true));
        abort_if(! $group || array_diff(array_keys($data['values']), array_column(WorkBreakdown::leafStages($group), 'id')), 404);
        $item = array_find($group['items'], fn (array $item): bool => $item['id'] === $data['item']);
        if (WorkBreakdown::isCancelled($item)) {
            throw ValidationException::withMessages(['item' => 'Item ini dibatalkan pada revisi periode ini.']);
        }
    }

    /**
     * Every item and stage that has a stored value in any period of the project.
     *
     * @return Collection<int, stdClass>
     */
    public static function measuredStages(int $project): Collection
    {
        $periods = self::periods($project)->pluck('p.id');
        $stages = DB::table('measurements')->whereIn('period_id', $periods)->distinct()->get(['item', 'stage']);
        foreach (RealizationSubmission::pendingForPeriods($periods) as $submission) {
            $stages->push((object) ['item' => $submission->item, 'stage' => $submission->stage]);
        }

        return $stages->unique(fn (stdClass $row): string => $row->item.$row->stage)->values();
    }

    /**
     * The latest value each stage received in a period before the given one.
     *
     * @return array<string, array<string, array{value: float, period_id: int, period_label: string}>> keyed by item, then stage
     */
    public static function previousValues(int $project, stdClass $period): array
    {
        $rows = self::periods($project)
            ->join('measurements as m', 'm.period_id', '=', 'p.id')
            ->where('p.end', '<', $period->start)
            ->orderBy('p.end')
            ->select('m.item', 'm.stage', 'm.value', 'p.id as period_id', 'p.label', 'p.end')
            ->get();
        $previous = [];
        foreach ($rows as $row) {
            $previous[$row->item][$row->stage] = [
                'value' => (float) $row->value,
                'period_id' => (int) $row->period_id,
                'period_label' => filled($row->label) ? $row->label : $row->end,
            ];
        }

        return $previous;
    }

    /**
     * Attach the earlier values to calculated report items. The previous item progress uses this
     * period's stage weights, so it compares directly with the progress being filled in.
     *
     * @param  list<array<string, mixed>>  $groups  ProgressReport groups of the period
     * @param  array<string, array<string, array{value: float, period_id: int, period_label: string}>>  $previous
     * @return list<array<string, mixed>>
     */
    public static function withPrevious(array $groups, array $previous): array
    {
        foreach ($groups as &$group) {
            foreach ($group['items'] as &$item) {
                $item['previous'] = [];
                $item['previous_progress'] = null;
                foreach ($group['leaf_stages'] as $stage) {
                    $earlier = $previous[$item['id']][$stage['id']] ?? null;
                    if ($earlier !== null) {
                        $item['previous'][$stage['id']] = $earlier;
                        $item['previous_progress'] += ($stage['weight'] ?? 0) * $earlier['value'] / 100;
                    }
                }
            }
            unset($item);
        }
        unset($group);

        return $groups;
    }

    /**
     * Add the progress figures to each period row and drop its raw structure.
     *
     * @param  Collection<int, stdClass>  $periods
     * @return array<int, array{groups: list<array<string, mixed>>, actual: int|float|null, measured: int, expected: int}> reports keyed by period id
     */
    public static function summarize(Collection $periods): array
    {
        $records = DB::table('measurements')->whereIn('period_id', $periods->pluck('id'))->get()->groupBy('period_id');
        $reports = [];
        foreach ($periods as $row) {
            $entry = ProgressReport::calculate(json_decode($row->structure, true), $records->get($row->id, collect()));
            if ($entry['actual'] === null && $row->reported_actual !== null) {
                $entry['actual'] = (float) $row->reported_actual;
            }
            $row->actual = $entry['actual'];
            $row->measurement_count = $records->get($row->id, collect())->count();
            $row->axis_label = filled($row->label) ? $row->label : $row->end;
            $row->is_simulated = (bool) $row->is_simulated;
            $row->partial = $row->reported_actual === null && $entry['measured'] < $entry['expected'];
            $row->deviation = $row->target !== null && $row->actual !== null ? $row->actual - $row->target : null;
            unset($row->structure);
            $reports[$row->id] = $entry;
        }

        return $reports;
    }
}

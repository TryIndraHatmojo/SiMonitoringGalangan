<?php

namespace App\Http\Resources\Api\V1;

use App\Support\WorkBreakdown;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use stdClass;

/**
 * A period with the work groups, items, stage values, and latest stage submissions needed to fill the input form.
 *
 * @property-read stdClass $resource
 */
class PeriodDetailResource extends JsonResource
{
    /**
     * @param  array{groups: list<array<string, mixed>>, measured: int, expected: int}  $report
     * @param  array<string, array<string, array<string, mixed>>>  $submissions  RealizationSubmission::latestByStage()
     */
    public function __construct(stdClass $period, private readonly array $report, private readonly array $submissions = [])
    {
        parent::__construct($period);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...PeriodResource::make($this->resource)->toArray($request),
            'measured_stages' => $this->report['measured'],
            'expected_stages' => $this->report['expected'],
            'groups' => array_map(fn (array $group): array => [
                'id' => $group['id'],
                'name' => $group['name'],
                'weight' => PeriodResource::percent($group['weight']),
                'progress' => PeriodResource::percent($group['progress']),
                'contribution' => PeriodResource::percent($group['contribution']),
                'items' => array_map(fn (array $item): array => $this->item($group, $item), $group['items']),
            ], $this->report['groups']),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findItem(string $id): ?array
    {
        foreach ($this->report['groups'] as $group) {
            foreach ($group['items'] as $item) {
                if ($item['id'] === $id) {
                    return $this->item($group, $item);
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $group  a calculated ProgressReport group
     * @param  array<string, mixed>  $item  a calculated ProgressReport item of that group
     * @return array<string, mixed>
     */
    private function item(array $group, array $item): array
    {
        return [
            'id' => $item['id'],
            'name' => $item['name'],
            'cancelled' => WorkBreakdown::isCancelled($item),
            'weight' => PeriodResource::percent($item['weight'] ?? 0),
            'progress' => PeriodResource::percent($item['progress']),
            'contribution' => PeriodResource::percent($item['contribution']),
            'previous_progress' => PeriodResource::percent($item['previous_progress']),
            'stages' => array_map(fn (array $stage): array => [
                'id' => $stage['id'],
                'name' => $stage['name'],
                'weight' => PeriodResource::percent($stage['weight'] ?? 0),
                'parent_id' => $stage['parent_id'],
                'parent_name' => $stage['parent_name'],
                'local_weight' => $stage['local_weight'] === null ? null : PeriodResource::percent($stage['local_weight']),
                'value' => PeriodResource::percent($item['values'][$stage['id']]),
                'previous' => $item['previous'][$stage['id']] ?? null,
                'submission' => isset($this->submissions[$item['id']][$stage['id']])
                    ? SubmissionResource::make($this->submissions[$item['id']][$stage['id']])
                    : null,
            ], $group['leaf_stages']),
        ];
    }
}

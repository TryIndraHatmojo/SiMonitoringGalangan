<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One realization submission as built by RealizationSubmission::forPeriod() or pendingFor().
 *
 * @property-read array<string, mixed> $resource
 */
class SubmissionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $submission = $this->resource;

        return [
            'id' => $submission['id'],
            'period_id' => $submission['period_id'],
            'item_id' => $submission['item'],
            'stage_id' => $submission['stage'],
            'status' => $submission['status'],
            'value' => PeriodResource::percent($submission['value']),
            'notes' => $submission['notes'],
            'submitted_by' => ['id' => $submission['submitted_by'], 'name' => $submission['submitted_by_name']],
            'submitted_at' => $submission['submitted_at'],
            'reviewed_by' => $submission['reviewed_by_name'],
            'reviewed_at' => $submission['reviewed_at'],
            'review_note' => $submission['review_note'],
            'attachments' => $submission['attachments'],
            ...array_intersect_key($submission, array_flip(['project_id', 'project_name', 'period_label', 'item_name', 'stage_name'])),
        ];
    }
}

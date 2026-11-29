<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use stdClass;

/**
 * A period row already decorated by ProgressEntry::summarize().
 *
 * @property-read stdClass $resource
 */
class PeriodResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->resource->id,
            'label' => $this->resource->axis_label,
            'start' => $this->resource->start,
            'end' => $this->resource->end,
            'target' => self::percent($this->resource->target),
            'actual' => self::percent($this->resource->actual),
            'deviation' => self::percent($this->resource->deviation),
            'measurement_count' => $this->resource->measurement_count,
            'partial' => $this->resource->partial,
            'closed' => $this->resource->closed_at !== null,
            'closed_at' => $this->resource->closed_at,
        ];
    }

    /** Round a percentage to the four decimals the input accepts. */
    public static function percent(int|float|string|null $value): ?float
    {
        return $value === null ? null : round((float) $value, 4);
    }
}

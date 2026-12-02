<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use stdClass;

/** @property-read stdClass $resource */
class ProjectResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->resource->id,
            'code' => $this->resource->code,
            'name' => $this->resource->name,
            'owner' => $this->resource->owner,
            'yard' => $this->resource->yard,
            'start' => $this->resource->start,
            'end' => $this->resource->end,
        ];
    }
}

<?php

namespace App\Http\Requests\Api;

use App\Support\ProgressEntry;
use Illuminate\Foundation\Http\FormRequest;

class StoreMeasurementRequest extends FormRequest
{
    /**
     * @return array<string, string>
     */
    public function rules(): array
    {
        return ProgressEntry::MEASUREMENT_RULES;
    }
}

<?php

namespace App\Http\Requests\Api;

use App\Support\RealizationSubmission;
use Illuminate\Foundation\Http\FormRequest;

/** One item's stage values with the notes, photos, and documents that support them. */
class StoreMeasurementRequest extends FormRequest
{
    /**
     * @return array<string, string>
     */
    public function rules(): array
    {
        return RealizationSubmission::RULES;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return RealizationSubmission::MESSAGES;
    }
}

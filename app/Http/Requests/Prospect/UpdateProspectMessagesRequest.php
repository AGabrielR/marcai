<?php

namespace App\Http\Requests\Prospect;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProspectMessagesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'first' => ['nullable', 'string', 'max:1500'],
            'switch' => ['nullable', 'string', 'max:1500'],
            'tested' => ['nullable', 'string', 'max:1500'],
            'follow_up' => ['nullable', 'string', 'max:1500'],
        ];
    }
}

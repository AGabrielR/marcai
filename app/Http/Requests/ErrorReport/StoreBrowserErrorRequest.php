<?php

namespace App\Http\Requests\ErrorReport;

use Illuminate\Foundation\Http\FormRequest;

class StoreBrowserErrorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:100'],
            'message' => ['required', 'string', 'max:2000'],
            'file' => ['nullable', 'string', 'max:500'],
            'line' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'stack' => ['nullable', 'string', 'max:10000'],
            'url' => ['nullable', 'string', 'max:2000'],
            'viewport' => ['nullable', 'string', 'regex:/^\d{2,5}x\d{2,5}$/'],
            'translated' => ['nullable', 'boolean'],
        ];
    }
}

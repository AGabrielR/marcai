<?php

namespace App\Http\Requests\Announcement;

use App\Rules\SafeLink;
use Illuminate\Foundation\Http\FormRequest;

abstract class StoreAnnouncementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:5000'],
            'link_url' => ['nullable', 'string', 'max:255', new SafeLink],
            'link_label' => ['nullable', 'string', 'max:40'],
            'highlight' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Dê um título ao comunicado.',
            'title.max' => 'O título pode ter no máximo 120 caracteres.',
            'body.required' => 'Escreva o comunicado.',
            'body.max' => 'O comunicado pode ter no máximo 5000 caracteres.',
            'link_url.max' => 'O link pode ter no máximo 255 caracteres.',
            'link_label.max' => 'O texto do botão pode ter no máximo 40 caracteres.',
            'audience.required' => 'Escolha quem recebe.',
            'audience.in' => 'Escolha quem recebe.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'link_url' => filled($this->input('link_url')) ? trim((string) $this->input('link_url')) : null,
            'link_label' => filled($this->input('link_label')) ? trim((string) $this->input('link_label')) : null,
        ]);
    }
}

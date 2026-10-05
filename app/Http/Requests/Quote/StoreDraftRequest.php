<?php

namespace App\Http\Requests\Quote;

use App\Services\QuoteService;
use Illuminate\Foundation\Http\FormRequest;

class StoreDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'attachments' => ['required', 'array', 'min:1', 'max:'.QuoteService::MAX_DRAFTS],
            'attachments.*' => ['file', 'mimes:jpg,jpeg,png,webp,gif', 'max:'.QuoteService::MAX_IMAGE_KB],
            'draft_note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'attachments.required' => 'Anexe a imagem do rascunho.',
            'attachments.min' => 'Anexe a imagem do rascunho.',
            'attachments.max' => 'Anexe no máximo '.QuoteService::MAX_DRAFTS.' imagens.',
            'attachments.*.mimes' => 'O rascunho precisa ser uma imagem: JPG, PNG, WEBP ou GIF.',
            'attachments.*.max' => 'Cada imagem pode ter até 6 MB.',
            'draft_note.max' => 'O recado pode ter até 1000 caracteres.',
        ];
    }
}

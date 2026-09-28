<?php

namespace App\Http\Requests\Announcement;

use App\Rules\SafeLink;
use Illuminate\Foundation\Http\FormRequest;

abstract class StoreAnnouncementRequest extends FormRequest
{
    public const MAX_ATTACHMENTS = 4;

    public const MAX_ATTACHMENT_KB = 4096;

    public const ATTACHMENT_TYPES = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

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
            'attachments' => ['nullable', 'array', 'max:'.self::MAX_ATTACHMENTS],
            'attachments.*' => ['file', 'mimes:'.implode(',', self::ATTACHMENT_TYPES), 'max:'.self::MAX_ATTACHMENT_KB],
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
            'attachments.max' => 'Anexe no máximo '.self::MAX_ATTACHMENTS.' imagens.',
            'attachments.*.file' => 'Não consegui receber uma das imagens. Tente anexar de novo.',
            'attachments.*.uploaded' => 'Não consegui receber uma das imagens. Cada uma pode ter até '.(self::MAX_ATTACHMENT_KB / 1024).' MB.',
            'attachments.*.mimes' => 'Anexe só imagens: JPG, PNG, WEBP ou GIF.',
            'attachments.*.max' => 'Cada imagem pode ter até '.(self::MAX_ATTACHMENT_KB / 1024).' MB.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'body' => is_string($this->input('body'))
                ? str_replace(['\\r\\n', '\\n', '\\r', "\r\n"], "\n", $this->input('body'))
                : $this->input('body'),
            'link_url' => filled($this->input('link_url')) ? trim((string) $this->input('link_url')) : null,
            'link_label' => filled($this->input('link_label')) ? trim((string) $this->input('link_label')) : null,
        ]);
    }
}

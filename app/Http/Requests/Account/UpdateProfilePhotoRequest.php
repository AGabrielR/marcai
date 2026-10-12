<?php

namespace App\Http\Requests\Account;

use App\Services\ProfilePhotoService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProfilePhotoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.ProfilePhotoService::MAX_KB],
        ];
    }

    public function messages(): array
    {
        return [
            'photo.required' => 'Escolha uma foto.',
            'photo.mimes' => 'A foto precisa ser JPG, PNG ou WEBP.',
            'photo.max' => 'A foto pode ter até 8 MB.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(fn (Validator $validator) => self::checkPixels($validator, $this->file('photo'), 'photo'));
    }

    public static function checkPixels(Validator $validator, $file, string $field): void
    {
        if (! $file || $validator->errors()->has($field)) {
            return;
        }

        $size = @getimagesize($file->getRealPath());

        if (! $size) {
            $validator->errors()->add($field, 'Não foi possível ler essa imagem.');

            return;
        }

        if ($size[0] * $size[1] > ProfilePhotoService::MAX_PIXELS) {
            $validator->errors()->add($field, 'Essa foto é grande demais. Tente uma com menos resolução.');
        }
    }
}

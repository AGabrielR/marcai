<?php

namespace App\Http\Requests\Billing;

use App\Rules\BrazilianPhone;
use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePartnerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['phone', 'seller_phone'] as $field) {
            if ($this->filled($field)) {
                $this->merge([$field => Phone::normalize($this->input($field))]);
            }
        }
    }

    protected function sellerId(): ?int
    {
        return $this->route('partner')?->seller?->id;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', new BrazilianPhone],
            'document' => ['nullable', 'string', 'max:30'],
            'pix_key' => ['nullable', 'string', 'max:140'],
            'pix_name' => ['nullable', 'string', 'max:120'],
            'active' => ['boolean'],
            'seller_name' => ['nullable', 'string', 'max:255'],
            'seller_email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->sellerId())],
            'seller_phone' => ['nullable', 'string', new BrazilianPhone, Rule::unique('users', 'phone')->ignore($this->sellerId())],
            'seller_password' => ['nullable', 'string', 'min:8'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $criando = $this->sellerId() === null;
            $querAcesso = $this->filled('seller_name') || $this->filled('seller_email') || $this->filled('seller_phone');

            if ($querAcesso && ! $this->filled('seller_email') && ! $this->filled('seller_phone')) {
                $validator->errors()->add('seller_phone', 'Informe ao menos o telefone ou o e-mail para o vendedor entrar.');
            }

            if ($criando && $querAcesso && ! $this->filled('seller_password')) {
                $validator->errors()->add('seller_password', 'Defina a senha do primeiro acesso do vendedor.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome do parceiro.',
            'email.email' => 'Informe um e-mail válido.',
            'seller_email.unique' => 'Já existe um acesso com este e-mail.',
            'seller_phone.unique' => 'Já existe um acesso com este telefone.',
            'seller_password.min' => 'A senha do vendedor precisa de ao menos 8 caracteres.',
        ];
    }
}

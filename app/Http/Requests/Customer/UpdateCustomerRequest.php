<?php

namespace App\Http\Requests\Customer;

use App\Rules\BrazilianPhone;
use App\Support\Phone;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => [
                Rule::requiredIf(! $this->isDependent()),
                'nullable',
                'string',
                new BrazilianPhone,
                Rule::unique('customers', 'phone')
                    ->where('tenant_id', app(TenantContext::class)->currentOrFail()->id)
                    ->ignore($this->route('customer')?->id),
            ],
            'email' => ['nullable', 'email', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome do cliente.',
            'phone.required' => 'Informe o telefone do cliente.',
            'phone.unique' => 'Outro cliente deste negócio já usa este telefone (ou usou e foi removido há menos de 90 dias).',
            'email.email' => 'Informe um e-mail válido.',
            'notes.max' => 'As observações devem ter no máximo 2000 caracteres.',
        ];
    }

    protected function isDependent(): bool
    {
        return (bool) $this->route('customer')?->isDependent();
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'phone' => $this->isDependent() ? null : Phone::normalize($this->input('phone')),
            'email' => filled($this->input('email')) ? trim((string) $this->input('email')) : null,
        ]);
    }
}

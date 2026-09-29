<?php

namespace App\Http\Requests\Promotion;

use App\Enums\PromotionDiscountType;
use App\Enums\PromotionWindow;
use App\Support\TenantContext;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePromotionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $code = strtoupper(trim((string) $this->input('code')));

        $this->merge(['code' => $code === '' ? null : $code]);
    }

    protected function ignoreId(): ?int
    {
        return null;
    }

    public function rules(): array
    {
        $tenantId = app(TenantContext::class)->currentOrFail()->id;

        return [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:300'],
            'discount_type' => ['required', 'integer', Rule::in(PromotionDiscountType::values())],
            'discount_value' => ['required', 'numeric', 'min:0.01', 'max:99999.99'],
            'applies_by' => ['required', 'integer', Rule::in(PromotionWindow::values())],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'code' => [
                'nullable',
                'string',
                'max:40',
                'regex:/^[A-Z0-9-]+$/',
                Rule::unique('promotions', 'code')->where('tenant_id', $tenantId)->ignore($this->ignoreId()),
            ],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'active' => ['boolean'],
            'service_ids' => ['array'],
            'service_ids.*' => ['integer', Rule::exists('services', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at')],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Dê um nome à promoção.',
            'discount_value.required' => 'Informe o desconto.',
            'discount_value.min' => 'O desconto precisa ser maior que zero.',
            'starts_on.required' => 'Informe quando começa.',
            'ends_on.required' => 'Informe quando termina.',
            'ends_on.after_or_equal' => 'A data final não pode ser antes da inicial.',
            'code.regex' => 'O cupom só pode ter letras, números e hífen, sem espaço.',
            'code.unique' => 'Já existe uma promoção com esse cupom. Um cupom removido também fica reservado.',
            'max_uses.min' => 'O limite mínimo é 1 uso.',
            'service_ids.*.exists' => 'Item inválido.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ((int) $this->input('discount_type') === PromotionDiscountType::Percentual->value && (float) $this->input('discount_value') > 100) {
                $validator->errors()->add('discount_value', 'O percentual vai até 100%.');
            }
        });
    }
}

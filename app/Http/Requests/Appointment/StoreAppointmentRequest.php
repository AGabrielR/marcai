<?php

namespace App\Http\Requests\Appointment;

use App\Models\Location;
use App\Models\Professional;
use App\Support\TenantContext;
use Illuminate\Contracts\Validation\Validator;
use App\Rules\BrazilianPhone;
use Illuminate\Foundation\Http\FormRequest;

class StoreAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'location_id' => ['nullable', 'integer'],
            'professional_id' => ['nullable', 'integer'],
            'any_professional' => ['nullable', 'boolean'],
            'scheduled_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now(app(TenantContext::class)->currentOrFail()->timezone)->toDateString()],
            'start_time' => ['required', 'date_format:H:i'],
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_phone' => ['required', 'string', 'max:20', new BrazilianPhone],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
            'coupon' => ['nullable', 'string', 'max:40'],
            'at_home' => ['nullable', 'boolean'],
            'service_area_id' => ['nullable', 'integer'],
            'address' => ['nullable', 'string', 'max:160'],
            'address_reference' => ['nullable', 'string', 'max:80'],
            'website' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'service_id.required' => 'Escolha um serviço.',
            'service_id.exists' => 'Serviço indisponível.',
            'location_id.required' => 'Escolha uma unidade.',
            'professional_id.required' => 'Escolha um profissional.',
            'scheduled_date.required' => 'Escolha uma data.',
            'scheduled_date.date_format' => 'Data inválida.',
            'scheduled_date.after_or_equal' => 'Não é possível agendar em datas passadas.',
            'start_time.required' => 'Escolha um horário.',
            'start_time.date_format' => 'Horário inválido.',
            'customer_name.required' => 'Informe seu nome.',
            'customer_phone.required' => 'Informe seu telefone.',
            'customer_email.email' => 'Informe um e-mail válido.',
            'notes.max' => 'A observação deve ter no máximo 500 caracteres.',
            'address.max' => 'O endereço pode ter até 160 caracteres.',
            'address_reference.max' => 'O ponto de referência pode ter até 80 caracteres.',
            'website.prohibited' => 'Não foi possível concluir. Recarregue a página e tente de novo.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $tenant = app(TenantContext::class)->current();

            if (! $tenant) {
                return;
            }

            $release = \App\Support\BookingRelease::for($tenant);

            if (is_string($this->input('scheduled_date')) && ! $release->allows($this->input('scheduled_date'))) {
                $validator->errors()->add('scheduled_date', $release->notice ?? 'Essa data ainda não está aberta para agendamento.');
            }

            if ($tenant->usesLocations()) {
                $locations = Location::active()->pluck('id');

                if ($locations->isNotEmpty() && ! $locations->contains((int) $this->input('location_id'))) {
                    $validator->errors()->add('location_id', 'Escolha uma unidade.');
                }
            }

            if ($tenant->usesProfessionals()) {
                $professionals = Professional::active()
                    ->atLocation((int) $this->input('location_id') ?: null)
                    ->pluck('id');

                $anyone = $this->boolean('any_professional') && ! $this->filled('professional_id');

                if ($anyone && ! $tenant->allowsAnyProfessional()) {
                    $validator->errors()->add('professional_id', 'Escolha um profissional.');
                } elseif (! $anyone && $professionals->isNotEmpty() && ! $professionals->contains((int) $this->input('professional_id'))) {
                    $validator->errors()->add('professional_id', 'Escolha um profissional.');
                }
            }
        });
    }
}

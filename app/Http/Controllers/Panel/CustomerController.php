<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\UpdateCustomerRequest;
use App\Models\Customer;
use App\Services\AppointmentService;
use App\Services\CustomerService;
use App\Support\BrazilianDate;
use App\Support\Phone;
use App\Support\TenantContext;
use App\Support\WhatsAppMessage;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function __construct(
        protected CustomerService $customers,
        protected AppointmentService $appointments,
        protected TenantContext $context,
        protected \App\Services\ClubService $clubs,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'inactive' => ['nullable', 'integer', Rule::in(CustomerService::INACTIVE_DAYS)],
        ]);

        $tenant = $this->context->currentOrFail();

        return Inertia::render('Panel/Customers/Index', [
            'customers' => $this->customers->getAll($filters)->map(fn (Customer $customer) => [
                'id' => $customer->id,
                'name' => $customer->name,
                'phone' => Phone::format($customer->phone),
                'visits' => (int) $customer->visits_count,
                'last_visit' => $this->date($customer->last_visit),
                'whatsapp_url' => WhatsAppMessage::comebackLink($customer, $tenant),
            ])->values(),
            'filters' => [
                'search' => $filters['search'] ?? null,
                'inactive' => isset($filters['inactive']) ? (int) $filters['inactive'] : null,
            ],
            'inactiveOptions' => CustomerService::INACTIVE_DAYS,
        ]);
    }

    public function show(Customer $customer): Response
    {
        $tenant = $this->context->currentOrFail();
        $summary = $this->customers->summary($customer);

        return Inertia::render('Panel/Customers/Show', [
            'customer' => $this->format($customer) + [
                'whatsapp_url' => WhatsAppMessage::comebackLink($customer, $tenant),
            ],
            'summary' => [
                ...$summary,
                'first_visit' => $this->date($summary['first_visit']),
                'last_visit' => $this->date($summary['last_visit']),
            ],
            'history' => $this->appointments->formatCollectionForPanel($this->customers->history($customer)),
            'clubs' => $tenant->sellsProducts() ? null : $this->clubs->forCustomer($customer),
            'clubPlans' => $tenant->sellsProducts() ? [] : $this->clubs->getActive()
                ->map(fn ($plan) => ['id' => $plan->id, 'name' => $plan->name, 'price' => (float) $plan->price, 'uses_label' => $plan->usesLabel()])
                ->values(),
            'today' => now($tenant->timezone)->toDateString(),
        ]);
    }

    public function edit(Customer $customer): Response
    {
        return Inertia::render('Panel/Customers/Edit', [
            'customer' => $this->format($customer),
        ]);
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): RedirectResponse
    {
        $this->customers->update($customer, $request->validated());

        return redirect()
            ->route('panel.customers.show', $customer)
            ->with('success', 'Cliente atualizado com sucesso.');
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        $this->customers->delete($customer);

        return redirect()
            ->route('panel.customers.index')
            ->with('success', 'Cliente removido. Os dados pessoais serão apagados em definitivo em 90 dias.');
    }

    protected function date(?string $value): ?string
    {
        return $value ? BrazilianDate::date(CarbonImmutable::parse($value)) : null;
    }

    protected function format(Customer $customer): array
    {
        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'phone' => Phone::format($customer->phone),
            'email' => $customer->email,
            'notes' => $customer->notes,
            'created_at' => BrazilianDate::date($customer->created_at),
        ];
    }
}

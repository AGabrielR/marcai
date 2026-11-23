<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\UpdateCustomerRequest;
use App\Models\Customer;
use App\Services\AppointmentService;
use App\Services\CustomerService;
use App\Support\BrazilianDate;
use App\Support\FamilyNames;
use App\Support\Phone;
use App\Support\TenantContext;
use App\Support\WhatsAppMessage;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            'inactive' => ['nullable', 'integer', 'min:'.CustomerService::INACTIVE_MIN, 'max:'.CustomerService::INACTIVE_MAX],
        ]);

        $tenant = $this->context->currentOrFail();

        return Inertia::render('Panel/Customers/Index', [
            'customers' => $this->customers->getAll($filters)->map(fn (Customer $customer) => [
                'id' => $customer->id,
                'name' => $customer->name,
                'phone' => Phone::format($customer->contactPhone()),
                'visits' => (int) $customer->visits_count,
                'last_visit' => $this->date($customer->last_visit),
                'whatsapp_url' => WhatsAppMessage::comebackLink($customer, $tenant),
                'guardian' => $customer->guardian ? ['id' => $customer->guardian->id, 'name' => $customer->guardian->name] : null,
                'family' => $customer->relationLoaded('dependents')
                    ? $customer->dependents->map(fn (Customer $dependent) => [
                        'id' => $dependent->id,
                        'name' => $dependent->name,
                        'visits' => (int) $dependent->visits_count,
                        'new' => $dependent->reviewed_at === null,
                    ])->values()
                    : [],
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
            'family' => $this->family($customer),
            'clubs' => $this->clubs->forCustomer($customer),
            'clubPlans' => $this->clubs->getActive()
                ->map(fn ($plan) => ['id' => $plan->id, 'name' => $plan->name, 'price' => (float) $plan->price, 'uses_label' => $plan->usesLabel($tenant->sellsProducts())])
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

    public function merge(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate(['into' => ['required', 'integer']]);
        $into = $this->customers->family($customer)->firstWhere('id', (int) $data['into']);

        abort_unless($into, 404);

        $this->customers->merge($customer, $into);

        return redirect()
            ->route('panel.customers.show', $into)
            ->with('success', "{$customer->name} foi juntado com {$into->name}.");
    }

    public function keepSeparate(Customer $customer): RedirectResponse
    {
        $this->customers->keepSeparate($customer);

        return back()->with('success', 'Certo, são pessoas diferentes.');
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

    protected function family(Customer $customer): array
    {
        $family = $this->customers->family($customer);

        if ($family->count() < 2) {
            return [];
        }

        $clubs = collect($this->customers->members($customer))->keyBy('id');

        return $family
            ->reject(fn (Customer $member) => $member->id === $customer->id)
            ->map(function (Customer $member) use ($family, $clubs) {
                $summary = $this->customers->summary($member);
                $isNew = $member->isDependent() && $member->reviewed_at === null;
                $suggestion = $isNew ? FamilyNames::suggestion($member, $family) : null;

                return [
                    'id' => $member->id,
                    'name' => $member->name,
                    'holder' => ! $member->isDependent(),
                    'visits' => $summary['visits'],
                    'spent' => $summary['spent'],
                    'last_visit' => $this->date($summary['last_visit']),
                    'club' => $clubs->get($member->id)['club'] ?? null,
                    'new' => $isNew,
                    'since' => BrazilianDate::date($member->created_at),
                    'suggestion' => $suggestion ? ['id' => $suggestion->id, 'name' => $suggestion->name] : null,
                ];
            })
            ->values()
            ->all();
    }

    protected function format(Customer $customer): array
    {
        $guardian = $customer->isDependent()
            ? Customer::query()->withTrashed()->find($customer->guardian_id)
            : null;

        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'phone' => Phone::format($customer->contactPhone()),
            'dependent' => $customer->isDependent(),
            'guardian' => $guardian ? ['id' => $guardian->id, 'name' => $guardian->name] : null,
            'email' => $customer->email,
            'notes' => $customer->notes,
            'created_at' => BrazilianDate::date($customer->created_at),
        ];
    }
}

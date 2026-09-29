<?php

namespace App\Http\Controllers\Panel;

use App\Enums\ClubMembershipStatus;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Club\StoreClubMemberRequest;
use App\Http\Requests\Club\StoreClubPlanRequest;
use App\Http\Requests\Club\UpdateClubPlanRequest;
use App\Models\Appointment;
use App\Models\ClubCharge;
use App\Models\ClubMembership;
use App\Models\ClubPlan;
use App\Models\Customer;
use App\Models\Service;
use App\Services\ClubService;
use App\Services\ServiceService;
use App\Support\Phone;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ClubController extends Controller
{
    public function __construct(
        protected TenantContext $context,
        protected ClubService $clubs,
        protected ServiceService $services,
    ) {}

    protected function guard(): void
    {
        abort_if($this->context->currentOrFail()->sellsProducts(), 404);
    }

    public function index(Request $request): Response
    {
        $this->guard();
        $tenant = $this->context->currentOrFail();

        return Inertia::render('Panel/Club/Index', [
            'plans' => $this->clubs->getAll()->map(fn (ClubPlan $plan) => $this->clubs->formatPlan($plan))->values(),
            'members' => $this->clubs->memberships()->map(fn (ClubMembership $membership) => $this->clubs->formatMembership($membership))->values(),
            'charges' => $this->clubs->charges($tenant),
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name', 'phone'])
                ->map(fn (Customer $customer) => ['id' => $customer->id, 'name' => $customer->name, 'phone' => Phone::format($customer->phone)])
                ->values(),
            'paymentMethods' => collect(PaymentMethod::cases())->map(fn (PaymentMethod $method) => ['value' => $method->value, 'label' => $method->label()])->values(),
            'tab' => in_array($request->query('aba'), ['membros', 'mensalidades'], true) ? $request->query('aba') : 'clubes',
            'today' => now($tenant->timezone)->toDateString(),
        ]);
    }

    public function create(): Response
    {
        $this->guard();

        return Inertia::render('Panel/Club/Create', ['services' => $this->serviceOptions()]);
    }

    public function store(StoreClubPlanRequest $request): RedirectResponse
    {
        $this->guard();
        $this->clubs->create($this->withUses($request->validated()));

        return redirect()->route('panel.club.index')->with('success', 'Clube criado com sucesso.');
    }

    public function edit(ClubPlan $plan): Response
    {
        $this->guard();

        return Inertia::render('Panel/Club/Edit', [
            'plan' => $this->clubs->formatPlan($plan->load('services')),
            'services' => $this->serviceOptions(),
        ]);
    }

    public function update(UpdateClubPlanRequest $request, ClubPlan $plan): RedirectResponse
    {
        $this->guard();
        $this->clubs->update($plan, $this->withUses($request->validated()));

        return redirect()->route('panel.club.index')->with('success', 'Clube atualizado.');
    }

    public function toggle(ClubPlan $plan): RedirectResponse
    {
        $this->guard();
        $plan = $this->clubs->toggleActive($plan);

        return back()->with('success', $plan->active ? 'Clube ativado.' : 'Clube desativado. Quem já é membro continua com o benefício.');
    }

    public function destroy(ClubPlan $plan): RedirectResponse
    {
        $this->guard();

        try {
            $this->clubs->delete($plan);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            return back()->with('error', collect($exception->errors())->flatten()->first());
        }

        return redirect()->route('panel.club.index')->with('success', 'Clube removido.');
    }

    public function storeMember(StoreClubMemberRequest $request): RedirectResponse
    {
        $this->guard();
        $data = $request->validated();

        $this->clubs->enroll(
            Customer::query()->findOrFail($data['customer_id']),
            $this->clubs->findOrFail($data['club_plan_id']),
            $data
        );

        return back()->with('success', 'Cliente adicionado ao clube. A primeira mensalidade já está em Mensalidades.');
    }

    public function editMember(Request $request, ClubMembership $membership): RedirectResponse
    {
        $this->guard();

        $tenantId = $this->context->currentOrFail()->id;

        $data = $request->validate([
            'club_plan_id' => ['required', 'integer', Rule::exists('club_plans', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at')],
            'price' => ['required', 'numeric', 'min:0', 'max:99999.99'],
        ], [
            'club_plan_id.required' => 'Escolha o clube.',
            'club_plan_id.exists' => 'Clube inválido.',
            'price.required' => 'Informe a mensalidade combinada.',
        ]);

        $this->clubs->updateMembership($membership, $data);

        return back()->with('success', 'Assinatura atualizada. A mensalidade em aberto já está com o valor novo.');
    }

    public function updateMember(Request $request, ClubMembership $membership): RedirectResponse
    {
        $this->guard();

        $data = $request->validate([
            'status' => ['required', 'integer', Rule::in(ClubMembershipStatus::values())],
        ]);

        $status = ClubMembershipStatus::from((int) $data['status']);
        $this->clubs->changeStatus($membership, $status);

        return back()->with('success', match ($status) {
            ClubMembershipStatus::Ativa => 'Assinatura reativada.',
            ClubMembershipStatus::Pausada => 'Assinatura pausada. Os próximos atendimentos voltam a ser cobrados normalmente.',
            ClubMembershipStatus::Cancelada => 'Assinatura cancelada.',
        });
    }

    public function payCharge(Request $request, ClubCharge $charge): RedirectResponse
    {
        $this->guard();

        $data = $request->validate([
            'payment_method' => ['nullable', 'integer', Rule::in(array_column(PaymentMethod::cases(), 'value'))],
        ]);

        $this->clubs->confirmCharge($charge, isset($data['payment_method']) ? PaymentMethod::from((int) $data['payment_method']) : null);

        return back()->with('success', 'Mensalidade marcada como paga.');
    }

    public function undoCharge(ClubCharge $charge): RedirectResponse
    {
        $this->guard();
        $this->clubs->undoCharge($charge);

        return back()->with('success', 'Pagamento desfeito.');
    }

    public function chargedCharge(ClubCharge $charge): RedirectResponse
    {
        $this->guard();
        $this->clubs->markCharged($charge);

        return back();
    }

    public function coverage(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->guard();

        $data = $request->validate(['covered' => ['required', 'boolean']]);

        try {
            $this->clubs->setCoverage($appointment, (bool) $data['covered']);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            return back()->with('error', collect($exception->errors())->flatten()->first());
        }

        return back()->with('success', $data['covered'] ? 'Atendimento coberto pelo clube.' : 'Atendimento volta a ser cobrado normalmente.');
    }

    protected function serviceOptions(): array
    {
        return $this->services->getActive()
            ->map(fn (Service $service) => ['id' => $service->id, 'name' => $service->name, 'price' => $service->price === null ? null : (float) $service->price])
            ->values()
            ->all();
    }

    protected function withUses(array $data): array
    {
        $data['uses_per_cycle'] = $data['limited'] ? (int) $data['uses_per_cycle'] : null;
        $restricted = (bool) ($data['restricted'] ?? false);
        $days = array_values(array_unique(array_map('intval', $data['weekdays'] ?? [])));
        sort($days);

        $data['weekdays'] = $restricted && count($days) < 7 ? $days : null;
        $data['starts_at'] = $restricted && ! empty($data['starts_at']) ? $data['starts_at'] : null;
        $data['ends_at'] = $restricted && ! empty($data['ends_at']) ? $data['ends_at'] : null;
        unset($data['limited'], $data['restricted']);

        return $data;
    }
}

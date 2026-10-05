<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ProspectStatus;
use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Prospect\ConvertProspectRequest;
use App\Http\Requests\Prospect\ImportProspectsRequest;
use App\Http\Requests\Prospect\StoreProspectRequest;
use App\Http\Requests\Prospect\UpdateProspectMessagesRequest;
use App\Http\Requests\Prospect\UpdateProspectRequest;
use App\Models\Partner;
use App\Models\Plan;
use App\Models\Prospect;
use App\Services\ProspectService;
use App\Support\DemoTemplates;
use App\Support\ProspectMessages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class ProspectController extends Controller
{
    public function __construct(protected ProspectService $prospects) {}

    public function index(Request $request): Response
    {
        $user = Auth::user();
        $filters = [
            'search' => $request->string('search')->toString() ?: null,
            'status' => $request->string('status')->toString() ?: 'abertos',
        ];
        $messages = $this->prospects->messages($user);
        $open = $this->prospects->getAll($user, ['status' => 'abertos']);
        $all = $this->prospects->query($user)->get();
        $format = fn (Prospect $prospect) => $this->prospects->format($prospect, $user, $messages);

        return Inertia::render('Admin/Prospects/Index', [
            'prospects' => $this->prospects->getAll($user, $filters)->map($format)->values(),
            'queue' => $open->filter(fn (Prospect $prospect) => $this->prospects->isDue($prospect))
                ->map($format)
                ->filter(fn (array $item) => $item['message'] !== null)
                ->sortBy(fn (array $item) => match (true) {
                    $item['kind'] === 'requested' => -1,
                    $item['kind'] === 'tested' => 0,
                    $item['kind'] === 'follow_up' && $item['views'] > 0 => 1,
                    $item['kind'] === 'follow_up' => 2,
                    default => 3,
                })
                ->values(),
            'metrics' => $this->prospects->metrics($user, $all),
            'filters' => $filters,
            'niches' => DemoTemplates::options(),
            'statuses' => ProspectStatus::options(),
            'messages' => [
                'current' => $messages,
                'defaults' => ProspectMessages::defaults(),
                'placeholders' => ProspectService::PLACEHOLDERS,
                'opt_out' => ProspectMessages::OPT_OUT_SENTENCE,
                'max' => ProspectMessages::MAX_VARIANTS,
                'follow_up_days' => ProspectService::FOLLOW_UP_AFTER_DAYS,
            ],
            'demoDays' => ProspectService::DEMO_DAYS,
            'siteLink' => rtrim((string) config('app.url'), '/').'/pagina-gratis'.($user->isAdmin() ? '' : '?vendedor='.$user->id),
            'importResult' => $request->session()->get('prospect_import'),
            'billing' => [
                'plans' => Plan::active()->ordered()->get()->map(fn (Plan $plan) => [
                    'id' => $plan->id,
                    'name' => $plan->name,
                    'price' => (float) $plan->price,
                    'annual_monthly' => \App\Enums\BillingCycle::Anual->monthlyFromPlan((float) $plan->price),
                ])->values(),
                'cycles' => \App\Enums\BillingCycle::options(),
                'partners' => $user->isAdmin()
                    ? Partner::active()->orderBy('name')->get(['id', 'name'])->values()
                    : [],
                'statuses' => collect(SubscriptionStatus::options())->reject(fn (array $status) => $status['value'] === SubscriptionStatus::Cancelada->value)->values(),
            ],
        ]);
    }

    public function store(StoreProspectRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $prospect = $this->prospects->create(Auth::user(), collect($data)->except(['create_demo', 'logo'])->all());

        if ($request->boolean('create_demo')) {
            $this->prospects->createDemo($prospect, $request->file('logo'));
        }

        return back()->with('success', $prospect->demo_tenant_id ? 'Contato e página de demonstração criados.' : 'Contato adicionado.');
    }

    public function import(ImportProspectsRequest $request): RedirectResponse
    {
        $result = $this->prospects->import(
            Auth::user(),
            $request->validated('list'),
            $request->validated('niche'),
            $request->validated('city'),
            $request->boolean('create_demo'),
        );

        return back()
            ->with('prospect_import', $result)
            ->with('success', $result['created'] === 1 ? '1 contato importado.' : $result['created'].' contatos importados.');
    }

    public function update(UpdateProspectRequest $request, int $prospect): RedirectResponse
    {
        $this->prospects->update(Auth::user(), $this->find($prospect), $request->validated());

        return back()->with('success', 'Contato atualizado.');
    }

    public function destroy(int $prospect): RedirectResponse
    {
        $this->prospects->delete($this->find($prospect));

        return back()->with('success', 'Contato removido.');
    }

    public function demo(Request $request, int $prospect): RedirectResponse
    {
        $request->validate(['logo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048']]);

        $this->prospects->createDemo($this->find($prospect), $request->file('logo'));

        return back()->with('success', 'Página de demonstração criada.');
    }

    public function logo(Request $request, int $prospect): RedirectResponse
    {
        $request->validate([
            'logo' => ['nullable', 'required_without:remove_logo', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_logo' => ['boolean'],
        ]);

        $this->prospects->updateLogo($this->find($prospect), $request->file('logo'), $request->boolean('remove_logo'));

        return back()->with('success', 'Logo da página atualizado.');
    }

    public function renew(int $prospect): RedirectResponse
    {
        $demo = $this->prospects->renewDemo($this->find($prospect));

        return back()->with('success', 'Página no ar até '.$demo->demo_expires_on->format('d/m').'.');
    }

    public function sent(int $prospect): JsonResponse
    {
        $updated = $this->prospects->markSent($this->find($prospect));

        return response()->json([
            'status' => $updated->status->value,
            'next_follow_up' => $updated->next_follow_up_on?->format('d/m/Y'),
        ]);
    }

    public function agenda(int $prospect): JsonResponse
    {
        return response()->json(['url' => $this->prospects->panelLink($this->find($prospect), Auth::user())]);
    }

    public function messages(UpdateProspectMessagesRequest $request): RedirectResponse
    {
        $this->prospects->saveMessages(Auth::user(), $request->validated('variants'));

        return back()->with('success', 'Mensagens salvas.');
    }

    public function convert(ConvertProspectRequest $request, int $prospect): RedirectResponse
    {
        $tenant = $this->prospects->convert(Auth::user(), $this->find($prospect), $request->validated());

        return redirect()
            ->route('admin.tenants.edit', $tenant)
            ->with('success', 'Pronto, agora é cliente! Crie o acesso do dono e confira os dados.');
    }

    protected function find(int $id): Prospect
    {
        return $this->prospects->findOrFail(Auth::user(), $id);
    }
}

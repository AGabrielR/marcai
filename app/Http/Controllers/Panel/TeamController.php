<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Http\Requests\Team\StoreTeamMemberRequest;
use App\Http\Requests\Team\UpdateTeamMemberRequest;
use App\Models\Professional;
use App\Models\User;
use App\Services\PlanLimitService;
use App\Services\ProfessionalService;
use App\Services\TeamService;
use App\Support\Phone;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class TeamController extends Controller
{
    public function __construct(
        protected TeamService $team,
        protected ProfessionalService $professionals,
        protected PlanLimitService $limits,
        protected TenantContext $context,
    ) {}

    public function index(): Response
    {
        return Inertia::render('Panel/Team/Index', [
            'members' => $this->team->getAll()->map(fn (User $member) => $this->format($member))->values(),
            'quota' => $this->limits->quota($this->context->currentOrFail())['professionals'],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Panel/Team/Create', [
            'professionals' => $this->professionalOptions(),
        ]);
    }

    public function store(StoreTeamMemberRequest $request): RedirectResponse
    {
        $this->team->create($request->validated());

        return redirect()
            ->route('panel.team.index')
            ->with('success', 'Acesso criado. Passe o login e a senha para a pessoa.');
    }

    public function edit(int $member): Response
    {
        return Inertia::render('Panel/Team/Edit', [
            'member' => $this->format($this->team->findOrFail($member)),
            'professionals' => $this->professionalOptions(),
        ]);
    }

    public function update(UpdateTeamMemberRequest $request, int $member): RedirectResponse
    {
        $this->team->update($this->team->findOrFail($member), $request->validated());

        return redirect()
            ->route('panel.team.index')
            ->with('success', 'Acesso atualizado com sucesso.');
    }

    public function toggle(int $member): RedirectResponse
    {
        $member = $this->team->toggleActive($this->team->findOrFail($member));

        return back()->with('success', $member->active ? 'Acesso reativado.' : 'Acesso desativado. A pessoa não entra mais no painel.');
    }

    protected function professionalOptions(): array
    {
        $logins = $this->team->loginsByProfessional();

        return $this->professionals->getAll()->map(fn (Professional $professional) => [
            'id' => $professional->id,
            'name' => $professional->name,
            'color' => $professional->color,
            'active' => $professional->active,
            'login_id' => $logins[$professional->id] ?? null,
        ])->values()->all();
    }

    protected function format(User $member): array
    {
        return [
            'id' => $member->id,
            'name' => $member->name,
            'email' => $member->email,
            'phone' => Phone::format($member->phone),
            'active' => $member->active,
            'paused' => ($pause = app(\App\Services\ScheduleBlockService::class)->accessPause($member))
                ? 'Acesso pausado até '.$pause->ends_on->format('d/m')
                : null,
            'photo_url' => \App\Services\ProfilePhotoService::url($member->professional ? $member->professional->photo_path : $member->photo_path),
            'professional' => $member->professional ? [
                'id' => $member->professional->id,
                'name' => $member->professional->name,
                'color' => $member->professional->color,
                'removed' => $member->professional->trashed(),
            ] : null,
        ];
    }
}

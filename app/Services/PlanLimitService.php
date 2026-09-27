<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Location;
use App\Models\Plan;
use App\Models\Professional;
use App\Models\Tenant;
use App\Models\User;

class PlanLimitService
{
    public function planFor(Tenant $tenant): ?Plan
    {
        return $tenant->subscription?->plan;
    }

    public function professionalLimit(Tenant $tenant): ?int
    {
        return $this->planFor($tenant)?->max_professionals;
    }

    public function locationLimit(Tenant $tenant): ?int
    {
        return $this->planFor($tenant)?->max_locations;
    }

    public function receptionUsed(Tenant $tenant): int
    {
        return User::query()
            ->where('tenant_id', $tenant->id)
            ->where('role', UserRole::Funcionario->value)
            ->whereNull('professional_id')
            ->count();
    }

    public function peopleUsed(Tenant $tenant): int
    {
        return $this->professionalsUsed($tenant) + $this->receptionUsed($tenant);
    }

    public function canSaveStaff(Tenant $tenant, ?int $professionalId, ?User $member = null): bool
    {
        if ($professionalId !== null) {
            return true;
        }

        if ($member !== null && $member->professional_id === null) {
            return true;
        }

        return $this->withinLimit($this->professionalLimit($tenant), $this->peopleUsed($tenant), null);
    }

    public function staffMessage(Tenant $tenant): string
    {
        $limit = $this->professionalLimit($tenant);
        $plan = $this->planFor($tenant)?->name ?? 'atual';

        return "O plano {$plan} permite até {$limit} pessoa(s), somando profissionais e acessos sem profissional. Ligue este acesso a um profissional, que já tem vaga, ou fale com o administrador sobre a troca de plano.";
    }

    public function professionalsUsed(Tenant $tenant): int
    {
        return Professional::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->count();
    }

    public function locationsUsed(Tenant $tenant): int
    {
        return Location::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->count();
    }

    public function canAddProfessional(Tenant $tenant, ?int $ignoreId = null): bool
    {
        return $this->withinLimit($this->professionalLimit($tenant), $this->peopleUsed($tenant), $ignoreId);
    }

    public function canAddLocation(Tenant $tenant, ?int $ignoreId = null): bool
    {
        return $this->withinLimit($this->locationLimit($tenant), $this->locationsUsed($tenant), $ignoreId);
    }

    public function quota(Tenant $tenant): array
    {
        $professionalLimit = $this->professionalLimit($tenant);
        $locationLimit = $this->locationLimit($tenant);
        $peopleUsed = $this->peopleUsed($tenant);

        return [
            'plan' => $this->planFor($tenant)?->name,
            'professionals' => [
                'used' => $peopleUsed,
                'limit' => $professionalLimit,
                'remaining' => $professionalLimit === null ? null : max(0, $professionalLimit - $peopleUsed),
                'professionals' => $this->professionalsUsed($tenant),
                'reception' => $this->receptionUsed($tenant),
            ],
            'locations' => [
                'used' => $this->locationsUsed($tenant),
                'limit' => $locationLimit,
                'remaining' => $locationLimit === null ? null : max(0, $locationLimit - $this->locationsUsed($tenant)),
            ],
        ];
    }

    public function professionalMessage(Tenant $tenant): string
    {
        $limit = $this->professionalLimit($tenant);
        $plan = $this->planFor($tenant)?->name ?? 'atual';

        return "O plano {$plan} permite até {$limit} pessoa(s), somando profissionais e acessos sem profissional. Para cadastrar mais, fale com o administrador sobre a troca de plano.";
    }

    public function locationMessage(Tenant $tenant): string
    {
        $limit = $this->locationLimit($tenant);
        $plan = $this->planFor($tenant)?->name ?? 'atual';

        return "O plano {$plan} permite até {$limit} unidade(s). Para cadastrar mais, fale com o administrador sobre a troca de plano.";
    }

    protected function withinLimit(?int $limit, int $used, ?int $ignoreId): bool
    {
        if ($limit === null) {
            return true;
        }

        if ($ignoreId !== null) {
            $used = max(0, $used - 1);
        }

        return $used < $limit;
    }
}

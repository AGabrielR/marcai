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

    public function staffLimit(Tenant $tenant): ?int
    {
        return $this->professionalLimit($tenant);
    }

    public function staffUsed(Tenant $tenant): int
    {
        return User::query()
            ->where('tenant_id', $tenant->id)
            ->where('role', UserRole::Funcionario->value)
            ->count();
    }

    public function canAddStaff(Tenant $tenant): bool
    {
        return $this->withinLimit($this->staffLimit($tenant), $this->staffUsed($tenant), null);
    }

    public function staffMessage(Tenant $tenant): string
    {
        $limit = $this->staffLimit($tenant);
        $plan = $this->planFor($tenant)?->name ?? 'atual';

        return "O plano {$plan} permite até {$limit} acesso(s) de equipe. Reaproveite um acesso desativado editando-o, ou fale com o administrador sobre a troca de plano.";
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
        return $this->withinLimit($this->professionalLimit($tenant), $this->professionalsUsed($tenant), $ignoreId);
    }

    public function canAddLocation(Tenant $tenant, ?int $ignoreId = null): bool
    {
        return $this->withinLimit($this->locationLimit($tenant), $this->locationsUsed($tenant), $ignoreId);
    }

    public function quota(Tenant $tenant): array
    {
        $professionalLimit = $this->professionalLimit($tenant);
        $locationLimit = $this->locationLimit($tenant);
        $staffLimit = $this->staffLimit($tenant);
        $staffUsed = $this->staffUsed($tenant);

        return [
            'plan' => $this->planFor($tenant)?->name,
            'professionals' => [
                'used' => $this->professionalsUsed($tenant),
                'limit' => $professionalLimit,
                'remaining' => $professionalLimit === null ? null : max(0, $professionalLimit - $this->professionalsUsed($tenant)),
            ],
            'locations' => [
                'used' => $this->locationsUsed($tenant),
                'limit' => $locationLimit,
                'remaining' => $locationLimit === null ? null : max(0, $locationLimit - $this->locationsUsed($tenant)),
            ],
            'staff' => [
                'used' => $staffUsed,
                'limit' => $staffLimit,
                'remaining' => $staffLimit === null ? null : max(0, $staffLimit - $staffUsed),
            ],
        ];
    }

    public function professionalMessage(Tenant $tenant): string
    {
        $limit = $this->professionalLimit($tenant);
        $plan = $this->planFor($tenant)?->name ?? 'atual';

        return "O plano {$plan} permite até {$limit} profissional(is). Para cadastrar mais, fale com o administrador sobre a troca de plano.";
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

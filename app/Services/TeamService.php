<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class TeamService
{
    public function __construct(protected TenantContext $context) {}

    public function getAll(): Collection
    {
        return $this->query()
            ->with('professional')
            ->orderByDesc('active')
            ->orderBy('name')
            ->get();
    }

    public function loginsByProfessional(): array
    {
        return $this->query()
            ->whereNotNull('professional_id')
            ->pluck('id', 'professional_id')
            ->all();
    }

    public function findOrFail(int $id): User
    {
        return $this->query()->with('professional')->findOrFail($id);
    }

    public function create(array $data): User
    {
        return User::create([
            'tenant_id' => $this->context->currentOrFail()->id,
            'role' => UserRole::Funcionario,
            'name' => $data['name'],
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'password' => $data['password'],
            'professional_id' => $data['professional_id'] ?? null,
            'active' => $data['active'] ?? true,
        ]);
    }

    public function update(User $member, array $data): User
    {
        $payload = [
            'name' => $data['name'],
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'professional_id' => $data['professional_id'] ?? null,
        ];

        if (array_key_exists('active', $data)) {
            $payload['active'] = $data['active'];
        }

        if (! empty($data['password'])) {
            $payload['password'] = $data['password'];
        }

        $member->update($payload);

        return $member->refresh();
    }

    public function toggleActive(User $member): User
    {
        $member->update(['active' => ! $member->active]);

        return $member->refresh();
    }

    public function delete(User $member): void
    {
        $member->delete();
    }

    protected function query(): Builder
    {
        return User::query()
            ->where('tenant_id', $this->context->currentOrFail()->id)
            ->where('role', UserRole::Funcionario->value);
    }
}

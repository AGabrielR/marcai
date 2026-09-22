<?php

use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('tenant.{tenantId}.appointments', function (User $user, int $tenantId) {
    $tenant = app(TenantContext::class)->current();

    if (! $tenant || $tenant->id !== $tenantId) {
        return false;
    }

    return $user->active && $user->tenant_id === $tenantId;
});

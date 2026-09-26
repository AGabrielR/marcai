<?php

namespace App\Http\Requests\Team;

use Illuminate\Validation\Rules\Password;

class UpdateTeamMemberRequest extends StoreTeamMemberRequest
{
    protected function memberId(): ?int
    {
        return (int) $this->route('member') ?: null;
    }

    protected function passwordRules(): array
    {
        return ['nullable', 'string', Password::min(8)];
    }
}

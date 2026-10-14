<?php

namespace App\Http\Requests\Club;

use App\Models\ClubMembership;
use App\Models\ClubStandingOrder;

class UpdateStandingOrderRequest extends StoreStandingOrderRequest
{
    protected function membership(): ?ClubMembership
    {
        return ClubStandingOrder::query()->find((int) $this->route('standing'))?->membership;
    }
}

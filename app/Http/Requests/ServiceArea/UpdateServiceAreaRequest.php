<?php

namespace App\Http\Requests\ServiceArea;

class UpdateServiceAreaRequest extends StoreServiceAreaRequest
{
    protected function ignoredId(): ?int
    {
        return (int) $this->route('area');
    }
}

<?php

namespace App\Http\Requests\Promotion;

class UpdatePromotionRequest extends StorePromotionRequest
{
    protected function ignoreId(): ?int
    {
        return (int) $this->route('promotion')?->id ?: null;
    }
}

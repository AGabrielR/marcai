<?php

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Services\PromotionService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PromotionQuoteController extends Controller
{
    public function __construct(
        protected TenantContext $context,
        protected PromotionService $promotions,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $tenant = $this->context->currentOrFail();

        $data = $request->validate([
            'scheduled_date' => ['required', 'date_format:Y-m-d'],
            'service_id' => ['nullable', 'integer'],
            'items' => ['nullable', 'array', 'max:100'],
            'items.*.service_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'coupon' => ['nullable', 'string', 'max:40'],
        ]);

        $catalog = Service::query()->active()->get(['id', 'price'])->keyBy('id');
        $lines = [];

        if (! empty($data['service_id']) && $catalog->has((int) $data['service_id'])) {
            $lines[] = ['service_id' => (int) $data['service_id'], 'total' => $catalog[(int) $data['service_id']]->price];
        }

        foreach ($data['items'] ?? [] as $item) {
            $product = $catalog->get((int) $item['service_id']);

            if ($product && $product->price !== null) {
                $lines[] = ['service_id' => $product->id, 'total' => round((float) $product->price * (int) $item['quantity'], 2)];
            }
        }

        return response()->json($this->promotions->quote($tenant, $lines, $data['scheduled_date'], $data['coupon'] ?? null));
    }
}

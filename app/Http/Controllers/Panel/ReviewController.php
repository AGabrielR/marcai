<?php

namespace App\Http\Controllers\Panel;

use App\Enums\ReviewAuthor;
use App\Http\Controllers\Controller;
use App\Http\Requests\Review\StoreReviewRequest;
use App\Models\Review;
use App\Services\ReviewService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReviewController extends Controller
{
    public function __construct(
        protected TenantContext $context,
        protected ReviewService $reviews,
    ) {}

    public function index(Request $request): Response
    {
        $tenant = $this->context->currentOrFail();
        $author = $request->string('author')->toString() ?: null;

        return Inertia::render('Panel/Reviews/Index', [
            'reviews' => $this->reviews->getAll(['author' => $author])
                ->map(fn (Review $review) => $this->reviews->format($review))
                ->values(),
            'summary' => $this->reviews->forTenant($tenant),
            'filters' => ['author' => $author],
            'authors' => ReviewAuthor::options(),
        ]);
    }

    public function store(StoreReviewRequest $request): RedirectResponse
    {
        $tenant = $this->context->currentOrFail();

        $this->reviews->createFromTenant($tenant, $request->user()->name, $request->validated());

        return back()->with('success', 'Obrigado pela avaliação!');
    }

    public function destroy(Review $review): RedirectResponse
    {
        $this->reviews->delete($review);

        return back()->with('success', 'Avaliação removida.');
    }
}

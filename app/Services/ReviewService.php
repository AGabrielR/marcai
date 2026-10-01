<?php

namespace App\Services;

use App\Enums\ReviewAuthor;
use App\Models\Appointment;
use App\Models\Review;
use App\Models\Tenant;
use App\Support\BrazilianDate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ReviewService
{
    public function getAll(array $filters = []): Collection
    {
        return Review::query()
            ->with('appointment')
            ->when(isset($filters['author']) && $filters['author'] !== null && $filters['author'] !== '', function ($query) use ($filters) {
                $query->where('author', (int) $filters['author']);
            })
            ->orderByDesc('created_at')
            ->get();
    }

    public function findOrFail(int $id): Review
    {
        return Review::findOrFail($id);
    }

    public function create(array $data): Review
    {
        return Review::create($data);
    }

    public function update(Review $review, array $data): Review
    {
        $review->update($data);

        return $review->refresh();
    }

    public function delete(Review $review): void
    {
        $review->delete();
    }

    public function createFromCustomer(Appointment $appointment, array $data): Review
    {
        return Review::create([
            'tenant_id' => $appointment->tenant_id,
            'appointment_id' => $appointment->id,
            'author' => ReviewAuthor::Cliente,
            'author_name' => $appointment->customer_name,
            'score' => $data['score'],
            'ease_score' => $data['ease_score'] ?? null,
            'system_score' => $data['system_score'] ?? null,
            'features_score' => $data['features_score'] ?? null,
            'comment' => $data['comment'] ?? null,
        ]);
    }

    public function createFromTenant(Tenant $tenant, string $authorName, array $data): Review
    {
        return Review::create([
            'tenant_id' => $tenant->id,
            'appointment_id' => null,
            'author' => ReviewAuthor::Tenant,
            'author_name' => $authorName,
            'score' => $data['score'],
            'ease_score' => $data['ease_score'] ?? null,
            'system_score' => $data['system_score'] ?? null,
            'features_score' => $data['features_score'] ?? null,
            'comment' => $data['comment'] ?? null,
        ]);
    }

    public function summary(Builder $query): array
    {
        $scores = (clone $query)->pluck('score');
        $total = $scores->count();

        if ($total === 0) {
            return [
                'total' => 0,
                'promoters' => 0,
                'passives' => 0,
                'detractors' => 0,
                'enps' => null,
                'average' => null,
            ];
        }

        $promoters = $scores->filter(fn (int $score) => $score >= 9)->count();
        $passives = $scores->filter(fn (int $score) => $score >= 7 && $score <= 8)->count();
        $detractors = $scores->filter(fn (int $score) => $score <= 6)->count();

        return [
            'total' => $total,
            'promoters' => $promoters,
            'passives' => $passives,
            'detractors' => $detractors,
            'enps' => (int) round((($promoters - $detractors) / $total) * 100),
            'average' => round($scores->avg(), 1),
        ];
    }

    public function aspects(Builder $query): array
    {
        $rows = (clone $query)->get(['ease_score', 'system_score', 'features_score']);

        return [
            'ease' => $this->averageOf($rows, 'ease_score'),
            'system' => $this->averageOf($rows, 'system_score'),
            'features' => $this->averageOf($rows, 'features_score'),
        ];
    }

    public function forTenant(Tenant $tenant): array
    {
        $base = fn () => Review::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenant->id);

        return [
            'customers' => $this->summary($base()->fromCustomers()) + ['aspects' => $this->aspects($base()->fromCustomers())],
            'own' => $this->summary($base()->fromTenants()) + ['aspects' => $this->aspects($base()->fromTenants())],
        ];
    }

    public function forPlatform(): array
    {
        $base = fn () => Review::query()->withoutGlobalScope('tenant');

        return [
            'customers' => $this->summary($base()->fromCustomers()) + ['aspects' => $this->aspects($base()->fromCustomers())],
            'tenants' => $this->summary($base()->fromTenants()) + ['aspects' => $this->aspects($base()->fromTenants())],
            'by_tenant' => Tenant::query()
                ->whereNull('demo_expires_on')
                ->orderBy('name')
                ->get()
                ->map(function (Tenant $tenant) {
                    $scoped = fn () => Review::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenant->id);

                    return [
                        'id' => $tenant->id,
                        'name' => $tenant->name,
                        'primary_color' => $tenant->primary_color,
                        'customers' => $this->summary($scoped()->fromCustomers()),
                        'own' => $this->summary($scoped()->fromTenants()),
                    ];
                })
                ->all(),
        ];
    }

    public function format(Review $review): array
    {
        return [
            'id' => $review->id,
            'author' => [
                'value' => $review->author->value,
                'label' => $review->author->label(),
            ],
            'author_name' => $review->author_name,
            'score' => $review->score,
            'ease_score' => $review->ease_score,
            'system_score' => $review->system_score,
            'features_score' => $review->features_score,
            'comment' => $review->comment,
            'classification' => $review->classification(),
            'created_at' => BrazilianDate::dateTime($review->created_at),
        ];
    }

    protected function averageOf(Collection $rows, string $field): ?float
    {
        $values = $rows->pluck($field)->filter(fn ($value) => $value !== null);

        return $values->isEmpty() ? null : round($values->avg(), 1);
    }
}

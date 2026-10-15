<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClubPlan extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'name',
        'description',
        'price',
        'uses_per_cycle',
        'per_week',
        'per_package',
        'includes_delivery',
        'weekdays',
        'starts_at',
        'ends_at',
        'active',
        'sort_order',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'uses_per_cycle' => 'integer',
        'per_week' => 'boolean',
        'per_package' => 'boolean',
        'includes_delivery' => 'boolean',
        'weekdays' => 'array',
        'active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'club_plan_service');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(ClubMembership::class);
    }

    public function countsWeekly(): bool
    {
        return $this->per_week && ! $this->per_package && ! $this->isUnlimited();
    }

    public function isPackage(): bool
    {
        return $this->per_package && ! $this->isUnlimited();
    }

    public function isUnlimited(): bool
    {
        return $this->uses_per_cycle === null;
    }

    public function usesLabel(bool $items = false): string
    {
        if ($this->isUnlimited()) {
            return 'À vontade';
        }

        if ($items) {
            return $this->uses_per_cycle === 1 ? '1 item por mês' : "{$this->uses_per_cycle} itens por mês";
        }

        if ($this->isPackage()) {
            return $this->uses_per_cycle === 1 ? 'Pacote de 1 atendimento' : "Pacote de {$this->uses_per_cycle} atendimentos";
        }

        if ($this->per_week) {
            return $this->uses_per_cycle === 1 ? '1 vez por semana' : "{$this->uses_per_cycle} vezes por semana";
        }

        return $this->uses_per_cycle === 1 ? '1 vez por mês' : "{$this->uses_per_cycle} vezes por mês";
    }

    public const DAY_NAMES = [0 => 'domingo', 1 => 'segunda', 2 => 'terça', 3 => 'quarta', 4 => 'quinta', 5 => 'sexta', 6 => 'sábado'];

    public function isRestricted(): bool
    {
        return $this->weekdays !== null || $this->starts_at !== null;
    }

    public function startsAt(): ?string
    {
        return $this->starts_at ? substr($this->starts_at, 0, 5) : null;
    }

    public function endsAt(): ?string
    {
        return $this->ends_at ? substr($this->ends_at, 0, 5) : null;
    }

    public function allows(CarbonInterface $date, ?string $startTime = null, ?string $endTime = null): bool
    {
        if ($this->weekdays !== null && ! in_array($date->dayOfWeek, array_map('intval', $this->weekdays), true)) {
            return false;
        }

        if ($this->startsAt() === null || $startTime === null) {
            return true;
        }

        $start = substr($startTime, 0, 5);
        $end = substr($endTime ?? $startTime, 0, 5);

        return $start >= $this->startsAt() && $end <= $this->endsAt();
    }

    public function scheduleLabel(): ?string
    {
        if (! $this->isRestricted()) {
            return null;
        }

        $parts = [];

        if ($this->weekdays !== null && count($this->weekdays) < 7) {
            $parts[] = self::daysLabel($this->weekdays);
        }

        if ($this->startsAt() !== null) {
            $parts[] = 'das '.$this->startsAt().' às '.$this->endsAt();
        }

        if (! $parts) {
            return null;
        }

        return mb_strtoupper(mb_substr(implode(', ', $parts), 0, 1)).mb_substr(implode(', ', $parts), 1);
    }

    public static function daysLabel(array $weekdays): string
    {
        $order = [1, 2, 3, 4, 5, 6, 0];
        $chosen = array_values(array_filter($order, fn (int $day) => in_array($day, array_map('intval', $weekdays), true)));
        $runs = [];

        foreach ($chosen as $day) {
            $position = array_search($day, $order, true);
            $last = count($runs) - 1;

            if ($last >= 0 && array_search(end($runs[$last]), $order, true) === $position - 1) {
                $runs[$last][] = $day;
            } else {
                $runs[] = [$day];
            }
        }

        $names = [];

        foreach ($runs as $run) {
            if (count($run) >= 3) {
                $names[] = self::DAY_NAMES[$run[0]].' a '.self::DAY_NAMES[end($run)];
            } else {
                foreach ($run as $day) {
                    $names[] = self::DAY_NAMES[$day];
                }
            }
        }

        if (count($names) === 1) {
            return $names[0];
        }

        return implode(', ', array_slice($names, 0, -1)).' e '.end($names);
    }

    public function scopeActive($query)
    {
        return $query->where('active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }
}

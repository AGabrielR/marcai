<?php

namespace App\Models;

use App\Enums\PromotionDiscountType;
use App\Enums\PromotionWindow;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Promotion extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'name',
        'description',
        'discount_type',
        'discount_value',
        'applies_by',
        'starts_on',
        'ends_on',
        'code',
        'max_uses',
        'active',
    ];

    protected $casts = [
        'discount_type' => PromotionDiscountType::class,
        'discount_value' => 'decimal:2',
        'applies_by' => PromotionWindow::class,
        'starts_on' => 'date',
        'ends_on' => 'date',
        'max_uses' => 'integer',
        'active' => 'boolean',
    ];

    public function setCodeAttribute($value): void
    {
        $code = strtoupper(trim((string) $value));
        $this->attributes['code'] = $code === '' ? null : $code;
    }

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'promotion_service');
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function discountLabel(): string
    {
        if ($this->discount_type === PromotionDiscountType::Percentual) {
            return '-'.rtrim(rtrim(number_format((float) $this->discount_value, 2, ',', ''), '0'), ',').'%';
        }

        return '-R$ '.number_format((float) $this->discount_value, 2, ',', '.');
    }

    public function scopeActive($query)
    {
        return $query->where('active', true);
    }
}

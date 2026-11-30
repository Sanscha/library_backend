<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MessMenu extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'library_id',
        'plan_name',
        'meal_type',
        'diet_category',
        'price_per_month',
        'price_per_meal',
        'menu_items',
        'delivery_available',
        'is_active',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_per_month' => 'decimal:2',
            'price_per_meal' => 'decimal:2',
            'menu_items' => 'array',
            'delivery_available' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Get the mess listing this menu / plan belongs to.
     */
    public function library(): BelongsTo
    {
        return $this->belongsTo(Library::class);
    }

    /**
     * Scope to only active mess plans.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}

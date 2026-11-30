<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HostelRoom extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'library_id',
        'room_number',
        'room_type',
        'total_beds',
        'available_beds',
        'rent_per_bed',
        'deposit_amount',
        'is_ac',
        'has_attached_bathroom',
        'has_balcony',
        'amenities',
        'status',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'total_beds' => 'integer',
            'available_beds' => 'integer',
            'rent_per_bed' => 'decimal:2',
            'deposit_amount' => 'decimal:2',
            'is_ac' => 'boolean',
            'has_attached_bathroom' => 'boolean',
            'has_balcony' => 'boolean',
            'amenities' => 'array',
        ];
    }

    /**
     * Get the hostel listing this room belongs to.
     */
    public function library(): BelongsTo
    {
        return $this->belongsTo(Library::class);
    }

    /**
     * Scope to rooms with available beds.
     */
    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('status', 'available')->where('available_beds', '>', 0);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    use HasFactory;

    /**
     * Standard category slugs supported across the platform.
     */
    public const SLUG_LIBRARY = 'library';

    public const SLUG_CLASSES = 'classes';

    public const SLUG_HOSTEL = 'hostel';

    public const SLUG_MESS = 'mess';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
        'icon',
        'description',
        'badge_text',
        'color',
        'is_active',
        'sort_order',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var list<string>
     */
    protected $appends = [
        'listings_count',
        'supports_seat_booking',
        'requires_payment',
        'display_type',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * Get listings count accessor alias.
     */
    public function getListingsCountAttribute(): int
    {
        return (int) ($this->attributes['libraries_count'] ?? $this->libraries()->count());
    }

    /**
     * Only Study Library supports paid seat booking.
     */
    public function getSupportsSeatBookingAttribute(): bool
    {
        return $this->slug === self::SLUG_LIBRARY;
    }

    /**
     * Only Study Library requires payment for bookings/onboarding.
     */
    public function getRequiresPaymentAttribute(): bool
    {
        return $this->slug === self::SLUG_LIBRARY;
    }

    /**
     * Display mode in app: seat_booking for library, banner for all other categories.
     */
    public function getDisplayTypeAttribute(): string
    {
        return $this->slug === self::SLUG_LIBRARY ? 'seat_booking' : 'banner';
    }

    /**
     * Get all listings / libraries belonging to this category.
     */
    public function libraries(): HasMany
    {
        return $this->hasMany(Library::class, 'category_id');
    }

    /**
     * Scope to active categories ordered by sort_order.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order', 'asc');
    }

    /**
     * Seed or get the standard platform categories.
     *
     * @return array<string, self>
     */
    public static function seedDefaults(): array
    {
        $definitions = [
            self::SLUG_LIBRARY => [
                'name' => 'Study Library',
                'slug' => self::SLUG_LIBRARY,
                'icon' => 'local_library_rounded',
                'description' => 'Quiet, air-conditioned study spaces, reading rooms & reserved desk seats.',
                'badge_text' => 'Quiet Study',
                'color' => '#FF6B00', // Sunset Orange
                'sort_order' => 1,
            ],
            self::SLUG_CLASSES => [
                'name' => 'Coaching Classes',
                'slug' => self::SLUG_CLASSES,
                'icon' => 'school_rounded',
                'description' => 'Competitive exam institutes, UPSC/MPSC coaching, foundation batches & tuition.',
                'badge_text' => 'Top Batches',
                'color' => '#6366F1', // Indigo
                'sort_order' => 2,
            ],
            self::SLUG_HOSTEL => [
                'name' => 'Hostel & PG',
                'slug' => self::SLUG_HOSTEL,
                'icon' => 'hotel_rounded',
                'description' => 'Verified student hostels, PG rooms, single/sharing occupancy with food & Wi-Fi.',
                'badge_text' => 'Verified Stay',
                'color' => '#10B981', // Emerald
                'sort_order' => 3,
            ],
            self::SLUG_MESS => [
                'name' => 'Mess & Dining',
                'slug' => self::SLUG_MESS,
                'icon' => 'restaurant_rounded',
                'description' => 'Nutritious student tiffin services, monthly mess diet & daily hygienic meals.',
                'badge_text' => 'Hygienic Diet',
                'color' => '#F59E0B', // Amber
                'sort_order' => 4,
            ],
        ];

        $results = [];
        foreach ($definitions as $slug => $data) {
            $results[$slug] = static::firstOrCreate(
                ['slug' => $slug],
                $data
            );
        }

        return $results;
    }
}

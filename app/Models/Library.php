<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Library extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'category_id',
        'category',
        'name',
        'slug',
        'image',
        'gallery',
        'address',
        'city',
        'state',
        'pincode',
        'latitude',
        'longitude',
        'phone',
        'email',
        'description',
        'amenities',
        'operating_hours',
        'total_seats',
        'courses_offered',
        'batch_timings',
        'demo_class_available',
        'faculty_details',
        'hostel_type',
        'room_types',
        'monthly_rent_starting',
        'security_deposit',
        'curfew_time',
        'food_included',
        'mess_type',
        'meal_offerings',
        'monthly_mess_rate',
        'daily_diet_rate',
        'delivery_available',
        'contact_person',
        'website',
        'is_featured',
        'registration_fee',
        'payout_method',
        'payout_upi_id',
        'bank_account_number',
        'bank_ifsc',
        'bank_account_holder_name',
        'bank_name',
        'platform_commission_percent',
        'payment_status',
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
            'amenities' => 'array',
            'gallery' => 'array',
            'operating_hours' => 'array',
            'courses_offered' => 'array',
            'batch_timings' => 'array',
            'demo_class_available' => 'boolean',
            'room_types' => 'array',
            'monthly_rent_starting' => 'decimal:2',
            'security_deposit' => 'decimal:2',
            'food_included' => 'boolean',
            'meal_offerings' => 'array',
            'monthly_mess_rate' => 'decimal:2',
            'daily_diet_rate' => 'decimal:2',
            'delivery_available' => 'boolean',
            'is_featured' => 'boolean',
            'latitude' => 'float',
            'longitude' => 'float',
            'total_seats' => 'integer',
            'registration_fee' => 'decimal:2',
        ];
    }

    /**
     * Get the category this listing belongs to.
     */
    public function categoryModel(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    /**
     * Get all courses for coaching classes listings.
     */
    public function courses(): HasMany
    {
        return $this->hasMany(Course::class);
    }

    /**
     * Get all hostel rooms for hostel/PG listings.
     */
    public function hostelRooms(): HasMany
    {
        return $this->hasMany(HostelRoom::class);
    }

    /**
     * Get all mess meal plans for mess listings.
     */
    public function messMenus(): HasMany
    {
        return $this->hasMany(MessMenu::class);
    }

    /**
     * Scope query by category string.
     */
    public function scopeOfCategory(Builder $query, ?string $cat): Builder
    {
        if (empty($cat) || $cat === 'all') {
            return $query;
        }

        return $query->where('category', $cat);
    }

    /**
     * Get the owner/manager user for this library.
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Get all seats belonging to this library.
     */
    public function seats(): HasMany
    {
        return $this->hasMany(Seat::class);
    }

    /**
     * Get available/empty seats.
     */
    public function availableSeats(): HasMany
    {
        return $this->hasMany(Seat::class)->where('status', 'available');
    }

    /**
     * Get occupied seats.
     */
    public function occupiedSeats(): HasMany
    {
        return $this->hasMany(Seat::class)->where('status', 'occupied');
    }

    /**
     * Get all payments associated with this library.
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Get all payouts transferred to this library owner.
     */
    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class);
    }

    /**
     * Check if this library has valid payout credentials configured.
     */
    public function hasPayoutDetailsConfigured(): bool
    {
        if ($this->payout_method === 'bank_transfer') {
            return ! empty($this->bank_account_number) && ! empty($this->bank_ifsc);
        }

        return ! empty($this->payout_upi_id);
    }

    /**
     * Get all membership pricing plans configured for this library.
     */
    public function plans(): HasMany
    {
        return $this->hasMany(Plan::class);
    }

    /**
     * Get all facilities for this library.
     */
    public function facilities(): HasMany
    {
        return $this->hasMany(Facility::class);
    }

    /**
     * Get all notices and rules for this library.
     */
    public function notices(): HasMany
    {
        return $this->hasMany(Notice::class);
    }

    /**
     * Get all complaints for this library.
     */
    public function complaints(): HasMany
    {
        return $this->hasMany(Complaint::class);
    }

    /**
     * Helper to generate a unique slug.
     */
    public static function createUniqueSlug(string $name): string
    {
        $base = Str::slug($name);
        $slug = $base;
        $count = 1;

        while (static::where('slug', $slug)->exists()) {
            $slug = "{$base}-{$count}";
            $count++;
        }

        return $slug;
    }

    /**
     * Scope to find nearby libraries given latitude and longitude.
     */
    public function scopeNearby(Builder $query, ?float $lat, ?float $lng, float $radiusKm = 50): Builder
    {
        if ($lat === null || $lng === null) {
            return $query;
        }

        // Haversine formula calculation for distance in kilometers
        $haversine = '(6371 * acos(cos(radians(?)) * cos(radians(latitude)) * cos(radians(longitude) - radians(?)) + sin(radians(?)) * sin(radians(latitude))))';

        return $query->selectRaw("libraries.*, {$haversine} AS distance_km", [$lat, $lng, $lat])
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->having('distance_km', '<=', $radiusKm)
            ->orderBy('distance_km', 'asc');
    }
}

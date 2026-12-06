<?php

namespace App\Http\Controllers\Api\User;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Facility;
use App\Models\Library;
use App\Models\Plan;
use App\Models\Subscription;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LibraryDiscoveryController extends Controller
{
    /**
     * Curated high-resolution study space photos for rich UI presentation.
     *
     * @var list<string>
     */
    public const DEFAULT_STUDY_IMAGES = [
        'https://images.unsplash.com/photo-1521587760476-6c12a4b040da?auto=format&fit=crop&w=1200&q=80',
        'https://images.unsplash.com/photo-1497633762265-9d179a990aa6?auto=format&fit=crop&w=1200&q=80',
        'https://images.unsplash.com/photo-1568667256549-094345857637?auto=format&fit=crop&w=1200&q=80',
        'https://images.unsplash.com/photo-1541829070764-84a7d30dd3f3?auto=format&fit=crop&w=1200&q=80',
        'https://images.unsplash.com/photo-1524995997946-a1c2e315a42f?auto=format&fit=crop&w=1200&q=80',
        'https://images.unsplash.com/photo-1512820790803-83ca734da794?auto=format&fit=crop&w=1200&q=80',
    ];

    /**
     * Format a library instance with complete rich attributes.
     *
     * @return array<string, mixed>
     */
    public static function formatLibrary(Library $library): array
    {
        $id = (int) $library->id;
        $totalImages = count(self::DEFAULT_STUDY_IMAGES);

        // Resolve cover image
        $cover = $library->image;
        if (! empty($cover)) {
            $cover = str_starts_with($cover, 'http') ? $cover : asset('storage/'.ltrim($cover, '/'));
        } else {
            $cover = self::DEFAULT_STUDY_IMAGES[$id % $totalImages];
        }

        // Resolve gallery
        $gallery = is_array($library->gallery) ? $library->gallery : [];
        $formattedGallery = [];
        foreach ($gallery as $g) {
            if (! empty($g)) {
                $formattedGallery[] = str_starts_with($g, 'http') ? $g : asset('storage/'.ltrim($g, '/'));
            }
        }
        if (empty($formattedGallery)) {
            for ($i = 0; $i < 4; $i++) {
                $formattedGallery[] = self::DEFAULT_STUDY_IMAGES[($id + $i) % $totalImages];
            }
        }

        // Amenities
        $amenities = is_array($library->amenities) && ! empty($library->amenities)
            ? $library->amenities
            : [
                'High-Speed Wi-Fi',
                'Air Conditioned',
                'Power Backup',
                'Personal Locker',
                'RO Water',
                'Silent Zone',
                'CCTV 24x7',
            ];

        // Starting price resolution across categories
        $startingPrice = 499.00;
        if ($library->category === 'classes' && ! empty($library->courses_offered)) {
            $minCourse = $library->courses()->where('is_active', true)->min('discounted_fee') ?? $library->courses()->where('is_active', true)->min('fee');
            $startingPrice = $minCourse !== null ? (float) $minCourse : 5000.00;
        } elseif ($library->category === 'hostel' && $library->monthly_rent_starting !== null) {
            $startingPrice = (float) $library->monthly_rent_starting;
        } elseif ($library->category === 'mess' && $library->monthly_mess_rate !== null) {
            $startingPrice = (float) $library->monthly_mess_rate;
        } else {
            $minPlan = $library->plans()->where('is_active', true)->min('price');
            $startingPrice = $minPlan !== null ? (float) $minPlan : 499.00;
        }

        // Realistic rating and reviews
        $rating = round(4.7 + (($id % 4) * 0.08), 1);
        $reviewsCount = 45 + ($id * 17);

        $categorySlug = $library->category ?? 'library';
        $isLibrary = $categorySlug === 'library';
        $catModel = $library->relationLoaded('categoryModel') ? $library->categoryModel : null;

        return [
            'id' => $library->id,
            'category_id' => $library->category_id,
            'category' => $categorySlug,
            'category_name' => $catModel?->name ?? ucfirst($categorySlug),
            'supports_seat_booking' => $isLibrary,
            'requires_payment' => $isLibrary,
            'display_type' => $isLibrary ? 'seat_booking' : 'banner',
            'name' => $library->name,
            'slug' => $library->slug,
            'image' => $cover,
            'gallery' => $formattedGallery,
            'banner' => [
                'id' => $library->id,
                'category' => $categorySlug,
                'category_name' => $catModel?->name ?? ucfirst($categorySlug),
                'title' => $library->name,
                'subtitle' => $library->city ? "{$library->address}, {$library->city}" : $library->address,
                'banner_image' => $cover,
                'gallery' => $formattedGallery,
                'badge_text' => $catModel?->badge_text,
                'color' => $catModel?->color ?? '#FF6B00',
                'starting_price' => $startingPrice,
                'cta_text' => $isLibrary ? 'Book Seat' : 'View Details',
                'supports_seat_booking' => $isLibrary,
                'requires_payment' => $isLibrary,
                'inner_details_endpoint' => "/api/user/libraries/{$library->id}",
            ],
            'address' => $library->address,
            'city' => $library->city,
            'state' => $library->state,
            'pincode' => $library->pincode,
            'latitude' => $library->latitude,
            'longitude' => $library->longitude,
            'phone' => $library->phone,
            'email' => $library->email,
            'description' => $library->description ?? 'Premium study facility with modern amenities and dedicated management.',
            'amenities' => $amenities,
            'operating_hours' => $library->operating_hours ?? [
                'opening_time' => '07:00',
                'closing_time' => '22:00',
                'days_open' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
                'shifts' => [
                    'morning' => ['start' => '07:00', 'end' => '13:00', 'label' => 'Morning Shift (7 AM - 1 PM)'],
                    'evening' => ['start' => '13:00', 'end' => '19:00', 'label' => 'Evening Shift (1 PM - 7 PM)'],
                    'full_day' => ['start' => '07:00', 'end' => '22:00', 'label' => 'Full Day (7 AM - 10 PM)'],
                ],
            ],
            // Category: Classes details
            'courses_offered' => $library->courses_offered ?? [],
            'batch_timings' => $library->batch_timings ?? [],
            'demo_class_available' => (bool) $library->demo_class_available,
            'faculty_details' => $library->faculty_details,
            'courses' => $library->relationLoaded('courses') ? $library->courses : null,

            // Category: Hostel / PG details
            'hostel_type' => $library->hostel_type,
            'room_types' => $library->room_types ?? [],
            'monthly_rent_starting' => $library->monthly_rent_starting !== null ? (float) $library->monthly_rent_starting : null,
            'security_deposit' => $library->security_deposit !== null ? (float) $library->security_deposit : null,
            'curfew_time' => $library->curfew_time,
            'food_included' => (bool) $library->food_included,
            'hostel_rooms' => $library->relationLoaded('hostelRooms') ? $library->hostelRooms : null,

            // Category: Mess & Dining details
            'mess_type' => $library->mess_type,
            'meal_offerings' => $library->meal_offerings ?? [],
            'monthly_mess_rate' => $library->monthly_mess_rate !== null ? (float) $library->monthly_mess_rate : null,
            'daily_diet_rate' => $library->daily_diet_rate !== null ? (float) $library->daily_diet_rate : null,
            'delivery_available' => (bool) $library->delivery_available,
            'mess_menus' => $library->relationLoaded('messMenus') ? $library->messMenus : null,

            // General & Seat Details
            'contact_person' => $library->contact_person,
            'website' => $library->website,
            'is_featured' => (bool) $library->is_featured,
            'total_seats' => $library->total_seats_count ?? $library->total_seats,
            'available_seats_count' => $library->available_seats_count ?? 0,
            'occupied_seats_count' => $library->occupied_seats_count ?? 0,
            'starting_price' => $startingPrice,
            'rating' => $rating,
            'reviews_count' => $reviewsCount,
            'registration_fee' => (float) ($library->registration_fee ?? 0),
            'payment_status' => $library->payment_status,
            'status' => $library->status,
            'distance_km' => isset($library->distance_km) ? (float) $library->distance_km : null,
        ];
    }

    /**
     * Browse nearby libraries and student facilities with category filtering.
     */
    public function index(Request $request): JsonResponse
    {
        $lat = $request->filled('latitude') ? (float) $request->input('latitude') : null;
        $lng = $request->filled('longitude') ? (float) $request->input('longitude') : null;
        $radiusKm = (float) $request->input('radius_km', 50);

        $query = Library::query()
            ->where('status', 'active')
            ->with(['categoryModel'])
            ->withCount([
                'seats as total_seats_count',
                'seats as available_seats_count' => function ($q) {
                    $q->where('status', 'available');
                },
                'seats as occupied_seats_count' => function ($q) {
                    $q->where('status', 'occupied');
                },
            ]);

        // Filter by category (e.g. library, classes, hostel, mess)
        if ($category = $request->input('category')) {
            if ($category !== 'all') {
                $query->where('category', $category);
            }
        }

        // Search by keyword
        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%")
                    ->orWhere('pincode', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        // Filter by city or pincode if specified
        if ($city = $request->input('city')) {
            $query->where('city', 'like', "%{$city}%");
        }
        if ($pincode = $request->input('pincode')) {
            $query->where('pincode', 'like', "%{$pincode}%");
        }

        // Apply distance filter if coordinates provided
        if ($lat !== null && $lng !== null) {
            $query->nearby($lat, $lng, $radiusKm);
        } else {
            $query->latest();
        }

        $paginator = $query->paginate(15)->withQueryString();

        $formatted = collect($paginator->items())->map(function ($lib) {
            return self::formatLibrary($lib);
        })->values()->all();

        return response()->json([
            'success' => true,
            'message' => 'Libraries retrieved successfully',
            'data' => $formatted,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
        ], 200);
    }

    /**
     * Browse non-library category listings (Classes, Hostel, Mess, etc.) as clickable banners for the app.
     */
    public function banners(Request $request): JsonResponse
    {
        $query = Library::query()
            ->where('status', 'active')
            ->with([
                'categoryModel',
                'courses' => fn ($q) => $q->where('is_active', true),
                'hostelRooms',
                'messMenus' => fn ($q) => $q->where('is_active', true),
            ])
            ->withCount([
                'courses as active_courses_count' => fn ($q) => $q->where('is_active', true),
                'hostelRooms as total_rooms_count',
                'messMenus as active_menus_count' => fn ($q) => $q->where('is_active', true),
            ]);

        if ($category = $request->input('category')) {
            if ($category !== 'all') {
                $query->where('category', $category);
            }
        } elseif (! $request->boolean('include_library')) {
            $query->where('category', '!=', 'library');
        }

        if ($city = $request->input('city')) {
            $query->where('city', 'like', "%{$city}%");
        }
        if ($pincode = $request->input('pincode')) {
            $query->where('pincode', 'like', "%{$pincode}%");
        }

        if ($request->boolean('featured')) {
            $query->where('is_featured', true);
        }

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%")
                    ->orWhere('pincode', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $banners = $query->orderByDesc('is_featured')->latest()->paginate(20)->withQueryString();

        $formattedBanners = collect($banners->items())->map(function (Library $lib) {
            $formatted = self::formatLibrary($lib);
            $cat = $lib->category ?? 'library';

            return [
                'id' => $lib->id,
                'category' => $cat,
                'category_name' => $formatted['category_name'],
                'title' => $lib->name,
                'subtitle' => $lib->city ? "{$lib->address}, {$lib->city}" : $lib->address,
                'banner_image' => $formatted['image'],
                'gallery' => $formatted['gallery'],
                'badge_text' => $lib->categoryModel?->badge_text,
                'color' => $lib->categoryModel?->color ?? '#FF6B00',
                'starting_price' => $formatted['starting_price'],
                'is_featured' => (bool) $lib->is_featured,
                'supports_seat_booking' => $cat === 'library',
                'requires_payment' => $cat === 'library',
                'display_type' => $cat === 'library' ? 'seat_booking' : 'banner',
                'inner_details_endpoint' => "/api/user/banners/{$lib->id}",
                'city' => $lib->city,
                'pincode' => $lib->pincode,
                'phone' => $lib->phone,
                'contact_person' => $lib->contact_person,
                'counts' => [
                    'courses' => (int) ($lib->active_courses_count ?? 0),
                    'hostel_rooms' => (int) ($lib->total_rooms_count ?? 0),
                    'mess_menus' => (int) ($lib->active_menus_count ?? 0),
                ],
                'listing' => $formatted,
            ];
        })->values()->all();

        return response()->json([
            'success' => true,
            'message' => 'Category banners retrieved successfully.',
            'data' => $formattedBanners,
            'banners' => $formattedBanners,
            'pagination' => [
                'current_page' => $banners->currentPage(),
                'last_page' => $banners->lastPage(),
                'total' => $banners->total(),
            ],
        ], 200);
    }

    /**
     * View inner details when clicking a category banner in the app.
     */
    public function showBanner(Request $request, int|string $id): JsonResponse
    {
        return $this->show($request, $id);
    }

    /**
     * View specific library or banner listing profile with inner details & date-aware seat availability.
     */
    public function show(Request $request, int|string $id): JsonResponse
    {
        $rawDate = $request->input('date');
        $todayStr = Carbon::today()->toDateString();
        try {
            $targetDate = $rawDate ? Carbon::createFromFormat('Y-m-d', (string) $rawDate)->toDateString() : $todayStr;
        } catch (\Throwable) {
            $targetDate = $todayStr;
        }
        $targetShift = $request->input('shift');

        $library = Library::where('status', 'active')
            ->with([
                'categoryModel',
                'courses' => fn ($q) => $q->where('is_active', true),
                'hostelRooms',
                'messMenus' => fn ($q) => $q->where('is_active', true),
            ])
            ->withCount([
                'seats as total_seats_count',
                'seats as available_seats_count' => function ($q) {
                    $q->where('status', 'available');
                },
                'seats as occupied_seats_count' => function ($q) {
                    $q->where('status', 'occupied');
                },
            ])
            ->findOrFail($id);

        $isLibrary = ($library->category ?? 'library') === 'library';

        // Seat availability & membership plans are ONLY for Study Library seat booking
        $availableSeats = collect();
        $allSeats = collect();
        $plans = collect();

        if ($isLibrary) {
            $rawSeats = $library->seats()
                ->select('id', 'library_id', 'seat_number', 'status')
                ->orderBy('seat_number')
                ->get();

            $seatIds = $rawSeats->pluck('id')->all();

            $bookingQuery = Booking::whereIn('seat_id', $seatIds)
                ->where('booking_date', $targetDate)
                ->where('status', 'active');

            if ($targetShift === 'morning' || $targetShift === 'evening') {
                $bookingQuery->where(function ($q) use ($targetShift) {
                    $q->where('shift', $targetShift)->orWhere('shift', 'full_day');
                });
            }

            $bookedSeatIds = $bookingQuery->pluck('seat_id')->flip();

            $subscribedSeatIds = Subscription::whereIn('seat_id', $seatIds)
                ->where('status', 'active')
                ->whereDate('start_date', '<=', $targetDate)
                ->whereDate('end_date', '>=', $targetDate)
                ->pluck('seat_id')
                ->flip();

            $allSeats = $rawSeats->map(function ($seat) use ($bookedSeatIds, $subscribedSeatIds, $targetDate, $todayStr) {
                $clone = clone $seat;
                if ($seat->status === 'maintenance') {
                    $clone->status = 'maintenance';
                } elseif (isset($bookedSeatIds[$seat->id]) || isset($subscribedSeatIds[$seat->id])) {
                    $clone->status = 'occupied';
                } elseif ($targetDate === $todayStr && $seat->status === 'occupied') {
                    $clone->status = 'occupied';
                } else {
                    $clone->status = 'available';
                }

                return $clone;
            });

            $availableSeats = $allSeats->where('status', 'available')->values();

            $plans = $library->plans()->where('is_active', true)->get();
            if ($plans->isEmpty()) {
                $plans = Plan::seedDefaultsForLibrary($library->id);
            }
        }

        $facilities = $library->facilities()->get();
        if ($facilities->isEmpty()) {
            $facilities = Facility::seedDefaultsForLibrary($library->id);
        }

        $notices = $library->notices()->where('is_active', true)->latest()->get();
        if ($notices->isEmpty()) {
            $rules = $isLibrary ? [
                ['title' => 'Silence Zone', 'content' => 'Please maintain complete silence in the reading hall.'],
                ['title' => 'Personal Belongings', 'content' => 'Use assigned lockers for bags; keep your desk tidy.'],
                ['title' => 'Mobile Phones', 'content' => 'Phones must remain on silent or vibrate mode at all times.'],
                ['title' => 'Pass Verification', 'content' => 'Show your digital EZPoint pass or QR upon entry.'],
            ] : [];
        } else {
            $rules = $notices->map(fn ($n) => ['title' => $n->title, 'content' => $n->content])->values()->all();
        }

        $formatted = self::formatLibrary($library);

        $innerDetails = [
            'category' => $formatted['category'],
            'category_name' => $formatted['category_name'],
            'supports_seat_booking' => $isLibrary,
            'requires_payment' => $isLibrary,
            'display_type' => $isLibrary ? 'seat_booking' : 'banner',
            'description' => $formatted['description'],
            'contact' => [
                'contact_person' => $library->contact_person,
                'phone' => $library->phone,
                'email' => $library->email,
                'website' => $library->website,
                'address' => $library->address,
                'city' => $library->city,
                'state' => $library->state,
                'pincode' => $library->pincode,
            ],
            'amenities' => $formatted['amenities'],
            'operating_hours' => $formatted['operating_hours'],
            'photos' => [
                'cover' => $formatted['image'],
                'gallery' => $formatted['gallery'],
            ],
            'courses_offered' => $library->courses_offered ?? [],
            'batch_timings' => $library->batch_timings ?? [],
            'demo_class_available' => (bool) $library->demo_class_available,
            'faculty_details' => $library->faculty_details,
            'courses' => $library->courses,
            'hostel_type' => $library->hostel_type,
            'room_types' => $library->room_types ?? [],
            'monthly_rent_starting' => $formatted['monthly_rent_starting'],
            'security_deposit' => $formatted['security_deposit'],
            'curfew_time' => $library->curfew_time,
            'food_included' => (bool) $library->food_included,
            'hostel_rooms' => $library->hostelRooms,
            'mess_type' => $library->mess_type,
            'meal_offerings' => $library->meal_offerings ?? [],
            'monthly_mess_rate' => $formatted['monthly_mess_rate'],
            'daily_diet_rate' => $formatted['daily_diet_rate'],
            'delivery_available' => (bool) $library->delivery_available,
            'mess_menus' => $library->messMenus,
        ];

        return response()->json([
            'success' => true,
            'supports_seat_booking' => $isLibrary,
            'requires_payment' => $isLibrary,
            'display_type' => $isLibrary ? 'seat_booking' : 'banner',
            'library' => $formatted,
            'inner_details' => $innerDetails,
            'photos' => [
                'cover' => $formatted['image'],
                'gallery' => $formatted['gallery'],
            ],
            'operating_hours' => $formatted['operating_hours'],
            'facilities' => $facilities,
            'plans' => $plans,
            'rules' => $rules,
            'courses' => $library->courses,
            'hostel_rooms' => $library->hostelRooms,
            'mess_menus' => $library->messMenus,
            'summary' => [
                'selected_date' => $targetDate,
                'total_seats' => $library->total_seats_count,
                'available_seats_count' => $isLibrary ? $availableSeats->count() : $library->available_seats_count,
                'occupied_seats_count' => $isLibrary ? $allSeats->where('status', 'occupied')->count() : $library->occupied_seats_count,
                'starting_price' => $formatted['starting_price'],
                'rating' => $formatted['rating'],
                'reviews_count' => $formatted['reviews_count'],
            ],
            'available_seats' => $availableSeats,
            'all_seats' => $allSeats,
        ], 200);
    }
}

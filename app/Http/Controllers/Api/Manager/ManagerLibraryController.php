<?php

namespace App\Http\Controllers\Api\Manager;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Course;
use App\Models\Facility;
use App\Models\Library;
use App\Models\Plan;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ManagerLibraryController extends Controller
{
    /**
     * Get manager's library full profile including photos, timings, facilities, and seat summary.
     */
    public function getProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        $library = $user->library;

        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No library linked to this manager account.',
            ], 404);
        }

        $category = $library->category ?? 'library';
        $isLibrary = $category === 'library';

        // Ensure facilities are initialized
        $facilities = $library->facilities()->get();
        if ($facilities->isEmpty()) {
            $facilities = Facility::seedDefaultsForLibrary($library->id);
        }

        // Ensure membership pricing plans are initialized ONLY for Study Library
        $plans = collect();
        if ($isLibrary) {
            $plans = $library->plans()->orderBy('duration_days')->get();
            if ($plans->isEmpty()) {
                $plans = Plan::seedDefaultsForLibrary($library->id);
            }
        }

        $seats = $isLibrary ? $library->seats : collect();
        $seatStats = [
            'total_seats' => $seats->count(),
            'available_seats' => $seats->where('status', 'available')->count(),
            'occupied_seats' => $seats->where('status', 'occupied')->count(),
            'reserved_seats' => $seats->where('status', 'reserved')->count(),
            'maintenance_seats' => $seats->where('status', 'maintenance')->count(),
            'occupancy_percentage' => $seats->count() > 0
                ? round((($seats->whereIn('status', ['occupied', 'reserved'])->count()) / $seats->count()) * 100, 1)
                : 0,
        ];

        $library->loadMissing(['categoryModel', 'courses', 'hostelRooms', 'messMenus']);
        $photos = $this->formatPhotosPayload($library);
        $avatarUrl = $user->avatar
            ? (str_starts_with($user->avatar, 'http') ? $user->avatar : asset('storage/'.ltrim($user->avatar, '/')))
            : null;

        return response()->json([
            'success' => true,
            'category' => $category,
            'category_info' => $library->categoryModel,
            'supports_seat_booking' => $isLibrary,
            'requires_payment' => $isLibrary,
            'display_type' => $isLibrary ? 'seat_booking' : 'banner',
            'library' => $library,
            'owner' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'avatar' => $user->avatar,
                'avatar_url' => $avatarUrl,
                'email_verified' => $user->isEmailVerified(),
            ],
            'photos' => [
                'cover_image' => $photos['cover_image_url'],
                'cover_path' => $library->image,
                'gallery' => $library->gallery ?? [],
                'gallery_urls' => $photos['gallery_urls'],
                'total_gallery_count' => $photos['total_gallery_count'],
            ],
            'operating_hours' => $library->operating_hours ?? $this->getDefaultOperatingHours(),
            'facilities' => $facilities,
            'plans' => $plans,
            'courses' => $library->courses,
            'hostel_rooms' => $library->hostelRooms,
            'mess_menus' => $library->messMenus,
            'seat_statistics' => $seatStats,
        ], 200);
    }

    /**
     * Update library listing details (Name, Address, Contact, Description, Amenities).
     */
    public function updateListing(Request $request): JsonResponse
    {
        $user = $request->user();
        $library = $user->library;

        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No library linked to this manager account.',
            ], 404);
        }

        $fields = $request->validate([
            'category' => 'nullable|string|exists:categories,slug',
            'name' => 'sometimes|required|string|max:255',
            'address' => 'sometimes|required|string',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'pincode' => 'nullable|string|max:20',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'phone' => 'nullable|string|max:25',
            'email' => 'nullable|email|max:150',
            'description' => 'nullable|string',
            'amenities' => 'nullable',
            // Classes fields
            'courses_offered' => 'nullable',
            'batch_timings' => 'nullable',
            'demo_class_available' => 'nullable|boolean',
            'faculty_details' => 'nullable|string',
            // Hostel fields
            'hostel_type' => 'nullable|string|in:boys,girls,co_ed',
            'room_types' => 'nullable',
            'monthly_rent_starting' => 'nullable|numeric',
            'security_deposit' => 'nullable|numeric',
            'curfew_time' => 'nullable|string',
            'food_included' => 'nullable|boolean',
            // Mess fields
            'mess_type' => 'nullable|string|in:pure_veg,veg_non_veg,jain',
            'meal_offerings' => 'nullable',
            'monthly_mess_rate' => 'nullable|numeric',
            'daily_diet_rate' => 'nullable|numeric',
            'delivery_available' => 'nullable|boolean',
            // General
            'contact_person' => 'nullable|string|max:150',
            'website' => 'nullable|string|max:255',
        ]);

        if (isset($fields['category'])) {
            $library->category = $fields['category'];
            $cat = Category::where('slug', $fields['category'])->first();
            if ($cat) {
                $library->category_id = $cat->id;
            }
        }

        if (isset($fields['name']) && $fields['name'] !== $library->name) {
            $library->name = $fields['name'];
        }

        if (isset($fields['address'])) {
            $library->address = $fields['address'];
        }
        if (array_key_exists('city', $fields)) {
            $library->city = $fields['city'];
        }
        if (array_key_exists('state', $fields)) {
            $library->state = $fields['state'];
        }
        if (array_key_exists('pincode', $fields)) {
            $library->pincode = $fields['pincode'];
        }
        if (array_key_exists('latitude', $fields)) {
            $library->latitude = $fields['latitude'];
        }
        if (array_key_exists('longitude', $fields)) {
            $library->longitude = $fields['longitude'];
        }
        if (array_key_exists('phone', $fields)) {
            $library->phone = $fields['phone'];
        }
        if (array_key_exists('email', $fields)) {
            $library->email = $fields['email'];
        }
        if (array_key_exists('description', $fields)) {
            $library->description = $fields['description'];
        }

        // Classes attributes
        if (array_key_exists('courses_offered', $fields)) {
            $library->courses_offered = $this->resolveListField($fields['courses_offered']);
        }
        if (array_key_exists('batch_timings', $fields)) {
            $library->batch_timings = $this->resolveListField($fields['batch_timings']);
        }
        if (array_key_exists('demo_class_available', $fields)) {
            $library->demo_class_available = (bool) $fields['demo_class_available'];
        }
        if (array_key_exists('faculty_details', $fields)) {
            $library->faculty_details = $fields['faculty_details'];
        }

        // Hostel attributes
        if (array_key_exists('hostel_type', $fields)) {
            $library->hostel_type = $fields['hostel_type'];
        }
        if (array_key_exists('room_types', $fields)) {
            $library->room_types = $this->resolveListField($fields['room_types']);
        }
        if (array_key_exists('monthly_rent_starting', $fields)) {
            $library->monthly_rent_starting = $fields['monthly_rent_starting'];
        }
        if (array_key_exists('security_deposit', $fields)) {
            $library->security_deposit = $fields['security_deposit'];
        }
        if (array_key_exists('curfew_time', $fields)) {
            $library->curfew_time = $fields['curfew_time'];
        }
        if (array_key_exists('food_included', $fields)) {
            $library->food_included = (bool) $fields['food_included'];
        }

        // Mess attributes
        if (array_key_exists('mess_type', $fields)) {
            $library->mess_type = $fields['mess_type'];
        }
        if (array_key_exists('meal_offerings', $fields)) {
            $library->meal_offerings = $this->resolveListField($fields['meal_offerings']);
        }
        if (array_key_exists('monthly_mess_rate', $fields)) {
            $library->monthly_mess_rate = $fields['monthly_mess_rate'];
        }
        if (array_key_exists('daily_diet_rate', $fields)) {
            $library->daily_diet_rate = $fields['daily_diet_rate'];
        }
        if (array_key_exists('delivery_available', $fields)) {
            $library->delivery_available = (bool) $fields['delivery_available'];
        }

        // General
        if (array_key_exists('contact_person', $fields)) {
            $library->contact_person = $fields['contact_person'];
        }
        if (array_key_exists('website', $fields)) {
            $library->website = $fields['website'];
        }

        if (isset($fields['amenities'])) {
            $library->amenities = $this->resolveListField($fields['amenities']);
        }

        $library->save();
        $library->loadMissing(['categoryModel', 'courses', 'hostelRooms', 'messMenus']);

        return response()->json([
            'success' => true,
            'message' => 'Listing details updated successfully.',
            'library' => $library,
            'category' => $library->category ?? 'library',
            'supports_seat_booking' => ($library->category ?? 'library') === 'library',
            'display_type' => ($library->category ?? 'library') === 'library' ? 'seat_booking' : 'banner',
        ], 200);
    }

    /**
     * Get logged-in vendor's category details, items, and uploaded images.
     */
    public function getCategoryDetails(Request $request): JsonResponse
    {
        $library = $request->user()->library;

        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No listing linked to this vendor account.',
            ], 404);
        }

        $library->load(['categoryModel', 'courses', 'hostelRooms', 'messMenus', 'facilities']);
        $category = $library->category ?? 'library';
        $isLibrary = $category === 'library';

        return response()->json([
            'success' => true,
            'category' => $category,
            'category_info' => $library->categoryModel,
            'supports_seat_booking' => $isLibrary,
            'requires_payment' => $isLibrary,
            'display_type' => $isLibrary ? 'seat_booking' : 'banner',
            'library' => $library,
            'photos' => $this->formatPhotosPayload($library),
            'operating_hours' => $library->operating_hours ?? $this->getDefaultOperatingHours(),
            'facilities' => $library->facilities,
            'courses' => $library->courses,
            'hostel_rooms' => $library->hostelRooms,
            'mess_menus' => $library->messMenus,
        ], 200);
    }

    /**
     * Enter or edit logged-in vendor's category details (and optionally upload cover/banner + multiple gallery images).
     */
    public function updateCategoryDetails(Request $request): JsonResponse
    {
        $library = $request->user()->library;

        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No listing linked to this vendor account.',
            ], 404);
        }

        $fields = $request->validate([
            'category' => 'nullable|string|exists:categories,slug',
            'name' => 'sometimes|required|string|max:255',
            'address' => 'sometimes|required|string',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'pincode' => 'nullable|string|max:20',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'phone' => 'nullable|string|max:25',
            'email' => 'nullable|email|max:150',
            'description' => 'nullable|string',
            'amenities' => 'nullable',
            'contact_person' => 'nullable|string|max:150',
            'website' => 'nullable|string|max:255',
            'total_seats' => 'nullable|integer|min:0',
            'operating_hours' => 'nullable',
            // Classes
            'courses_offered' => 'nullable',
            'batch_timings' => 'nullable',
            'demo_class_available' => 'nullable|boolean',
            'faculty_details' => 'nullable|string',
            // Hostel
            'hostel_type' => 'nullable|string|in:boys,girls,co_ed',
            'room_types' => 'nullable',
            'monthly_rent_starting' => 'nullable|numeric|min:0',
            'security_deposit' => 'nullable|numeric|min:0',
            'curfew_time' => 'nullable|string|max:50',
            'food_included' => 'nullable|boolean',
            // Mess
            'mess_type' => 'nullable|string|in:pure_veg,veg_non_veg,jain',
            'meal_offerings' => 'nullable',
            'monthly_mess_rate' => 'nullable|numeric|min:0',
            'daily_diet_rate' => 'nullable|numeric|min:0',
            'delivery_available' => 'nullable|boolean',
            // Photos
            'cover_image' => 'nullable|file|image|max:10240',
            'banner_image' => 'nullable|file|image|max:10240',
            'cover_image_url' => 'nullable|string',
            'banner_image_url' => 'nullable|string',
            'gallery_photos.*' => 'nullable|file|image|max:10240',
            'images.*' => 'nullable|file|image|max:10240',
            'photos.*' => 'nullable|file|image|max:10240',
            'gallery_urls' => 'nullable|array',
            'gallery_urls.*' => 'string',
            'image_urls' => 'nullable|array',
            'image_urls.*' => 'string',
            'replace_gallery' => 'nullable|boolean',
        ]);

        if (isset($fields['category'])) {
            $library->category = $fields['category'];
            $cat = Category::where('slug', $fields['category'])->first();
            if ($cat) {
                $library->category_id = $cat->id;
            }
        }

        foreach (['name', 'address', 'city', 'state', 'pincode', 'latitude', 'longitude', 'phone', 'email', 'description', 'faculty_details', 'hostel_type', 'monthly_rent_starting', 'security_deposit', 'curfew_time', 'mess_type', 'monthly_mess_rate', 'daily_diet_rate', 'contact_person', 'website', 'total_seats'] as $scalarKey) {
            if (array_key_exists($scalarKey, $fields)) {
                $library->{$scalarKey} = $fields[$scalarKey];
            }
        }

        foreach (['demo_class_available', 'food_included', 'delivery_available'] as $boolKey) {
            if (array_key_exists($boolKey, $fields)) {
                $library->{$boolKey} = (bool) $fields[$boolKey];
            }
        }

        foreach (['amenities', 'courses_offered', 'batch_timings', 'room_types', 'meal_offerings'] as $listKey) {
            if (array_key_exists($listKey, $fields)) {
                $library->{$listKey} = $this->resolveListField($fields[$listKey]);
            }
        }

        if (array_key_exists('operating_hours', $fields)) {
            $op = $fields['operating_hours'];
            $library->operating_hours = is_string($op) ? (json_decode($op, true) ?? $library->operating_hours) : $op;
        }

        $this->processUploadedImages($request, $library);

        $library->save();
        $library->load(['categoryModel', 'courses', 'hostelRooms', 'messMenus']);

        $category = $library->category ?? 'library';
        $isLibrary = $category === 'library';

        return response()->json([
            'success' => true,
            'message' => 'Vendor category details saved successfully.',
            'category' => $category,
            'supports_seat_booking' => $isLibrary,
            'requires_payment' => $isLibrary,
            'display_type' => $isLibrary ? 'seat_booking' : 'banner',
            'library' => $library,
            'photos' => $this->formatPhotosPayload($library),
        ], 200);
    }

    /**
     * Upload & manage listing photos (Cover / Banner Image and Multiple Gallery Photos).
     */
    public function uploadPhotos(Request $request): JsonResponse
    {
        $user = $request->user();
        $library = $user->library;

        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No library linked to this manager account.',
            ], 404);
        }

        $request->validate([
            'cover_image' => 'nullable|file|image|max:10240',
            'banner_image' => 'nullable|file|image|max:10240',
            'cover_image_url' => 'nullable|string',
            'banner_image_url' => 'nullable|string',
            'gallery_photos.*' => 'nullable|file|image|max:10240',
            'images.*' => 'nullable|file|image|max:10240',
            'photos.*' => 'nullable|file|image|max:10240',
            'gallery_urls' => 'nullable|array',
            'gallery_urls.*' => 'string',
            'image_urls' => 'nullable|array',
            'image_urls.*' => 'string',
            'replace_gallery' => 'nullable|boolean',
        ]);

        $this->processUploadedImages($request, $library);
        $library->save();

        return response()->json([
            'success' => true,
            'message' => 'Listing photos updated successfully.',
            'photos' => $this->formatPhotosPayload($library),
            'library' => $library,
        ], 200);
    }

    /**
     * Process cover/banner and multiple gallery image uploads or URLs onto a listing.
     */
    protected function processUploadedImages(Request $request, Library $library): void
    {
        // 1. Handle Cover / Banner Photo
        if ($request->hasFile('cover_image')) {
            $library->image = $request->file('cover_image')->store('libraries', 'public');
        } elseif ($request->hasFile('banner_image')) {
            $library->image = $request->file('banner_image')->store('libraries', 'public');
        } elseif ($request->filled('cover_image_url')) {
            $library->image = $request->input('cover_image_url');
        } elseif ($request->filled('banner_image_url')) {
            $library->image = $request->input('banner_image_url');
        }

        // 2. Handle Multiple Gallery Photos (gallery_photos[], images[], photos[])
        $currentGallery = is_array($library->gallery) ? $library->gallery : [];
        if ($request->boolean('replace_gallery')) {
            $currentGallery = [];
        }

        foreach (['gallery_photos', 'images', 'photos'] as $fileKey) {
            if ($request->hasFile($fileKey)) {
                $files = $request->file($fileKey);
                if (! is_array($files)) {
                    $files = [$files];
                }
                foreach ($files as $file) {
                    if ($file && $file->isValid()) {
                        $currentGallery[] = $file->store('libraries/gallery', 'public');
                    }
                }
            }
        }

        foreach (['gallery_urls', 'image_urls'] as $urlKey) {
            if ($request->filled($urlKey) && is_array($request->input($urlKey))) {
                foreach ($request->input($urlKey) as $url) {
                    if (is_string($url) && trim($url) !== '' && ! in_array($url, $currentGallery, true)) {
                        $currentGallery[] = trim($url);
                    }
                }
            }
        }

        $library->gallery = array_values(array_unique($currentGallery));
    }

    /**
     * Build normalized photo URLs alongside raw paths for backward compatibility.
     *
     * @return array<string, mixed>
     */
    protected function formatPhotosPayload(Library $library): array
    {
        $cover = $library->image;
        $coverUrl = null;
        if (! empty($cover)) {
            $coverUrl = str_starts_with($cover, 'http') ? $cover : asset('storage/'.ltrim($cover, '/'));
        }

        $gallery = is_array($library->gallery) ? $library->gallery : [];
        $galleryUrls = array_map(function ($item) {
            return str_starts_with((string) $item, 'http') ? $item : asset('storage/'.ltrim((string) $item, '/'));
        }, $gallery);

        return [
            'cover_image' => $library->image,
            'cover_image_url' => $coverUrl,
            'gallery' => $gallery,
            'gallery_urls' => $galleryUrls,
            'total_gallery_count' => count($gallery),
        ];
    }

    /**
     * Parse array, JSON string, or comma-separated list cleanly.
     *
     * @return list<mixed>
     */
    protected function resolveListField(mixed $value): array
    {
        if (is_array($value)) {
            return array_values($value);
        }

        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '') {
                return [];
            }
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                return array_values($decoded);
            }

            return array_values(array_filter(array_map('trim', explode(',', $trimmed)), fn ($v) => $v !== ''));
        }

        return [];
    }

    /**
     * Delete a photo from library gallery or remove cover image.
     */
    public function deletePhoto(Request $request): JsonResponse
    {
        $user = $request->user();
        $library = $user->library;

        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No library linked to this manager account.',
            ], 404);
        }

        $fields = $request->validate([
            'photo_path' => 'nullable|string',
            'photo_url' => 'nullable|string',
            'remove_cover' => 'nullable|boolean',
        ]);

        if ($request->boolean('remove_cover')) {
            if ($library->image && Storage::disk('public')->exists($library->image)) {
                Storage::disk('public')->delete($library->image);
            }
            $library->image = null;
        }

        $target = $fields['photo_path'] ?? $fields['photo_url'] ?? null;
        if (! empty($target)) {
            // Normalize full storage URL to relative path if needed
            $storagePrefix = asset('storage').'/';
            $normalizedTarget = str_starts_with($target, $storagePrefix)
                ? substr($target, strlen($storagePrefix))
                : $target;

            $gallery = $library->gallery ?? [];

            $newGallery = array_filter($gallery, function ($item) use ($target, $normalizedTarget) {
                return $item !== $target && $item !== $normalizedTarget;
            });

            if (Storage::disk('public')->exists($normalizedTarget)) {
                Storage::disk('public')->delete($normalizedTarget);
            }

            $library->gallery = array_values($newGallery);
        }

        $library->save();

        return response()->json([
            'success' => true,
            'message' => 'Photo removed successfully.',
            'photos' => $this->formatPhotosPayload($library),
        ], 200);
    }

    /**
     * Get library operating timings & shifts.
     */
    public function getTimings(Request $request): JsonResponse
    {
        $user = $request->user();
        $library = $user->library;

        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No library linked to this manager account.',
            ], 404);
        }

        $timings = $library->operating_hours ?? $this->getDefaultOperatingHours();

        return response()->json([
            'success' => true,
            'library_name' => $library->name,
            'timings' => $timings,
        ], 200);
    }

    /**
     * Update library operating timings & shift hours.
     */
    public function updateTimings(Request $request): JsonResponse
    {
        $user = $request->user();
        $library = $user->library;

        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No library linked to this manager account.',
            ], 404);
        }

        $fields = $request->validate([
            'opening_time' => 'required|string',
            'closing_time' => 'required|string',
            'days_open' => 'nullable', // array or string e.g. ["Mon", "Tue"...] or "Mon-Sun"
            'shifts' => 'nullable|array',
            'shifts.morning' => 'nullable|array',
            'shifts.morning.start' => 'nullable|string',
            'shifts.morning.end' => 'nullable|string',
            'shifts.evening' => 'nullable|array',
            'shifts.evening.start' => 'nullable|string',
            'shifts.evening.end' => 'nullable|string',
            'shifts.full_day' => 'nullable|array',
            'shifts.full_day.start' => 'nullable|string',
            'shifts.full_day.end' => 'nullable|string',
            'notes' => 'nullable|string|max:500',
        ]);

        $defaultTimings = $this->getDefaultOperatingHours();

        $operatingHours = [
            'opening_time' => $fields['opening_time'],
            'closing_time' => $fields['closing_time'],
            'days_open' => $fields['days_open'] ?? $defaultTimings['days_open'],
            'shifts' => [
                'morning' => [
                    'start' => $fields['shifts']['morning']['start'] ?? '07:00',
                    'end' => $fields['shifts']['morning']['end'] ?? '13:00',
                    'label' => 'Morning Shift',
                ],
                'evening' => [
                    'start' => $fields['shifts']['evening']['start'] ?? '13:00',
                    'end' => $fields['shifts']['evening']['end'] ?? '19:00',
                    'label' => 'Evening Shift',
                ],
                'full_day' => [
                    'start' => $fields['shifts']['full_day']['start'] ?? '07:00',
                    'end' => $fields['shifts']['full_day']['end'] ?? '22:00',
                    'label' => 'Full Day',
                ],
            ],
            'notes' => $fields['notes'] ?? ($library->operating_hours['notes'] ?? 'Open 7 days a week.'),
            'updated_at' => Carbon::now()->toIso8601String(),
        ];

        $library->operating_hours = $operatingHours;
        $library->save();

        return response()->json([
            'success' => true,
            'message' => 'Library timings updated successfully.',
            'operating_hours' => $operatingHours,
            'library' => $library,
        ], 200);
    }

    /**
     * Get list of facilities/suvidha available in manager's library.
     */
    public function getFacilities(Request $request): JsonResponse
    {
        $user = $request->user();
        $library = $user->library;

        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No library linked to this manager account.',
            ], 404);
        }

        $facilities = $library->facilities()->orderBy('id')->get();
        if ($facilities->isEmpty()) {
            $facilities = Facility::seedDefaultsForLibrary($library->id);
        }

        $summary = [
            'total' => $facilities->count(),
            'available' => $facilities->where('status', 'available')->count(),
            'limited' => $facilities->where('status', 'limited')->count(),
            'maintenance' => $facilities->where('status', 'maintenance')->count(),
            'unavailable' => $facilities->where('status', 'unavailable')->count(),
        ];

        return response()->json([
            'success' => true,
            'library_name' => $library->name,
            'summary' => $summary,
            'facilities' => $facilities,
        ], 200);
    }

    /**
     * Add a custom facility to the manager's library.
     */
    public function storeFacility(Request $request): JsonResponse
    {
        $user = $request->user();
        $library = $user->library;

        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No library linked to this manager account.',
            ], 404);
        }

        $fields = $request->validate([
            'name' => 'required|string|max:255',
            'category' => 'required|in:wifi,charging,locker,ac_cooler,water,washroom_gents,washroom_ladies,other',
            'status' => 'nullable|in:available,limited,unavailable,maintenance',
            'details' => 'nullable|string|max:255',
            'icon' => 'nullable|string|max:50',
        ]);

        $facility = Facility::create([
            'library_id' => $library->id,
            'name' => $fields['name'],
            'category' => $fields['category'],
            'status' => $fields['status'] ?? 'available',
            'details' => $fields['details'] ?? null,
            'icon' => $fields['icon'] ?? 'check-circle',
            'last_checked_at' => Carbon::now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => "Facility '{$facility->name}' added successfully.",
            'facility' => $facility,
        ], 201);
    }

    /**
     * Update facility status and details (Wi-Fi, AC, Charging, Lockers, Water, Washrooms).
     */
    public function updateFacility(Request $request, int|string $id): JsonResponse
    {
        $user = $request->user();
        $library = $user->library;

        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No library linked to this manager account.',
            ], 404);
        }

        $facility = $library->facilities()->findOrFail($id);

        $fields = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'status' => 'required|in:available,limited,unavailable,maintenance',
            'details' => 'nullable|string|max:255',
            'icon' => 'nullable|string|max:50',
        ]);

        if (isset($fields['name'])) {
            $facility->name = $fields['name'];
        }
        $facility->status = $fields['status'];
        if (array_key_exists('details', $fields)) {
            $facility->details = $fields['details'];
        }
        if (array_key_exists('icon', $fields)) {
            $facility->icon = $fields['icon'];
        }
        $facility->last_checked_at = Carbon::now();
        $facility->save();

        return response()->json([
            'success' => true,
            'message' => "Facility '{$facility->name}' updated to '{$facility->status}'.",
            'facility' => $facility,
        ], 200);
    }

    /**
     * Delete a facility from the manager's library.
     */
    public function destroyFacility(Request $request, int|string $id): JsonResponse
    {
        $user = $request->user();
        $library = $user->library;

        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No library linked to this manager account.',
            ], 404);
        }

        $facility = $library->facilities()->findOrFail($id);
        $name = $facility->name;
        $facility->delete();

        return response()->json([
            'success' => true,
            'message' => "Facility '{$name}' deleted successfully.",
        ], 200);
    }

    /**
     * Guard ensuring category-specific modules match the vendor's registered category.
     */
    protected function ensureCategory(Library $library, string $expectedCategory, string $featureName): ?JsonResponse
    {
        if (($library->category ?? 'library') !== $expectedCategory) {
            return response()->json([
                'success' => false,
                'message' => "{$featureName} is only available for {$expectedCategory} vendors.",
            ], 403);
        }

        return null;
    }

    /**
     * Get live seat availability and detailed seat grid for manager's library.
     */
    public function getSeatAvailability(Request $request): JsonResponse
    {
        $user = $request->user();
        $library = $user->library;

        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No library linked to this manager account.',
            ], 404);
        }

        if ($guard = $this->ensureCategory($library, 'library', 'Seat availability')) {
            return $guard;
        }

        $seats = $library->seats()
            ->with(['activeBooking.user:id,name,phone'])
            ->orderBy('seat_number')
            ->get();

        $stats = [
            'total' => $seats->count(),
            'available' => $seats->where('status', 'available')->count(),
            'occupied' => $seats->where('status', 'occupied')->count(),
            'reserved' => $seats->where('status', 'reserved')->count(),
            'maintenance' => $seats->where('status', 'maintenance')->count(),
            'occupancy_percentage' => $seats->count() > 0
                ? round((($seats->whereIn('status', ['occupied', 'reserved'])->count()) / $seats->count()) * 100, 1)
                : 0,
        ];

        $seatData = $seats->map(function ($seat) {
            return [
                'id' => $seat->id,
                'seat_number' => $seat->seat_number,
                'status' => $seat->status,
                'zone_id' => $seat->zone_id,
                'is_occupied' => in_array($seat->status, ['occupied', 'reserved'], true),
                'active_booking' => $seat->activeBooking ? [
                    'id' => $seat->activeBooking->id,
                    'user_name' => $seat->activeBooking->user?->name,
                    'shift' => $seat->activeBooking->shift,
                    'booking_date' => $seat->activeBooking->booking_date,
                    'expires_at' => $seat->activeBooking->expires_at,
                ] : null,
            ];
        });

        return response()->json([
            'success' => true,
            'library_name' => $library->name,
            'summary' => $stats,
            'seats' => $seatData,
        ], 200);
    }

    /**
     * Get all membership pricing plans for manager's library.
     */
    public function getPlans(Request $request): JsonResponse
    {
        $user = $request->user();
        $library = $user->library;

        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No library linked to this manager account.',
            ], 404);
        }

        if (($library->category ?? 'library') !== 'library') {
            return response()->json([
                'success' => true,
                'supports_seat_booking' => false,
                'library_id' => $library->id,
                'library_name' => $library->name,
                'total_plans' => 0,
                'plans' => [],
                'data' => [],
            ], 200);
        }

        $plans = $library->plans()->orderBy('duration_days')->get();
        if ($plans->isEmpty()) {
            $plans = Plan::seedDefaultsForLibrary($library->id);
        }

        return response()->json([
            'success' => true,
            'library_id' => $library->id,
            'library_name' => $library->name,
            'total_plans' => $plans->count(),
            'plans' => $plans,
            'data' => $plans,
        ], 200);
    }

    /**
     * Create a new pricing / membership plan for manager's library.
     */
    public function storePlan(Request $request): JsonResponse
    {
        $user = $request->user();
        $library = $user->library;

        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No library linked to this manager account.',
            ], 404);
        }

        if ($guard = $this->ensureCategory($library, 'library', 'Membership plans')) {
            return $guard;
        }

        $fields = $request->validate([
            'name' => 'required|string|max:100',
            'price' => 'required|numeric|min:0',
            'duration_days' => 'required|integer|min:1|max:1000',
            'shift' => 'nullable|in:morning,evening,full_day,all',
            'description' => 'nullable|string|max:500',
        ]);

        $plan = Plan::create([
            'library_id' => $library->id,
            'name' => $fields['name'],
            'price' => (float) $fields['price'],
            'duration_days' => (int) $fields['duration_days'],
            'shift' => $fields['shift'] ?? 'all',
            'description' => $fields['description'] ?? null,
            'is_active' => true,
        ]);

        return response()->json([
            'success' => true,
            'message' => "Plan '{$plan->name}' created successfully.",
            'plan' => $plan,
            'data' => $plan,
        ], 201);
    }

    /**
     * Update an existing membership plan for manager's library.
     */
    public function updatePlan(Request $request, int|string $id): JsonResponse
    {
        $user = $request->user();
        $library = $user->library;

        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No library linked to this manager account.',
            ], 404);
        }

        if ($guard = $this->ensureCategory($library, 'library', 'Membership plans')) {
            return $guard;
        }

        $plan = $library->plans()->findOrFail($id);

        $fields = $request->validate([
            'name' => 'sometimes|required|string|max:100',
            'price' => 'sometimes|required|numeric|min:0',
            'duration_days' => 'sometimes|required|integer|min:1|max:1000',
            'shift' => 'nullable|in:morning,evening,full_day,all',
            'description' => 'nullable|string|max:500',
            'is_active' => 'nullable|boolean',
        ]);

        if (isset($fields['name'])) {
            $plan->name = $fields['name'];
        }
        if (isset($fields['price'])) {
            $plan->price = (float) $fields['price'];
        }
        if (isset($fields['duration_days'])) {
            $plan->duration_days = (int) $fields['duration_days'];
        }
        if (array_key_exists('shift', $fields)) {
            $plan->shift = $fields['shift'] ?? 'all';
        }
        if (array_key_exists('description', $fields)) {
            $plan->description = $fields['description'];
        }
        if (array_key_exists('is_active', $fields)) {
            $plan->is_active = (bool) $fields['is_active'];
        }

        $plan->save();

        return response()->json([
            'success' => true,
            'message' => "Plan '{$plan->name}' updated successfully.",
            'plan' => $plan,
            'data' => $plan,
        ], 200);
    }

    /**
     * Toggle a plan's active status.
     */
    public function togglePlan(Request $request, int|string $id): JsonResponse
    {
        $user = $request->user();
        $library = $user->library;

        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No library linked to this manager account.',
            ], 404);
        }

        if ($guard = $this->ensureCategory($library, 'library', 'Membership plans')) {
            return $guard;
        }

        $plan = $library->plans()->findOrFail($id);
        $plan->is_active = ! $plan->is_active;
        $plan->save();

        return response()->json([
            'success' => true,
            'message' => "Plan '{$plan->name}' is now ".($plan->is_active ? 'active' : 'disabled').'.',
            'plan' => $plan,
            'data' => $plan,
        ], 200);
    }

    /**
     * Delete a custom plan from manager's library.
     */
    public function destroyPlan(Request $request, int|string $id): JsonResponse
    {
        $user = $request->user();
        $library = $user->library;

        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No library linked to this manager account.',
            ], 404);
        }

        if ($guard = $this->ensureCategory($library, 'library', 'Membership plans')) {
            return $guard;
        }

        $plan = $library->plans()->findOrFail($id);
        $name = $plan->name;
        $plan->delete();

        return response()->json([
            'success' => true,
            'message' => "Plan '{$name}' deleted successfully.",
        ], 200);
    }

    /**
     * Get all courses for classes/institutes.
     */
    public function getCourses(Request $request): JsonResponse
    {
        $library = $request->user()->library;
        if (! $library) {
            return response()->json(['success' => false, 'message' => 'No listing found.'], 404);
        }

        return response()->json([
            'success' => true,
            'courses' => $library->courses()->latest()->get(),
        ], 200);
    }

    /**
     * Add a new course.
     */
    public function storeCourse(Request $request): JsonResponse
    {
        $library = $request->user()->library;
        if (! $library) {
            return response()->json(['success' => false, 'message' => 'No listing found.'], 404);
        }
        if ($guard = $this->ensureCategory($library, 'classes', 'Course management')) {
            return $guard;
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'code' => 'nullable|string|max:50',
            'description' => 'nullable|string',
            'duration_months' => 'nullable|integer|min:1',
            'fee' => 'required|numeric|min:0',
            'discounted_fee' => 'nullable|numeric|min:0',
            'batch_timing' => 'nullable|string|max:100',
            'instructor_name' => 'nullable|string|max:150',
            'max_students' => 'nullable|integer|min:1',
            'status' => 'nullable|string|in:open,ongoing,closed',
        ]);

        $course = $library->courses()->create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Course created successfully.',
            'course' => $course,
        ], 201);
    }

    /**
     * Update an existing course.
     */
    public function updateCourse(Request $request, int|string $id): JsonResponse
    {
        $library = $request->user()->library;
        if (! $library) {
            return response()->json(['success' => false, 'message' => 'No listing found.'], 404);
        }
        if ($guard = $this->ensureCategory($library, 'classes', 'Course management')) {
            return $guard;
        }

        $course = $library->courses()->findOrFail($id);

        $validated = $request->validate([
            'title' => 'sometimes|required|string|max:255',
            'code' => 'nullable|string|max:50',
            'description' => 'nullable|string',
            'duration_months' => 'nullable|integer|min:1',
            'fee' => 'sometimes|required|numeric|min:0',
            'discounted_fee' => 'nullable|numeric|min:0',
            'batch_timing' => 'nullable|string|max:100',
            'instructor_name' => 'nullable|string|max:150',
            'max_students' => 'nullable|integer|min:1',
            'status' => 'nullable|string|in:open,ongoing,closed',
            'is_active' => 'nullable|boolean',
        ]);

        $course->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Course updated successfully.',
            'course' => $course,
        ], 200);
    }

    /**
     * Delete a course.
     */
    public function destroyCourse(Request $request, int|string $id): JsonResponse
    {
        $library = $request->user()->library;
        if (! $library) {
            return response()->json(['success' => false, 'message' => 'No listing found.'], 404);
        }
        if ($guard = $this->ensureCategory($library, 'classes', 'Course management')) {
            return $guard;
        }

        $course = $library->courses()->findOrFail($id);
        $course->delete();

        return response()->json([
            'success' => true,
            'message' => 'Course deleted successfully.',
        ], 200);
    }

    /**
     * Get all hostel rooms.
     */
    public function getHostelRooms(Request $request): JsonResponse
    {
        $library = $request->user()->library;
        if (! $library) {
            return response()->json(['success' => false, 'message' => 'No listing found.'], 404);
        }

        return response()->json([
            'success' => true,
            'rooms' => $library->hostelRooms()->get(),
        ], 200);
    }

    /**
     * Add a new hostel room.
     */
    public function storeHostelRoom(Request $request): JsonResponse
    {
        $library = $request->user()->library;
        if (! $library) {
            return response()->json(['success' => false, 'message' => 'No listing found.'], 404);
        }
        if ($guard = $this->ensureCategory($library, 'hostel', 'Hostel room management')) {
            return $guard;
        }

        $validated = $request->validate([
            'room_number' => 'required|string|max:50',
            'room_type' => 'nullable|string|in:single,2_sharing,3_sharing,4_sharing',
            'total_beds' => 'required|integer|min:1',
            'available_beds' => 'required|integer|min:0',
            'rent_per_bed' => 'required|numeric|min:0',
            'deposit_amount' => 'nullable|numeric|min:0',
            'is_ac' => 'nullable|boolean',
            'has_attached_bathroom' => 'nullable|boolean',
            'has_balcony' => 'nullable|boolean',
            'amenities' => 'nullable',
            'status' => 'nullable|string|in:available,full,maintenance',
        ]);

        if (isset($validated['amenities']) && is_string($validated['amenities'])) {
            $validated['amenities'] = json_decode($validated['amenities'], true) ?? [];
        }

        $room = $library->hostelRooms()->create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Hostel room added successfully.',
            'room' => $room,
        ], 201);
    }

    /**
     * Update an existing hostel room.
     */
    public function updateHostelRoom(Request $request, int|string $id): JsonResponse
    {
        $library = $request->user()->library;
        if (! $library) {
            return response()->json(['success' => false, 'message' => 'No listing found.'], 404);
        }
        if ($guard = $this->ensureCategory($library, 'hostel', 'Hostel room management')) {
            return $guard;
        }

        $room = $library->hostelRooms()->findOrFail($id);

        $validated = $request->validate([
            'room_number' => 'sometimes|required|string|max:50',
            'room_type' => 'nullable|string|in:single,2_sharing,3_sharing,4_sharing',
            'total_beds' => 'sometimes|required|integer|min:1',
            'available_beds' => 'sometimes|required|integer|min:0',
            'rent_per_bed' => 'sometimes|required|numeric|min:0',
            'deposit_amount' => 'nullable|numeric|min:0',
            'is_ac' => 'nullable|boolean',
            'has_attached_bathroom' => 'nullable|boolean',
            'has_balcony' => 'nullable|boolean',
            'amenities' => 'nullable',
            'status' => 'nullable|string|in:available,full,maintenance',
        ]);

        if (isset($validated['amenities']) && is_string($validated['amenities'])) {
            $validated['amenities'] = json_decode($validated['amenities'], true) ?? [];
        }

        $room->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Hostel room updated successfully.',
            'room' => $room,
        ], 200);
    }

    /**
     * Delete a hostel room.
     */
    public function destroyHostelRoom(Request $request, int|string $id): JsonResponse
    {
        $library = $request->user()->library;
        if (! $library) {
            return response()->json(['success' => false, 'message' => 'No listing found.'], 404);
        }
        if ($guard = $this->ensureCategory($library, 'hostel', 'Hostel room management')) {
            return $guard;
        }

        $room = $library->hostelRooms()->findOrFail($id);
        $room->delete();

        return response()->json([
            'success' => true,
            'message' => 'Hostel room deleted successfully.',
        ], 200);
    }

    /**
     * Get all mess meal plans / menus.
     */
    public function getMessMenus(Request $request): JsonResponse
    {
        $library = $request->user()->library;
        if (! $library) {
            return response()->json(['success' => false, 'message' => 'No listing found.'], 404);
        }

        return response()->json([
            'success' => true,
            'menus' => $library->messMenus()->get(),
        ], 200);
    }

    /**
     * Add a new mess meal plan.
     */
    public function storeMessMenu(Request $request): JsonResponse
    {
        $library = $request->user()->library;
        if (! $library) {
            return response()->json(['success' => false, 'message' => 'No listing found.'], 404);
        }
        if ($guard = $this->ensureCategory($library, 'mess', 'Mess menu management')) {
            return $guard;
        }

        $validated = $request->validate([
            'plan_name' => 'required|string|max:255',
            'meal_type' => 'nullable|string|in:breakfast,lunch,dinner,lunch_and_dinner,all_three',
            'diet_category' => 'nullable|string|in:pure_veg,veg_non_veg,jain',
            'price_per_month' => 'nullable|numeric|min:0',
            'price_per_meal' => 'nullable|numeric|min:0',
            'menu_items' => 'nullable',
            'delivery_available' => 'nullable|boolean',
        ]);

        if (isset($validated['menu_items']) && is_string($validated['menu_items'])) {
            $validated['menu_items'] = json_decode($validated['menu_items'], true) ?? [];
        }

        $menu = $library->messMenus()->create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Mess meal plan created successfully.',
            'menu' => $menu,
        ], 201);
    }

    /**
     * Update an existing mess meal plan.
     */
    public function updateMessMenu(Request $request, int|string $id): JsonResponse
    {
        $library = $request->user()->library;
        if (! $library) {
            return response()->json(['success' => false, 'message' => 'No listing found.'], 404);
        }
        if ($guard = $this->ensureCategory($library, 'mess', 'Mess menu management')) {
            return $guard;
        }

        $menu = $library->messMenus()->findOrFail($id);

        $validated = $request->validate([
            'plan_name' => 'sometimes|required|string|max:255',
            'meal_type' => 'nullable|string|in:breakfast,lunch,dinner,lunch_and_dinner,all_three',
            'diet_category' => 'nullable|string|in:pure_veg,veg_non_veg,jain',
            'price_per_month' => 'nullable|numeric|min:0',
            'price_per_meal' => 'nullable|numeric|min:0',
            'menu_items' => 'nullable',
            'delivery_available' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
        ]);

        if (isset($validated['menu_items']) && is_string($validated['menu_items'])) {
            $validated['menu_items'] = json_decode($validated['menu_items'], true) ?? [];
        }

        $menu->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Mess meal plan updated successfully.',
            'menu' => $menu,
        ], 200);
    }

    /**
     * Delete a mess meal plan.
     */
    public function destroyMessMenu(Request $request, int|string $id): JsonResponse
    {
        $library = $request->user()->library;
        if (! $library) {
            return response()->json(['success' => false, 'message' => 'No listing found.'], 404);
        }
        if ($guard = $this->ensureCategory($library, 'mess', 'Mess menu management')) {
            return $guard;
        }

        $menu = $library->messMenus()->findOrFail($id);
        $menu->delete();

        return response()->json([
            'success' => true,
            'message' => 'Mess meal plan deleted successfully.',
        ], 200);
    }

    /**
     * Standard default operating hours if not configured yet.
     *
     * @return array<string, mixed>
     */
    protected function getDefaultOperatingHours(): array
    {
        return [
            'opening_time' => '07:00',
            'closing_time' => '22:00',
            'days_open' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
            'shifts' => [
                'morning' => ['start' => '07:00', 'end' => '13:00', 'label' => 'Morning Shift'],
                'evening' => ['start' => '13:00', 'end' => '19:00', 'label' => 'Evening Shift'],
                'full_day' => ['start' => '07:00', 'end' => '22:00', 'label' => 'Full Day'],
            ],
            'notes' => 'Open on all days including weekends and public holidays.',
        ];
    }
}

<?php

namespace App\Http\Controllers\Api\Manager;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Library;
use App\Models\Setting;
use App\Models\User;
use App\Services\CashfreeService;
use App\Services\OtpService;
use App\Services\PaymentService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ManagerAuthController extends Controller
{
    public function __construct(
        protected OtpService $otpService,
        protected PaymentService $paymentService,
        protected ?CashfreeService $cashfreeService = null
    ) {
        $this->cashfreeService = $cashfreeService ?? app(CashfreeService::class);
    }

    /**
     * Register a Library Manager along with their Library details.
     */
    public function register(Request $request): JsonResponse
    {
        $fields = $request->validate([
            // Manager Personal Details
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email',
            'phone' => 'required|string|max:20|unique:users,phone',
            'password' => 'required|string|min:6',

            // Listing & Category Details
            'category' => 'nullable|string|exists:categories,slug',
            'category_id' => 'nullable|integer|exists:categories,id',
            'library_name' => 'required_without:business_name|string|max:255',
            'business_name' => 'required_without:library_name|string|max:255',
            'address' => 'required|string',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'pincode' => 'nullable|string|max:20',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'description' => 'nullable|string',
            'amenities' => 'nullable', // array or json string
            'image' => 'nullable', // string url or file upload
            'cover_image' => 'nullable|file|image|max:10240',
            'banner_image' => 'nullable|file|image|max:10240',
            'gallery_photos.*' => 'nullable|file|image|max:10240',
            'images.*' => 'nullable|file|image|max:10240',
            'photos.*' => 'nullable|file|image|max:10240',
            'registration_fee' => 'nullable|numeric|min:0',
            'contact_person' => 'nullable|string|max:150',
            'website' => 'nullable|string|max:255',

            // Classes fields
            'courses_offered' => 'nullable',
            'batch_timings' => 'nullable',
            'demo_class_available' => 'nullable|boolean',
            'faculty_details' => 'nullable|string',

            // Hostel fields
            'hostel_type' => 'nullable|string|in:boys,girls,co_ed',
            'room_types' => 'nullable',
            'monthly_rent_starting' => 'nullable|numeric|min:0',
            'security_deposit' => 'nullable|numeric|min:0',
            'curfew_time' => 'nullable|string|max:50',
            'food_included' => 'nullable|boolean',

            // Mess fields
            'mess_type' => 'nullable|string|in:pure_veg,veg_non_veg,jain',
            'meal_offerings' => 'nullable',
            'monthly_mess_rate' => 'nullable|numeric|min:0',
            'daily_diet_rate' => 'nullable|numeric|min:0',
            'delivery_available' => 'nullable|boolean',
        ]);

        // 1. Create Manager User
        $user = User::create([
            'name' => $fields['name'],
            'email' => $fields['email'],
            'phone' => $fields['phone'],
            'role' => 'manager',
            'status' => 'active',
            'email_verified_at' => null,
            'password' => Hash::make($fields['password']),
        ]);

        // 2. Handle Business Image(s) (uploaded cover/banner + multiple gallery photos or url string)
        $imagePath = null;
        if ($request->hasFile('cover_image')) {
            $imagePath = $request->file('cover_image')->store('libraries', 'public');
        } elseif ($request->hasFile('banner_image')) {
            $imagePath = $request->file('banner_image')->store('libraries', 'public');
        } elseif ($request->hasFile('image')) {
            $imagePath = $request->file('image')->store('libraries', 'public');
        } elseif (! empty($fields['image']) && is_string($fields['image'])) {
            $imagePath = $fields['image'];
        }

        $galleryPaths = [];
        foreach (['gallery_photos', 'images', 'photos'] as $fileKey) {
            if ($request->hasFile($fileKey)) {
                $files = $request->file($fileKey);
                if (! is_array($files)) {
                    $files = [$files];
                }
                foreach ($files as $file) {
                    if ($file && $file->isValid()) {
                        $galleryPaths[] = $file->store('libraries/gallery', 'public');
                    }
                }
            }
        }

        // Parse JSON / list helper
        $parseList = function (mixed $val, array $default = []): array {
            if (is_array($val)) {
                return $val;
            }
            if (is_string($val)) {
                $decoded = json_decode($val, true);
                if (is_array($decoded)) {
                    return $decoded;
                }

                return array_values(array_filter(array_map('trim', explode(',', $val))));
            }

            return $default;
        };

        $amenities = $parseList($fields['amenities'] ?? null, ['WiFi', 'AC', 'Power Backup', 'RO Water']);
        $regFee = (float) Setting::get('library_registration_fee', 999.00);

        // Resolve category
        $categoryModel = null;
        if (! empty($fields['category_id'])) {
            $categoryModel = Category::find($fields['category_id']);
        } elseif (! empty($fields['category'])) {
            $categoryModel = Category::where('slug', $fields['category'])->first();
        } else {
            $categoryModel = Category::where('slug', Category::SLUG_LIBRARY)->first();
        }
        $categorySlug = $categoryModel?->slug ?? ($fields['category'] ?? Category::SLUG_LIBRARY);

        $isLibraryCategory = $categorySlug === Category::SLUG_LIBRARY;
        $effectiveRegFee = $isLibraryCategory ? $regFee : 0.00;
        $businessName = $fields['business_name'] ?? $fields['library_name'];

        // 3. Create Business / Listing Record
        $library = Library::create([
            'user_id' => $user->id,
            'category_id' => $categoryModel?->id,
            'category' => $categorySlug,
            'name' => $businessName,
            'slug' => Library::createUniqueSlug($businessName),
            'image' => $imagePath,
            'gallery' => ! empty($galleryPaths) ? array_values(array_unique($galleryPaths)) : null,
            'address' => $fields['address'],
            'city' => $fields['city'] ?? null,
            'state' => $fields['state'] ?? null,
            'pincode' => $fields['pincode'] ?? null,
            'latitude' => $fields['latitude'] ?? null,
            'longitude' => $fields['longitude'] ?? null,
            'phone' => $fields['phone'],
            'email' => $fields['email'],
            'description' => $fields['description'] ?? null,
            'amenities' => $amenities,
            'contact_person' => $fields['contact_person'] ?? $fields['name'],
            'website' => $fields['website'] ?? null,
            'courses_offered' => isset($fields['courses_offered']) ? $parseList($fields['courses_offered']) : null,
            'batch_timings' => isset($fields['batch_timings']) ? $parseList($fields['batch_timings']) : null,
            'demo_class_available' => (bool) ($fields['demo_class_available'] ?? false),
            'faculty_details' => $fields['faculty_details'] ?? null,
            'hostel_type' => $fields['hostel_type'] ?? null,
            'room_types' => isset($fields['room_types']) ? $parseList($fields['room_types']) : null,
            'monthly_rent_starting' => $fields['monthly_rent_starting'] ?? null,
            'security_deposit' => $fields['security_deposit'] ?? null,
            'curfew_time' => $fields['curfew_time'] ?? null,
            'food_included' => (bool) ($fields['food_included'] ?? false),
            'mess_type' => $fields['mess_type'] ?? null,
            'meal_offerings' => isset($fields['meal_offerings']) ? $parseList($fields['meal_offerings']) : null,
            'monthly_mess_rate' => $fields['monthly_mess_rate'] ?? null,
            'daily_diet_rate' => $fields['daily_diet_rate'] ?? null,
            'delivery_available' => (bool) ($fields['delivery_available'] ?? false),
            'total_seats' => 0,
            'registration_fee' => $effectiveRegFee,
            'payment_status' => $isLibraryCategory ? 'unpaid' : 'waived',
            'status' => $isLibraryCategory ? 'pending_payment' : 'active',
        ]);

        $library->load('categoryModel');

        // 4. Send Email OTP for Manager verification
        $otpResult = $this->otpService->sendOtp($user->email, 'manager_register');

        // 5. Generate Payment Details ONLY for Library onboarding (other categories are free banner listings)
        $paymentPayload = null;
        if ($isLibraryCategory) {
            $paymentRef = 'LIBREG-'.date('Ymd').'-'.strtoupper(Str::random(5));
            $upiDetails = $this->paymentService->generateUpiQr(
                $effectiveRegFee,
                $paymentRef,
                "Reg fee for {$library->name}"
            );
            $cashfreeOrder = $this->cashfreeService->createOrder(
                $effectiveRegFee,
                $paymentRef,
                $user,
                "Onboarding fee for {$library->name}"
            );
            $razorpayOrder = $this->paymentService->createRazorpayOrder(
                $effectiveRegFee,
                $paymentRef
            );
            $paymentPayload = [
                'amount' => $effectiveRegFee,
                'currency' => 'INR',
                'ref_id' => $paymentRef,
                'upi' => $upiDetails,
                'cashfree' => $cashfreeOrder,
                'razorpay' => $razorpayOrder,
            ];
        }

        $message = $isLibraryCategory
            ? 'Library vendor registered successfully! Please verify your email OTP and complete the listing payment.'
            : 'Vendor business registered successfully! Please verify your email OTP to log in and add your category details and photos.';

        $vendorSummary = [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->role,
            'account_type' => 'vendor',
            'email_verified' => false,
        ];

        return response()->json(array_merge([
            'success' => true,
            'message' => $message,
            'vendor' => $vendorSummary,
            'manager' => $vendorSummary,
            'business' => $library,
            'library' => $library,
            'otp' => $otpResult,
            'payment' => $paymentPayload,
        ], $this->buildVendorPayload($library)), 201);
    }

    /**
     * Verify email OTP for Vendor (Library, Classes, Hostel, Mess, etc.).
     */
    public function verifyOtp(Request $request): JsonResponse
    {
        $fields = $request->validate([
            'email' => 'required|string|email',
            'otp' => 'required|string',
        ]);

        $isValid = $this->otpService->verifyOtp($fields['email'], $fields['otp'], 'manager_register');

        if (! $isValid) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid or expired OTP code.',
            ], 422);
        }

        $user = User::with(['library.categoryModel', 'library.courses', 'library.hostelRooms', 'library.messMenus'])
            ->where('email', $fields['email'])
            ->firstOrFail();
        $user->email_verified_at = Carbon::now();
        $user->save();

        $token = $user->createToken('manager_library_token')->plainTextToken;

        return response()->json(array_merge([
            'success' => true,
            'message' => 'Vendor email verified successfully!',
            'vendor' => $user,
            'manager' => $user,
            'business' => $user->library,
            'library' => $user->library,
            'token' => $token,
        ], $this->buildVendorPayload($user->library)), 200);
    }

    /**
     * Common Vendor Login (for Library Owners, Classes, Hostel, Mess, and all Category Owners).
     */
    public function login(Request $request): JsonResponse
    {
        $fields = $request->validate([
            'login' => 'required|string',
            'password' => 'required|string',
        ]);

        $login = $fields['login'];
        $user = User::with(['library.categoryModel', 'library.courses', 'library.hostelRooms', 'library.messMenus'])
            ->where(function ($q) use ($login) {
                $q->where('email', $login)->orWhere('phone', $login);
            })
            ->first();

        if (! $user || ! Hash::check($fields['password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid credentials.',
            ], 401);
        }

        if (! $user->isManager()) {
            return response()->json([
                'success' => false,
                'message' => 'Access denied. Account is not registered as a Vendor.',
            ], 403);
        }

        if (! $user->isEmailVerified()) {
            $otpResult = $this->otpService->sendOtp($user->email, 'manager_register');

            return response()->json([
                'success' => false,
                'requires_otp' => true,
                'message' => 'Email verification required. A new OTP has been sent to your email.',
                'email' => $user->email,
                'otp' => $otpResult,
            ], 403);
        }

        $token = $user->createToken('manager_library_token')->plainTextToken;

        return response()->json(array_merge([
            'success' => true,
            'message' => 'Vendor login successful',
            'vendor' => $user,
            'manager' => $user,
            'business' => $user->library,
            'library' => $user->library,
            'token' => $token,
        ], $this->buildVendorPayload($user->library)), 200);
    }

    /**
     * Get authenticated manager profile and linked library.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $library = $user->library?->loadMissing(['categoryModel', 'courses', 'hostelRooms', 'messMenus']);
        $avatarUrl = $user->avatar
            ? (str_starts_with($user->avatar, 'http') ? $user->avatar : asset('storage/'.ltrim($user->avatar, '/')))
            : null;

        return response()->json(array_merge([
            'success' => true,
            'manager' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'avatar' => $user->avatar,
                'avatar_url' => $avatarUrl,
                'role' => $user->role,
                'status' => $user->status,
                'email_verified' => $user->isEmailVerified(),
                'created_at' => $user->created_at?->toDateString(),
            ],
            'library' => $library,
        ], $this->buildVendorPayload($library)), 200);
    }

    /**
     * Get full personal & business profile for any Library Owner or Category Owner (Classes, Hostel, Mess).
     */
    public function profile(Request $request): JsonResponse
    {
        $user = $request->user();
        $library = $user->library?->loadMissing(['categoryModel', 'courses', 'hostelRooms', 'messMenus', 'facilities']);
        $avatarUrl = $user->avatar
            ? (str_starts_with($user->avatar, 'http') ? $user->avatar : asset('storage/'.ltrim($user->avatar, '/')))
            : null;

        $businessStats = [];
        if ($library) {
            $category = $library->category ?? Category::SLUG_LIBRARY;
            $businessStats = match ($category) {
                Category::SLUG_LIBRARY => [
                    'total_seats' => $library->seats()->count(),
                    'available_seats' => $library->seats()->where('status', 'available')->count(),
                    'occupied_seats' => $library->seats()->where('status', 'occupied')->count(),
                    'active_plans' => $library->plans()->where('is_active', true)->count(),
                ],
                Category::SLUG_CLASSES => [
                    'total_courses' => $library->courses->count(),
                    'active_courses' => $library->courses->where('is_active', true)->count(),
                    'demo_class_available' => (bool) $library->demo_class_available,
                ],
                Category::SLUG_HOSTEL => [
                    'total_rooms' => $library->hostelRooms->count(),
                    'total_beds' => (int) $library->hostelRooms->sum('total_beds'),
                    'available_beds' => (int) $library->hostelRooms->sum('available_beds'),
                    'hostel_type' => $library->hostel_type,
                ],
                Category::SLUG_MESS => [
                    'total_menus' => $library->messMenus->count(),
                    'active_menus' => $library->messMenus->where('is_active', true)->count(),
                    'mess_type' => $library->mess_type,
                    'delivery_available' => (bool) $library->delivery_available,
                ],
                default => [
                    'facilities_count' => $library->facilities->count(),
                ],
            };
        }

        return response()->json(array_merge([
            'success' => true,
            'owner' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'avatar' => $user->avatar,
                'avatar_url' => $avatarUrl,
                'role' => $user->role,
                'status' => $user->status,
                'email_verified' => $user->isEmailVerified(),
                'created_at' => $user->created_at?->toDateString(),
            ],
            'library' => $library,
            'business_stats' => $businessStats,
        ], $this->buildVendorPayload($library)), 200);
    }

    /**
     * Update personal profile for Library Owner or Category Owner (name, phone, avatar, password).
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $fields = $request->validate([
            'name' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:20|unique:users,phone,'.$user->id,
            'avatar' => $request->hasFile('avatar') ? 'nullable|file|image|max:10240' : 'nullable|string|max:500',
            'avatar_file' => 'nullable|file|image|max:10240',
            'password' => 'nullable|string|min:6',
        ]);

        if (! empty($fields['name'])) {
            $user->name = $fields['name'];
        }
        if (! empty($fields['phone'])) {
            $user->phone = $fields['phone'];
        }
        if ($request->hasFile('avatar_file')) {
            $user->avatar = $request->file('avatar_file')->store('avatars', 'public');
        } elseif ($request->hasFile('avatar')) {
            $user->avatar = $request->file('avatar')->store('avatars', 'public');
        } elseif (array_key_exists('avatar', $fields) && is_string($fields['avatar'])) {
            $user->avatar = $fields['avatar'];
        }
        if (! empty($fields['password'])) {
            $user->password = Hash::make($fields['password']);
        }

        $user->save();

        $avatarUrl = $user->avatar
            ? (str_starts_with($user->avatar, 'http') ? $user->avatar : asset('storage/'.ltrim($user->avatar, '/')))
            : null;

        return response()->json([
            'success' => true,
            'message' => 'Owner profile updated successfully.',
            'owner' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'avatar' => $user->avatar,
                'avatar_url' => $avatarUrl,
                'role' => $user->role,
                'status' => $user->status,
                'email_verified' => $user->isEmailVerified(),
            ],
            'manager' => $user,
        ], 200);
    }

    /**
     * Build category & internal structure metadata for the logged-in vendor.
     *
     * @return array<string, mixed>
     */
    public static function buildVendorStructure(?Library $library): array
    {
        if (! $library) {
            return [
                'category' => null,
                'category_info' => null,
                'vendor_type' => null,
                'is_library_vendor' => false,
                'supports_seat_booking' => false,
                'requires_payment' => false,
                'display_type' => 'banner',
                'capabilities' => [],
                'internal_structure' => null,
            ];
        }

        $category = $library->category ?? Category::SLUG_LIBRARY;
        $isLibrary = $category === Category::SLUG_LIBRARY;

        $vendorType = match ($category) {
            Category::SLUG_LIBRARY => 'library_owner',
            Category::SLUG_CLASSES => 'classes_vendor',
            Category::SLUG_HOSTEL => 'hostel_vendor',
            Category::SLUG_MESS => 'mess_vendor',
            default => 'category_vendor',
        };

        $editableSections = match ($category) {
            Category::SLUG_LIBRARY => ['basic', 'seats', 'plans', 'seat_bookings', 'payouts', 'photos', 'timings', 'facilities'],
            Category::SLUG_CLASSES => ['basic', 'category_details', 'courses', 'photos', 'timings', 'facilities'],
            Category::SLUG_HOSTEL => ['basic', 'category_details', 'hostel_rooms', 'photos', 'timings', 'facilities'],
            Category::SLUG_MESS => ['basic', 'category_details', 'mess_menus', 'photos', 'timings', 'facilities'],
            default => ['basic', 'category_details', 'photos', 'timings', 'facilities'],
        };

        $actions = [
            'can_manage_seats' => $isLibrary,
            'can_manage_plans' => $isLibrary,
            'can_manage_payouts' => $isLibrary,
            'can_collect_payments' => $isLibrary,
            'can_manage_courses' => $category === Category::SLUG_CLASSES,
            'can_manage_hostel_rooms' => $category === Category::SLUG_HOSTEL,
            'can_manage_mess_menus' => $category === Category::SLUG_MESS,
            'can_upload_images' => true,
            'can_edit_category_details' => true,
        ];

        $endpoints = array_filter([
            'dashboard' => '/api/vendor/dashboard',
            'profile' => '/api/vendor/profile',
            'business' => '/api/vendor/business',
            'category_details' => '/api/vendor/category-details',
            'photos' => '/api/vendor/photos',
            'timings' => '/api/vendor/timings',
            'facilities' => '/api/vendor/facilities',
            'seats' => $isLibrary ? '/api/vendor/seats' : null,
            'plans' => $isLibrary ? '/api/vendor/plans' : null,
            'payouts' => $isLibrary ? '/api/vendor/payout-settings' : null,
            'courses' => $category === Category::SLUG_CLASSES ? '/api/vendor/courses' : null,
            'hostel_rooms' => $category === Category::SLUG_HOSTEL ? '/api/vendor/hostel-rooms' : null,
            'mess_menus' => $category === Category::SLUG_MESS ? '/api/vendor/mess-menus' : null,
        ]);

        return [
            'category' => $category,
            'category_info' => $library->categoryModel,
            'vendor_type' => $vendorType,
            'is_library_vendor' => $isLibrary,
            'supports_seat_booking' => $isLibrary,
            'requires_payment' => $isLibrary,
            'display_type' => $isLibrary ? 'seat_booking' : 'banner',
            'capabilities' => array_merge($actions, [
                'supports_seat_booking' => $isLibrary,
                'requires_payment' => $isLibrary,
                'display_type' => $isLibrary ? 'seat_booking' : 'banner',
                'editable_sections' => $editableSections,
                'details_endpoint' => '/api/vendor/category-details',
                'photos_endpoint' => '/api/vendor/photos',
            ]),
            'internal_structure' => [
                'vendor_type' => $vendorType,
                'category' => $category,
                'display_type' => $isLibrary ? 'seat_booking' : 'banner',
                'modules' => $editableSections,
                'actions' => $actions,
                'endpoints' => $endpoints,
            ],
        ];
    }

    /**
     * Instance wrapper for buildVendorStructure().
     *
     * @return array<string, mixed>
     */
    protected function buildVendorPayload(?Library $library): array
    {
        return self::buildVendorStructure($library);
    }

    /**
     * Manager logout and revoke current token.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json([
            'success' => true,
            'message' => 'Manager logged out successfully.',
        ], 200);
    }
}

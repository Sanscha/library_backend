<?php

use App\Http\Controllers\Api\Admin\AdminApiController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ComplaintController;
use App\Http\Controllers\Api\ContactController;
use App\Http\Controllers\Api\FacilityController;
use App\Http\Controllers\Api\Manager\ManagerAuthController;
use App\Http\Controllers\Api\Manager\ManagerLibraryController;
use App\Http\Controllers\Api\Manager\ManagerPaymentController;
use App\Http\Controllers\Api\Manager\ManagerSeatController;
use App\Http\Controllers\Api\MembershipController;
use App\Http\Controllers\Api\NoticeController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PaymentApiController;
use App\Http\Controllers\Api\SeatAlertController;
use App\Http\Controllers\Api\SeatController;
use App\Http\Controllers\Api\User\LibraryDiscoveryController;
use App\Http\Controllers\Api\User\UserAuthController;
use App\Http\Controllers\Api\UserProfileController;
use App\Services\FeeReminderService;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Routes - Legacy / General Auth & Live Grids
|--------------------------------------------------------------------------
*/
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// Listing Categories (Library, Coaching Classes, Hostel & PG, Mess)
Route::get('/categories', [CategoryController::class, 'index']);
Route::get('/categories/{slug}', [CategoryController::class, 'show']);

// Smart Seat Booking & Live Grids
Route::get('/seats/live-grid', [SeatController::class, 'getSeatGrid']);
Route::get('/seats/smart-grid', [SeatController::class, 'getSmartGrid']);

// Membership Plans (1M, 3M, 6M, 1Y or library custom)
Route::get('/plans', [MembershipController::class, 'index']);
Route::get('/libraries/{id}/plans', [MembershipController::class, 'index']);

// Public / Authenticated Contact Us submission (stored for Admin)
Route::post('/contact-us', [ContactController::class, 'store']);

// Cashfree Webhook callback (public)
Route::post('/payments/cashfree/webhook', [PaymentApiController::class, 'cashfreeWebhook']);

// Study Room Rules & Notices
Route::get('/rules', [NoticeController::class, 'rules']);
Route::get('/notices', [NoticeController::class, 'notices']);

// Facility Availability (Wi-Fi, Charging, Lockers, AC/Cooler, Water, Washrooms)
Route::get('/facilities', [FacilityController::class, 'index']);
Route::get('/libraries/{id}/facilities', [FacilityController::class, 'index']);
Route::get('/libraries', [LibraryDiscoveryController::class, 'index']);
Route::get('/libraries/{id}', [LibraryDiscoveryController::class, 'show']);
Route::get('/banners', [LibraryDiscoveryController::class, 'banners']);
Route::get('/banners/{id}', [LibraryDiscoveryController::class, 'showBanner']);

// Smart Vacancy Alerts (seats with 5-minute fast-book countdown)
Route::get('/smart-vacancy-alerts', [SeatAlertController::class, 'smartVacancyAlerts']);

/*
|--------------------------------------------------------------------------
| Student / User Endpoints (Auth, Email OTP, Google Login, Nearby Libraries)
|--------------------------------------------------------------------------
*/
Route::prefix('user')->group(function () {
    // Auth & OTP
    Route::post('/auth/register', [UserAuthController::class, 'register']);
    Route::post('/auth/verify-otp', [UserAuthController::class, 'verifyOtp']);
    Route::post('/auth/resend-otp', [UserAuthController::class, 'resendOtp']);
    Route::post('/auth/login', [UserAuthController::class, 'login']);
    Route::post('/auth/google', [UserAuthController::class, 'googleLogin']);

    // Library Discovery & Live Seat Availability
    Route::get('/libraries', [LibraryDiscoveryController::class, 'index']);
    Route::get('/libraries/{id}', [LibraryDiscoveryController::class, 'show']);

    // Category Discovery & Showcase Banners
    Route::get('/categories', [CategoryController::class, 'index']);
    Route::get('/categories/{slug}', [CategoryController::class, 'show']);
    Route::get('/banners', [LibraryDiscoveryController::class, 'banners']);
    Route::get('/banners/{id}', [LibraryDiscoveryController::class, 'showBanner']);
});

/*
|--------------------------------------------------------------------------
| Unified Vendor Endpoints (Library, Classes, Hostel, Mess & All Categories)
|--------------------------------------------------------------------------
| Common registration, login, OTP, profile, photos & category-driven structure.
*/
Route::prefix('vendor')->group(function () {
    // Public Category List for Vendor Registration & Auth
    Route::get('/categories', [CategoryController::class, 'index']);
    Route::post('/auth/register', [ManagerAuthController::class, 'register']);
    Route::post('/auth/verify-otp', [ManagerAuthController::class, 'verifyOtp']);
    Route::post('/auth/login', [ManagerAuthController::class, 'login']);

    // Protected Vendor Controls (Internal structure adapts to registered category)
    Route::middleware(['auth:sanctum', 'manager'])->group(function () {
        // Common Vendor Account & Personal Profile
        Route::get('/me', [ManagerAuthController::class, 'me']);
        Route::get('/profile', [ManagerAuthController::class, 'profile']);
        Route::post('/profile', [ManagerAuthController::class, 'updateProfile']);
        Route::put('/profile', [ManagerAuthController::class, 'updateProfile']);
        Route::patch('/profile', [ManagerAuthController::class, 'updateProfile']);
        Route::post('/logout', [ManagerAuthController::class, 'logout']);

        // Category-Aware Dashboard & Business Listing
        Route::get('/dashboard', [ManagerSeatController::class, 'dashboard']);
        Route::get('/business', [ManagerLibraryController::class, 'getProfile']);
        Route::post('/business', [ManagerLibraryController::class, 'updateCategoryDetails']);
        Route::put('/business', [ManagerLibraryController::class, 'updateCategoryDetails']);
        Route::patch('/business', [ManagerLibraryController::class, 'updateCategoryDetails']);

        // Category-Specific Details & Multiple Images
        Route::get('/category-details', [ManagerLibraryController::class, 'getCategoryDetails']);
        Route::post('/category-details', [ManagerLibraryController::class, 'updateCategoryDetails']);
        Route::put('/category-details', [ManagerLibraryController::class, 'updateCategoryDetails']);
        Route::patch('/category-details', [ManagerLibraryController::class, 'updateCategoryDetails']);
        Route::post('/photos', [ManagerLibraryController::class, 'uploadPhotos']);
        Route::delete('/photos', [ManagerLibraryController::class, 'deletePhoto']);

        // Operating Timings & Facilities (All Categories)
        Route::get('/timings', [ManagerLibraryController::class, 'getTimings']);
        Route::put('/timings', [ManagerLibraryController::class, 'updateTimings']);
        Route::get('/facilities', [ManagerLibraryController::class, 'getFacilities']);
        Route::post('/facilities', [ManagerLibraryController::class, 'storeFacility']);
        Route::put('/facilities/{id}', [ManagerLibraryController::class, 'updateFacility']);
        Route::delete('/facilities/{id}', [ManagerLibraryController::class, 'destroyFacility']);

        // Library-Scoped Student Complaints (for this vendor's listing only)
        Route::get('/complaints', [ComplaintController::class, 'ownerIndex']);
        Route::put('/complaints/{id}', [ComplaintController::class, 'ownerResolve']);
        Route::post('/complaints/{id}', [ComplaintController::class, 'ownerResolve']);
        Route::patch('/complaints/{id}', [ComplaintController::class, 'ownerResolve']);

        // Library-Only Modules (Seats, Membership Plans, Payments & Payouts)
        Route::get('/seats/availability', [ManagerLibraryController::class, 'getSeatAvailability']);
        Route::get('/seats', [ManagerSeatController::class, 'index']);
        Route::post('/seats/setup', [ManagerSeatController::class, 'setupSeats']);
        Route::post('/seats', [ManagerSeatController::class, 'store']);
        Route::put('/seats/{id}/status', [ManagerSeatController::class, 'updateStatus']);
        Route::delete('/seats/{id}', [ManagerSeatController::class, 'destroy']);

        Route::get('/users', [ManagerSeatController::class, 'getLibraryUsers']);
        Route::get('/users/{userId}', [ManagerSeatController::class, 'getLibraryUserDetail']);
        Route::get('/students', [ManagerSeatController::class, 'getLibraryUsers']);
        Route::get('/students/{userId}', [ManagerSeatController::class, 'getLibraryUserDetail']);

        Route::get('/plans', [ManagerLibraryController::class, 'getPlans']);
        Route::post('/plans', [ManagerLibraryController::class, 'storePlan']);
        Route::put('/plans/{id}', [ManagerLibraryController::class, 'updatePlan']);
        Route::patch('/plans/{id}/toggle', [ManagerLibraryController::class, 'togglePlan']);
        Route::delete('/plans/{id}', [ManagerLibraryController::class, 'destroyPlan']);

        Route::get('/payment/details', [ManagerPaymentController::class, 'getPaymentDetails']);
        Route::post('/payment/verify', [ManagerPaymentController::class, 'verifyPayment']);
        Route::get('/payments', [ManagerPaymentController::class, 'getLibraryPayments']);
        Route::get('/payout-settings', [ManagerPaymentController::class, 'getPayoutSettings']);
        Route::post('/payout-settings', [ManagerPaymentController::class, 'updatePayoutSettings']);
        Route::put('/payout-settings', [ManagerPaymentController::class, 'updatePayoutSettings']);
        Route::get('/payouts', [ManagerPaymentController::class, 'getPayoutHistory']);

        // Coaching Classes Module (Courses)
        Route::get('/courses', [ManagerLibraryController::class, 'getCourses']);
        Route::post('/courses', [ManagerLibraryController::class, 'storeCourse']);
        Route::put('/courses/{id}', [ManagerLibraryController::class, 'updateCourse']);
        Route::delete('/courses/{id}', [ManagerLibraryController::class, 'destroyCourse']);

        // Hostel & PG Module (Rooms & Beds)
        Route::get('/hostel-rooms', [ManagerLibraryController::class, 'getHostelRooms']);
        Route::post('/hostel-rooms', [ManagerLibraryController::class, 'storeHostelRoom']);
        Route::put('/hostel-rooms/{id}', [ManagerLibraryController::class, 'updateHostelRoom']);
        Route::delete('/hostel-rooms/{id}', [ManagerLibraryController::class, 'destroyHostelRoom']);

        // Student Mess Module (Meal Plans & Menus)
        Route::get('/mess-menus', [ManagerLibraryController::class, 'getMessMenus']);
        Route::post('/mess-menus', [ManagerLibraryController::class, 'storeMessMenu']);
        Route::put('/mess-menus/{id}', [ManagerLibraryController::class, 'updateMessMenu']);
        Route::delete('/mess-menus/{id}', [ManagerLibraryController::class, 'destroyMessMenu']);
    });
});

/*
|--------------------------------------------------------------------------
| Library Manager Endpoints (Legacy Alias for /api/vendor/*)
|--------------------------------------------------------------------------
*/
Route::prefix('manager')->group(function () {
    // Manager Registration & Auth
    Route::post('/auth/register', [ManagerAuthController::class, 'register']);
    Route::post('/auth/verify-otp', [ManagerAuthController::class, 'verifyOtp']);
    Route::post('/auth/login', [ManagerAuthController::class, 'login']);

    // Manager Protected Controls
    Route::middleware(['auth:sanctum', 'manager'])->group(function () {
        // Manager / Category Owner Personal & Business Profile
        Route::get('/me', [ManagerAuthController::class, 'me']);
        Route::get('/profile', [ManagerAuthController::class, 'profile']);
        Route::post('/profile', [ManagerAuthController::class, 'updateProfile']);
        Route::put('/profile', [ManagerAuthController::class, 'updateProfile']);
        Route::patch('/profile', [ManagerAuthController::class, 'updateProfile']);
        Route::post('/logout', [ManagerAuthController::class, 'logout']);

        // Listing Profile & Category Details (Vendor Onboarding / Edit)
        Route::get('/library/profile', [ManagerLibraryController::class, 'getProfile']);
        Route::post('/library/listing', [ManagerLibraryController::class, 'updateListing']);
        Route::put('/library/listing', [ManagerLibraryController::class, 'updateListing']);
        Route::put('/library/profile', [ManagerLibraryController::class, 'updateListing']);
        Route::get('/category-details', [ManagerLibraryController::class, 'getCategoryDetails']);
        Route::post('/category-details', [ManagerLibraryController::class, 'updateCategoryDetails']);
        Route::put('/category-details', [ManagerLibraryController::class, 'updateCategoryDetails']);
        Route::patch('/category-details', [ManagerLibraryController::class, 'updateCategoryDetails']);

        // Listing Photos & Multiple Gallery Images Management
        Route::post('/library/photos', [ManagerLibraryController::class, 'uploadPhotos']);
        Route::delete('/library/photos', [ManagerLibraryController::class, 'deletePhoto']);
        Route::post('/category-details/photos', [ManagerLibraryController::class, 'uploadPhotos']);
        Route::delete('/category-details/photos', [ManagerLibraryController::class, 'deletePhoto']);

        // Library Operating Hours & Shift Timings
        Route::get('/library/timings', [ManagerLibraryController::class, 'getTimings']);
        Route::put('/library/timings', [ManagerLibraryController::class, 'updateTimings']);

        // Suvidha / Facilities Management (Wi-Fi, AC, Charging, Lockers, Water, Washrooms)
        Route::get('/library/facilities', [ManagerLibraryController::class, 'getFacilities']);
        Route::post('/library/facilities', [ManagerLibraryController::class, 'storeFacility']);
        Route::put('/library/facilities/{id}', [ManagerLibraryController::class, 'updateFacility']);
        Route::delete('/library/facilities/{id}', [ManagerLibraryController::class, 'destroyFacility']);

        // Membership Plans & Pricing Management (Custom Rates & Days)
        Route::get('/library/plans', [ManagerLibraryController::class, 'getPlans']);
        Route::post('/library/plans', [ManagerLibraryController::class, 'storePlan']);
        Route::put('/library/plans/{id}', [ManagerLibraryController::class, 'updatePlan']);
        Route::patch('/library/plans/{id}/toggle', [ManagerLibraryController::class, 'togglePlan']);
        Route::delete('/library/plans/{id}', [ManagerLibraryController::class, 'destroyPlan']);

        // Coaching Classes - Courses Management
        Route::get('/library/courses', [ManagerLibraryController::class, 'getCourses']);
        Route::post('/library/courses', [ManagerLibraryController::class, 'storeCourse']);
        Route::put('/library/courses/{id}', [ManagerLibraryController::class, 'updateCourse']);
        Route::delete('/library/courses/{id}', [ManagerLibraryController::class, 'destroyCourse']);

        // Hostel & PG - Rooms & Beds Management
        Route::get('/library/hostel-rooms', [ManagerLibraryController::class, 'getHostelRooms']);
        Route::post('/library/hostel-rooms', [ManagerLibraryController::class, 'storeHostelRoom']);
        Route::put('/library/hostel-rooms/{id}', [ManagerLibraryController::class, 'updateHostelRoom']);
        Route::delete('/library/hostel-rooms/{id}', [ManagerLibraryController::class, 'destroyHostelRoom']);

        // Student Mess & Dining - Meal Menus Management
        Route::get('/library/mess-menus', [ManagerLibraryController::class, 'getMessMenus']);
        Route::post('/library/mess-menus', [ManagerLibraryController::class, 'storeMessMenu']);
        Route::put('/library/mess-menus/{id}', [ManagerLibraryController::class, 'updateMessMenu']);
        Route::delete('/library/mess-menus/{id}', [ManagerLibraryController::class, 'destroyMessMenu']);

        // Seat Management & Live Availability
        Route::get('/dashboard', [ManagerSeatController::class, 'dashboard']);
        Route::get('/seats/availability', [ManagerLibraryController::class, 'getSeatAvailability']);
        Route::get('/seats', [ManagerSeatController::class, 'index']);
        Route::post('/seats/setup', [ManagerSeatController::class, 'setupSeats']);
        Route::post('/seats', [ManagerSeatController::class, 'store']);
        Route::put('/seats/{id}/status', [ManagerSeatController::class, 'updateStatus']);
        Route::delete('/seats/{id}', [ManagerSeatController::class, 'destroy']);

        // Library-Scoped Users / Students Management
        Route::get('/users', [ManagerSeatController::class, 'getLibraryUsers']);
        Route::get('/users/{userId}', [ManagerSeatController::class, 'getLibraryUserDetail']);
        Route::get('/students', [ManagerSeatController::class, 'getLibraryUsers']);
        Route::get('/students/{userId}', [ManagerSeatController::class, 'getLibraryUserDetail']);

        // Onboarding Fee & Library Payment Transactions
        Route::get('/payment/details', [ManagerPaymentController::class, 'getPaymentDetails']);
        Route::post('/payment/verify', [ManagerPaymentController::class, 'verifyPayment']);
        Route::get('/payments', [ManagerPaymentController::class, 'getLibraryPayments']);

        // Payout Settings (UPI & Bank details) & Automated Pass Transfer History
        Route::get('/payout-settings', [ManagerPaymentController::class, 'getPayoutSettings']);
        Route::post('/payout-settings', [ManagerPaymentController::class, 'updatePayoutSettings']);
        Route::put('/payout-settings', [ManagerPaymentController::class, 'updatePayoutSettings']);
        Route::get('/payouts', [ManagerPaymentController::class, 'getPayoutHistory']);

        // Library-Scoped Student Complaints
        Route::get('/complaints', [ComplaintController::class, 'ownerIndex']);
        Route::put('/complaints/{id}', [ComplaintController::class, 'ownerResolve']);
        Route::post('/complaints/{id}', [ComplaintController::class, 'ownerResolve']);
        Route::patch('/complaints/{id}', [ComplaintController::class, 'ownerResolve']);
    });
});

/*
|--------------------------------------------------------------------------
| Super Admin API Endpoints (Users, Libraries & Owners, Seats, Payments, Dashboard)
|--------------------------------------------------------------------------
*/
Route::prefix('admin')->middleware(['auth:sanctum', 'staff'])->group(function () {
    Route::get('/dashboard', [AdminApiController::class, 'getDashboardMetrics']);
    Route::get('/categories', [AdminApiController::class, 'getCategories']);
    Route::post('/categories', [AdminApiController::class, 'storeCategory']);
    Route::put('/categories/{id}', [AdminApiController::class, 'updateCategory']);
    Route::delete('/categories/{id}', [AdminApiController::class, 'destroyCategory']);
    Route::get('/users', [AdminApiController::class, 'getUsers']);
    Route::get('/libraries', [AdminApiController::class, 'getLibraries']);
    Route::get('/libraries/{id}', [AdminApiController::class, 'getLibrary']);
    Route::put('/libraries/{id}/fee', [AdminApiController::class, 'updateLibraryFee']);
    Route::get('/seats', [AdminApiController::class, 'getSeatsOverview']);
    Route::get('/payments', [AdminApiController::class, 'getPayments']);

    // Platform Settings (One-Time Library Registration Fee, etc.)
    Route::get('/settings', [AdminApiController::class, 'getSettings']);
    Route::put('/settings', [AdminApiController::class, 'updateSettings']);

    // Admin Facility & Notice Management
    Route::put('/facilities/{id}', [FacilityController::class, 'updateStatus']);
    Route::post('/notices', [NoticeController::class, 'store']);
    Route::delete('/notices/{id}', [NoticeController::class, 'destroy']);

    // Admin Complaints Management
    Route::get('/complaints', [ComplaintController::class, 'adminIndex']);
    Route::put('/complaints/{id}', [ComplaintController::class, 'adminResolve']);

    // Admin Dispatch Fee Reminders
    Route::post('/fee-reminders/dispatch', function (FeeReminderService $service) {
        $result = $service->sendReminders();

        return response()->json([
            'success' => true,
            'message' => 'Fee reminders and pending payment alerts processed.',
            'result' => $result,
        ]);
    });
});

/*
|--------------------------------------------------------------------------
| Authenticated User Actions (Sanctum Protected)
|--------------------------------------------------------------------------
*/
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Student Profile
    Route::get('/user/profile', [UserProfileController::class, 'profile']);
    Route::post('/user/profile', [UserProfileController::class, 'updateProfile']);
    Route::put('/user/profile', [UserProfileController::class, 'updateProfile']);
    Route::patch('/user/profile', [UserProfileController::class, 'updateProfile']);

    // Seat Booking Actions
    Route::post('/bookings', [BookingController::class, 'store']);
    Route::get('/my-bookings', [BookingController::class, 'myBookings']);
    Route::post('/bookings/{id}/cancel', [BookingController::class, 'cancelBooking']);

    // Membership Subscriptions (1 Month, 3 Months, 6 Months, 1 Year)
    Route::post('/plans/subscribe', [MembershipController::class, 'subscribe']);
    Route::get('/my-subscription', [MembershipController::class, 'mySubscription']);

    // Online Payments (Cashfree / UPI / QR Code & Payment History)
    Route::post('/payments/intent', [PaymentApiController::class, 'createPaymentIntent']);
    Route::post('/payments/verify', [PaymentApiController::class, 'verifyPayment']);
    Route::post('/payments/cashfree/verify', [PaymentApiController::class, 'verifyCashfree']);
    Route::get('/my-payments', [PaymentApiController::class, 'myPayments']);

    // QR Entry / Exit Scan & Study Hours Tracking
    Route::post('/attendance/scan-qr', [AttendanceController::class, 'scanQr']);
    Route::get('/study-hours/today', [AttendanceController::class, 'todayStudyHours']);
    Route::get('/attendance/history', [AttendanceController::class, 'history']);

    // Vacant Seat Alert (Waiting List)
    Route::post('/waiting-list/join', [SeatAlertController::class, 'joinWaitingList']);
    Route::get('/waiting-list/my', [SeatAlertController::class, 'myWaitingList']);
    Route::delete('/waiting-list/{id}', [SeatAlertController::class, 'leaveWaitingList']);

    // Smart Vacancy Alerts (Claim within 5 minutes)
    Route::post('/smart-vacancy-alerts/{id}/fast-book', [SeatAlertController::class, 'fastBookVacancy']);

    // Complaints / Feedback
    Route::post('/complaints', [ComplaintController::class, 'store']);
    Route::get('/my-complaints', [ComplaintController::class, 'myComplaints']);
    Route::get('/my-contact-messages', [ContactController::class, 'myMessages']);

    // In-app Notifications (Auto Fee Reminders, Seat Alerts, etc.)
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead']);

    // Staff Reception Controls
    Route::middleware('staff')->group(function () {
        Route::put('/seats/{id}/status', [SeatController::class, 'updateSeatStatus']);
        Route::post('/bookings/verify-pass', [BookingController::class, 'verifyPass']);
        Route::post('/attendance/verify-pass', [AttendanceController::class, 'verifyStaffPass']);
    });
});

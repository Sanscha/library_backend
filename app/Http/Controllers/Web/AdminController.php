<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Category;
use App\Models\ContactMessage;
use App\Models\Course;
use App\Models\Facility;
use App\Models\HostelRoom;
use App\Models\Library;
use App\Models\MessMenu;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Seat;
use App\Models\Setting;
use App\Models\User;
use App\Models\Zone;
use App\Services\LibraryUserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminController extends Controller
{
    /**
     * Show Admin Login Page.
     */
    public function loginForm(): View|RedirectResponse
    {
        if (Auth::check() && Auth::user()->isStaff()) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.login');
    }

    /**
     * Handle Admin/Staff Web Login.
     */
    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => 'required|string',
            'password' => 'required|string',
        ]);

        $user = User::where('email', $credentials['email'])
            ->orWhere('phone', $credentials['email'])
            ->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            return back()->withInput()->with('error', 'Invalid email or password.');
        }

        if (! $user->isStaff()) {
            return back()->withInput()->with('error', 'Access denied. You do not have staff or administrator privileges.');
        }

        if (! $user->isActive()) {
            return back()->withInput()->with('error', 'Your staff account has been deactivated. Contact an administrator.');
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended(route('admin.dashboard'))->with('success', 'Welcome back, '.$user->name.'!');
    }

    /**
     * Log out admin/staff session.
     */
    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login')->with('success', 'Logged out successfully.');
    }

    /**
     * Dashboard Overview with Live Floor Map and Key Metrics.
     */
    public function dashboard(): View
    {
        $today = date('Y-m-d');

        $totalMembers = User::whereIn('role', ['user', 'member'])->count();
        $totalManagers = User::whereIn('role', ['manager', 'vendor'])->count();
        $totalLibraries = Library::count();
        $activeLibraries = Library::where('status', 'active')->count();
        $pendingLibraries = Library::where('payment_status', 'unpaid')->count();
        $totalRevenue = Payment::where('status', 'completed')->sum('amount');
        $libraryRegRevenue = Payment::where('type', 'library_registration')->where('status', 'completed')->sum('amount');
        $studentBookingRevenue = Payment::where('type', '!=', 'library_registration')->where('status', 'completed')->sum('amount');

        // Multi-category metrics
        $categoryBreakdown = [
            'library' => Library::where('category', 'library')->count(),
            'classes' => Library::where('category', 'classes')->count(),
            'hostel' => Library::where('category', 'hostel')->count(),
            'mess' => Library::where('category', 'mess')->count(),
        ];
        $totalCourses = Course::where('is_active', true)->count();
        $totalHostelBeds = HostelRoom::sum('total_beds');
        $totalMessMenus = MessMenu::where('is_active', true)->count();

        $totalSeats = Seat::count();
        $occupiedSeats = Seat::where('status', 'occupied')->count();
        $reservedSeats = Seat::where('status', 'reserved')->count();
        $availableSeats = Seat::where('status', 'available')->count();
        $maintenanceSeats = Seat::where('status', 'maintenance')->count();

        $occupancyRate = $totalSeats > 0 ? round((($occupiedSeats + $reservedSeats) / $totalSeats) * 100, 1) : 0;

        $todayBookingsCount = Booking::where('booking_date', $today)->where('status', '!=', 'cancelled')->count();
        $totalRevenueToday = Payment::whereDate('created_at', $today)->where('status', 'completed')->sum('amount');
        $totalRevenueMonth = Payment::whereMonth('created_at', date('m'))->whereYear('created_at', date('Y'))->where('status', 'completed')->sum('amount');

        $zones = Zone::with(['seats' => function ($query) {
            $query->orderBy('seat_number');
        }])->get();

        $recentPayments = Payment::with(['user', 'library', 'plan', 'collector'])
            ->latest()
            ->limit(8)
            ->get();

        $recentBookings = Booking::with(['user', 'seat.zone'])
            ->latest()
            ->limit(6)
            ->get();

        $recentLibraries = Library::with(['owner', 'categoryModel'])
            ->latest()
            ->limit(6)
            ->get();

        $recentUsers = User::whereIn('role', ['user', 'member'])
            ->latest()
            ->limit(6)
            ->get();

        $categories = Category::withCount('libraries')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('admin.dashboard', compact(
            'totalMembers',
            'totalManagers',
            'totalLibraries',
            'activeLibraries',
            'pendingLibraries',
            'totalRevenue',
            'libraryRegRevenue',
            'studentBookingRevenue',
            'totalSeats',
            'occupiedSeats',
            'reservedSeats',
            'availableSeats',
            'maintenanceSeats',
            'occupancyRate',
            'todayBookingsCount',
            'totalRevenueToday',
            'totalRevenueMonth',
            'zones',
            'recentPayments',
            'recentBookings',
            'recentLibraries',
            'recentUsers',
            'categoryBreakdown',
            'totalCourses',
            'totalHostelBeds',
            'totalMessMenus',
            'categories'
        ));
    }

    /**
     * Categories Management Module.
     */
    public function categories(Request $request): View
    {
        $allCategories = Category::withCount([
            'libraries',
            'libraries as active_libraries_count' => function ($q) {
                $q->where('status', 'active');
            },
        ])->orderBy('sort_order')->orderBy('id')->get();

        $query = Category::withCount([
            'libraries',
            'libraries as active_libraries_count' => function ($q) {
                $q->where('status', 'active');
            },
        ])->orderBy('sort_order')->orderBy('id');

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhere('badge_text', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($status = $request->input('status')) {
            if ($status === 'active') {
                $query->where('is_active', true);
            } elseif ($status === 'inactive') {
                $query->where('is_active', false);
            }
        }

        if ($categorySlug = $request->input('category')) {
            $query->where('slug', $categorySlug);
        }

        $categories = $query->get();

        $metrics = [
            'total' => $allCategories->count(),
            'active' => $allCategories->where('is_active', true)->count(),
            'inactive' => $allCategories->where('is_active', false)->count(),
            'total_listings' => Library::count(),
        ];

        return view('admin.categories', compact('categories', 'allCategories', 'metrics'));
    }

    /**
     * Create a new category from Admin Panel.
     */
    public function storeCategory(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'slug' => 'nullable|string|max:100|unique:categories,slug',
            'icon' => 'nullable|string|max:100',
            'badge_text' => 'nullable|string|max:100',
            'color' => 'nullable|string|max:30',
            'description' => 'nullable|string|max:1000',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        $slug = ! empty($validated['slug'])
            ? Str::slug($validated['slug'])
            : Str::slug($validated['name']);

        if (Category::where('slug', $slug)->exists()) {
            $slug .= '-'.Str::lower(Str::random(4));
        }

        $category = Category::create([
            'name' => $validated['name'],
            'slug' => $slug,
            'icon' => $validated['icon'] ?: 'category_rounded',
            'badge_text' => $validated['badge_text'] ?? null,
            'color' => $validated['color'] ?: '#FF6B00',
            'description' => $validated['description'] ?? null,
            'sort_order' => (int) ($validated['sort_order'] ?? ((int) Category::max('sort_order') + 1)),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return back()->with('success', "Category '{$category->name}' added successfully.");
    }

    /**
     * Update an existing category from Admin Panel.
     */
    public function updateCategory(Request $request, int|string $id): RedirectResponse
    {
        $category = Category::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'slug' => ['nullable', 'string', 'max:100', Rule::unique('categories', 'slug')->ignore($category->id)],
            'icon' => 'nullable|string|max:100',
            'badge_text' => 'nullable|string|max:100',
            'color' => 'nullable|string|max:30',
            'description' => 'nullable|string|max:1000',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        $oldSlug = $category->slug;
        $newSlug = ! empty($validated['slug'])
            ? Str::slug($validated['slug'])
            : $oldSlug;

        $category->update([
            'name' => $validated['name'],
            'slug' => $newSlug,
            'icon' => $validated['icon'] ?: $category->icon,
            'badge_text' => $validated['badge_text'] ?? null,
            'color' => $validated['color'] ?: $category->color,
            'description' => $validated['description'] ?? null,
            'sort_order' => (int) ($validated['sort_order'] ?? $category->sort_order),
            'is_active' => $request->boolean('is_active'),
        ]);

        if ($newSlug !== $oldSlug) {
            Library::where('category_id', $category->id)->update(['category' => $newSlug]);
        }

        return back()->with('success', "Category '{$category->name}' updated successfully.");
    }

    /**
     * Toggle active status of a category.
     */
    public function toggleCategory(int|string $id): RedirectResponse
    {
        $category = Category::findOrFail($id);
        $category->is_active = ! $category->is_active;
        $category->save();

        $state = $category->is_active ? 'activated' : 'deactivated';

        return back()->with('success', "Category '{$category->name}' {$state}.");
    }

    /**
     * Delete an unused category.
     */
    public function destroyCategory(int|string $id): RedirectResponse
    {
        $category = Category::withCount('libraries')->findOrFail($id);

        if ($category->libraries_count > 0) {
            return back()->with('error', "Cannot delete '{$category->name}' because {$category->libraries_count} listing(s) belong to it.");
        }

        $name = $category->name;
        $category->delete();

        return back()->with('success', "Category '{$name}' deleted.");
    }

    /**
     * Libraries & Owners Management Module.
     */
    public function libraries(Request $request): View
    {
        $query = Library::with(['owner', 'seats', 'categoryModel'])
            ->withCount([
                'seats as total_seats_count',
                'seats as available_seats_count' => function ($q) {
                    $q->where('status', 'available');
                },
                'seats as occupied_seats_count' => function ($q) {
                    $q->where('status', 'occupied');
                },
                'courses as active_courses_count' => function ($q) {
                    $q->where('is_active', true);
                },
                'hostelRooms as total_rooms_count',
                'messMenus as active_menus_count' => function ($q) {
                    $q->where('is_active', true);
                },
            ])
            ->latest();

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhereHas('owner', function ($oq) use ($search) {
                        $oq->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    });
            });
        }

        if ($category = $request->input('category')) {
            $query->where('category', $category);
        }

        if ($paymentStatus = $request->input('payment_status')) {
            $query->where('payment_status', $paymentStatus);
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $libraries = $query->paginate(15)->withQueryString();

        $metrics = [
            'total' => Library::count(),
            'active' => Library::where('status', 'active')->count(),
            'pending_payment' => Library::where('payment_status', 'unpaid')->count(),
            'reg_revenue' => Payment::where('type', 'library_registration')->where('status', 'completed')->sum('amount'),
            'library' => Library::where('category', 'library')->count(),
            'classes' => Library::where('category', 'classes')->count(),
            'hostel' => Library::where('category', 'hostel')->count(),
            'mess' => Library::where('category', 'mess')->count(),
        ];

        $categories = Category::withCount('libraries')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $managers = User::whereIn('role', ['manager', 'vendor', 'admin', 'staff'])
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'phone', 'role']);

        $defaultRegistrationFee = (float) Setting::get('library_registration_fee', 999.00);

        return view('admin.libraries', compact('libraries', 'metrics', 'categories', 'managers', 'defaultRegistrationFee'));
    }

    /**
     * Create a new listing (Library, Classes, Hostel, Mess, or custom category) from Admin Panel.
     */
    public function storeLibrary(Request $request): RedirectResponse
    {
        $ownerMode = $request->input('owner_mode', 'existing');

        $rules = [
            'category' => 'required|string|exists:categories,slug',
            'name' => 'required|string|max:255',
            'address' => 'required|string',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'pincode' => 'nullable|string|max:20',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'phone' => 'nullable|string|max:25',
            'email' => 'nullable|email|max:150',
            'contact_person' => 'nullable|string|max:150',
            'website' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'amenities' => 'nullable',
            'image_file' => 'nullable|file|image|max:10240',
            'image' => 'nullable|string|max:500',
            'total_seats' => 'nullable|integer|min:0',
            'registration_fee' => 'nullable|numeric|min:0',
            'payment_status' => 'nullable|in:paid,unpaid',
            'status' => 'nullable|in:active,pending_payment,suspended',
            // Classes
            'courses_offered' => 'nullable',
            'batch_timings' => 'nullable',
            'faculty_details' => 'nullable|string',
            // Hostel
            'hostel_type' => 'nullable|in:boys,girls,co_ed',
            'room_types' => 'nullable',
            'monthly_rent_starting' => 'nullable|numeric|min:0',
            'security_deposit' => 'nullable|numeric|min:0',
            'curfew_time' => 'nullable|string|max:50',
            // Mess
            'mess_type' => 'nullable|in:pure_veg,veg_non_veg,jain',
            'meal_offerings' => 'nullable',
            'monthly_mess_rate' => 'nullable|numeric|min:0',
            'daily_diet_rate' => 'nullable|numeric|min:0',
        ];

        if ($ownerMode === 'new') {
            $rules['owner_name'] = 'required|string|max:255';
            $rules['owner_email'] = 'required|email|max:255|unique:users,email';
            $rules['owner_phone'] = 'required|string|max:20|unique:users,phone';
            $rules['owner_password'] = 'required|string|min:6';
        } else {
            $rules['user_id'] = 'required|exists:users,id';
        }

        $validated = $request->validate($rules);

        $library = DB::transaction(function () use ($request, $validated, $ownerMode) {
            if ($ownerMode === 'new') {
                $owner = User::create([
                    'name' => $validated['owner_name'],
                    'email' => $validated['owner_email'],
                    'phone' => $validated['owner_phone'],
                    'role' => 'manager',
                    'status' => 'active',
                    'email_verified_at' => now(),
                    'password' => Hash::make($validated['owner_password']),
                ]);
                $ownerId = $owner->id;
            } else {
                $ownerId = (int) $validated['user_id'];
            }

            $categoryModel = Category::where('slug', $validated['category'])->firstOrFail();

            $imagePath = $validated['image'] ?? null;
            if ($request->hasFile('image_file')) {
                $imagePath = $request->file('image_file')->store('libraries', 'public');
            }

            $library = new Library;
            $library->user_id = $ownerId;
            $library->category_id = $categoryModel->id;
            $library->category = $categoryModel->slug;
            $library->name = $validated['name'];
            $library->slug = Library::createUniqueSlug($validated['name']);
            $library->image = $imagePath;
            $library->address = $validated['address'];
            $library->city = $validated['city'] ?? null;
            $library->state = $validated['state'] ?? null;
            $library->pincode = $validated['pincode'] ?? null;
            $library->latitude = $validated['latitude'] ?? null;
            $library->longitude = $validated['longitude'] ?? null;
            $library->phone = $validated['phone'] ?? null;
            $library->email = $validated['email'] ?? null;
            $library->total_seats = (int) ($validated['total_seats'] ?? 0);
            $library->registration_fee = (float) ($validated['registration_fee'] ?? Setting::get('library_registration_fee', 999.00));
            $library->payment_status = $validated['payment_status'] ?? 'paid';
            $library->status = $validated['status'] ?? 'active';

            $this->applyListingDetails($library, $request, $validated);
            $library->save();

            Facility::seedDefaultsForLibrary($library->id);

            return $library;
        });

        return redirect()
            ->route('admin.libraries.show', $library->id)
            ->with('success', "Listing '{$library->name}' created under category '{$library->category}'.");
    }

    /**
     * Update an existing listing's category, general details, and category-specific fields.
     */
    public function updateLibrary(Request $request, int|string $id): RedirectResponse
    {
        $library = Library::findOrFail($id);

        $validated = $request->validate([
            'category' => 'required|string|exists:categories,slug',
            'name' => 'required|string|max:255',
            'address' => 'required|string',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'pincode' => 'nullable|string|max:20',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'phone' => 'nullable|string|max:25',
            'email' => 'nullable|email|max:150',
            'contact_person' => 'nullable|string|max:150',
            'website' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'amenities' => 'nullable',
            'image' => 'nullable|string|max:500',
            'image_file' => 'nullable|file|image|max:10240',
            'total_seats' => 'nullable|integer|min:0',
            // Classes
            'courses_offered' => 'nullable',
            'batch_timings' => 'nullable',
            'faculty_details' => 'nullable|string',
            // Hostel
            'hostel_type' => 'nullable|in:boys,girls,co_ed',
            'room_types' => 'nullable',
            'monthly_rent_starting' => 'nullable|numeric|min:0',
            'security_deposit' => 'nullable|numeric|min:0',
            'curfew_time' => 'nullable|string|max:50',
            // Mess
            'mess_type' => 'nullable|in:pure_veg,veg_non_veg,jain',
            'meal_offerings' => 'nullable',
            'monthly_mess_rate' => 'nullable|numeric|min:0',
            'daily_diet_rate' => 'nullable|numeric|min:0',
        ]);

        $categoryModel = Category::where('slug', $validated['category'])->firstOrFail();

        $library->category_id = $categoryModel->id;
        $library->category = $categoryModel->slug;
        $library->name = $validated['name'];
        $library->address = $validated['address'];
        $library->city = $validated['city'] ?? null;
        $library->state = $validated['state'] ?? null;
        $library->pincode = $validated['pincode'] ?? null;
        $library->latitude = $validated['latitude'] ?? $library->latitude;
        $library->longitude = $validated['longitude'] ?? $library->longitude;
        $library->phone = $validated['phone'] ?? null;
        $library->email = $validated['email'] ?? null;

        if (array_key_exists('total_seats', $validated) && $validated['total_seats'] !== null) {
            $library->total_seats = (int) $validated['total_seats'];
        }

        if ($request->hasFile('image_file')) {
            $library->image = $request->file('image_file')->store('libraries', 'public');
        } elseif (! empty($validated['image'])) {
            $library->image = $validated['image'];
        }

        $this->applyListingDetails($library, $request, $validated);
        $library->save();

        return back()->with('success', "Listing '{$library->name}' details updated successfully.");
    }

    /**
     * Add a course to a Classes listing from Admin Panel.
     */
    public function storeCourse(Request $request, int|string $id): RedirectResponse
    {
        $library = Library::findOrFail($id);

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
            'status' => 'nullable|in:open,ongoing,closed',
        ]);

        $course = $library->courses()->create([
            'title' => $validated['title'],
            'code' => $validated['code'] ?? null,
            'description' => $validated['description'] ?? null,
            'duration_months' => (int) ($validated['duration_months'] ?? 6),
            'fee' => $validated['fee'],
            'discounted_fee' => $validated['discounted_fee'] ?? null,
            'batch_timing' => $validated['batch_timing'] ?? null,
            'instructor_name' => $validated['instructor_name'] ?? null,
            'max_students' => $validated['max_students'] ?? null,
            'status' => $validated['status'] ?? 'open',
            'is_active' => $request->boolean('is_active', true),
        ]);

        return back()->with('success', "Course '{$course->title}' added successfully.");
    }

    /**
     * Update an existing course from Admin Panel.
     */
    public function updateCourse(Request $request, int|string $libraryId, int|string $courseId): RedirectResponse
    {
        $library = Library::findOrFail($libraryId);
        $course = $library->courses()->findOrFail($courseId);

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
            'status' => 'nullable|in:open,ongoing,closed',
        ]);

        $course->update(array_merge($validated, [
            'duration_months' => (int) ($validated['duration_months'] ?? $course->duration_months),
            'is_active' => $request->boolean('is_active'),
        ]));

        return back()->with('success', "Course '{$course->title}' updated.");
    }

    /**
     * Delete a course from Admin Panel.
     */
    public function destroyCourse(int|string $libraryId, int|string $courseId): RedirectResponse
    {
        $library = Library::findOrFail($libraryId);
        $course = $library->courses()->findOrFail($courseId);
        $title = $course->title;
        $course->delete();

        return back()->with('success', "Course '{$title}' deleted.");
    }

    /**
     * Add a hostel room from Admin Panel.
     */
    public function storeHostelRoom(Request $request, int|string $id): RedirectResponse
    {
        $library = Library::findOrFail($id);

        $validated = $request->validate([
            'room_number' => 'required|string|max:50',
            'room_type' => 'nullable|in:single,2_sharing,3_sharing,4_sharing',
            'total_beds' => 'required|integer|min:1',
            'available_beds' => 'required|integer|min:0',
            'rent_per_bed' => 'required|numeric|min:0',
            'deposit_amount' => 'nullable|numeric|min:0',
            'amenities' => 'nullable',
            'status' => 'nullable|in:available,full,maintenance',
        ]);

        $room = $library->hostelRooms()->create([
            'room_number' => $validated['room_number'],
            'room_type' => $validated['room_type'] ?? '2_sharing',
            'total_beds' => (int) $validated['total_beds'],
            'available_beds' => (int) $validated['available_beds'],
            'rent_per_bed' => $validated['rent_per_bed'],
            'deposit_amount' => $validated['deposit_amount'] ?? 0,
            'is_ac' => $request->boolean('is_ac'),
            'has_attached_bathroom' => $request->boolean('has_attached_bathroom'),
            'has_balcony' => $request->boolean('has_balcony'),
            'amenities' => $this->parseListInput($validated['amenities'] ?? null),
            'status' => $validated['status'] ?? 'available',
        ]);

        return back()->with('success', "Hostel room '{$room->room_number}' added successfully.");
    }

    /**
     * Update an existing hostel room from Admin Panel.
     */
    public function updateHostelRoom(Request $request, int|string $libraryId, int|string $roomId): RedirectResponse
    {
        $library = Library::findOrFail($libraryId);
        $room = $library->hostelRooms()->findOrFail($roomId);

        $validated = $request->validate([
            'room_number' => 'required|string|max:50',
            'room_type' => 'nullable|in:single,2_sharing,3_sharing,4_sharing',
            'total_beds' => 'required|integer|min:1',
            'available_beds' => 'required|integer|min:0',
            'rent_per_bed' => 'required|numeric|min:0',
            'deposit_amount' => 'nullable|numeric|min:0',
            'amenities' => 'nullable',
            'status' => 'nullable|in:available,full,maintenance',
        ]);

        $room->update([
            'room_number' => $validated['room_number'],
            'room_type' => $validated['room_type'] ?? $room->room_type,
            'total_beds' => (int) $validated['total_beds'],
            'available_beds' => (int) $validated['available_beds'],
            'rent_per_bed' => $validated['rent_per_bed'],
            'deposit_amount' => $validated['deposit_amount'] ?? 0,
            'is_ac' => $request->boolean('is_ac'),
            'has_attached_bathroom' => $request->boolean('has_attached_bathroom'),
            'has_balcony' => $request->boolean('has_balcony'),
            'amenities' => $this->parseListInput($validated['amenities'] ?? null),
            'status' => $validated['status'] ?? $room->status,
        ]);

        return back()->with('success', "Hostel room '{$room->room_number}' updated.");
    }

    /**
     * Delete a hostel room from Admin Panel.
     */
    public function destroyHostelRoom(int|string $libraryId, int|string $roomId): RedirectResponse
    {
        $library = Library::findOrFail($libraryId);
        $room = $library->hostelRooms()->findOrFail($roomId);
        $num = $room->room_number;
        $room->delete();

        return back()->with('success', "Hostel room '{$num}' deleted.");
    }

    /**
     * Add a mess meal plan/menu from Admin Panel.
     */
    public function storeMessMenu(Request $request, int|string $id): RedirectResponse
    {
        $library = Library::findOrFail($id);

        $validated = $request->validate([
            'plan_name' => 'required|string|max:255',
            'meal_type' => 'nullable|in:breakfast,lunch,dinner,lunch_and_dinner,all_three',
            'diet_category' => 'nullable|in:pure_veg,veg_non_veg,jain',
            'price_per_month' => 'nullable|numeric|min:0',
            'price_per_meal' => 'nullable|numeric|min:0',
            'menu_items' => 'nullable',
        ]);

        $menu = $library->messMenus()->create([
            'plan_name' => $validated['plan_name'],
            'meal_type' => $validated['meal_type'] ?? 'lunch_and_dinner',
            'diet_category' => $validated['diet_category'] ?? 'pure_veg',
            'price_per_month' => $validated['price_per_month'] ?? null,
            'price_per_meal' => $validated['price_per_meal'] ?? null,
            'menu_items' => $this->parseListInput($validated['menu_items'] ?? null),
            'delivery_available' => $request->boolean('delivery_available'),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return back()->with('success', "Meal plan '{$menu->plan_name}' added successfully.");
    }

    /**
     * Update a mess meal plan/menu from Admin Panel.
     */
    public function updateMessMenu(Request $request, int|string $libraryId, int|string $menuId): RedirectResponse
    {
        $library = Library::findOrFail($libraryId);
        $menu = $library->messMenus()->findOrFail($menuId);

        $validated = $request->validate([
            'plan_name' => 'required|string|max:255',
            'meal_type' => 'nullable|in:breakfast,lunch,dinner,lunch_and_dinner,all_three',
            'diet_category' => 'nullable|in:pure_veg,veg_non_veg,jain',
            'price_per_month' => 'nullable|numeric|min:0',
            'price_per_meal' => 'nullable|numeric|min:0',
            'menu_items' => 'nullable',
        ]);

        $menu->update([
            'plan_name' => $validated['plan_name'],
            'meal_type' => $validated['meal_type'] ?? $menu->meal_type,
            'diet_category' => $validated['diet_category'] ?? $menu->diet_category,
            'price_per_month' => $validated['price_per_month'] ?? null,
            'price_per_meal' => $validated['price_per_meal'] ?? null,
            'menu_items' => $this->parseListInput($validated['menu_items'] ?? null),
            'delivery_available' => $request->boolean('delivery_available'),
            'is_active' => $request->boolean('is_active'),
        ]);

        return back()->with('success', "Meal plan '{$menu->plan_name}' updated.");
    }

    /**
     * Delete a mess meal plan/menu from Admin Panel.
     */
    public function destroyMessMenu(int|string $libraryId, int|string $menuId): RedirectResponse
    {
        $library = Library::findOrFail($libraryId);
        $menu = $library->messMenus()->findOrFail($menuId);
        $name = $menu->plan_name;
        $menu->delete();

        return back()->with('success', "Meal plan '{$name}' deleted.");
    }

    /**
     * Apply general and category-specific attributes to a Library listing.
     *
     * @param  array<string, mixed>  $validated
     */
    protected function applyListingDetails(Library $library, Request $request, array $validated): void
    {
        $library->description = $validated['description'] ?? $library->description;
        $library->contact_person = $validated['contact_person'] ?? null;
        $library->website = $validated['website'] ?? null;
        $library->is_featured = $request->boolean('is_featured');

        if (array_key_exists('amenities', $validated)) {
            $library->amenities = $this->parseListInput($validated['amenities']);
        }

        // Coaching Classes attributes
        if (array_key_exists('courses_offered', $validated)) {
            $library->courses_offered = $this->parseListInput($validated['courses_offered']);
        }
        if (array_key_exists('batch_timings', $validated)) {
            $library->batch_timings = $this->parseListInput($validated['batch_timings']);
        }
        $library->demo_class_available = $request->boolean('demo_class_available');
        $library->faculty_details = $validated['faculty_details'] ?? null;

        // Hostel attributes
        $library->hostel_type = $validated['hostel_type'] ?? null;
        if (array_key_exists('room_types', $validated)) {
            $library->room_types = $this->parseListInput($validated['room_types']);
        }
        $library->monthly_rent_starting = $validated['monthly_rent_starting'] ?? null;
        $library->security_deposit = $validated['security_deposit'] ?? null;
        $library->curfew_time = $validated['curfew_time'] ?? null;
        $library->food_included = $request->boolean('food_included');

        // Mess attributes
        $library->mess_type = $validated['mess_type'] ?? null;
        if (array_key_exists('meal_offerings', $validated)) {
            $library->meal_offerings = $this->parseListInput($validated['meal_offerings']);
        }
        $library->monthly_mess_rate = $validated['monthly_mess_rate'] ?? null;
        $library->daily_diet_rate = $validated['daily_diet_rate'] ?? null;
        $library->delivery_available = $request->boolean('delivery_available');
    }

    /**
     * Parse comma-separated text or JSON string into an array of trimmed values.
     *
     * @return list<string>
     */
    protected function parseListInput(mixed $value): array
    {
        if (is_array($value)) {
            return array_values(array_filter(array_map('trim', $value), fn ($v) => $v !== ''));
        }

        if (! is_string($value) || trim($value) === '') {
            return [];
        }

        $decoded = json_decode($value, true);
        if (is_array($decoded)) {
            return array_values(array_filter(array_map(fn ($v) => is_string($v) ? trim($v) : $v, $decoded)));
        }

        return array_values(array_filter(array_map('trim', explode(',', $value)), fn ($v) => $v !== ''));
    }

    /**
     * Inspect full details of a library for Admin (listing, photos, timings, suvidha, seats, library users).
     */
    public function showLibrary(int|string $id, LibraryUserService $libraryUserService): View
    {
        $library = Library::with(['owner', 'seats', 'facilities', 'categoryModel', 'courses', 'hostelRooms', 'messMenus'])->findOrFail($id);

        if ($library->facilities->isEmpty()) {
            $facilities = Facility::seedDefaultsForLibrary($library->id);
            $library->setRelation('facilities', $facilities);
        }

        $seats = $library->seats;
        $seatStats = [
            'total' => $seats->count(),
            'available' => $seats->where('status', 'available')->count(),
            'occupied' => $seats->where('status', 'occupied')->count(),
            'reserved' => $seats->where('status', 'reserved')->count(),
            'maintenance' => $seats->where('status', 'maintenance')->count(),
        ];

        $categories = Category::orderBy('sort_order')->orderBy('id')->get();
        $enrolledUsers = $libraryUserService->usersQueryForLibrary($library)->get();
        $libraryUsers = $libraryUserService->summarizeUsersForLibrary($enrolledUsers, $library);

        return view('admin.library-detail', compact('library', 'seatStats', 'categories', 'libraryUsers'));
    }

    /**
     * JSON details of a library for the admin modal.
     */
    public function getLibraryJson(int|string $id): JsonResponse
    {
        $library = Library::with(['owner', 'seats', 'facilities', 'categoryModel', 'courses', 'hostelRooms', 'messMenus'])->findOrFail($id);

        if ($library->facilities->isEmpty()) {
            $facilities = Facility::seedDefaultsForLibrary($library->id);
            $library->setRelation('facilities', $facilities);
        }

        $seats = $library->seats;
        $seatStats = [
            'total' => $seats->count(),
            'available' => $seats->where('status', 'available')->count(),
            'occupied' => $seats->where('status', 'occupied')->count(),
            'reserved' => $seats->where('status', 'reserved')->count(),
            'maintenance' => $seats->where('status', 'maintenance')->count(),
        ];

        return response()->json([
            'success' => true,
            'library' => $library,
            'seatStats' => $seatStats,
            'facilities' => $library->facilities,
            'photos' => [
                'cover' => $library->image ? asset('storage/'.$library->image) : null,
                'gallery' => collect($library->gallery ?? [])->map(fn ($p) => str_starts_with($p, 'http') ? $p : asset('storage/'.$p))->all(),
            ],
            'operating_hours' => $library->operating_hours ?? [
                'opening_time' => '07:00',
                'closing_time' => '22:00',
                'days_open' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
                'shifts' => [
                    'morning' => ['start' => '07:00', 'end' => '13:00', 'label' => 'Morning Shift'],
                    'evening' => ['start' => '13:00', 'end' => '19:00', 'label' => 'Evening Shift'],
                    'full_day' => ['start' => '07:00', 'end' => '22:00', 'label' => 'Full Day'],
                ],
                'notes' => 'Open on all days.',
            ],
        ]);
    }

    /**
     * Toggle Library Status (Active / Suspended).
     */
    public function toggleLibraryStatus(int|string $id): RedirectResponse
    {
        $library = Library::findOrFail($id);
        $library->status = ($library->status === 'active') ? 'suspended' : 'active';
        $library->save();

        return back()->with('success', "Library '{$library->name}' status changed to {$library->status}.");
    }

    /**
     * Enter / Update the one-time onboarding fee for a library.
     */
    public function updateLibraryFee(Request $request, int|string $id): RedirectResponse
    {
        $fields = $request->validate([
            'registration_fee' => 'required|numeric|min:0',
        ]);

        $library = Library::findOrFail($id);
        $oldFee = number_format($library->registration_fee, 2);
        $library->registration_fee = (float) $fields['registration_fee'];
        $library->save();

        return back()->with('success', "One-time onboarding fee for '{$library->name}' updated from ₹{$oldFee} to ₹".number_format($library->registration_fee, 2).'.');
    }

    /**
     * Verify / Manually Mark Library Onboarding Payment as Paid.
     */
    public function verifyLibraryPayment(Request $request, int|string $id): RedirectResponse
    {
        $library = Library::with('owner')->findOrFail($id);

        if ($library->payment_status === 'paid') {
            return back()->with('error', "Library '{$library->name}' is already marked as paid.");
        }

        $library->payment_status = 'paid';
        $library->status = 'active';
        $library->save();

        // Record a payment entry for audit
        Payment::create([
            'user_id' => $library->user_id,
            'library_id' => $library->id,
            'amount' => $library->registration_fee,
            'type' => 'library_registration',
            'currency' => 'INR',
            'payment_method' => $request->input('payment_method', 'upi'),
            'transaction_id' => Payment::generateTransactionId('ADM-VERIFY'),
            'status' => 'completed',
            'collected_by' => Auth::id(),
            'notes' => 'Manually verified and activated by Admin '.Auth::user()->name,
        ]);

        return back()->with('success', "Library '{$library->name}' registration fee verified and library activated.");
    }

    /**
     * User Management Module (with per-library & category filtering and library-specific user breakdown).
     */
    public function users(Request $request, LibraryUserService $libraryUserService): View
    {
        $libraryId = $request->input('library_id');
        $categorySlug = $request->input('category');
        $selectedLibrary = $libraryId ? Library::find($libraryId) : null;

        $query = User::with(['library'])->withCount(['bookings', 'payments'])->latest();

        if ($selectedLibrary) {
            $selLibId = $selectedLibrary->id;
            $query->where(function ($q) use ($selLibId) {
                $q->whereHas('library', function ($lq) use ($selLibId) {
                    $lq->where('id', $selLibId);
                })->orWhereHas('subscriptions', function ($sq) use ($selLibId) {
                    $sq->where('library_id', $selLibId);
                })->orWhereHas('bookings.seat', function ($bq) use ($selLibId) {
                    $bq->where('library_id', $selLibId);
                })->orWhereHas('payments', function ($pq) use ($selLibId) {
                    $pq->where('library_id', $selLibId)
                        ->where('type', '!=', 'library_registration');
                });
            });
        } elseif ($categorySlug) {
            $query->where(function ($q) use ($categorySlug) {
                $q->whereHas('library', function ($lq) use ($categorySlug) {
                    $lq->where('category', $categorySlug);
                })->orWhereHas('subscriptions.library', function ($sq) use ($categorySlug) {
                    $sq->where('category', $categorySlug);
                })->orWhereHas('bookings.seat.library', function ($bq) use ($categorySlug) {
                    $bq->where('category', $categorySlug);
                })->orWhereHas('payments.library', function ($pq) use ($categorySlug) {
                    $pq->where('category', $categorySlug)
                        ->where('type', '!=', 'library_registration');
                });
            });
        }

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($role = $request->input('role')) {
            if (in_array($role, ['manager', 'vendor'], true)) {
                $query->whereIn('role', ['manager', 'vendor']);
            } elseif (in_array($role, ['member', 'user'], true)) {
                $query->whereIn('role', ['member', 'user']);
            } else {
                $query->where('role', $role);
            }
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $users = $query->paginate(15)->withQueryString();

        $librariesQuery = Library::orderBy('name');
        if ($categorySlug) {
            $librariesQuery->where('category', $categorySlug);
        }
        $libraries = $librariesQuery->get(['id', 'name', 'category']);
        $categories = Category::orderBy('sort_order')->orderBy('id')->get(['id', 'name', 'slug']);

        $libraryScopedSummaries = $selectedLibrary
            ? $libraryUserService->summarizeUsersForLibrary($users->getCollection(), $selectedLibrary)->keyBy('id')
            : collect();
        $membershipsByLibrary = $libraryUserService->userMembershipsByLibrary($users->getCollection());

        $counts = [
            'total' => User::count(),
            'members' => User::whereIn('role', ['user', 'member'])->count(),
            'managers' => User::whereIn('role', ['manager', 'vendor'])->count(),
            'staff' => User::where('role', 'staff')->count(),
            'admin' => User::where('role', 'admin')->count(),
        ];

        return view('admin.users', compact(
            'users',
            'counts',
            'libraries',
            'categories',
            'selectedLibrary',
            'categorySlug',
            'libraryScopedSummaries',
            'membershipsByLibrary'
        ));
    }

    /**
     * Create a new user (Member, Vendor, or Staff) from Admin Panel.
     */
    public function storeUser(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email',
            'phone' => 'required|string|max:20|unique:users,phone',
            'role' => 'required|in:admin,staff,member,manager,vendor',
            'password' => 'required|string|min:6',
        ]);

        $normalizedRole = $validated['role'] === 'vendor' ? 'manager' : $validated['role'];

        User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'],
            'role' => $normalizedRole,
            'status' => 'active',
            'password' => Hash::make($validated['password']),
        ]);

        return back()->with('success', "User '{$validated['name']}' created successfully.");
    }

    /**
     * Toggle User Status (Active / Blocked).
     */
    public function toggleUserStatus(int|string $id): RedirectResponse
    {
        $user = User::findOrFail($id);

        if ($user->id === Auth::id()) {
            return back()->with('error', 'You cannot block your own account.');
        }

        $user->status = ($user->status === 'active') ? 'blocked' : 'active';
        $user->save();

        return back()->with('success', "User '{$user->name}' status changed to {$user->status}.");
    }

    /**
     * Zone & Seat Management Module.
     */
    public function seats(Request $request): View
    {
        $zones = Zone::with(['seats' => function ($query) {
            $query->orderBy('seat_number');
        }])->get();

        $selectedZoneId = $request->input('zone_id');
        $seatQuery = Seat::with(['zone', 'activeBooking.user'])->orderBy('seat_number');

        if ($selectedZoneId) {
            $seatQuery->where('zone_id', $selectedZoneId);
        }

        $seats = $seatQuery->paginate(24)->withQueryString();

        return view('admin.seats', compact('zones', 'seats', 'selectedZoneId'));
    }

    /**
     * Create a new library floor/zone.
     */
    public function storeZone(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'code' => 'required|string|max:20|unique:zones,code',
        ]);

        Zone::create($validated);

        return back()->with('success', "Zone '{$validated['name']}' created successfully.");
    }

    /**
     * Create a single seat.
     */
    public function storeSeat(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'zone_id' => 'required|exists:zones,id',
            'seat_number' => 'required|string|max:20',
            'status' => 'required|in:available,occupied,reserved,maintenance',
        ]);

        Seat::create($validated);

        return back()->with('success', "Seat '{$validated['seat_number']}' created successfully.");
    }

    /**
     * Batch generate seats in a zone (e.g. G-01 to G-20).
     */
    public function batchCreateSeats(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'zone_id' => 'required|exists:zones,id',
            'prefix' => 'required|string|max:10',
            'start' => 'required|integer|min:1|max:999',
            'end' => 'required|integer|min:1|max:999|gte:start',
        ]);

        $createdCount = 0;
        $zone = Zone::findOrFail($validated['zone_id']);

        for ($i = $validated['start']; $i <= $validated['end']; $i++) {
            $seatNumber = trim($validated['prefix']).str_pad((string) $i, 2, '0', STR_PAD_LEFT);

            // Avoid duplicate seat numbers in same zone
            $exists = Seat::where('zone_id', $zone->id)->where('seat_number', $seatNumber)->exists();
            if (! $exists) {
                Seat::create([
                    'zone_id' => $zone->id,
                    'seat_number' => $seatNumber,
                    'status' => 'available',
                ]);
                $createdCount++;
            }
        }

        return back()->with('success', "Generated {$createdCount} new seats in '{$zone->name}'.");
    }

    /**
     * Quick toggle seat status.
     */
    public function updateSeatStatus(Request $request, int|string $id): RedirectResponse
    {
        $validated = $request->validate([
            'status' => 'required|in:available,occupied,reserved,maintenance',
        ]);

        $seat = Seat::findOrFail($id);
        $seat->status = $validated['status'];
        $seat->save();

        return back()->with('success', "Seat '{$seat->seat_number}' status updated to {$seat->status}.");
    }

    /**
     * Bookings & QR Pass Management Module.
     */
    public function bookings(Request $request): View
    {
        $query = Booking::with(['user', 'seat.zone'])->latest();

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('pass_code', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    })
                    ->orWhereHas('seat', function ($sq) use ($search) {
                        $sq->where('seat_number', 'like', "%{$search}%");
                    });
            });
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($shift = $request->input('shift')) {
            $query->where('shift', $shift);
        }

        if ($date = $request->input('date')) {
            $query->where('booking_date', $date);
        }

        $bookings = $query->paginate(15)->withQueryString();

        return view('admin.bookings', compact('bookings'));
    }

    /**
     * Check-in / Complete a member's pass.
     */
    public function checkInBooking(int|string $id): RedirectResponse
    {
        $booking = Booking::with('seat')->findOrFail($id);
        $booking->status = 'completed';
        $booking->save();

        if ($booking->seat && $booking->seat->status === 'reserved') {
            $booking->seat->status = 'occupied';
            $booking->seat->save();
        }

        return back()->with('success', "Pass '{$booking->pass_code}' verified and member checked in.");
    }

    /**
     * Cancel a booking from Admin Panel.
     */
    public function cancelBooking(int|string $id): RedirectResponse
    {
        $booking = Booking::with('seat')->findOrFail($id);
        $booking->status = 'cancelled';
        $booking->save();

        if ($booking->seat && $booking->seat->status !== 'maintenance') {
            $booking->seat->status = 'available';
            $booking->seat->save();
        }

        return back()->with('success', "Booking '{$booking->pass_code}' cancelled and seat released.");
    }

    /**
     * Payments & Billing Module.
     */
    public function payments(Request $request): View
    {
        $today = date('Y-m-d');

        $metrics = [
            'totalRevenue' => Payment::where('status', 'completed')->sum('amount'),
            'todayRevenue' => Payment::whereDate('created_at', $today)->where('status', 'completed')->sum('amount'),
            'libraryRegRevenue' => Payment::where('type', 'library_registration')->where('status', 'completed')->sum('amount'),
            'seatBookingRevenue' => Payment::where('type', 'seat_booking')->where('status', 'completed')->sum('amount'),
            'cashTotal' => Payment::where('payment_method', 'cash')->where('status', 'completed')->sum('amount'),
            'upiTotal' => Payment::where('payment_method', 'upi')->where('status', 'completed')->sum('amount'),
            'onlineTotal' => Payment::whereIn('payment_method', ['online_razorpay', 'online_stripe'])->where('status', 'completed')->sum('amount'),
        ];

        $query = Payment::with(['user', 'library', 'plan', 'booking.seat.zone', 'collector'])->latest();

        if ($type = $request->input('type')) {
            $query->where('type', $type);
        }

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('transaction_id', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    })
                    ->orWhereHas('library', function ($lq) use ($search) {
                        $lq->where('name', 'like', "%{$search}%");
                    });
            });
        }

        if ($method = $request->input('payment_method')) {
            $query->where('payment_method', $method);
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $payments = $query->paginate(15)->withQueryString();
        $plans = Plan::all();
        $users = User::whereIn('role', ['member', 'user'])->where('status', 'active')->orderBy('name')->get();
        $activeBookings = Booking::with(['user', 'seat.zone'])->where('status', 'active')->get();

        return view('admin.payments', compact('metrics', 'payments', 'plans', 'users', 'activeBookings'));
    }

    /**
     * Record a manual counter payment (Cash or UPI) or online entry.
     */
    public function storePayment(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'plan_id' => 'nullable|exists:plans,id',
            'booking_id' => 'nullable|exists:bookings,id',
            'amount' => 'required|numeric|min:1',
            'payment_method' => 'required|in:cash,upi,online_razorpay,online_stripe,card',
            'transaction_id' => 'nullable|string|max:100',
            'status' => 'required|in:completed,pending,failed,refunded',
            'notes' => 'nullable|string|max:500',
        ]);

        $txnId = (! empty($validated['transaction_id'])) ? $validated['transaction_id'] : Payment::generateTransactionId(strtoupper($validated['payment_method']));

        $libraryId = null;
        if (! empty($validated['booking_id'])) {
            $booking = Booking::with('seat')->find($validated['booking_id']);
            $libraryId = $booking?->seat?->library_id;
        }
        if (! $libraryId && ! empty($validated['plan_id'])) {
            $plan = Plan::find($validated['plan_id']);
            $libraryId = $plan?->library_id;
        }

        Payment::create([
            'user_id' => $validated['user_id'],
            'library_id' => $libraryId,
            'plan_id' => $validated['plan_id'] ?? null,
            'booking_id' => $validated['booking_id'] ?? null,
            'collected_by' => Auth::id(),
            'amount' => $validated['amount'],
            'type' => ! empty($validated['plan_id']) ? 'membership_plan' : 'seat_booking',
            'currency' => 'INR',
            'payment_method' => $validated['payment_method'],
            'transaction_id' => $txnId,
            'status' => $validated['status'],
            'notes' => $validated['notes'] ?? null,
        ]);

        return back()->with('success', "Payment of ?{$validated['amount']} recorded successfully. Ref: {$txnId}");
    }

    /**
     * Create a new pricing / membership plan.
     */
    public function storePlan(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'price' => 'required|numeric|min:0',
            'duration_days' => 'required|integer|min:1',
            'shift' => 'required|in:morning,evening,full_day,all',
            'description' => 'nullable|string|max:255',
        ]);

        Plan::create(array_merge($validated, ['is_active' => true]));

        return back()->with('success', "Plan '{$validated['name']}' created successfully.");
    }

    /**
     * Toggle a pricing plan's active status.
     */
    public function togglePlan(int|string $id): RedirectResponse
    {
        $plan = Plan::findOrFail($id);
        $plan->is_active = ! $plan->is_active;
        $plan->save();

        return back()->with('success', "Plan '{$plan->name}' status updated.");
    }

    /**
     * Platform Settings view (Configure library one-time onboarding fee, etc.).
     */
    public function settings(): View
    {
        $settings = Setting::getAll();

        return view('admin.settings', compact('settings'));
    }

    /**
     * Update Platform Settings (One-Time Onboarding Fee, etc.).
     */
    public function updateSettings(Request $request): RedirectResponse
    {
        $fields = $request->validate([
            'library_registration_fee' => 'required|numeric|min:0',
            'platform_name' => 'nullable|string|max:100',
            'support_email' => 'nullable|email|max:150',
            'support_phone' => 'nullable|string|max:30',
        ]);

        Setting::set('library_registration_fee', (string) $fields['library_registration_fee'], 'pricing', 'One-time onboarding fee for library owners');

        if (array_key_exists('platform_name', $fields)) {
            Setting::set('platform_name', $fields['platform_name'] ?? 'EZPoint', 'general', 'Platform Name');
        }
        if (array_key_exists('support_email', $fields)) {
            Setting::set('support_email', $fields['support_email'] ?? '', 'general', 'Support Email');
        }
        if (array_key_exists('support_phone', $fields)) {
            Setting::set('support_phone', $fields['support_phone'] ?? '', 'general', 'Support Phone');
        }

        return back()->with('success', 'Settings updated successfully. New library registrations will be charged ₹'.number_format((float) $fields['library_registration_fee'], 2).'.');
    }

    /**
     * Admin view for Contact Us inquiries submitted from app / web.
     */
    public function contacts(Request $request): View
    {
        $status = $request->input('status', 'all');
        $search = trim((string) $request->input('search', ''));

        $query = ContactMessage::with('user:id,name,email,role')->latest();

        if ($status !== 'all' && in_array($status, ['new', 'in_progress', 'resolved'], true)) {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhere('library_name', 'like', "%{$search}%")
                    ->orWhere('message', 'like', "%{$search}%");
            });
        }

        $contacts = $query->paginate(20)->withQueryString();

        $counts = [
            'total' => ContactMessage::count(),
            'new' => ContactMessage::where('status', 'new')->count(),
            'in_progress' => ContactMessage::where('status', 'in_progress')->count(),
            'resolved' => ContactMessage::where('status', 'resolved')->count(),
        ];

        return view('admin.contacts', compact('contacts', 'counts', 'status', 'search'));
    }

    /**
     * Admin updates status & internal note on a Contact Us inquiry.
     */
    public function updateContact(Request $request, int|string $id): RedirectResponse
    {
        $fields = $request->validate([
            'status' => 'required|in:new,in_progress,resolved',
            'admin_note' => 'nullable|string|max:2000',
        ]);

        $contact = ContactMessage::findOrFail($id);
        $contact->status = $fields['status'];
        if (array_key_exists('admin_note', $fields)) {
            $contact->admin_note = $fields['admin_note'];
        }
        $contact->save();

        return back()->with('success', "Contact inquiry #{$contact->id} updated to ".ucfirst(str_replace('_', ' ', $contact->status)).'.');
    }
}

<?php

namespace App\Http\Controllers\Api\Manager;

use App\Http\Controllers\Controller;
use App\Models\Seat;
use App\Services\LibraryUserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ManagerSeatController extends Controller
{
    public function __construct(
        protected LibraryUserService $libraryUserService
    ) {}

    /**
     * Get Vendor's category-aware dashboard overview (seats for Library; banner & category metrics for others).
     */
    public function dashboard(Request $request): JsonResponse
    {
        $user = $request->user();
        $library = $user->library;

        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No business listing linked to this vendor account.',
            ], 404);
        }

        $library->loadMissing(['categoryModel', 'courses', 'hostelRooms', 'messMenus', 'facilities']);
        $category = $library->category ?? 'library';
        $isLibrary = $category === 'library';

        if ($isLibrary) {
            $seats = $library->seats;
            $userMetrics = $this->libraryUserService->libraryMetricsForOwner($library);
            $stats = [
                'total_seats' => $seats->count(),
                'available_seats' => $seats->where('status', 'available')->count(),
                'occupied_seats' => $seats->where('status', 'occupied')->count(),
                'reserved_seats' => $seats->where('status', 'reserved')->count(),
                'maintenance_seats' => $seats->where('status', 'maintenance')->count(),
                'occupancy_percentage' => $seats->count() > 0
                    ? round((($seats->whereIn('status', ['occupied', 'reserved'])->count()) / $seats->count()) * 100, 1)
                    : 0,
                'total_users' => $userMetrics['total_users'],
                'active_subscribers' => $userMetrics['active_subscribers'],
            ];
        } else {
            $stats = match ($category) {
                'classes' => [
                    'total_courses' => $library->courses->count(),
                    'active_courses' => $library->courses->where('is_active', true)->count(),
                    'demo_class_available' => (bool) $library->demo_class_available,
                    'total_photos' => count(is_array($library->gallery) ? $library->gallery : []) + ($library->image ? 1 : 0),
                    'total_facilities' => $library->facilities->count(),
                ],
                'hostel' => [
                    'total_rooms' => $library->hostelRooms->count(),
                    'total_beds' => (int) $library->hostelRooms->sum('total_beds'),
                    'available_beds' => (int) $library->hostelRooms->sum('available_beds'),
                    'hostel_type' => $library->hostel_type,
                    'total_photos' => count(is_array($library->gallery) ? $library->gallery : []) + ($library->image ? 1 : 0),
                    'total_facilities' => $library->facilities->count(),
                ],
                'mess' => [
                    'total_menus' => $library->messMenus->count(),
                    'active_menus' => $library->messMenus->where('is_active', true)->count(),
                    'mess_type' => $library->mess_type,
                    'delivery_available' => (bool) $library->delivery_available,
                    'total_photos' => count(is_array($library->gallery) ? $library->gallery : []) + ($library->image ? 1 : 0),
                    'total_facilities' => $library->facilities->count(),
                ],
                default => [
                    'total_photos' => count(is_array($library->gallery) ? $library->gallery : []) + ($library->image ? 1 : 0),
                    'total_facilities' => $library->facilities->count(),
                ],
            };
        }

        return response()->json(array_merge([
            'success' => true,
            'library' => $library,
            'business' => $library,
            'statistics' => $stats,
        ], ManagerAuthController::buildVendorStructure($library)), 200);
    }

    /**
     * Guard ensuring seat operations are only permitted for Study Library vendors.
     */
    protected function ensureLibraryVendor(mixed $library): ?JsonResponse
    {
        if (($library->category ?? 'library') !== 'library') {
            return response()->json([
                'success' => false,
                'message' => 'Seat management is only available for Study Library vendors. Other categories operate as banner listings.',
            ], 403);
        }

        return null;
    }

    /**
     * Enter/configure total number of seats and automatically generate them.
     */
    public function setupSeats(Request $request): JsonResponse
    {
        $fields = $request->validate([
            'total_seats' => 'required|integer|min:1|max:1000',
            'prefix' => 'nullable|string|max:10',
            'replace_existing' => 'nullable|boolean',
        ]);

        $user = $request->user();
        $library = $user->library;

        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No library linked to this manager account.',
            ], 404);
        }

        if ($guard = $this->ensureLibraryVendor($library)) {
            return $guard;
        }

        $totalSeats = (int) $fields['total_seats'];
        $prefix = ! empty($fields['prefix']) ? trim($fields['prefix']) : 'S-';
        $replaceExisting = (bool) ($fields['replace_existing'] ?? false);

        if ($replaceExisting) {
            $library->seats()->delete();
        }

        $existingCount = $library->seats()->count();
        $start = $existingCount + 1;
        $end = $existingCount + $totalSeats;

        $createdSeats = [];
        for ($i = $start; $i <= $end; $i++) {
            $seatNumber = $prefix.str_pad((string) $i, 2, '0', STR_PAD_LEFT);

            // Avoid duplicate seat numbers
            $exists = $library->seats()->where('seat_number', $seatNumber)->exists();
            if (! $exists) {
                $seat = Seat::create([
                    'library_id' => $library->id,
                    'seat_number' => $seatNumber,
                    'status' => 'available',
                ]);
                $createdSeats[] = $seat;
            }
        }

        // Update library total seats count
        $library->total_seats = $library->seats()->count();
        $library->save();

        return response()->json([
            'success' => true,
            'message' => 'Configured '.count($createdSeats)." seats for {$library->name}.",
            'total_seats' => $library->total_seats,
            'created_count' => count($createdSeats),
            'seats' => $library->seats()->orderBy('seat_number')->get(),
        ], 200);
    }

    /**
     * Get list of all seats in the manager's library.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $library = $user->library;

        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No library linked to this manager account.',
            ], 404);
        }

        $query = $library->seats()->orderBy('seat_number');

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $seats = $query->get();

        return response()->json([
            'success' => true,
            'library_name' => $library->name,
            'total' => $seats->count(),
            'data' => $seats,
        ], 200);
    }

    /**
     * Add an individual seat to the library.
     */
    public function store(Request $request): JsonResponse
    {
        $fields = $request->validate([
            'seat_number' => 'required|string|max:20',
            'status' => 'nullable|in:available,occupied,reserved,maintenance',
        ]);

        $user = $request->user();
        $library = $user->library;

        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No library linked to this manager account.',
            ], 404);
        }

        if ($guard = $this->ensureLibraryVendor($library)) {
            return $guard;
        }

        // Check if seat already exists in this library
        if ($library->seats()->where('seat_number', $fields['seat_number'])->exists()) {
            return response()->json([
                'success' => false,
                'message' => "Seat '{$fields['seat_number']}' already exists in your library.",
            ], 422);
        }

        $seat = Seat::create([
            'library_id' => $library->id,
            'seat_number' => $fields['seat_number'],
            'status' => $fields['status'] ?? 'available',
        ]);

        $library->total_seats = $library->seats()->count();
        $library->save();

        return response()->json([
            'success' => true,
            'message' => "Seat '{$seat->seat_number}' added successfully.",
            'seat' => $seat,
        ], 201);
    }

    /**
     * Update/Toggle seat availability status (e.g. available vs occupied vs maintenance).
     */
    public function updateStatus(Request $request, int|string $id): JsonResponse
    {
        $fields = $request->validate([
            'status' => 'required|in:available,occupied,reserved,maintenance',
        ]);

        $user = $request->user();
        $library = $user->library;

        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No library linked to this manager account.',
            ], 404);
        }

        if ($guard = $this->ensureLibraryVendor($library)) {
            return $guard;
        }

        $seat = $library->seats()->findOrFail($id);
        $seat->status = $fields['status'];
        $seat->save();

        return response()->json([
            'success' => true,
            'message' => "Seat '{$seat->seat_number}' status changed to '{$seat->status}'.",
            'seat' => $seat,
        ], 200);
    }

    /**
     * Delete an individual seat.
     */
    public function destroy(Request $request, int|string $id): JsonResponse
    {
        $user = $request->user();
        $library = $user->library;

        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No library linked to this manager account.',
            ], 404);
        }

        if ($guard = $this->ensureLibraryVendor($library)) {
            return $guard;
        }

        $seat = $library->seats()->findOrFail($id);
        $seat->delete();

        $library->total_seats = $library->seats()->count();
        $library->save();

        return response()->json([
            'success' => true,
            'message' => "Seat '{$seat->seat_number}' deleted successfully.",
        ], 200);
    }

    /**
     * Get users/students scoped strictly to the authenticated owner's specific library.
     */
    public function getLibraryUsers(Request $request): JsonResponse
    {
        $library = $request->user()->library;

        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No library linked to this vendor account.',
            ], 404);
        }

        if ($guard = $this->ensureLibraryVendor($library)) {
            return $guard;
        }

        $search = $request->input('search');
        $filter = $request->input('filter');

        $paginator = $this->libraryUserService
            ->usersQueryForLibrary($library, is_string($search) ? $search : null, is_string($filter) ? $filter : null)
            ->paginate(20)
            ->withQueryString();

        $summaries = $this->libraryUserService->summarizeUsersForLibrary($paginator->getCollection(), $library);
        $metrics = $this->libraryUserService->libraryMetricsForOwner($library);

        return response()->json([
            'success' => true,
            'library' => [
                'id' => $library->id,
                'name' => $library->name,
                'category' => $library->category ?? 'library',
            ],
            'metrics' => $metrics,
            'data' => $summaries->all(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
        ], 200);
    }

    /**
     * Get detailed activity (subscriptions, bookings, payments) for a single user in this owner's library.
     */
    public function getLibraryUserDetail(Request $request, int|string $userId): JsonResponse
    {
        $library = $request->user()->library;

        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No library linked to this vendor account.',
            ], 404);
        }

        if ($guard = $this->ensureLibraryVendor($library)) {
            return $guard;
        }

        $detail = $this->libraryUserService->getUserDetailForLibrary($library, $userId);

        if (! $detail) {
            return response()->json([
                'success' => false,
                'message' => 'User is not associated with your library.',
            ], 404);
        }

        return response()->json(array_merge([
            'success' => true,
            'library' => [
                'id' => $library->id,
                'name' => $library->name,
            ],
        ], $detail), 200);
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\User\LibraryDiscoveryController;
use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    /**
     * List all active categories with listing counts and metadata.
     */
    public function index(): JsonResponse
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->withCount(['libraries' => function ($query) {
                $query->where('status', 'active');
            }])
            ->orderBy('sort_order', 'asc')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Categories retrieved successfully',
            'data' => $categories,
            'categories' => $categories,
        ], 200);
    }

    /**
     * Get single category details and its listings.
     */
    public function show(string $slug, Request $request): JsonResponse
    {
        $category = Category::where('slug', $slug)
            ->where('is_active', true)
            ->first();

        if (! $category) {
            return response()->json([
                'success' => false,
                'message' => 'Category not found',
            ], 404);
        }

        $query = $category->libraries()
            ->where('status', 'active')
            ->with(['courses', 'hostelRooms', 'messMenus']);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($city = $request->input('city')) {
            $query->where('city', 'like', "%{$city}%");
        }

        $paginator = $query->latest()->paginate(15)->withQueryString();

        $formattedListings = collect($paginator->items())->map(function ($item) {
            return LibraryDiscoveryController::formatLibrary($item);
        })->values()->all();

        return response()->json([
            'success' => true,
            'message' => 'Category details and listings retrieved successfully',
            'category' => $category,
            'data' => $formattedListings,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
        ], 200);
    }
}

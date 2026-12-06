<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Complaint;
use App\Models\Notification;
use App\Models\Subscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ComplaintController extends Controller
{
    /**
     * Student submits a Complaint or Feedback for a specific Library.
     */
    public function store(Request $request): JsonResponse
    {
        $fields = $request->validate([
            'category' => 'required|in:cleanliness,noise,ac_cooler,wifi,charging_point,water,washroom,seat_issue,other',
            'subject' => 'required|string|max:255',
            'description' => 'required|string',
            'library_id' => 'nullable|exists:libraries,id',
            'seat_id' => 'nullable|exists:seats,id',
        ]);

        $user = $request->user();
        $libraryId = $fields['library_id'] ?? null;

        // If library_id wasn't provided explicitly, infer from user's active subscription or latest booking
        if (! $libraryId) {
            $libraryId = Subscription::where('user_id', $user->id)
                ->where('status', 'active')
                ->latest('id')
                ->value('library_id')
                ?? Booking::where('user_id', $user->id)
                    ->latest('id')
                    ->value('library_id');
        }

        $complaint = Complaint::create([
            'user_id' => $user->id,
            'library_id' => $libraryId,
            'seat_id' => $fields['seat_id'] ?? null,
            'category' => $fields['category'],
            'subject' => $fields['subject'],
            'description' => $fields['description'],
            'status' => 'pending',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Your complaint/feedback has been submitted to the library owner.',
            'complaint' => $complaint->load(['seat', 'library:id,name,category,city']),
        ], 201);
    }

    /**
     * View student's submitted complaints.
     */
    public function myComplaints(Request $request): JsonResponse
    {
        $complaints = Complaint::with(['seat', 'library'])
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate(15);

        return response()->json([
            'success' => true,
            'data' => $complaints->items(),
            'pagination' => [
                'current_page' => $complaints->currentPage(),
                'last_page' => $complaints->lastPage(),
                'total' => $complaints->total(),
            ],
        ], 200);
    }

    /**
     * Staff/Admin: List all complaints with filtering.
     */
    public function adminIndex(Request $request): JsonResponse
    {
        $query = Complaint::with(['user:id,name,email,phone', 'seat.zone', 'library'])->latest();

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($category = $request->input('category')) {
            $query->where('category', $category);
        }

        $complaints = $query->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $complaints->items(),
            'pagination' => [
                'current_page' => $complaints->currentPage(),
                'last_page' => $complaints->lastPage(),
                'total' => $complaints->total(),
            ],
        ], 200);
    }

    /**
     * Staff/Admin: Resolve / update complaint status with admin reply.
     */
    public function adminResolve(Request $request, int|string $id): JsonResponse
    {
        $fields = $request->validate([
            'status' => 'required|in:pending,in_progress,resolved,closed',
            'admin_remark' => 'nullable|string',
        ]);

        $complaint = Complaint::with('user')->findOrFail($id);
        $complaint->status = $fields['status'];
        if (isset($fields['admin_remark'])) {
            $complaint->admin_remark = $fields['admin_remark'];
        }
        $complaint->save();

        // Notify student of resolution
        if ($complaint->user_id) {
            Notification::create([
                'user_id' => $complaint->user_id,
                'title' => "Complaint Status Updated: {$complaint->status}",
                'message' => "Your complaint '{$complaint->subject}' is now marked as {$complaint->status}.".($complaint->admin_remark ? " Remark: {$complaint->admin_remark}" : ''),
                'type' => 'general',
                'badge' => ucfirst($complaint->status),
                'data' => ['complaint_id' => $complaint->id],
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => "Complaint status updated to {$complaint->status}.",
            'complaint' => $complaint,
        ], 200);
    }

    /**
     * Library Owner / Vendor: List complaints submitted specifically for their library.
     */
    public function ownerIndex(Request $request): JsonResponse
    {
        $library = $request->user()->library;
        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No vendor listing linked to your account.',
                'data' => [],
            ], 404);
        }

        $query = Complaint::with(['user:id,name,email,phone', 'seat.zone'])
            ->where('library_id', $library->id)
            ->latest();

        if ($status = $request->input('status')) {
            if ($status !== 'all') {
                $query->where('status', $status);
            }
        }

        $complaints = $query->paginate(20);

        return response()->json([
            'success' => true,
            'library' => [
                'id' => $library->id,
                'name' => $library->name,
            ],
            'data' => $complaints->items(),
            'pagination' => [
                'current_page' => $complaints->currentPage(),
                'last_page' => $complaints->lastPage(),
                'total' => $complaints->total(),
            ],
        ], 200);
    }

    /**
     * Library Owner / Vendor: Resolve / reply to a complaint belonging to their library.
     */
    public function ownerResolve(Request $request, int|string $id): JsonResponse
    {
        $library = $request->user()->library;
        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No vendor listing linked to your account.',
            ], 404);
        }

        $complaint = Complaint::with('user')->findOrFail($id);
        if ((int) $complaint->library_id !== (int) $library->id) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden. You can only manage complaints submitted to your own listing.',
            ], 403);
        }

        $fields = $request->validate([
            'status' => 'required|in:pending,in_progress,resolved,closed',
            'admin_remark' => 'nullable|string',
        ]);

        $complaint->status = $fields['status'];
        if (array_key_exists('admin_remark', $fields)) {
            $complaint->admin_remark = $fields['admin_remark'];
        }
        $complaint->save();

        if ($complaint->user_id) {
            Notification::create([
                'user_id' => $complaint->user_id,
                'title' => "Update from {$library->name}: {$complaint->status}",
                'message' => "Your complaint '{$complaint->subject}' is now marked as {$complaint->status}."
                    .($complaint->admin_remark ? " Note: {$complaint->admin_remark}" : ''),
                'type' => 'general',
                'badge' => ucfirst(str_replace('_', ' ', $complaint->status)),
                'data' => ['complaint_id' => $complaint->id, 'library_id' => $library->id],
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => "Complaint updated to {$complaint->status}.",
            'complaint' => $complaint->load(['user:id,name,email,phone', 'seat.zone']),
        ], 200);
    }
}

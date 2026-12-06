<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ContactController extends Controller
{
    /**
     * Submit a Contact Us inquiry (stored for Admin review).
     */
    public function store(Request $request): JsonResponse
    {
        $fields = $request->validate([
            'name' => 'required|string|max:150',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:25',
            'category' => 'nullable|string|max:150',
            'library_name' => 'nullable|string|max:255',
            'subject' => 'nullable|string|max:255',
            'message' => 'required|string|max:4000',
            'is_urgent' => 'nullable|boolean',
        ]);

        $user = $request->user('sanctum');

        $contact = ContactMessage::create([
            'user_id' => $user?->id,
            'name' => $fields['name'],
            'email' => $fields['email'],
            'phone' => $fields['phone'] ?? $user?->phone,
            'category' => $fields['category'] ?? 'Student & App User Support',
            'library_name' => $fields['library_name'] ?? null,
            'subject' => $fields['subject'] ?? null,
            'message' => $fields['message'],
            'is_urgent' => (bool) ($fields['is_urgent'] ?? false),
            'status' => 'new',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Thank you for reaching out. Our team will get back to you shortly.',
            'contact' => $contact,
        ], 201);
    }

    /**
     * Authenticated user/vendor views their own Contact Us submissions.
     */
    public function myMessages(Request $request): JsonResponse
    {
        $messages = ContactMessage::where('user_id', $request->user()->id)
            ->latest()
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $messages->items(),
            'pagination' => [
                'current_page' => $messages->currentPage(),
                'last_page' => $messages->lastPage(),
                'total' => $messages->total(),
            ],
        ], 200);
    }
}

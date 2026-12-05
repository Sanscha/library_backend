<?php

namespace App\Http\Controllers\Api\Manager;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\CashfreeService;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ManagerPaymentController extends Controller
{
    public function __construct(
        protected PaymentService $paymentService,
        protected ?CashfreeService $cashfreeService = null
    ) {
        $this->cashfreeService = $cashfreeService ?? app(CashfreeService::class);
    }

    /**
     * Get library registration fee status & live QR/Razorpay checkout details.
     */
    public function getPaymentDetails(Request $request): JsonResponse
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
                'requires_payment' => false,
                'message' => 'No payment is required for non-library banner listings.',
                'library' => [
                    'id' => $library->id,
                    'name' => $library->name,
                    'category' => $library->category,
                    'payment_status' => $library->payment_status,
                    'status' => $library->status,
                    'registration_fee' => 0.0,
                ],
                'payment' => null,
            ], 200);
        }

        $paymentRef = 'LIBREG-'.date('Ymd').'-'.strtoupper(Str::random(5));
        $upiDetails = $this->paymentService->generateUpiQr(
            (float) $library->registration_fee,
            $paymentRef,
            "Reg fee for {$library->name}"
        );
        $cashfreeOrder = $this->cashfreeService->createOrder(
            (float) $library->registration_fee,
            $paymentRef,
            $user,
            "Registration fee for {$library->name}"
        );
        $razorpayOrder = $this->paymentService->createRazorpayOrder(
            (float) $library->registration_fee,
            $paymentRef
        );

        return response()->json([
            'success' => true,
            'library' => [
                'id' => $library->id,
                'name' => $library->name,
                'payment_status' => $library->payment_status,
                'status' => $library->status,
                'registration_fee' => (float) $library->registration_fee,
            ],
            'payment' => [
                'amount' => (float) $library->registration_fee,
                'currency' => 'INR',
                'ref_id' => $paymentRef,
                'upi' => $upiDetails,
                'cashfree' => $cashfreeOrder,
                'razorpay' => $razorpayOrder,
            ],
        ], 200);
    }

    /**
     * Verify and record library registration fee payment (UPI QR or Razorpay).
     */
    public function verifyPayment(Request $request): JsonResponse
    {
        $fields = $request->validate([
            'payment_method' => 'required|in:upi,online_cashfree,online_razorpay,cash',
            'transaction_id' => 'nullable|string',
            'cashfree_order_id' => 'nullable|string',
            'cashfree_payment_id' => 'nullable|string',
            'razorpay_payment_id' => 'nullable|string',
            'razorpay_order_id' => 'nullable|string',
            'razorpay_signature' => 'nullable|string',
            'notes' => 'nullable|string',
        ]);

        $user = $request->user();
        $library = $user->library;

        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No library linked to this manager account.',
            ], 404);
        }

        if (($library->category ?? 'library') !== 'library') {
            $library->payment_status = 'waived';
            $library->status = 'active';
            $library->save();

            return response()->json([
                'success' => true,
                'requires_payment' => false,
                'message' => 'Non-library banner listings do not require payment and are active.',
                'library' => $library,
            ], 200);
        }

        if ($library->payment_status === 'paid') {
            return response()->json([
                'success' => true,
                'message' => 'Library registration fee has already been paid and activated.',
                'library' => $library,
            ], 200);
        }

        $txnId = null;

        if ($fields['payment_method'] === 'online_cashfree') {
            $orderId = $fields['cashfree_order_id'] ?? $fields['transaction_id'] ?? null;
            if (! $orderId) {
                return response()->json([
                    'success' => false,
                    'message' => 'cashfree_order_id is required for online Cashfree verification.',
                ], 422);
            }

            $isPaid = $this->cashfreeService->isOrderPaid($orderId);
            if (! $isPaid && ! config('app.debug')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cashfree order is not marked as paid.',
                ], 422);
            }

            $txnId = $fields['cashfree_payment_id'] ?? $orderId;
        } elseif ($fields['payment_method'] === 'online_razorpay') {
            $paymentId = $fields['razorpay_payment_id'] ?? null;
            $orderId = $fields['razorpay_order_id'] ?? null;
            $sig = $fields['razorpay_signature'] ?? null;

            if (! $paymentId || ! $orderId) {
                return response()->json([
                    'success' => false,
                    'message' => 'razorpay_payment_id and razorpay_order_id are required for online Razorpay verification.',
                ], 422);
            }

            $isValid = $this->paymentService->verifyRazorpaySignature($orderId, $paymentId, (string) $sig);
            if (! $isValid) {
                return response()->json([
                    'success' => false,
                    'message' => 'Razorpay payment signature verification failed.',
                ], 422);
            }

            $txnId = $paymentId;
        } else {
            // UPI QR payment (e.g. UTR reference number or auto-generated reference)
            $txnId = ! empty($fields['transaction_id'])
                ? $fields['transaction_id']
                : Payment::generateTransactionId('UPI-REG');
        }

        // Create Payment transaction record
        $payment = Payment::create([
            'user_id' => $user->id,
            'library_id' => $library->id,
            'booking_id' => null,
            'plan_id' => null,
            'collected_by' => null,
            'amount' => $library->registration_fee,
            'type' => 'library_registration',
            'currency' => 'INR',
            'payment_method' => $fields['payment_method'],
            'transaction_id' => $txnId,
            'cashfree_order_id' => $fields['cashfree_order_id'] ?? null,
            'cashfree_payment_id' => $fields['cashfree_payment_id'] ?? null,
            'status' => 'completed',
            'notes' => $fields['notes'] ?? "Registration and onboarding fee paid for {$library->name}",
        ]);

        // Activate library
        $library->payment_status = 'paid';
        $library->status = 'active';
        $library->save();

        return response()->json([
            'success' => true,
            'message' => 'Payment verified successfully! Your library is now active on EZPoint.',
            'library' => $library,
            'payment' => $payment,
        ], 200);
    }

    /**
     * Get all payment transactions and revenue breakdown recorded for this library.
     */
    public function getLibraryPayments(Request $request): JsonResponse
    {
        $user = $request->user();
        $library = $user->library;

        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No library linked to this manager account.',
            ], 404);
        }

        $query = Payment::with(['user:id,name,email,phone', 'plan:id,name,duration_days,price', 'booking.seat'])
            ->where('library_id', $library->id)
            ->latest();

        if ($type = $request->input('type')) {
            $query->where('type', $type);
        }

        if ($method = $request->input('payment_method')) {
            $query->where('payment_method', $method);
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $payments = $query->paginate(20)->withQueryString();

        $completedQuery = Payment::where('library_id', $library->id)->where('status', 'completed');

        $metrics = [
            'total_revenue' => (float) (clone $completedQuery)->sum('amount'),
            'membership_revenue' => (float) (clone $completedQuery)->where('type', 'membership_plan')->sum('amount'),
            'booking_revenue' => (float) (clone $completedQuery)->where('type', 'seat_booking')->sum('amount'),
            'onboarding_fee_paid' => $library->payment_status === 'paid',
            'total_transactions' => Payment::where('library_id', $library->id)->count(),
        ];

        return response()->json([
            'success' => true,
            'library' => [
                'id' => $library->id,
                'name' => $library->name,
                'registration_fee' => (float) $library->registration_fee,
                'payment_status' => $library->payment_status,
            ],
            'metrics' => $metrics,
            'data' => $payments->items(),
            'pagination' => [
                'current_page' => $payments->currentPage(),
                'last_page' => $payments->lastPage(),
                'total' => $payments->total(),
            ],
        ], 200);
    }

    /**
     * Get library owner's payout settings (UPI and Bank details).
     */
    public function getPayoutSettings(Request $request): JsonResponse
    {
        $user = $request->user();
        $library = $user->library;

        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No library linked to this manager account.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Payout settings retrieved successfully.',
            'payout_settings' => [
                'payout_method' => $library->payout_method ?? 'upi',
                'payout_upi_id' => $library->payout_upi_id,
                'bank_account_number' => $library->bank_account_number,
                'bank_ifsc' => $library->bank_ifsc,
                'bank_account_holder_name' => $library->bank_account_holder_name,
                'bank_name' => $library->bank_name,
                'platform_commission_percent' => (float) ($library->platform_commission_percent ?? 0.00),
                'is_configured' => $library->hasPayoutDetailsConfigured(),
            ],
        ], 200);
    }

    /**
     * Update library owner's payout settings (UPI and Bank details).
     */
    public function updatePayoutSettings(Request $request): JsonResponse
    {
        $fields = $request->validate([
            'payout_method' => 'required|in:upi,bank_transfer',
            'payout_upi_id' => 'nullable|string|max:100',
            'bank_account_number' => 'nullable|string|max:50',
            'bank_ifsc' => 'nullable|string|max:20',
            'bank_account_holder_name' => 'nullable|string|max:150',
            'bank_name' => 'nullable|string|max:150',
        ]);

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
                'success' => false,
                'message' => 'Payout settings are only available for Study Library vendors.',
            ], 403);
        }

        if ($fields['payout_method'] === 'upi' && empty($fields['payout_upi_id'])) {
            return response()->json([
                'success' => false,
                'message' => 'UPI ID is required when selecting UPI as the payout method.',
            ], 422);
        }

        if ($fields['payout_method'] === 'bank_transfer') {
            if (empty($fields['bank_account_number']) || empty($fields['bank_ifsc'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Bank Account Number and IFSC Code are required for Bank Transfer.',
                ], 422);
            }
        }

        $library->update([
            'payout_method' => $fields['payout_method'],
            'payout_upi_id' => $fields['payout_upi_id'] ?? $library->payout_upi_id,
            'bank_account_number' => $fields['bank_account_number'] ?? $library->bank_account_number,
            'bank_ifsc' => ! empty($fields['bank_ifsc']) ? strtoupper($fields['bank_ifsc']) : $library->bank_ifsc,
            'bank_account_holder_name' => $fields['bank_account_holder_name'] ?? $library->bank_account_holder_name,
            'bank_name' => $fields['bank_name'] ?? $library->bank_name,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Payout details updated successfully. Pass earnings will be transferred to this account.',
            'library' => $library,
            'is_configured' => $library->hasPayoutDetailsConfigured(),
        ], 200);
    }

    /**
     * Get automated payout transfer history for this library.
     */
    public function getPayoutHistory(Request $request): JsonResponse
    {
        $user = $request->user();
        $library = $user->library;

        if (! $library) {
            return response()->json([
                'success' => false,
                'message' => 'No library linked to this manager account.',
            ], 404);
        }

        $payouts = $library->payouts()
            ->with(['payment.user:id,name,email,phone', 'payment.plan:id,name,duration_days'])
            ->latest()
            ->paginate(15);

        $totalTransferred = (float) $library->payouts()->where('status', 'transferred')->sum('amount');
        $pendingTransfers = (float) $library->payouts()->where('status', 'pending')->sum('amount');

        return response()->json([
            'success' => true,
            'message' => 'Payout history retrieved successfully.',
            'summary' => [
                'total_transferred' => $totalTransferred,
                'pending_transfers' => $pendingTransfers,
                'count' => $payouts->total(),
            ],
            'data' => $payouts->items(),
            'pagination' => [
                'current_page' => $payouts->currentPage(),
                'last_page' => $payouts->lastPage(),
                'per_page' => $payouts->perPage(),
                'total' => $payouts->total(),
            ],
        ], 200);
    }
}

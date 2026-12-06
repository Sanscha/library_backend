<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Library;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Seat;
use App\Services\CashfreeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PaymentApiController extends Controller
{
    public function __construct(
        protected ?CashfreeService $cashfreeService = null
    ) {
        $this->cashfreeService = $cashfreeService ?? app(CashfreeService::class);
    }

    /**
     * Create UPI / QR Code Payment Intent for seat booking or membership plan.
     */
    public function createPaymentIntent(Request $request): JsonResponse
    {
        $fields = $request->validate([
            'amount' => 'required|numeric|min:1',
            'type' => 'required|in:seat_booking,membership_plan,library_registration',
            'plan_id' => 'nullable|exists:plans,id',
            'booking_id' => 'nullable|exists:bookings,id',
            'library_id' => 'nullable|exists:libraries,id',
            'payment_method' => 'nullable|in:upi,qr,online_cashfree,online_razorpay,cash,card',
            'return_url' => 'nullable|string',
        ]);

        $user = $request->user();
        $amount = number_format((float) $fields['amount'], 2, '.', '');
        $txnId = 'TXN-'.strtoupper(Str::random(10));

        // Format UPI deep link & QR payload (UPI Standard protocol)
        $upiVpa = config('services.upi.vpa', 'ezpoint@okhdfcbank');
        $payeeName = urlencode(config('app.name', 'EZPoint Library'));
        $transactionNote = urlencode("Payment for {$fields['type']} - {$txnId}");
        $upiString = "upi://pay?pa={$upiVpa}&pn={$payeeName}&am={$amount}&cu=INR&tn={$transactionNote}&tr={$txnId}";

        $libraryId = $fields['library_id'] ?? null;
        if (! $libraryId && ! empty($fields['booking_id'])) {
            $booking = Booking::with('seat')->find($fields['booking_id']);
            $libraryId = $booking?->seat?->library_id;
        }
        if (! $libraryId && ! empty($fields['plan_id'])) {
            $plan = Plan::find($fields['plan_id']);
            $libraryId = $plan?->library_id;
        }

        if ($libraryId) {
            $targetLibrary = Library::find($libraryId);
            if ($targetLibrary && ($targetLibrary->category ?? 'library') !== 'library') {
                return response()->json([
                    'success' => false,
                    'message' => 'Payments are only enabled for Study Library seat bookings. Other categories are free informational banner listings.',
                ], 422);
            }
        }

        $cashfreeOrder = null;
        $orderId = 'ORD-'.date('Ymd').'-'.strtoupper(Str::random(8));

        // Generate Cashfree Order if online_cashfree is requested
        if (($fields['payment_method'] ?? 'upi') === 'online_cashfree') {
            $cashfreeOrder = $this->cashfreeService->createOrder(
                (float) $amount,
                $orderId,
                $user,
                "Payment for {$fields['type']} on EZPoint",
                $fields['return_url'] ?? null
            );
        }

        $payment = Payment::create([
            'user_id' => $user->id,
            'booking_id' => $fields['booking_id'] ?? null,
            'plan_id' => $fields['plan_id'] ?? null,
            'library_id' => $libraryId,
            'amount' => $amount,
            'currency' => 'INR',
            'type' => $fields['type'],
            'payment_method' => $fields['payment_method'] ?? 'upi',
            'transaction_id' => $txnId,
            'cashfree_order_id' => $cashfreeOrder ? ($cashfreeOrder['order_id'] ?? $orderId) : null,
            'status' => 'pending',
            'notes' => "Initiated online payment for {$fields['type']}",
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Payment intent generated successfully.',
            'payment' => $payment,
            'upi' => [
                'vpa' => $upiVpa,
                'amount' => $amount,
                'currency' => 'INR',
                'transaction_id' => $txnId,
                'upi_intent_url' => $upiString,
                'qr_code_data' => $upiString,
            ],
            'cashfree' => $cashfreeOrder,
        ], 201);
    }

    /**
     * Verify / confirm payment receipt.
     */
    public function verifyPayment(Request $request): JsonResponse
    {
        $fields = $request->validate([
            'transaction_id' => 'required|string|exists:payments,transaction_id',
            'gateway_reference' => 'nullable|string',
            'status' => 'nullable|in:completed,failed',
        ]);

        $payment = Payment::where('transaction_id', $fields['transaction_id'])->firstOrFail();
        $status = $fields['status'] ?? 'completed';

        $payment->status = $status;
        if (! empty($fields['gateway_reference'])) {
            $payment->notes = ($payment->notes ? $payment->notes.' | ' : '').'Ref: '.$fields['gateway_reference'];
        }
        $payment->save();

        // If payment is completed and linked to a library, mark seat occupied and transfer pass earnings
        $payout = null;
        if ($status === 'completed') {
            $this->markSeatOccupiedForPayment($payment);
            if ($payment->library_id) {
                $payout = $this->cashfreeService->transferPassPaymentToLibrary($payment);
            }
        }

        return response()->json([
            'success' => true,
            'message' => "Payment marked as {$status}.",
            'payment' => $payment,
            'payout' => $payout,
        ], 200);
    }

    /**
     * Get authenticated student's payment history.
     */
    public function myPayments(Request $request): JsonResponse
    {
        $payments = Payment::with(['plan', 'booking.seat.zone', 'library'])
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate(15);

        return response()->json([
            'success' => true,
            'message' => 'Payment history retrieved successfully.',
            'data' => $payments->items(),
            'pagination' => [
                'current_page' => $payments->currentPage(),
                'last_page' => $payments->lastPage(),
                'total' => $payments->total(),
            ],
        ], 200);
    }

    /**
     * Verify online Cashfree order and automatically transfer pass funds to library owner.
     */
    public function verifyCashfree(Request $request): JsonResponse
    {
        $fields = $request->validate([
            'order_id' => 'required|string',
            'payment_id' => 'nullable|string',
        ]);

        $orderId = $fields['order_id'];
        $payment = Payment::where('cashfree_order_id', $orderId)
            ->orWhere('transaction_id', $orderId)
            ->first();

        if (! $payment) {
            return response()->json([
                'success' => false,
                'message' => 'No payment record found for this Cashfree Order ID.',
            ], 404);
        }

        $isPaid = $this->cashfreeService->isOrderPaid($orderId);
        if (! $isPaid && ! config('app.debug')) {
            return response()->json([
                'success' => false,
                'message' => 'Cashfree order is not marked as paid.',
            ], 422);
        }

        $payment->status = 'completed';
        $payment->cashfree_payment_id = $fields['payment_id'] ?? $orderId;
        $payment->save();

        $this->markSeatOccupiedForPayment($payment);

        // Auto-transfer pass payment to the respective library owner
        $payout = null;
        if ($payment->library_id) {
            $payout = $this->cashfreeService->transferPassPaymentToLibrary($payment);
        }

        return response()->json([
            'success' => true,
            'message' => 'Cashfree payment verified successfully and funds routed to library owner.',
            'payment' => $payment,
            'payout' => $payout,
        ], 200);
    }

    /**
     * Handle Cashfree Webhook callback.
     */
    public function cashfreeWebhook(Request $request): JsonResponse
    {
        $rawBody = (string) $request->getContent();
        $signature = (string) $request->header('x-webhook-signature');
        $timestamp = (string) $request->header('x-webhook-timestamp');

        $isValid = $this->cashfreeService->verifyWebhookSignature($rawBody, $signature, $timestamp);
        if (! $isValid && ! config('app.debug')) {
            return response()->json(['error' => 'Invalid webhook signature'], 401);
        }

        $data = $request->json('data', []);
        $order = $data['order'] ?? [];
        $orderId = $order['order_id'] ?? null;
        $orderStatus = strtoupper((string) ($order['order_status'] ?? ''));

        if ($orderId && $orderStatus === 'PAID') {
            $payment = Payment::where('cashfree_order_id', $orderId)->first();
            if ($payment && $payment->status !== 'completed') {
                $payment->status = 'completed';
                $payment->save();

                $this->markSeatOccupiedForPayment($payment);
                $this->cashfreeService->transferPassPaymentToLibrary($payment);
            }
        }

        return response()->json(['success' => true]);
    }

    /**
     * Once payment completes for a seat booking, mark the seat as occupied for that library.
     */
    private function markSeatOccupiedForPayment(Payment $payment): void
    {
        if (! $payment->booking_id) {
            return;
        }

        $booking = Booking::with('seat')->find($payment->booking_id);
        $seat = $booking?->seat;

        if ($seat && $seat->status !== 'maintenance' && $booking->booking_date === date('Y-m-d')) {
            $seat->status = 'occupied';
            $seat->save();
        }
    }
}

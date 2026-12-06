<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Library;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class LibraryUserService
{
    /**
     * Build a query for users enrolled in, booked at, or paying a specific library.
     *
     * @return Builder<User>
     */
    public function usersQueryForLibrary(Library $library, ?string $search = null, ?string $filter = null): Builder
    {
        $libraryId = $library->id;

        $query = User::query()->where(function (Builder $q) use ($libraryId) {
            $q->whereHas('subscriptions', function (Builder $sq) use ($libraryId) {
                $sq->where('library_id', $libraryId);
            })->orWhereHas('bookings.seat', function (Builder $bq) use ($libraryId) {
                $bq->where('library_id', $libraryId);
            })->orWhereHas('payments', function (Builder $pq) use ($libraryId) {
                $pq->where('library_id', $libraryId)
                    ->where('type', '!=', 'library_registration');
            });
        });

        if ($search !== null && trim($search) !== '') {
            $term = trim($search);
            $query->where(function (Builder $q) use ($term) {
                $q->where('name', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%");
            });
        }

        if ($filter === 'active_subscription') {
            $query->whereHas('subscriptions', function (Builder $sq) use ($libraryId) {
                $sq->where('library_id', $libraryId)
                    ->where('status', 'active')
                    ->where('end_date', '>=', date('Y-m-d'));
            });
        } elseif ($filter === 'active_booking') {
            $query->whereHas('bookings', function (Builder $bq) use ($libraryId) {
                $bq->where('status', 'active')
                    ->whereHas('seat', function (Builder $seatQ) use ($libraryId) {
                        $seatQ->where('library_id', $libraryId);
                    });
            });
        } elseif ($filter === 'seat_assigned') {
            $query->where(function (Builder $q) use ($libraryId) {
                $q->whereHas('subscriptions', function (Builder $sq) use ($libraryId) {
                    $sq->where('library_id', $libraryId)
                        ->where('status', 'active')
                        ->whereNotNull('seat_id');
                })->orWhereHas('bookings', function (Builder $bq) use ($libraryId) {
                    $bq->where('status', 'active')
                        ->whereHas('seat', function (Builder $seatQ) use ($libraryId) {
                            $seatQ->where('library_id', $libraryId);
                        });
                });
            });
        }

        return $query->latest();
    }

    /**
     * Build library-scoped user summaries for a collection of users.
     *
     * @param  Collection<int, User>  $users
     * @return Collection<int, array<string, mixed>>
     */
    public function summarizeUsersForLibrary(Collection $users, Library $library): Collection
    {
        if ($users->isEmpty()) {
            return collect();
        }

        $userIds = $users->pluck('id')->all();
        $libraryId = $library->id;

        $subscriptionsByUser = Subscription::with(['plan:id,name,duration_days,price', 'seat:id,seat_number'])
            ->where('library_id', $libraryId)
            ->whereIn('user_id', $userIds)
            ->latest('end_date')
            ->get()
            ->groupBy('user_id');

        $bookingsByUser = Booking::with(['seat:id,library_id,seat_number,status'])
            ->whereIn('user_id', $userIds)
            ->whereHas('seat', function (Builder $q) use ($libraryId) {
                $q->where('library_id', $libraryId);
            })
            ->latest()
            ->get()
            ->groupBy('user_id');

        $paymentsByUser = Payment::where('library_id', $libraryId)
            ->where('type', '!=', 'library_registration')
            ->where('status', 'completed')
            ->whereIn('user_id', $userIds)
            ->latest()
            ->get()
            ->groupBy('user_id');

        $today = date('Y-m-d');

        return $users->map(function (User $user) use ($library, $subscriptionsByUser, $bookingsByUser, $paymentsByUser, $today): array {
            /** @var Collection<int, Subscription> $userSubs */
            $userSubs = $subscriptionsByUser->get($user->id, collect());
            /** @var Collection<int, Booking> $userBookings */
            $userBookings = $bookingsByUser->get($user->id, collect());
            /** @var Collection<int, Payment> $userPayments */
            $userPayments = $paymentsByUser->get($user->id, collect());

            $activeSub = $userSubs->first(function (Subscription $sub) use ($today): bool {
                return $sub->status === 'active'
                    && $sub->end_date !== null
                    && $sub->end_date->format('Y-m-d') >= $today;
            });

            $latestSub = $activeSub ?? $userSubs->first();
            $activeBooking = $userBookings->firstWhere('status', 'active');
            $latestBooking = $activeBooking ?? $userBookings->first();

            $currentSeat = $activeBooking?->seat?->seat_number
                ?? $activeSub?->seat?->seat_number
                ?? $latestBooking?->seat?->seat_number;

            return [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'avatar' => $user->avatar,
                'role' => $user->role,
                'status' => $user->status ?? 'active',
                'library_id' => $library->id,
                'library_name' => $library->name,
                'current_seat' => $currentSeat,
                'has_active_subscription' => $activeSub !== null,
                'active_subscription' => $latestSub ? [
                    'id' => $latestSub->id,
                    'plan_name' => $latestSub->plan?->name ?? 'Plan',
                    'seat_number' => $latestSub->seat?->seat_number,
                    'start_date' => $latestSub->start_date?->format('Y-m-d'),
                    'end_date' => $latestSub->end_date?->format('Y-m-d'),
                    'days_remaining' => $latestSub->daysRemaining(),
                    'status' => $latestSub->status,
                ] : null,
                'latest_booking' => $latestBooking ? [
                    'id' => $latestBooking->id,
                    'pass_code' => $latestBooking->pass_code,
                    'seat_number' => $latestBooking->seat?->seat_number,
                    'shift' => $latestBooking->shift,
                    'booking_date' => $latestBooking->booking_date,
                    'status' => $latestBooking->status,
                ] : null,
                'bookings_count' => $userBookings->count(),
                'subscriptions_count' => $userSubs->count(),
                'payments_count' => $userPayments->count(),
                'total_paid' => (float) $userPayments->sum('amount'),
                'joined_at' => $user->created_at?->format('Y-m-d H:i:s'),
            ];
        })->values();
    }

    /**
     * Get full detail for a specific user scoped strictly to one library.
     *
     * @return array<string, mixed>|null
     */
    public function getUserDetailForLibrary(Library $library, int|string $userId): ?array
    {
        $user = $this->usersQueryForLibrary($library)->where('users.id', $userId)->first();

        if (! $user) {
            return null;
        }

        $summary = $this->summarizeUsersForLibrary(collect([$user]), $library)->first();
        $libraryId = $library->id;

        $subscriptions = Subscription::with(['plan:id,name,duration_days,price', 'seat:id,seat_number'])
            ->where('library_id', $libraryId)
            ->where('user_id', $user->id)
            ->latest('end_date')
            ->get()
            ->map(function (Subscription $sub): array {
                return [
                    'id' => $sub->id,
                    'plan_name' => $sub->plan?->name ?? 'Plan',
                    'price' => $sub->plan ? (float) $sub->plan->price : 0.0,
                    'seat_number' => $sub->seat?->seat_number,
                    'start_date' => $sub->start_date?->format('Y-m-d'),
                    'end_date' => $sub->end_date?->format('Y-m-d'),
                    'days_remaining' => $sub->daysRemaining(),
                    'status' => $sub->status,
                ];
            })->values();

        $bookings = Booking::with(['seat:id,library_id,seat_number'])
            ->where('user_id', $user->id)
            ->whereHas('seat', function (Builder $q) use ($libraryId) {
                $q->where('library_id', $libraryId);
            })
            ->latest()
            ->get()
            ->map(function (Booking $booking): array {
                return [
                    'id' => $booking->id,
                    'pass_code' => $booking->pass_code,
                    'seat_number' => $booking->seat?->seat_number,
                    'shift' => $booking->shift,
                    'booking_date' => $booking->booking_date,
                    'status' => $booking->status,
                ];
            })->values();

        $payments = Payment::with(['plan:id,name', 'booking.seat:id,seat_number'])
            ->where('library_id', $libraryId)
            ->where('user_id', $user->id)
            ->where('type', '!=', 'library_registration')
            ->latest()
            ->get()
            ->map(function (Payment $payment): array {
                return [
                    'id' => $payment->id,
                    'amount' => (float) $payment->amount,
                    'type' => $payment->type,
                    'payment_method' => $payment->payment_method,
                    'transaction_id' => $payment->transaction_id,
                    'status' => $payment->status,
                    'plan_name' => $payment->plan?->name,
                    'seat_number' => $payment->booking?->seat?->seat_number,
                    'paid_at' => $payment->created_at?->format('Y-m-d H:i:s'),
                ];
            })->values();

        return [
            'user' => $summary,
            'subscriptions' => $subscriptions,
            'bookings' => $bookings,
            'payments' => $payments,
        ];
    }

    /**
     * Get summary counts of users and active subscribers for a library owner dashboard.
     *
     * @return array{total_users: int, active_subscribers: int}
     */
    public function libraryMetricsForOwner(Library $library): array
    {
        $totalUsers = $this->usersQueryForLibrary($library)->count();
        $activeSubscribers = Subscription::where('library_id', $library->id)
            ->where('status', 'active')
            ->where('end_date', '>=', date('Y-m-d'))
            ->distinct('user_id')
            ->count('user_id');

        return [
            'total_users' => $totalUsers,
            'active_subscribers' => $activeSubscribers,
        ];
    }

    /**
     * Group each user's per-library memberships & activity for the Admin Users table.
     *
     * @param  Collection<int, User>  $users
     * @return array<int, list<array<string, mixed>>>
     */
    public function userMembershipsByLibrary(Collection $users): array
    {
        if ($users->isEmpty()) {
            return [];
        }

        $userIds = $users->pluck('id')->all();
        $today = date('Y-m-d');

        $subscriptions = Subscription::with(['library:id,name', 'plan:id,name', 'seat:id,seat_number'])
            ->whereIn('user_id', $userIds)
            ->whereNotNull('library_id')
            ->latest('end_date')
            ->get();

        $bookings = Booking::with(['seat:id,library_id,seat_number', 'seat.library:id,name'])
            ->whereIn('user_id', $userIds)
            ->latest()
            ->get();

        $payments = Payment::with(['library:id,name'])
            ->whereIn('user_id', $userIds)
            ->whereNotNull('library_id')
            ->where('type', '!=', 'library_registration')
            ->where('status', 'completed')
            ->get();

        $result = [];

        foreach ($users as $user) {
            /** @var array<int, array<string, mixed>> $byLibrary */
            $byLibrary = [];

            foreach ($subscriptions->where('user_id', $user->id) as $sub) {
                if (! $sub->library) {
                    continue;
                }
                $libId = $sub->library->id;
                $entry = $byLibrary[$libId] ?? [
                    'library_id' => $libId,
                    'library_name' => $sub->library->name,
                    'seat_number' => null,
                    'plan_name' => null,
                    'is_active' => false,
                    'bookings_count' => 0,
                    'total_paid' => 0.0,
                ];

                $isActive = $sub->status === 'active'
                    && $sub->end_date !== null
                    && $sub->end_date->format('Y-m-d') >= $today;

                if ($entry['plan_name'] === null || $isActive) {
                    $entry['plan_name'] = $sub->plan?->name;
                    $entry['is_active'] = $entry['is_active'] || $isActive;
                }
                if ($entry['seat_number'] === null && $sub->seat) {
                    $entry['seat_number'] = $sub->seat->seat_number;
                }

                $byLibrary[$libId] = $entry;
            }

            foreach ($bookings->where('user_id', $user->id) as $booking) {
                $lib = $booking->seat?->library;
                if (! $lib) {
                    continue;
                }
                $libId = $lib->id;
                $entry = $byLibrary[$libId] ?? [
                    'library_id' => $libId,
                    'library_name' => $lib->name,
                    'seat_number' => null,
                    'plan_name' => null,
                    'is_active' => false,
                    'bookings_count' => 0,
                    'total_paid' => 0.0,
                ];

                $entry['bookings_count']++;
                if ($booking->status === 'active' && $booking->seat) {
                    $entry['seat_number'] = $booking->seat->seat_number;
                    $entry['is_active'] = true;
                } elseif ($entry['seat_number'] === null && $booking->seat) {
                    $entry['seat_number'] = $booking->seat->seat_number;
                }

                $byLibrary[$libId] = $entry;
            }

            foreach ($payments->where('user_id', $user->id) as $payment) {
                if (! $payment->library) {
                    continue;
                }
                $libId = $payment->library->id;
                $entry = $byLibrary[$libId] ?? [
                    'library_id' => $libId,
                    'library_name' => $payment->library->name,
                    'seat_number' => null,
                    'plan_name' => null,
                    'is_active' => false,
                    'bookings_count' => 0,
                    'total_paid' => 0.0,
                ];

                $entry['total_paid'] += (float) $payment->amount;
                $byLibrary[$libId] = $entry;
            }

            $result[$user->id] = array_values($byLibrary);
        }

        return $result;
    }
}

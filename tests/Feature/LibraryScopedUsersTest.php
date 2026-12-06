<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Category;
use App\Models\Library;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Seat;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LibraryScopedUsersTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_library_owner_only_sees_users_and_details_for_their_own_library(): void
    {
        $ownerA = User::factory()->create(['role' => 'manager', 'status' => 'active']);
        $ownerB = User::factory()->create(['role' => 'manager', 'status' => 'active']);

        $libraryA = Library::create([
            'user_id' => $ownerA->id,
            'category' => 'library',
            'name' => 'Alpha Study Hall',
            'slug' => 'alpha-study-hall',
            'address' => '1 Alpha Road',
            'city' => 'Pune',
            'status' => 'active',
            'payment_status' => 'paid',
        ]);

        $libraryB = Library::create([
            'user_id' => $ownerB->id,
            'category' => 'library',
            'name' => 'Beta Reading Room',
            'slug' => 'beta-reading-room',
            'address' => '2 Beta Road',
            'city' => 'Pune',
            'status' => 'active',
            'payment_status' => 'paid',
        ]);

        $seatA1 = Seat::create(['library_id' => $libraryA->id, 'seat_number' => 'A-01', 'status' => 'occupied']);
        $seatB1 = Seat::create(['library_id' => $libraryB->id, 'seat_number' => 'B-09', 'status' => 'occupied']);

        $planA = Plan::create([
            'library_id' => $libraryA->id,
            'name' => 'Alpha Monthly',
            'price' => 1200,
            'duration_days' => 30,
            'shift' => 'full_day',
            'is_active' => true,
        ]);

        $planB = Plan::create([
            'library_id' => $libraryB->id,
            'name' => 'Beta Gold',
            'price' => 2500,
            'duration_days' => 30,
            'shift' => 'full_day',
            'is_active' => true,
        ]);

        // Student 1 enrolled in BOTH libraries with different seats, plans, and spend
        $sharedStudent = User::factory()->create(['name' => 'Shared Student', 'role' => 'member', 'status' => 'active']);
        // Student 2 enrolled ONLY in Library B
        $onlyBStudent = User::factory()->create(['name' => 'Only Beta Student', 'role' => 'member', 'status' => 'active']);

        Subscription::create([
            'user_id' => $sharedStudent->id,
            'library_id' => $libraryA->id,
            'plan_id' => $planA->id,
            'seat_id' => $seatA1->id,
            'start_date' => now()->subDays(5)->format('Y-m-d'),
            'end_date' => now()->addDays(25)->format('Y-m-d'),
            'status' => 'active',
        ]);

        Subscription::create([
            'user_id' => $sharedStudent->id,
            'library_id' => $libraryB->id,
            'plan_id' => $planB->id,
            'seat_id' => $seatB1->id,
            'start_date' => now()->subDays(2)->format('Y-m-d'),
            'end_date' => now()->addDays(28)->format('Y-m-d'),
            'status' => 'active',
        ]);

        Booking::create([
            'user_id' => $sharedStudent->id,
            'seat_id' => $seatA1->id,
            'pass_code' => 'PASS-ALPHA-01',
            'shift' => 'full_day',
            'booking_date' => now()->format('Y-m-d'),
            'status' => 'active',
        ]);

        Booking::create([
            'user_id' => $onlyBStudent->id,
            'seat_id' => $seatB1->id,
            'pass_code' => 'PASS-BETA-09',
            'shift' => 'morning',
            'booking_date' => now()->format('Y-m-d'),
            'status' => 'active',
        ]);

        Payment::create([
            'user_id' => $sharedStudent->id,
            'library_id' => $libraryA->id,
            'plan_id' => $planA->id,
            'amount' => 1200,
            'type' => 'membership_plan',
            'payment_method' => 'upi',
            'transaction_id' => 'TXN-A-1',
            'status' => 'completed',
        ]);

        Payment::create([
            'user_id' => $sharedStudent->id,
            'library_id' => $libraryB->id,
            'plan_id' => $planB->id,
            'amount' => 2500,
            'type' => 'membership_plan',
            'payment_method' => 'upi',
            'transaction_id' => 'TXN-B-1',
            'status' => 'completed',
        ]);

        // Owner A sees ONLY Shared Student with Library A seat/plan/spend
        Sanctum::actingAs($ownerA);
        $resA = $this->getJson('/api/vendor/users');
        $resA->assertStatus(200)
            ->assertJsonPath('library.id', $libraryA->id)
            ->assertJsonPath('metrics.total_users', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $sharedStudent->id)
            ->assertJsonPath('data.0.current_seat', 'A-01')
            ->assertJsonPath('data.0.active_subscription.plan_name', 'Alpha Monthly')
            ->assertJsonPath('data.0.total_paid', 1200);

        // Owner A CANNOT inspect Student 2 (belongs only to Library B)
        $this->getJson("/api/vendor/users/{$onlyBStudent->id}")
            ->assertStatus(404);

        // Owner A's detail for Shared Student includes ONLY Library A activity
        $detailA = $this->getJson("/api/vendor/users/{$sharedStudent->id}");
        $detailA->assertStatus(200)
            ->assertJsonCount(1, 'subscriptions')
            ->assertJsonPath('subscriptions.0.plan_name', 'Alpha Monthly')
            ->assertJsonCount(1, 'bookings')
            ->assertJsonPath('bookings.0.pass_code', 'PASS-ALPHA-01')
            ->assertJsonCount(1, 'payments')
            ->assertJsonPath('payments.0.amount', 1200);

        // Owner B sees both Shared Student (with Beta Gold & B-09 & 2500) and Only Beta Student
        Sanctum::actingAs($ownerB);
        $resB = $this->getJson('/api/vendor/users');
        $resB->assertStatus(200)
            ->assertJsonPath('library.id', $libraryB->id)
            ->assertJsonPath('metrics.total_users', 2)
            ->assertJsonCount(2, 'data');

        $detailSharedInB = $this->getJson("/api/vendor/users/{$sharedStudent->id}");
        $detailSharedInB->assertStatus(200)
            ->assertJsonPath('user.current_seat', 'B-09')
            ->assertJsonPath('user.active_subscription.plan_name', 'Beta Gold')
            ->assertJsonPath('user.total_paid', 2500);
    }

    public function test_admin_can_view_users_per_specific_library(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $ownerA = User::factory()->create(['name' => 'Owner Alpha', 'role' => 'manager', 'status' => 'active']);
        $ownerB = User::factory()->create(['name' => 'Owner Beta', 'role' => 'manager', 'status' => 'active']);

        $libraryA = Library::create([
            'user_id' => $ownerA->id,
            'category' => 'library',
            'name' => 'Admin Library Alpha',
            'slug' => 'admin-library-alpha',
            'address' => '1 Alpha St',
            'status' => 'active',
            'payment_status' => 'paid',
        ]);

        $libraryB = Library::create([
            'user_id' => $ownerB->id,
            'category' => 'library',
            'name' => 'Admin Library Beta',
            'slug' => 'admin-library-beta',
            'address' => '2 Beta St',
            'status' => 'active',
            'payment_status' => 'paid',
        ]);

        $seatA = Seat::create(['library_id' => $libraryA->id, 'seat_number' => 'S-11', 'status' => 'occupied']);
        $seatB = Seat::create(['library_id' => $libraryB->id, 'seat_number' => 'S-22', 'status' => 'occupied']);

        $studentA = User::factory()->create(['name' => 'Alpha Only Member', 'role' => 'member', 'status' => 'active']);
        $studentB = User::factory()->create(['name' => 'Beta Only Member', 'role' => 'member', 'status' => 'active']);

        Booking::create([
            'user_id' => $studentA->id,
            'seat_id' => $seatA->id,
            'pass_code' => 'ADM-A-11',
            'shift' => 'morning',
            'booking_date' => now()->format('Y-m-d'),
            'status' => 'active',
        ]);

        Booking::create([
            'user_id' => $studentB->id,
            'seat_id' => $seatB->id,
            'pass_code' => 'ADM-B-22',
            'shift' => 'evening',
            'booking_date' => now()->format('Y-m-d'),
            'status' => 'active',
        ]);

        $this->actingAs($admin);

        // Library detail page shows only that library's enrolled students
        $this->get("/admin/libraries/{$libraryA->id}")
            ->assertStatus(200)
            ->assertSee('Alpha Only Member')
            ->assertSee('S-11')
            ->assertDontSee('Beta Only Member');

        // Admin Users page filtered by library_id shows only that library's owner & members
        $this->get("/admin/users?library_id={$libraryA->id}")
            ->assertStatus(200)
            ->assertSee('Owner Alpha')
            ->assertSee('Alpha Only Member')
            ->assertDontSee('Owner Beta')
            ->assertDontSee('Beta Only Member');
    }

    public function test_admin_shows_vendor_instead_of_manager_and_supports_searchable_filters(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $vendor = User::factory()->create(['name' => 'Mess Vendor One', 'role' => 'manager', 'status' => 'active']);
        $student = User::factory()->create(['name' => 'Test Student One', 'role' => 'member', 'status' => 'active']);

        Category::firstOrCreate(
            ['slug' => 'mess'],
            ['name' => 'Student Mess & Dining', 'is_active' => true, 'sort_order' => 4]
        );
        Category::firstOrCreate(
            ['slug' => 'hostel'],
            ['name' => 'Hostel & PG', 'is_active' => false, 'sort_order' => 3]
        );

        Library::create([
            'user_id' => $vendor->id,
            'category' => 'mess',
            'name' => 'Annapurna Mess',
            'slug' => 'annapurna-mess',
            'address' => 'Main Road',
            'status' => 'active',
            'payment_status' => 'paid',
        ]);

        $this->actingAs($admin);

        // Users page shows "vendor" badge directly and includes searchable dropdown inputs
        $this->get('/admin/users?role=vendor&category=mess')
            ->assertStatus(200)
            ->assertSee('Mess Vendor One')
            ->assertSee('badge-vendor', false)
            ->assertSee('searchable-select-search', false)
            ->assertDontSee('Test Student One');

        // Categories page supports search and status filtering + searchable dropdown
        $this->get('/admin/categories?search=Annapurna_NoMatch')
            ->assertStatus(200)
            ->assertSee('searchable-select-search', false);

        $this->get('/admin/categories?search=Mess')
            ->assertStatus(200)
            ->assertSee('Platform Categories (1)')
            ->assertSee('Student Mess &amp; Dining', false)
            ->assertViewHas('categories', fn ($cats) => $cats->count() === 1 && $cats->first()->slug === 'mess');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UnifiedVendorArchitectureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Category::seedDefaults();
    }

    public function test_vendor_registration_supports_category_selection_business_name_and_multiple_images(): void
    {
        $cover = UploadedFile::fake()->create('hostel_cover.jpg', 100, 'image/jpeg');
        $img1 = UploadedFile::fake()->create('room1.jpg', 100, 'image/jpeg');
        $img2 = UploadedFile::fake()->create('room2.jpg', 100, 'image/jpeg');

        $response = $this->post('/api/vendor/auth/register', [
            'name' => 'Rajeshwari Kulkarni',
            'email' => 'hostel.vendor@ezpoint.test',
            'phone' => '9822334455',
            'password' => 'secret123',
            'category' => 'hostel',
            'business_name' => 'Nirmal Girls PG & Hostel',
            'address' => 'Law College Road',
            'city' => 'Pune',
            'hostel_type' => 'girls',
            'monthly_rent_starting' => 6000,
            'food_included' => '1',
            'cover_image' => $cover,
            'images' => [$img1, $img2],
        ], ['Accept' => 'application/json']);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('category', 'hostel')
            ->assertJsonPath('vendor_type', 'hostel_vendor')
            ->assertJsonPath('is_library_vendor', false)
            ->assertJsonPath('supports_seat_booking', false)
            ->assertJsonPath('requires_payment', false)
            ->assertJsonPath('display_type', 'banner')
            ->assertJsonPath('business.name', 'Nirmal Girls PG & Hostel')
            ->assertJsonPath('internal_structure.actions.can_manage_hostel_rooms', true)
            ->assertJsonPath('internal_structure.actions.can_manage_seats', false)
            ->assertJsonPath('internal_structure.actions.can_manage_plans', false);

        $this->assertCount(2, $response->json('business.gallery'));
    }

    public function test_common_vendor_login_adapts_internal_structure_for_library_vs_mess_vendor(): void
    {
        // 1. Register Library Vendor via common endpoint
        $this->postJson('/api/vendor/auth/register', [
            'name' => 'Library Owner',
            'email' => 'lib.vendor@ezpoint.test',
            'phone' => '9111222331',
            'password' => 'secret123',
            'category' => 'library',
            'business_name' => 'Horizon Study Space',
            'address' => 'FC Road',
        ])->assertStatus(201)
            ->assertJsonPath('is_library_vendor', true)
            ->assertJsonPath('requires_payment', true)
            ->assertJsonPath('display_type', 'seat_booking');

        $libUser = User::where('email', 'lib.vendor@ezpoint.test')->firstOrFail();
        $libUser->email_verified_at = now();
        $libUser->save();

        // Login as Library Vendor
        $libLogin = $this->postJson('/api/vendor/auth/login', [
            'login' => 'lib.vendor@ezpoint.test',
            'password' => 'secret123',
        ]);

        $libLogin->assertStatus(200)
            ->assertJsonPath('vendor_type', 'library_owner')
            ->assertJsonPath('internal_structure.actions.can_manage_seats', true)
            ->assertJsonPath('internal_structure.actions.can_manage_plans', true)
            ->assertJsonPath('internal_structure.actions.can_manage_payouts', true)
            ->assertJsonPath('internal_structure.actions.can_manage_mess_menus', false);

        $libToken = $libLogin->json('token');

        // Library vendor can setup seats, and cannot add mess menus
        $this->withHeader('Authorization', "Bearer {$libToken}")
            ->postJson('/api/vendor/seats/setup', ['total_seats' => 5])
            ->assertStatus(200)
            ->assertJsonPath('total_seats', 5);

        $this->withHeader('Authorization', "Bearer {$libToken}")
            ->postJson('/api/vendor/mess-menus', ['plan_name' => 'Not Allowed'])
            ->assertStatus(403);
    }

    public function test_mess_vendor_gets_banner_dashboard_and_is_blocked_from_seat_plan_and_payout_modules(): void
    {
        $this->postJson('/api/vendor/auth/register', [
            'name' => 'Mess Owner',
            'email' => 'mess.vendor@ezpoint.test',
            'phone' => '9111222332',
            'password' => 'secret123',
            'category' => 'mess',
            'business_name' => 'Saraswati Dining Mess',
            'address' => 'Sadashiv Peth',
        ])->assertStatus(201);

        $messUser = User::where('email', 'mess.vendor@ezpoint.test')->firstOrFail();
        $messUser->email_verified_at = now();
        $messUser->save();

        // Same common login endpoint
        $messLogin = $this->postJson('/api/vendor/auth/login', [
            'login' => 'mess.vendor@ezpoint.test',
            'password' => 'secret123',
        ]);

        $messLogin->assertStatus(200)
            ->assertJsonPath('vendor_type', 'mess_vendor')
            ->assertJsonPath('display_type', 'banner')
            ->assertJsonPath('internal_structure.actions.can_manage_mess_menus', true)
            ->assertJsonPath('internal_structure.actions.can_manage_seats', false)
            ->assertJsonPath('internal_structure.actions.can_manage_plans', false)
            ->assertJsonPath('internal_structure.actions.can_manage_payouts', false);

        $messToken = $messLogin->json('token');

        // Mess vendor can add mess menus & view category-aware dashboard
        $this->withHeader('Authorization', "Bearer {$messToken}")
            ->postJson('/api/vendor/mess-menus', [
                'plan_name' => 'Standard Thali',
                'price_per_month' => 2500,
            ])
            ->assertStatus(201);

        $this->withHeader('Authorization', "Bearer {$messToken}")
            ->getJson('/api/vendor/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('category', 'mess')
            ->assertJsonPath('display_type', 'banner')
            ->assertJsonPath('statistics.total_menus', 1);

        // Mess vendor is blocked from seat setup, plans, courses, and payout settings
        $this->withHeader('Authorization', "Bearer {$messToken}")
            ->postJson('/api/vendor/seats/setup', ['total_seats' => 10])
            ->assertStatus(403);

        $this->withHeader('Authorization', "Bearer {$messToken}")
            ->postJson('/api/vendor/plans', ['name' => 'Monthly', 'price' => 500, 'duration_days' => 30])
            ->assertStatus(403);

        $this->withHeader('Authorization', "Bearer {$messToken}")
            ->postJson('/api/vendor/courses', ['title' => 'Course', 'fee' => 1000])
            ->assertStatus(403);

        $this->withHeader('Authorization', "Bearer {$messToken}")
            ->postJson('/api/vendor/payout-settings', ['payout_method' => 'upi', 'payout_upi_id' => 'test@upi'])
            ->assertStatus(403);
    }
}

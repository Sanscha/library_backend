<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Course;
use App\Models\HostelRoom;
use App\Models\Library;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryAndMultiVerticalListingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Category::seedDefaults();
    }

    public function test_can_list_all_categories_via_api(): void
    {
        $response = $this->getJson('/api/categories');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'success',
                'categories' => [
                    '*' => ['id', 'name', 'slug', 'icon', 'badge_text', 'color', 'listings_count'],
                ],
            ]);

        $slugs = collect($response->json('categories'))->pluck('slug')->toArray();
        $this->assertContains('library', $slugs);
        $this->assertContains('classes', $slugs);
        $this->assertContains('hostel', $slugs);
        $this->assertContains('mess', $slugs);
    }

    public function test_can_get_single_category_by_slug(): void
    {
        $response = $this->getJson('/api/categories/classes');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('category.slug', 'classes')
            ->assertJsonPath('category.name', 'Coaching Classes');
    }

    public function test_can_filter_listings_by_category(): void
    {
        $manager = User::create([
            'name' => 'Test Manager',
            'email' => 'mgr@ezpoint.test',
            'phone' => '9888877771',
            'role' => 'manager',
            'status' => 'active',
            'password' => bcrypt('password'),
        ]);

        $libCategory = Category::where('slug', 'library')->first();
        $classCategory = Category::where('slug', 'classes')->first();

        Library::create([
            'user_id' => $manager->id,
            'category_id' => $libCategory->id,
            'category' => 'library',
            'name' => 'Elite Study Hub',
            'slug' => 'elite-study-hub',
            'address' => 'Shivajinagar',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'pincode' => '411005',
            'phone' => '9888877771',
            'email' => 'elite@ezpoint.test',
            'total_seats' => 50,
            'status' => 'active',
            'payment_status' => 'paid',
        ]);

        $coaching = Library::create([
            'user_id' => $manager->id,
            'category_id' => $classCategory->id,
            'category' => 'classes',
            'name' => 'Pinnacle IAS Academy',
            'slug' => 'pinnacle-ias-academy',
            'address' => 'FC Road',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'pincode' => '411004',
            'phone' => '9888877772',
            'email' => 'pinnacle@ezpoint.test',
            'total_seats' => 0,
            'demo_class_available' => true,
            'status' => 'active',
            'payment_status' => 'paid',
        ]);

        Course::create([
            'library_id' => $coaching->id,
            'title' => 'UPSC Prelims Masterclass',
            'code' => 'UPSC-101',
            'duration_months' => 6,
            'fee' => 35000,
            'status' => 'open',
            'is_active' => true,
        ]);

        // Filter by classes
        $response = $this->getJson('/api/user/libraries?category=classes');

        $response->assertStatus(200)
            ->assertJsonPath('success', true);

        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertEquals('Pinnacle IAS Academy', $data[0]['name']);
        $this->assertEquals('classes', $data[0]['category']);
    }

    public function test_library_details_eager_loads_category_items(): void
    {
        $manager = User::create([
            'name' => 'Hostel Manager',
            'email' => 'hostel@ezpoint.test',
            'phone' => '9888877773',
            'role' => 'manager',
            'status' => 'active',
            'password' => bcrypt('password'),
        ]);

        $hostelCategory = Category::where('slug', 'hostel')->first();

        $hostel = Library::create([
            'user_id' => $manager->id,
            'category_id' => $hostelCategory->id,
            'category' => 'hostel',
            'name' => 'Sunrise Executive Boys PG',
            'slug' => 'sunrise-executive-boys-pg',
            'address' => 'Viman Nagar',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'pincode' => '411014',
            'phone' => '9888877773',
            'email' => 'sunrise@ezpoint.test',
            'hostel_type' => 'boys',
            'status' => 'active',
            'payment_status' => 'paid',
        ]);

        HostelRoom::create([
            'library_id' => $hostel->id,
            'room_number' => '101',
            'room_type' => '2_sharing',
            'total_beds' => 2,
            'available_beds' => 1,
            'rent_per_bed' => 6500,
            'is_ac' => true,
            'has_attached_bathroom' => true,
            'status' => 'available',
        ]);

        $response = $this->getJson("/api/user/libraries/{$hostel->id}");

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('library.category', 'hostel')
            ->assertJsonPath('library.hostel_type', 'boys')
            ->assertJsonStructure([
                'library' => [
                    'hostel_rooms' => [
                        '*' => ['id', 'room_number', 'room_type', 'total_beds', 'available_beds', 'rent_per_bed', 'is_ac'],
                    ],
                ],
            ]);
    }

    public function test_manager_can_create_and_manage_courses_rooms_and_menus(): void
    {
        $manager = User::create([
            'name' => 'Owner Person',
            'email' => 'owner@ezpoint.test',
            'phone' => '9888877774',
            'role' => 'manager',
            'status' => 'active',
            'password' => bcrypt('password'),
        ]);

        $messCategory = Category::where('slug', 'mess')->first();

        $mess = Library::create([
            'user_id' => $manager->id,
            'category_id' => $messCategory->id,
            'category' => 'mess',
            'name' => 'Annapurna Bhojanalaya',
            'slug' => 'annapurna-bhojanalaya',
            'address' => 'Sadashiv Peth',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'pincode' => '411030',
            'phone' => '9888877774',
            'email' => 'bhojanalaya@ezpoint.test',
            'status' => 'active',
            'payment_status' => 'paid',
        ]);

        $token = $manager->createToken('test')->plainTextToken;

        // 1. Create Mess Menu via Manager API
        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/manager/library/mess-menus', [
                'plan_name' => 'Monthly Unlimited Thali',
                'meal_type' => 'lunch_and_dinner',
                'diet_category' => 'pure_veg',
                'price_per_month' => 2800,
                'price_per_meal' => 90,
                'menu_items' => ['4 Chapatis', 'Rice', 'Dal', '2 Sabzi', 'Sweet/Salad'],
                'delivery_available' => true,
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('menu.plan_name', 'Monthly Unlimited Thali');
        $this->assertEquals(2800, (float) $response->json('menu.price_per_month'));

        // 2. Fetch Mess Menus
        $listResponse = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/manager/library/mess-menus');

        $listResponse->assertStatus(200)
            ->assertJsonPath('success', true);
        $this->assertCount(1, $listResponse->json('menus'));
    }
}

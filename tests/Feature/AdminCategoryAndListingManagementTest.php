<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Course;
use App\Models\HostelRoom;
use App\Models\Library;
use App\Models\MessMenu;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminCategoryAndListingManagementTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Category::seedDefaults();

        $this->admin = User::factory()->create([
            'name' => 'Super Admin',
            'email' => 'superadmin@ezpoint.test',
            'phone' => '9999900001',
            'role' => 'admin',
            'status' => 'active',
        ]);
    }

    public function test_admin_can_view_and_manage_categories_from_web_panel(): void
    {
        $this->actingAs($this->admin);

        // 1. View Categories Page
        $this->get(route('admin.categories'))
            ->assertStatus(200)
            ->assertSee('Study Library')
            ->assertSee('Coaching Classes')
            ->assertSee('Hostel &amp; PG', false)
            ->assertSee('Mess &amp; Dining', false);

        // 2. Add a new Category
        $createRes = $this->post(route('admin.categories.store'), [
            'name' => 'Co-Working Spaces',
            'badge_text' => 'Work Pods',
            'color' => '#0EA5E9',
            'icon' => 'work_rounded',
            'description' => 'Quiet shared office spaces and meeting pods.',
            'sort_order' => 5,
            'is_active' => 1,
        ]);

        $createRes->assertRedirect();
        $this->assertDatabaseHas('categories', [
            'name' => 'Co-Working Spaces',
            'slug' => 'co-working-spaces',
            'badge_text' => 'Work Pods',
            'is_active' => true,
        ]);

        $cat = Category::where('slug', 'co-working-spaces')->firstOrFail();

        // 3. Edit Category
        $this->put(route('admin.categories.update', $cat->id), [
            'name' => 'Co-Working Studios',
            'slug' => 'co-working-studios',
            'badge_text' => 'Pro Desks',
            'color' => '#2563EB',
            'icon' => 'desk_rounded',
            'description' => 'Updated studio description.',
            'sort_order' => 6,
            'is_active' => 1,
        ])->assertRedirect();

        $this->assertDatabaseHas('categories', [
            'id' => $cat->id,
            'name' => 'Co-Working Studios',
            'slug' => 'co-working-studios',
        ]);

        // 4. Toggle Active Status
        $this->post(route('admin.categories.toggle', $cat->id))->assertRedirect();
        $this->assertFalse($cat->fresh()->is_active);

        // 5. Delete Unused Category
        $this->delete(route('admin.categories.destroy', $cat->id))->assertRedirect();
        $this->assertDatabaseMissing('categories', ['id' => $cat->id]);
    }

    public function test_admin_can_create_listing_with_category_details_and_new_manager(): void
    {
        $this->actingAs($this->admin);

        $response = $this->post(route('admin.libraries.store'), [
            'category' => 'classes',
            'name' => 'Sankalp UPSC Academy',
            'owner_mode' => 'new',
            'owner_name' => 'Dr. Vikram Joshi',
            'owner_email' => 'vikram@sankalp.test',
            'owner_phone' => '9876501234',
            'owner_password' => 'secret123',
            'address' => '123 Tilak Road',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'pincode' => '411030',
            'phone' => '9876501234',
            'email' => 'info@sankalp.test',
            'contact_person' => 'Dr. Vikram Joshi',
            'website' => 'https://sankalp.test',
            'courses_offered' => 'UPSC CSE, MPSC Rajyaseva',
            'batch_timings' => 'Morning 8-11 AM, Evening 5-8 PM',
            'faculty_details' => 'Ex-IAS mentors and subject experts',
            'demo_class_available' => 1,
            'amenities' => 'AC Classrooms, WiFi, Test Series',
            'registration_fee' => 999,
            'payment_status' => 'paid',
            'status' => 'active',
            'is_featured' => 1,
        ]);

        $listing = Library::where('name', 'Sankalp UPSC Academy')->firstOrFail();
        $response->assertRedirect(route('admin.libraries.show', $listing->id));

        $this->assertEquals('classes', $listing->category);
        $this->assertTrue($listing->demo_class_available);
        $this->assertTrue($listing->is_featured);
        $this->assertEquals(['UPSC CSE', 'MPSC Rajyaseva'], $listing->courses_offered);
        $this->assertEquals(['AC Classrooms', 'WiFi', 'Test Series'], $listing->amenities);
        $this->assertDatabaseHas('users', [
            'email' => 'vikram@sankalp.test',
            'role' => 'manager',
        ]);

        // Verify Dashboard, Listings index, and Listing detail pages render cleanly
        $this->get(route('admin.dashboard'))->assertStatus(200)->assertSee('Category Ecosystem');
        $this->get(route('admin.libraries'))->assertStatus(200)->assertSee('+ Add Listing')->assertSee('Sankalp UPSC Academy');
        $this->get(route('admin.libraries.show', $listing->id))->assertStatus(200)->assertSee('+ Add Course');
    }

    public function test_admin_can_update_listing_category_details_and_manage_courses_rooms_menus(): void
    {
        $this->actingAs($this->admin);

        $manager = User::factory()->create(['role' => 'manager', 'status' => 'active']);
        $classesCat = Category::where('slug', 'classes')->firstOrFail();

        $listing = Library::create([
            'user_id' => $manager->id,
            'category_id' => $classesCat->id,
            'category' => 'classes',
            'name' => 'Apex Academy',
            'slug' => 'apex-academy-test',
            'address' => 'FC Road',
            'city' => 'Pune',
            'status' => 'active',
            'payment_status' => 'paid',
        ]);

        // 1. Add, Update, Delete Course
        $this->post(route('admin.libraries.courses.store', $listing->id), [
            'title' => 'Foundation Batch',
            'code' => 'FND-01',
            'fee' => 15000,
            'discounted_fee' => 12000,
            'duration_months' => 6,
            'batch_timing' => '09:00 AM - 12:00 PM',
            'instructor_name' => 'Prof. Kulkarni',
            'status' => 'open',
            'is_active' => 1,
        ])->assertRedirect();

        $course = Course::where('library_id', $listing->id)->firstOrFail();
        $this->assertEquals('Foundation Batch', $course->title);

        $this->put(route('admin.libraries.courses.update', [$listing->id, $course->id]), [
            'title' => 'Foundation Batch Pro',
            'fee' => 16000,
            'duration_months' => 8,
            'status' => 'ongoing',
            'is_active' => 1,
        ])->assertRedirect();
        $this->assertEquals('Foundation Batch Pro', $course->fresh()->title);

        $this->delete(route('admin.libraries.courses.destroy', [$listing->id, $course->id]))->assertRedirect();
        $this->assertDatabaseMissing('courses', ['id' => $course->id]);

        // 2. Switch listing to Hostel & manage Hostel Rooms
        $this->put(route('admin.libraries.update', $listing->id), [
            'category' => 'hostel',
            'name' => 'Apex Student Hostel',
            'address' => 'FC Road',
            'hostel_type' => 'boys',
            'monthly_rent_starting' => 5500,
            'security_deposit' => 4000,
            'curfew_time' => '10:30 PM',
            'food_included' => 1,
            'room_types' => 'Single, 2-Sharing',
        ])->assertRedirect();

        $listing->refresh();
        $this->assertEquals('hostel', $listing->category);
        $this->assertEquals('boys', $listing->hostel_type);
        $this->assertTrue($listing->food_included);

        $this->post(route('admin.libraries.rooms.store', $listing->id), [
            'room_number' => 'B-202',
            'room_type' => '2_sharing',
            'total_beds' => 2,
            'available_beds' => 2,
            'rent_per_bed' => 6000,
            'is_ac' => 1,
            'has_attached_bathroom' => 1,
            'status' => 'available',
        ])->assertRedirect();

        $room = HostelRoom::where('library_id', $listing->id)->firstOrFail();
        $this->assertEquals('B-202', $room->room_number);
        $this->assertTrue($room->is_ac);

        // 3. Add, Edit, Delete Mess Menu
        $this->post(route('admin.libraries.menus.store', $listing->id), [
            'plan_name' => 'Full Tiffin Pass',
            'meal_type' => 'lunch_and_dinner',
            'diet_category' => 'pure_veg',
            'price_per_month' => 2600,
            'price_per_meal' => 75,
            'menu_items' => 'Chapati, Rice, Dal, 2 Sabzi',
            'delivery_available' => 1,
            'is_active' => 1,
        ])->assertRedirect();

        $menu = MessMenu::where('library_id', $listing->id)->firstOrFail();
        $this->assertEquals('Full Tiffin Pass', $menu->plan_name);
        $this->assertEquals(['Chapati', 'Rice', 'Dal', '2 Sabzi'], $menu->menu_items);
    }

    public function test_manager_can_register_with_category_and_details_via_api(): void
    {
        $response = $this->postJson('/api/manager/auth/register', [
            'name' => 'Rohan Patil',
            'email' => 'rohan.hostel@ezpoint.test',
            'phone' => '9812345678',
            'password' => 'password123',
            'category' => 'hostel',
            'library_name' => 'Patil Executive PG',
            'address' => 'Kothrud Depot',
            'city' => 'Pune',
            'hostel_type' => 'boys',
            'monthly_rent_starting' => 4800,
            'curfew_time' => '11:00 PM',
            'food_included' => true,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('library.category', 'hostel')
            ->assertJsonPath('library.hostel_type', 'boys');

        $this->assertDatabaseHas('libraries', [
            'name' => 'Patil Executive PG',
            'category' => 'hostel',
            'hostel_type' => 'boys',
        ]);
    }

    public function test_admin_can_manage_categories_via_api(): void
    {
        $token = $this->admin->createToken('admin-test')->plainTextToken;

        $createRes = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/admin/categories', [
                'name' => 'Tiffin Express',
                'badge_text' => 'Fast Food',
                'color' => '#EF4444',
            ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('category.slug', 'tiffin-express');

        $id = $createRes->json('category.id');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->putJson("/api/admin/categories/{$id}", [
                'name' => 'Tiffin Delivery',
            ])
            ->assertStatus(200)
            ->assertJsonPath('category.name', 'Tiffin Delivery');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->deleteJson("/api/admin/categories/{$id}")
            ->assertStatus(200)
            ->assertJsonPath('success', true);
    }
}

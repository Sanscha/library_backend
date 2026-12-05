<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Course;
use App\Models\Library;
use App\Models\MessMenu;
use App\Models\Plan;
use App\Models\Seat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VendorCategoryDetailsAndBannersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Category::seedDefaults();
    }

    public function test_non_library_vendor_registers_without_payment_and_edits_category_details_and_multiple_images(): void
    {
        // 1. Register Mess Vendor
        $regRes = $this->postJson('/api/manager/auth/register', [
            'name' => 'Mahesh Kulkarni',
            'email' => 'mahesh.mess@ezpoint.test',
            'phone' => '9876511223',
            'password' => 'secret123',
            'category' => 'mess',
            'library_name' => 'Swadisht Student Mess',
            'address' => 'Near Fergusson College Gate',
            'city' => 'Pune',
        ]);

        $regRes->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('category', 'mess')
            ->assertJsonPath('requires_payment', false)
            ->assertJsonPath('supports_seat_booking', false)
            ->assertJsonPath('display_type', 'banner')
            ->assertJsonPath('library.payment_status', 'waived')
            ->assertJsonPath('library.status', 'active')
            ->assertJsonPath('payment', null);

        // Verify email so vendor can log in
        $vendor = User::where('email', 'mahesh.mess@ezpoint.test')->firstOrFail();
        $vendor->email_verified_at = now();
        $vendor->save();

        // 2. Vendor Logs In
        $loginRes = $this->postJson('/api/manager/auth/login', [
            'login' => 'mahesh.mess@ezpoint.test',
            'password' => 'secret123',
        ]);

        $loginRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('category', 'mess')
            ->assertJsonPath('requires_payment', false)
            ->assertJsonPath('supports_seat_booking', false)
            ->assertJsonPath('display_type', 'banner')
            ->assertJsonStructure(['token', 'capabilities' => ['editable_sections', 'details_endpoint', 'photos_endpoint']]);

        $token = $loginRes->json('token');

        // 3. Vendor enters/edits Mess Category Details + uploads banner & multiple images in one call
        $bannerImg = UploadedFile::fake()->create('mess_banner.jpg', 120, 'image/jpeg');
        $dishImg1 = UploadedFile::fake()->create('thali1.jpg', 120, 'image/jpeg');
        $dishImg2 = UploadedFile::fake()->create('dining_hall.jpg', 120, 'image/jpeg');

        $updateRes = $this->withHeader('Authorization', "Bearer {$token}")
            ->post('/api/manager/category-details', [
                'mess_type' => 'pure_veg',
                'monthly_mess_rate' => 2600,
                'daily_diet_rate' => 85,
                'delivery_available' => '1',
                'meal_offerings' => 'Lunch, Dinner, Tiffin Box',
                'contact_person' => 'Mahesh Kulkarni',
                'website' => 'https://swadisht.ezpoint.in',
                'description' => 'Fresh home-cooked Maharashtrian thalis.',
                'banner_image' => $bannerImg,
                'images' => [$dishImg1, $dishImg2],
            ], ['Accept' => 'application/json']);

        $updateRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('category', 'mess')
            ->assertJsonPath('library.mess_type', 'pure_veg')
            ->assertJsonPath('library.delivery_available', true)
            ->assertJsonPath('photos.total_gallery_count', 2);

        // 4. Vendor adds a third image via /api/manager/category-details/photos
        $dishImg3 = UploadedFile::fake()->create('sunday_sweet.jpg', 120, 'image/jpeg');
        $photoRes = $this->withHeader('Authorization', "Bearer {$token}")
            ->post('/api/manager/category-details/photos', [
                'gallery_photos' => [$dishImg3],
            ], ['Accept' => 'application/json']);

        $photoRes->assertStatus(200)
            ->assertJsonPath('photos.total_gallery_count', 3);

        // 5. Vendor adds Mess Menu item
        $menuRes = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/manager/library/mess-menus', [
                'plan_name' => 'Unlimited Veg Thali',
                'meal_type' => 'lunch_and_dinner',
                'diet_category' => 'pure_veg',
                'price_per_month' => 2600,
                'price_per_meal' => 85,
                'menu_items' => ['Chapati', 'Rice', 'Dal', '2 Sabzi', 'Salad'],
                'delivery_available' => true,
            ]);
        $menuRes->assertStatus(201);

        // 6. Vendor fetches GET /api/manager/category-details
        $getDetailsRes = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/manager/category-details');

        $getDetailsRes->assertStatus(200)
            ->assertJsonPath('category', 'mess')
            ->assertJsonPath('photos.total_gallery_count', 3)
            ->assertJsonCount(1, 'mess_menus');
    }

    public function test_banners_endpoint_returns_non_library_listings_and_inner_info_when_clicked(): void
    {
        $mgr = User::factory()->create(['role' => 'manager', 'status' => 'active']);
        $libCat = Category::where('slug', 'library')->firstOrFail();
        $classesCat = Category::where('slug', 'classes')->firstOrFail();
        $messCat = Category::where('slug', 'mess')->firstOrFail();

        Library::create([
            'user_id' => $mgr->id,
            'category_id' => $libCat->id,
            'category' => 'library',
            'name' => 'Focus Study Library',
            'slug' => 'focus-study-library',
            'address' => 'JM Road',
            'city' => 'Pune',
            'status' => 'active',
            'payment_status' => 'paid',
        ]);

        $classes = Library::create([
            'user_id' => $mgr->id,
            'category_id' => $classesCat->id,
            'category' => 'classes',
            'name' => 'Toppers IAS Academy',
            'slug' => 'toppers-ias-academy',
            'address' => 'FC Road',
            'city' => 'Pune',
            'demo_class_available' => true,
            'faculty_details' => 'Ex-IAS officers',
            'gallery' => ['https://example.com/class1.jpg', 'https://example.com/class2.jpg'],
            'is_featured' => true,
            'status' => 'active',
            'payment_status' => 'waived',
        ]);

        Course::create([
            'library_id' => $classes->id,
            'title' => 'GS Foundation 2027',
            'fee' => 45000,
            'status' => 'open',
            'is_active' => true,
        ]);

        $mess = Library::create([
            'user_id' => $mgr->id,
            'category_id' => $messCat->id,
            'category' => 'mess',
            'name' => 'Annapurna Dining',
            'slug' => 'annapurna-dining',
            'address' => 'Sadashiv Peth',
            'city' => 'Pune',
            'mess_type' => 'pure_veg',
            'monthly_mess_rate' => 2700,
            'status' => 'active',
            'payment_status' => 'waived',
        ]);

        MessMenu::create([
            'library_id' => $mess->id,
            'plan_name' => 'Monthly Veg Pass',
            'price_per_month' => 2700,
            'is_active' => true,
        ]);

        // 1. Check /api/categories capability flags
        $catRes = $this->getJson('/api/categories');
        $catRes->assertStatus(200);
        $categories = collect($catRes->json('categories'))->keyBy('slug');
        $this->assertTrue($categories['library']['supports_seat_booking']);
        $this->assertEquals('seat_booking', $categories['library']['display_type']);
        $this->assertFalse($categories['classes']['supports_seat_booking']);
        $this->assertEquals('banner', $categories['classes']['display_type']);

        // 2. Fetch /api/user/banners -> should exclude library by default and return classes + mess as banners
        $bannersRes = $this->getJson('/api/user/banners');
        $bannersRes->assertStatus(200)
            ->assertJsonPath('success', true);

        $bannerNames = collect($bannersRes->json('banners'))->pluck('title')->toArray();
        $this->assertContains('Toppers IAS Academy', $bannerNames);
        $this->assertContains('Annapurna Dining', $bannerNames);
        $this->assertNotContains('Focus Study Library', $bannerNames);

        // 3. Click banner -> GET /api/user/banners/{id} returns full inner_details with NO seat-booking plans seeded
        $innerRes = $this->getJson("/api/user/banners/{$classes->id}");
        $innerRes->assertStatus(200)
            ->assertJsonPath('supports_seat_booking', false)
            ->assertJsonPath('requires_payment', false)
            ->assertJsonPath('display_type', 'banner')
            ->assertJsonPath('inner_details.faculty_details', 'Ex-IAS officers')
            ->assertJsonCount(1, 'courses')
            ->assertJsonCount(0, 'plans')
            ->assertJsonCount(0, 'available_seats');
    }

    public function test_paying_and_seat_booking_are_blocked_for_non_library_categories(): void
    {
        $student = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $token = $student->createToken('student-test')->plainTextToken;

        $mgr = User::factory()->create(['role' => 'manager', 'status' => 'active']);
        $messCat = Category::where('slug', 'mess')->firstOrFail();

        $mess = Library::create([
            'user_id' => $mgr->id,
            'category_id' => $messCat->id,
            'category' => 'mess',
            'name' => 'Gokul Mess',
            'slug' => 'gokul-mess',
            'address' => 'Kothrud',
            'status' => 'active',
            'payment_status' => 'waived',
        ]);

        $seat = Seat::create([
            'library_id' => $mess->id,
            'seat_number' => 'M-01',
            'status' => 'available',
        ]);

        $plan = Plan::create([
            'library_id' => $mess->id,
            'name' => 'Fake Plan',
            'price' => 500,
            'duration_days' => 30,
            'shift' => 'all',
            'is_active' => true,
        ]);

        // 1. Booking a seat on Mess fails with 422
        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/bookings', [
                'seat_id' => $seat->id,
                'shift' => 'morning',
                'booking_date' => date('Y-m-d'),
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        // 2. Subscribing to a plan on Mess fails with 422
        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/plans/subscribe', [
                'plan_id' => $plan->id,
                'library_id' => $mess->id,
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        // 3. Payment intent for Mess fails with 422
        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/payments/intent', [
                'amount' => 500,
                'type' => 'seat_booking',
                'library_id' => $mess->id,
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_student_profile_endpoints(): void
    {
        $student = User::factory()->create([
            'name' => 'Aarav Deshmukh',
            'role' => 'member',
            'status' => 'active',
        ]);
        $studentToken = $student->createToken('student-profile')->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$studentToken}")
            ->getJson('/api/user/profile')
            ->assertStatus(200)
            ->assertJsonPath('user.name', 'Aarav Deshmukh');

        $avatarFile = UploadedFile::fake()->create('student_avatar.jpg', 80, 'image/jpeg');
        $this->withHeader('Authorization', "Bearer {$studentToken}")
            ->post('/api/user/profile', [
                'name' => 'Aarav D.',
                'avatar_file' => $avatarFile,
            ], ['Accept' => 'application/json'])
            ->assertStatus(200)
            ->assertJsonPath('user.name', 'Aarav D.');
    }

    public function test_category_owner_profile_endpoints(): void
    {
        $classesOwner = User::factory()->create([
            'name' => 'Prof. Sneha Joshi',
            'role' => 'manager',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $classesCat = Category::where('slug', 'classes')->firstOrFail();

        $classes = Library::create([
            'user_id' => $classesOwner->id,
            'category_id' => $classesCat->id,
            'category' => 'classes',
            'name' => 'Vidya Coaching Hub',
            'slug' => 'vidya-coaching-hub',
            'address' => 'Karve Road, Pune',
            'status' => 'active',
            'payment_status' => 'waived',
        ]);

        Course::create([
            'library_id' => $classes->id,
            'title' => 'MPSC Integrated',
            'fee' => 30000,
            'is_active' => true,
        ]);

        $ownerToken = $classesOwner->createToken('owner-profile')->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$ownerToken}")
            ->getJson('/api/manager/profile')
            ->assertStatus(200)
            ->assertJsonPath('owner.name', 'Prof. Sneha Joshi')
            ->assertJsonPath('category', 'classes')
            ->assertJsonPath('supports_seat_booking', false)
            ->assertJsonPath('display_type', 'banner')
            ->assertJsonPath('business_stats.total_courses', 1);

        $ownerAvatar = UploadedFile::fake()->create('owner_avatar.jpg', 80, 'image/jpeg');
        $this->withHeader('Authorization', "Bearer {$ownerToken}")
            ->post('/api/manager/profile', [
                'name' => 'Dr. Sneha Joshi',
                'avatar_file' => $ownerAvatar,
            ], ['Accept' => 'application/json'])
            ->assertStatus(200)
            ->assertJsonPath('owner.name', 'Dr. Sneha Joshi');

        $this->withHeader('Authorization', "Bearer {$ownerToken}")
            ->getJson('/api/manager/library/profile')
            ->assertStatus(200)
            ->assertJsonPath('category', 'classes')
            ->assertJsonPath('supports_seat_booking', false)
            ->assertJsonCount(0, 'plans')
            ->assertJsonCount(1, 'courses');
    }
}

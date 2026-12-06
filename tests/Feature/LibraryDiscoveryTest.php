<?php

namespace Tests\Feature;

use App\Models\Library;
use App\Models\Plan;
use App\Models\Seat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class LibraryDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    protected function createLibrary(User $manager, array $overrides = []): Library
    {
        $unique = Str::random(6);

        return Library::create(array_merge([
            'user_id' => $manager->id,
            'name' => 'EZPoint Elite Study '.$unique,
            'slug' => 'ezpoint-elite-study-'.$unique,
            'address' => '404 Knowledge Park',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'pincode' => '411001',
            'phone' => '9876543210',
            'email' => "ezpoint{$unique}@test.com",
            'total_seats' => 30,
            'registration_fee' => 499.00,
            'payment_status' => 'paid',
            'status' => 'active',
        ], $overrides));
    }

    public function test_can_list_libraries_with_rich_details_and_media(): void
    {
        $manager = User::create([
            'name' => 'Manager One',
            'email' => 'manager1@test.com',
            'phone' => '9111111111',
            'role' => 'manager',
            'status' => 'active',
            'password' => bcrypt('password'),
        ]);

        $lib = $this->createLibrary($manager);

        Plan::create([
            'library_id' => $lib->id,
            'name' => 'Monthly Pass',
            'price' => 799.00,
            'duration_days' => 30,
            'shift' => 'all',
            'is_active' => true,
        ]);

        Seat::create([
            'library_id' => $lib->id,
            'seat_number' => 'S-01',
            'status' => 'available',
        ]);

        $response = $this->getJson('/api/user/libraries');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    '*' => [
                        'id',
                        'name',
                        'image',
                        'gallery',
                        'amenities',
                        'starting_price',
                        'rating',
                        'reviews_count',
                        'available_seats_count',
                        'total_seats',
                    ],
                ],
                'pagination',
            ]);

        $first = $response->json('data.0');
        $this->assertEquals(799.00, $first['starting_price']);
        $this->assertNotEmpty($first['gallery']);
        $this->assertNotEmpty($first['amenities']);
        $this->assertGreaterThan(0, $first['rating']);
    }

    public function test_can_view_specific_library_details_with_plans_and_rules(): void
    {
        $manager = User::create([
            'name' => 'Manager Two',
            'email' => 'manager2@test.com',
            'phone' => '9222222222',
            'role' => 'manager',
            'status' => 'active',
            'password' => bcrypt('password'),
        ]);

        $lib = $this->createLibrary($manager);

        Seat::create([
            'library_id' => $lib->id,
            'seat_number' => 'A-01',
            'status' => 'available',
        ]);

        $response = $this->getJson("/api/libraries/{$lib->id}");

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('library.id', $lib->id)
            ->assertJsonStructure([
                'success',
                'library',
                'photos' => ['cover', 'gallery'],
                'operating_hours',
                'facilities',
                'plans',
                'rules',
                'summary',
                'available_seats',
                'all_seats',
            ]);

        $this->assertNotEmpty($response->json('plans'));
        $this->assertNotEmpty($response->json('rules'));
        $this->assertNotEmpty($response->json('photos.gallery'));
    }

    public function test_user_can_search_listings_by_city_and_pincode(): void
    {
        $vendor = User::factory()->create(['role' => 'manager', 'status' => 'active']);

        $puneLib = $this->createLibrary($vendor, [
            'name' => 'Alpha Study Hub',
            'city' => 'Pune',
            'pincode' => '411038',
            'category' => 'library',
        ]);

        $nashikHostel = $this->createLibrary($vendor, [
            'name' => 'Beta Student Stay',
            'city' => 'Nashik',
            'pincode' => '422005',
            'category' => 'hostel',
        ]);

        // Search by pincode via /api/user/libraries
        $resPincode = $this->getJson('/api/user/libraries?search=411038');
        $resPincode->assertStatus(200);
        $idsPincode = collect($resPincode->json('data'))->pluck('id')->all();
        $this->assertContains($puneLib->id, $idsPincode);
        $this->assertNotContains($nashikHostel->id, $idsPincode);
        $this->assertSame('411038', $resPincode->json('data.0.pincode'));

        // Search by city via /api/user/libraries
        $resCity = $this->getJson('/api/user/libraries?search=Nashik');
        $resCity->assertStatus(200);
        $idsCity = collect($resCity->json('data'))->pluck('id')->all();
        $this->assertContains($nashikHostel->id, $idsCity);
        $this->assertNotContains($puneLib->id, $idsCity);

        // Search banners by pincode via /api/user/banners
        $resBannerPin = $this->getJson('/api/user/banners?search=422005');
        $resBannerPin->assertStatus(200);
        $bannerIds = collect($resBannerPin->json('data'))->pluck('id')->all();
        $this->assertContains($nashikHostel->id, $bannerIds);
        $this->assertSame('422005', $resBannerPin->json('data.0.pincode'));
    }

    public function test_seat_availability_is_date_aware_for_booked_dates(): void
    {
        $vendor = User::factory()->create(['role' => 'manager', 'status' => 'active']);
        $student = User::factory()->create(['role' => 'user', 'status' => 'active']);
        $lib = $this->createLibrary($vendor, ['category' => 'library']);

        $seat = Seat::create([
            'library_id' => $lib->id,
            'seat_number' => 'D-01',
            'status' => 'available',
        ]);

        $today = date('Y-m-d');
        $tomorrow = date('Y-m-d', strtotime('+1 day'));

        // Book the seat ONLY for tomorrow morning
        $this->actingAs($student, 'sanctum')->postJson('/api/bookings', [
            'seat_id' => $seat->id,
            'shift' => 'morning',
            'booking_date' => $tomorrow,
        ])->assertStatus(201);

        // On today, D-01 should still be available
        $todayRes = $this->getJson("/api/user/libraries/{$lib->id}?date={$today}&shift=morning");
        $todayRes->assertStatus(200)
            ->assertJsonPath('summary.selected_date', $today)
            ->assertJsonPath('all_seats.0.status', 'available');

        // On tomorrow morning, D-01 should be occupied
        $tomorrowMorning = $this->getJson("/api/user/libraries/{$lib->id}?date={$tomorrow}&shift=morning");
        $tomorrowMorning->assertStatus(200)
            ->assertJsonPath('summary.selected_date', $tomorrow)
            ->assertJsonPath('all_seats.0.status', 'occupied');

        // On tomorrow evening, D-01 should still be available
        $tomorrowEvening = $this->getJson("/api/user/libraries/{$lib->id}?date={$tomorrow}&shift=evening");
        $tomorrowEvening->assertStatus(200)
            ->assertJsonPath('all_seats.0.status', 'available');
    }
}

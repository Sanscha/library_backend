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
}

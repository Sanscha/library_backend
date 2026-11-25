<?php

namespace Tests\Feature;

use App\Models\Library;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PayoutAndCashfreeTest extends TestCase
{
    use RefreshDatabase;

    protected function createLibrary(User $manager, array $overrides = []): Library
    {
        $unique = Str::random(6);

        return Library::create(array_merge([
            'user_id' => $manager->id,
            'name' => 'Apex Study Lounge '.$unique,
            'slug' => 'apex-study-lounge-'.$unique,
            'address' => '123 University Road',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'pincode' => '411007',
            'phone' => '9876543210',
            'email' => "apex{$unique}@library.com",
            'total_seats' => 50,
            'registration_fee' => 999.00,
            'payout_method' => 'upi',
            'payment_status' => 'paid',
            'status' => 'active',
        ], $overrides));
    }

    public function test_manager_can_get_and_update_payout_settings_with_upi(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $library = $this->createLibrary($manager, [
            'payout_method' => 'upi',
            'payout_upi_id' => null,
        ]);

        $token = $manager->createToken('manager_token')->plainTextToken;

        // 1. Get payout settings initially
        $getResponse = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/manager/payout-settings');

        $getResponse->assertStatus(200)
            ->assertJson([
                'success' => true,
                'payout_settings' => [
                    'payout_method' => 'upi',
                    'is_configured' => false,
                ],
            ]);

        // 2. Update payout settings with UPI
        $updateResponse = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/manager/payout-settings', [
                'payout_method' => 'upi',
                'payout_upi_id' => 'libraryowner@okhdfcbank',
            ]);

        $updateResponse->assertStatus(200)
            ->assertJson([
                'success' => true,
                'is_configured' => true,
            ]);

        $this->assertDatabaseHas('libraries', [
            'id' => $library->id,
            'payout_method' => 'upi',
            'payout_upi_id' => 'libraryowner@okhdfcbank',
        ]);
    }

    public function test_manager_can_update_payout_settings_with_bank_transfer(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $library = $this->createLibrary($manager);

        $token = $manager->createToken('manager_token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->putJson('/api/manager/payout-settings', [
                'payout_method' => 'bank_transfer',
                'bank_account_number' => '123456789012',
                'bank_ifsc' => 'HDFC0001234',
                'bank_account_holder_name' => 'Apex Study Lounge LLP',
                'bank_name' => 'HDFC Bank',
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'is_configured' => true,
            ]);

        $this->assertDatabaseHas('libraries', [
            'id' => $library->id,
            'payout_method' => 'bank_transfer',
            'bank_account_number' => '123456789012',
            'bank_ifsc' => 'HDFC0001234',
            'bank_account_holder_name' => 'Apex Study Lounge LLP',
        ]);
    }

    public function test_subscribing_to_pass_automatically_transfers_payout_to_library_owner(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'name' => 'Ramesh Manager']);
        $library = $this->createLibrary($manager, [
            'payout_method' => 'upi',
            'payout_upi_id' => 'ramesh@paytm',
            'platform_commission_percent' => 5.00,
        ]);

        $plan = Plan::create([
            'library_id' => $library->id,
            'name' => 'Monthly Standard Pass',
            'price' => 1000.00,
            'duration_days' => 30,
            'shift' => 'full_day',
            'is_active' => true,
        ]);

        $student = User::factory()->create(['role' => 'member']);
        $token = $student->createToken('student_token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/plans/subscribe', [
                'plan_id' => $plan->id,
                'library_id' => $library->id,
                'payment_method' => 'online_cashfree',
            ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'subscription' => [
                    'plan_id' => $plan->id,
                    'library_id' => $library->id,
                ],
            ])
            ->assertJsonStructure([
                'payout' => [
                    'id',
                    'amount',
                    'destination',
                    'status',
                    'cashfree_transfer_id',
                ],
            ]);

        // Verify Payout record in database: 1000 total - 5% fee (50) = 950 transferred
        $this->assertDatabaseHas('payouts', [
            'library_id' => $library->id,
            'user_id' => $manager->id,
            'amount' => 950.00,
            'platform_fee' => 50.00,
            'destination' => 'ramesh@paytm',
            'transfer_mode' => 'upi',
            'status' => 'transferred',
        ]);
    }

    public function test_student_can_create_cashfree_payment_intent(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $library = $this->createLibrary($manager);

        $plan = Plan::create([
            'library_id' => $library->id,
            'name' => 'Quarterly Pass',
            'price' => 2500.00,
            'duration_days' => 90,
            'is_active' => true,
        ]);

        $student = User::factory()->create(['role' => 'member']);
        $token = $student->createToken('student_token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/payments/intent', [
                'amount' => 2500.00,
                'type' => 'membership_plan',
                'plan_id' => $plan->id,
                'payment_method' => 'online_cashfree',
            ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'payment' => [
                    'amount' => '2500.00',
                    'payment_method' => 'online_cashfree',
                    'status' => 'pending',
                ],
            ])
            ->assertJsonStructure([
                'cashfree' => [
                    'order_id',
                    'payment_session_id',
                    'order_status',
                ],
            ]);
    }

    public function test_cashfree_verification_triggers_owner_transfer(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $library = $this->createLibrary($manager, [
            'payout_method' => 'upi',
            'payout_upi_id' => 'manager_upi@icici',
            'platform_commission_percent' => 0.00,
        ]);

        $student = User::factory()->create(['role' => 'member']);
        $token = $student->createToken('student_token')->plainTextToken;

        $payment = Payment::create([
            'user_id' => $student->id,
            'library_id' => $library->id,
            'amount' => 1200.00,
            'currency' => 'INR',
            'type' => 'membership_plan',
            'payment_method' => 'online_cashfree',
            'transaction_id' => 'TXN-CF-TEST1234',
            'cashfree_order_id' => 'ORD-CF-TEST1234',
            'status' => 'pending',
        ]);

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/payments/cashfree/verify', [
                'order_id' => 'ORD-CF-TEST1234',
                'payment_id' => 'cf_pay_998877',
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'payment' => [
                    'status' => 'completed',
                ],
                'payout' => [
                    'amount' => 1200.00,
                    'destination' => 'manager_upi@icici',
                    'status' => 'transferred',
                ],
            ]);

        $this->assertDatabaseHas('payouts', [
            'payment_id' => $payment->id,
            'library_id' => $library->id,
            'amount' => 1200.00,
            'destination' => 'manager_upi@icici',
        ]);
    }

    public function test_manager_can_view_payout_history(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $library = $this->createLibrary($manager);
        $student = User::factory()->create(['role' => 'member']);

        $payment = Payment::create([
            'user_id' => $student->id,
            'library_id' => $library->id,
            'amount' => 1500.00,
            'currency' => 'INR',
            'type' => 'membership_plan',
            'payment_method' => 'online_cashfree',
            'transaction_id' => 'TXN-PAYOUT-TEST',
            'status' => 'completed',
        ]);

        Payout::create([
            'payment_id' => $payment->id,
            'library_id' => $library->id,
            'user_id' => $manager->id,
            'amount' => 1500.00,
            'platform_fee' => 0.00,
            'currency' => 'INR',
            'transfer_mode' => 'upi',
            'destination' => 'owner@okhdfcbank',
            'cashfree_transfer_id' => 'CF-TRF-001',
            'status' => 'transferred',
            'transferred_at' => now(),
        ]);

        $token = $manager->createToken('manager_token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/manager/payouts');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'summary' => [
                    'total_transferred' => 1500.0,
                    'count' => 1,
                ],
            ]);
    }
}

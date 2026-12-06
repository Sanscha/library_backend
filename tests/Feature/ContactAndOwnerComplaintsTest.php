<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\ContactMessage;
use App\Models\Library;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ContactAndOwnerComplaintsTest extends TestCase
{
    use RefreshDatabase;

    public function test_contact_us_submission_is_stored_and_manageable_by_admin(): void
    {
        $student = User::factory()->create(['role' => 'user', 'status' => 'active']);
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);

        $res = $this->actingAs($student, 'sanctum')->postJson('/api/contact-us', [
            'name' => 'Aarav Sharma',
            'email' => 'aarav@example.com',
            'category' => 'Student & App User Support',
            'library_name' => 'Central Study Library',
            'message' => 'Need help checking pass validity.',
            'is_urgent' => true,
        ]);

        $res->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('contact.status', 'new');

        $contact = ContactMessage::first();
        $this->assertNotNull($contact);
        $this->assertSame($student->id, $contact->user_id);
        $this->assertTrue($contact->is_urgent);

        // Admin views contact inquiries page
        $adminPage = $this->actingAs($admin)->get('/admin/contacts');
        $adminPage->assertStatus(200)
            ->assertSee('Aarav Sharma')
            ->assertSee('Central Study Library');

        // Admin updates status & note
        $updateRes = $this->actingAs($admin)->post("/admin/contacts/{$contact->id}/update", [
            'status' => 'resolved',
            'admin_note' => 'Assisted via support ticket.',
        ]);

        $updateRes->assertRedirect();
        $contact->refresh();
        $this->assertSame('resolved', $contact->status);
        $this->assertSame('Assisted via support ticket.', $contact->admin_note);
    }

    public function test_complaints_are_scoped_strictly_to_each_library_owner(): void
    {
        $student = User::factory()->create(['role' => 'user', 'status' => 'active']);
        $ownerA = User::factory()->create(['role' => 'manager', 'status' => 'active']);
        $ownerB = User::factory()->create(['role' => 'manager', 'status' => 'active']);

        $libA = Library::create([
            'user_id' => $ownerA->id,
            'name' => 'Alpha Study Hall',
            'slug' => 'alpha-study-'.Str::random(5),
            'address' => '10 Main St',
            'city' => 'Pune',
            'pincode' => '411001',
            'phone' => '9876500001',
            'email' => 'alpha@test.com',
            'total_seats' => 20,
            'status' => 'active',
            'payment_status' => 'paid',
        ]);

        $libB = Library::create([
            'user_id' => $ownerB->id,
            'name' => 'Beta Reading Room',
            'slug' => 'beta-reading-'.Str::random(5),
            'address' => '20 Hill Rd',
            'city' => 'Nashik',
            'pincode' => '422001',
            'phone' => '9876500002',
            'email' => 'beta@test.com',
            'total_seats' => 20,
            'status' => 'active',
            'payment_status' => 'paid',
        ]);

        $createRes = $this->actingAs($student, 'sanctum')->postJson('/api/complaints', [
            'library_id' => $libA->id,
            'category' => 'ac_cooler',
            'subject' => 'AC temperature warm in Hall B',
            'description' => 'Cooling is slow since morning shift.',
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('complaint.library_id', $libA->id);

        $complaint = Complaint::firstOrFail();

        // Owner A sees the complaint
        $listA = $this->actingAs($ownerA, 'sanctum')->getJson('/api/vendor/complaints');
        $listA->assertStatus(200);
        $this->assertCount(1, $listA->json('data'));
        $this->assertSame($complaint->id, $listA->json('data.0.id'));

        // Owner B does NOT see Owner A's complaint
        $listB = $this->actingAs($ownerB, 'sanctum')->getJson('/api/vendor/complaints');
        $listB->assertStatus(200);
        $this->assertCount(0, $listB->json('data'));

        // Owner B cannot resolve Owner A's complaint
        $forbidden = $this->actingAs($ownerB, 'sanctum')->putJson("/api/vendor/complaints/{$complaint->id}", [
            'status' => 'resolved',
        ]);
        $forbidden->assertStatus(403);

        // Owner A can resolve their own library complaint with a remark
        $resolveA = $this->actingAs($ownerA, 'sanctum')->putJson("/api/vendor/complaints/{$complaint->id}", [
            'status' => 'resolved',
            'admin_remark' => 'Technician serviced AC unit.',
        ]);
        $resolveA->assertStatus(200)
            ->assertJsonPath('complaint.status', 'resolved');

        $this->assertDatabaseHas('notifications', [
            'user_id' => $student->id,
            'title' => "Update from {$libA->name}: resolved",
        ]);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Farm;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FarmMemberApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_farm_owner_can_remove_a_non_owner_member(): void
    {
        $owner = User::factory()->create(['role' => 'farmOwner']);
        $member = User::factory()->create(['role' => 'farmWorker']);
        $farm = Farm::create(['name' => 'Member removal farm']);
        $farm->users()->attach([$owner->id, $member->id]);

        $this->actingAs($owner, 'sanctum')
            ->deleteJson("/api/v1/farms/{$farm->id}/members/{$member->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Farm member account deleted.');

        $this->assertDatabaseMissing('farm_user', [
            'farm_id' => $farm->id,
            'user_id' => $member->id,
        ]);
        $this->assertDatabaseMissing('users', ['id' => $member->id]);
    }

    public function test_farm_manager_cannot_remove_members_and_a_farm_owner_cannot_be_removed(): void
    {
        $owner = User::factory()->create(['role' => 'farmOwner']);
        $manager = User::factory()->create(['role' => 'farmManager']);
        $worker = User::factory()->create(['role' => 'farmWorker']);
        $farm = Farm::create(['name' => 'Protected member farm']);
        $farm->users()->attach([$owner->id, $manager->id, $worker->id]);

        $this->actingAs($manager, 'sanctum')
            ->deleteJson("/api/v1/farms/{$farm->id}/members/{$worker->id}")
            ->assertForbidden();

        $this->actingAs($owner, 'sanctum')
            ->deleteJson("/api/v1/farms/{$farm->id}/members/{$owner->id}")
            ->assertUnprocessable();

        $this->assertDatabaseHas('farm_user', [
            'farm_id' => $farm->id,
            'user_id' => $worker->id,
        ]);
        $this->assertDatabaseHas('farm_user', [
            'farm_id' => $farm->id,
            'user_id' => $owner->id,
        ]);
    }

    public function test_global_crm_admin_permanently_deletes_farm_owners_managers_and_workers(): void
    {
        $admin = User::factory()->create([
            'role' => 'farmWorker',
        ]);
        $admin->forceFill(['is_global_crm_admin' => true])->save();
        $owner = User::factory()->create(['role' => 'farmOwner']);
        $manager = User::factory()->create(['role' => 'farmManager']);
        $worker = User::factory()->create(['role' => 'farmWorker']);
        $farm = Farm::create(['name' => 'Global CRM admin member removal farm']);
        $farm->users()->attach([$owner->id, $manager->id, $worker->id]);
        $otherFarm = Farm::create(['name' => 'Second member farm']);
        $otherFarm->users()->attach($manager->id);
        $payment = Payment::create([
            'farm_id' => $farm->id,
            'user_id' => $owner->id,
            'plan_code' => 'starter',
            'mother_pig_count' => 1,
            'amount' => 100,
            'currency' => 'KES',
            'phone' => '254712345678',
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        foreach ([$owner, $manager, $worker] as $member) {
            $this->actingAs($admin, 'sanctum')
                ->deleteJson("/api/v1/farms/{$farm->id}/members/{$member->id}")
                ->assertOk()
                ->assertJsonPath('message', 'Farm member account deleted.');

            $this->assertDatabaseMissing('users', ['id' => $member->id]);
            $this->assertDatabaseMissing('farm_user', ['user_id' => $member->id]);
        }

        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'user_id' => null]);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/crm/directories/overview')
            ->assertOk()
            ->assertJsonMissing(['name' => $owner->name])
            ->assertJsonMissing(['name' => $manager->name])
            ->assertJsonMissing(['name' => $worker->name]);
    }

    public function test_directory_admin_cannot_delete_another_crm_admin(): void
    {
        $admin = User::factory()->create(['role' => 'farmWorker']);
        $admin->forceFill(['is_global_crm_admin' => true])->save();
        $target = User::factory()->create(['role' => 'farmWorker', 'crm_role' => 'admin']);
        $farm = Farm::create(['name' => 'Protected CRM admin farm']);
        $farm->users()->attach($target->id);

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/v1/farms/{$farm->id}/members/{$target->id}")
            ->assertUnprocessable();

        $this->assertDatabaseHas('users', ['id' => $target->id]);
    }

    public function test_global_crm_admin_can_permanently_delete_an_unassigned_farm_account(): void
    {
        $admin = User::factory()->create(['role' => 'farmWorker']);
        $admin->forceFill(['is_global_crm_admin' => true])->save();
        $target = User::factory()->create(['role' => 'farmManager']);

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/v1/crm/directory/members/{$target->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Farm member account deleted.');

        $this->assertDatabaseMissing('users', ['id' => $target->id]);
        $this->assertDatabaseHas('crm_audit_logs', [
            'farm_id' => null,
            'user_id' => $admin->id,
            'action' => 'Permanently deleted unassigned farm member account',
        ]);
    }
}

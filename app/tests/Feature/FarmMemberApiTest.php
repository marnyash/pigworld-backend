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
            ->assertJsonPath('message', 'Farm member removed. Their account was deleted if it was not linked to another farm.');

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

    public function test_global_crm_admin_removes_members_and_preserves_accounts_linked_to_other_farms(): void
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

        foreach ([$manager, $worker] as $member) {
            $this->actingAs($admin, 'sanctum')
                ->deleteJson("/api/v1/farms/{$farm->id}/members/{$member->id}")
                ->assertOk()
                ->assertJsonPath('message', 'Farm member removed. Their account was deleted if it was not linked to another farm.');

            $this->assertDatabaseMissing('farm_user', [
                'farm_id' => $farm->id,
                'user_id' => $member->id,
            ]);
        }

        $this->assertDatabaseHas('users', ['id' => $owner->id]);
        $this->assertDatabaseHas('users', ['id' => $manager->id]);
        $this->assertDatabaseHas('farm_user', [
            'farm_id' => $otherFarm->id,
            'user_id' => $manager->id,
        ]);
        $this->assertDatabaseMissing('users', ['id' => $worker->id]);
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'user_id' => $owner->id]);

        $directory = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/crm/directories/overview')
            ->assertOk()
            ->json('data');
        $this->assertSame(
            [(string) $farm->id, (string) $otherFarm->id],
            array_column($directory['relationships'], 'farm_id'),
        );
        $this->assertSame([(string) $manager->id], array_column($directory['farm_managers'], 'id'));
        $this->assertSame([(string) $admin->id], array_column($directory['farm_workers'], 'id'));
    }

    public function test_deleting_a_farm_owner_deletes_all_owned_farms_and_their_records(): void
    {
        $admin = User::factory()->create(['role' => 'farmWorker']);
        $admin->forceFill(['is_global_crm_admin' => true])->save();
        $owner = User::factory()->create(['role' => 'farmOwner']);
        $manager = User::factory()->create(['role' => 'farmManager']);
        $worker = User::factory()->create(['role' => 'farmWorker']);
        $firstFarm = Farm::create(['name' => 'Owner cascade farm one']);
        $secondFarm = Farm::create(['name' => 'Owner cascade farm two']);
        $otherFarm = Farm::create(['name' => 'Unrelated shared-member farm']);
        $firstFarm->users()->attach([$owner->id, $manager->id, $worker->id]);
        $secondFarm->users()->attach([$owner->id, $worker->id]);
        $otherFarm->users()->attach($manager->id);
        $payment = Payment::create([
            'farm_id' => $firstFarm->id,
            'user_id' => $owner->id,
            'plan_code' => 'starter',
            'mother_pig_count' => 1,
            'amount' => 100,
            'currency' => 'KES',
            'phone' => '254712345678',
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/v1/farms/{$firstFarm->id}/members/{$owner->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Farm owner and all owned farms deleted.');

        $this->assertDatabaseMissing('users', ['id' => $owner->id]);
        $this->assertDatabaseMissing('users', ['id' => $worker->id]);
        $this->assertDatabaseHas('users', ['id' => $manager->id]);
        $this->assertDatabaseMissing('farms', ['id' => $firstFarm->id]);
        $this->assertDatabaseMissing('farms', ['id' => $secondFarm->id]);
        $this->assertDatabaseHas('farms', ['id' => $otherFarm->id]);
        $this->assertDatabaseMissing('payments', ['id' => $payment->id]);
        $this->assertDatabaseHas('farm_user', [
            'farm_id' => $otherFarm->id,
            'user_id' => $manager->id,
        ]);
        $this->assertDatabaseHas('crm_audit_logs', [
            'farm_id' => null,
            'user_id' => $admin->id,
            'action' => 'Permanently deleted farm and farm records',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/crm/directories/overview')
            ->assertOk()
            ->assertJsonMissing(['name' => $owner->name])
            ->assertJsonMissing(['name' => $worker->name]);

        $directory = $this->getJson('/api/v1/crm/directories/overview')->assertOk();
        $directory->assertJsonPath('data.relationships.0.farm_name', $otherFarm->name);
        $directory->assertJsonMissing(['farm_name' => $firstFarm->name]);
        $directory->assertJsonMissing(['farm_name' => $secondFarm->name]);
        $directory->assertJsonFragment(['id' => (string) $manager->id]);
    }

    public function test_global_crm_admin_can_delete_a_farm_and_its_farm_accounts(): void
    {
        $admin = User::factory()->create(['role' => 'farmWorker']);
        $admin->forceFill(['is_global_crm_admin' => true])->save();
        $owner = User::factory()->create(['role' => 'farmOwner']);
        $manager = User::factory()->create(['role' => 'farmManager']);
        $sharedWorker = User::factory()->create(['role' => 'farmWorker']);
        $farm = Farm::create(['name' => 'Directly deleted farm']);
        $otherFarm = Farm::create(['name' => 'Surviving worker farm']);
        $farm->users()->attach([$owner->id, $manager->id, $sharedWorker->id]);
        $otherFarm->users()->attach($sharedWorker->id);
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

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/v1/crm/directory/farms/{$farm->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Farm and its farm records deleted.');

        $this->assertDatabaseMissing('farms', ['id' => $farm->id]);
        $this->assertDatabaseMissing('payments', ['id' => $payment->id]);
        $this->assertDatabaseMissing('users', ['id' => $owner->id]);
        $this->assertDatabaseMissing('users', ['id' => $manager->id]);
        $this->assertDatabaseHas('users', ['id' => $sharedWorker->id]);
        $this->assertDatabaseHas('farm_user', [
            'farm_id' => $otherFarm->id,
            'user_id' => $sharedWorker->id,
        ]);

        $directory = $this->getJson('/api/v1/crm/directories/overview')->assertOk();
        $directory->assertJsonPath('data.relationships.0.farm_name', $otherFarm->name);
        $directory->assertJsonMissing(['farm_name' => $farm->name]);
    }

    public function test_only_global_crm_admin_can_delete_a_farm(): void
    {
        $admin = User::factory()->create(['role' => 'farmWorker', 'crm_role' => 'admin']);
        $owner = User::factory()->create(['role' => 'farmOwner']);
        $farm = Farm::create(['name' => 'Protected farm']);
        $farm->users()->attach($owner->id);

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/v1/crm/directory/farms/{$farm->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('farms', ['id' => $farm->id]);
        $this->assertDatabaseHas('users', ['id' => $owner->id]);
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

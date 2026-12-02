<?php

namespace Tests\Feature;

use App\Models\Farm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HealthRecordLifecycleApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_record_a_dated_lifecycle_event_for_an_animal(): void
    {
        $owner = User::factory()->create(['role' => 'farmOwner']);
        $farm = Farm::create([
            'name' => 'Lifecycle Farm',
            'subscription_plan' => 'starter',
        ]);
        $owner->farms()->attach($farm);
        $animal = $farm->animals()->create([
            'tag' => 'SOW-17',
            'type' => 'sow',
            'sex' => 'female',
            'status' => 'active',
        ]);
        $eventDate = now()->subDay()->startOfDay();

        $this->actingAs($owner, 'sanctum')
            ->postJson("/api/v1/farms/{$farm->id}/health-records", [
                'animal_id' => $animal->id,
                'type' => 'lifecycle',
                'status' => 'healthy',
                'diagnosis' => 'Gives birth',
                'visit_date' => $eventDate->toIso8601String(),
            ])
            ->assertCreated()
            ->assertJsonPath('data.animal_id', (string) $animal->id)
            ->assertJsonPath('data.type', 'lifecycle')
            ->assertJsonPath('data.diagnosis', 'Gives birth');
    }
}

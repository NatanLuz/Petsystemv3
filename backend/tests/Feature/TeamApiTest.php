<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Illuminate\Support\Facades\Auth;

class TeamApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admin_can_manage_team_and_self_lockout_is_refused(): void
    {
        $this->getJson('/api/users')->assertUnauthorized();
        $payload = ['name' => 'Teste', 'email' => 'team@example.invalid', 'password' => 'temporary-test-pass', 'role' => 'veterinarian'];
        foreach (['receptionist', 'veterinarian'] as $role) {
            $user = User::factory()->active()->create(['role' => $role]);
            Auth::forgetGuards();
            $this->actingAs($user, 'web');
            $this->getJson('/api/users')->assertForbidden();
            $this->postJson('/api/users', $payload)->assertForbidden();
            $this->patchJson('/api/users/'.$user->id, ['role' => 'admin'])->assertForbidden();
        }
        $admin = User::factory()->active()->admin()->create();
        Auth::forgetGuards();
        $this->actingAs($admin, 'web');
        $id = $this->postJson('/api/users', $payload)->assertCreated()->assertJsonMissingPath('password')->json('id');
        $this->patchJson('/api/users/'.$id, ['active' => false])->assertOk()->assertJsonPath('active', false);
        $this->patchJson('/api/users/'.$admin->id, ['role' => 'veterinarian'])->assertUnprocessable();
        $this->patchJson('/api/users/'.$admin->id, ['active' => false])->assertUnprocessable();
        $this->assertDatabaseHas('audit_events', ['event' => 'user.updated', 'actor_id' => $admin->id, 'subject_id' => $id]);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Connection;
use App\Models\LogEnvironment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Ambientes de log por servidor (Cognitivo, IA…): só ADM configura, só nos próprios servidores. */
class LogEnvironmentTest extends TestCase
{
    use RefreshDatabase;

    private function serverFor(User $user): Connection
    {
        return Connection::create([
            'user_id' => $user->id, 'name' => 'srv', 'host' => '10.0.0.1', 'port' => 22,
            'username' => 'root', 'auth_type' => 'password', 'password' => 'x',
        ]);
    }

    public function test_admin_creates_edits_and_deletes_environments(): void
    {
        $user = User::factory()->create(['is_admin' => true]);
        $conn = $this->serverFor($user);

        $res = $this->actingAs($user)->postJson("/connections/{$conn->id}/ambientes", [
            'name' => 'Cognitivo', 'path_pattern' => '/var/www/cog/log/{Y}/{m}/{d}/Log_Dev.log',
        ])->assertOk()->json();
        $this->assertCount(1, $res['environments']);

        $this->actingAs($user)->postJson("/connections/{$conn->id}/ambientes", [
            'name' => 'IA', 'path_pattern' => '/var/www/ia/log/{Y}/{m}/{d}/Log_Dev.log',
        ])->assertOk()->assertJsonCount(2, 'environments');

        $id = $res['environment']['id'];
        $this->actingAs($user)->putJson("/connections/{$conn->id}/ambientes/{$id}", [
            'name' => 'Cognitivo PRD', 'path_pattern' => '/srv/cog/{Y}{m}{d}.log',
        ])->assertOk();
        $this->assertSame('/srv/cog/{Y}{m}{d}.log', LogEnvironment::find($id)->path_pattern);

        $this->actingAs($user)->deleteJson("/connections/{$conn->id}/ambientes/{$id}")->assertOk()->assertJsonCount(1, 'environments');
    }

    public function test_validation(): void
    {
        $user = User::factory()->create(['is_admin' => true]);
        $conn = $this->serverFor($user);

        $this->actingAs($user)->postJson("/connections/{$conn->id}/ambientes", ['name' => 'X', 'path_pattern' => 'relativo/log.txt'])
            ->assertStatus(422)->assertJsonValidationErrors('path_pattern');
        $this->actingAs($user)->postJson("/connections/{$conn->id}/ambientes", ['name' => 'X', 'path_pattern' => "/a\nb"])
            ->assertStatus(422)->assertJsonValidationErrors('path_pattern');

        $this->actingAs($user)->postJson("/connections/{$conn->id}/ambientes", ['name' => 'IA', 'path_pattern' => '/a.log'])->assertOk();
        $this->actingAs($user)->postJson("/connections/{$conn->id}/ambientes", ['name' => 'ia', 'path_pattern' => '/b.log'])
            ->assertStatus(422)->assertJson(['message' => 'Já existe um ambiente com esse nome neste servidor.']);
    }

    public function test_cannot_touch_other_users_environments(): void
    {
        $owner = User::factory()->create(['is_admin' => true]);
        $other = User::factory()->create(['is_admin' => true]);
        $conn = $this->serverFor($owner);
        $env = $conn->logEnvironments()->create(['name' => 'IA', 'path_pattern' => '/a.log']);
        $mine = $this->serverFor($other);

        $this->actingAs($other)->getJson("/connections/{$conn->id}/ambientes")->assertNotFound();
        $this->actingAs($other)->putJson("/connections/{$conn->id}/ambientes/{$env->id}", ['name' => 'x', 'path_pattern' => '/etc/shadow'])->assertNotFound();
        // ambiente de outro servidor pela URL do meu servidor
        $this->actingAs($other)->deleteJson("/connections/{$mine->id}/ambientes/{$env->id}")->assertNotFound();

        $this->assertSame('/a.log', $env->fresh()->path_pattern);
    }

    public function test_common_user_cannot_manage_environments(): void
    {
        $user = User::factory()->create(['is_admin' => false]);
        $conn = $this->serverFor($user);

        $this->actingAs($user)->getJson("/connections/{$conn->id}/ambientes")->assertForbidden();
        $this->actingAs($user)->postJson("/connections/{$conn->id}/ambientes", ['name' => 'X', 'path_pattern' => '/x.log'])->assertForbidden();
        $this->assertSame(0, LogEnvironment::count());
    }

    public function test_environments_go_away_with_the_server(): void
    {
        $user = User::factory()->create(['is_admin' => true]);
        $conn = $this->serverFor($user);
        $conn->logEnvironments()->create(['name' => 'IA', 'path_pattern' => '/a.log']);

        $conn->delete();
        $this->assertSame(0, LogEnvironment::count());
    }
}

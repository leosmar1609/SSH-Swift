<?php

namespace Tests\Feature;

use App\Models\Connection;
use App\Models\User;
use App\Services\LogGuide\RemoteLogService;
use App\Services\SSH\SSHService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Perfis (Projetos, Desenvolvimento API, Suporte, Desenvolvimento AGV) liberando ambientes. */
class ProfileAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(RemoteLogService::class, new class($this->app->make(SSHService::class)) extends RemoteLogService {
            protected function run(Connection $connection, string $body): string
            {
                return "25/03/2026 08:47:53:334931 (X1) (INICIO (consultaContrato)) CallID: X1\n";
            }
        });
    }

    private function adminServer(User $admin): Connection
    {
        return Connection::create([
            'user_id' => $admin->id, 'name' => 'Produção', 'host' => '10.9.9.9', 'port' => 22,
            'username' => 'logreader', 'auth_type' => 'password', 'password' => 'x',
        ]);
    }

    private function search(User $u, Connection $c, int $envId)
    {
        return $this->actingAs($u)->postJson('/analise-log/chamada', [
            'connection_id' => $c->id, 'environment_id' => $envId, 'date' => '2026-03-25', 'callid' => 'X1',
        ]);
    }

    public function test_admin_assigns_profile_to_users(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->post('/users', [
            'name' => 'Ana', 'email' => 'ana@x.local', 'password' => 'senha12345', 'password_confirmation' => 'senha12345', 'profile' => 'suporte',
        ])->assertRedirect('/users');
        $ana = User::where('email', 'ana@x.local')->first();
        $this->assertSame('suporte', $ana->profile);
        $this->assertSame('Suporte', $ana->profile_label);

        $this->actingAs($admin)->put("/users/{$ana->id}", ['name' => 'Ana', 'email' => 'ana@x.local', 'profile' => 'dev_api'])->assertRedirect('/users');
        $this->assertSame('dev_api', $ana->fresh()->profile);

        $this->actingAs($admin)->put("/users/{$ana->id}", ['name' => 'Ana', 'email' => 'ana@x.local', 'profile' => 'inventado'])->assertSessionHasErrors('profile');
        $this->actingAs($admin)->get('/users')->assertSee('Desenvolvimento API');
    }

    public function test_environment_released_only_for_chosen_profiles(): void
    {
        $admin   = User::factory()->create(['is_admin' => true]);
        $other   = User::factory()->create(['is_admin' => true]);
        $suporte = User::factory()->create(['is_admin' => false, 'profile' => 'suporte']);
        $devApi  = User::factory()->create(['is_admin' => false, 'profile' => 'dev_api']);
        $agv     = User::factory()->create(['is_admin' => false, 'profile' => 'dev_agv']);
        $semPerfil = User::factory()->create(['is_admin' => false]);
        $conn = $this->adminServer($admin);

        $env = $this->actingAs($admin)->postJson("/connections/{$conn->id}/ambientes", [
            'name' => 'Cognitivo', 'path_pattern' => '/log/{Y}/{m}/{d}/Log_Dev.log', 'shared' => false, 'allowed_profiles' => ['suporte', 'dev_api'],
        ])->assertOk()->assertJsonPath('environment.allowed_profiles', ['suporte', 'dev_api'])->json('environment');

        $this->search($suporte, $conn, $env['id'])->assertOk();
        $this->search($devApi, $conn, $env['id'])->assertOk();
        $this->search($other, $conn, $env['id'])->assertOk();      // outro ADM: sempre
        $this->search($agv, $conn, $env['id'])->assertNotFound();
        $this->search($semPerfil, $conn, $env['id'])->assertNotFound();

        $this->actingAs($suporte)->get('/analise-log')->assertSee('Cognitivo');
        $this->actingAs($agv)->get('/analise-log')->assertDontSee('Cognitivo');
    }

    public function test_all_users_and_private(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $agv   = User::factory()->create(['is_admin' => false, 'profile' => 'dev_agv']);
        $other = User::factory()->create(['is_admin' => true]);
        $conn  = $this->adminServer($admin);

        $all = $this->actingAs($admin)->postJson("/connections/{$conn->id}/ambientes", [
            'name' => 'Todos', 'path_pattern' => '/a.log', 'shared' => true, 'allowed_profiles' => [],
        ])->json('environment');
        $priv = $this->actingAs($admin)->postJson("/connections/{$conn->id}/ambientes", [
            'name' => 'Privado', 'path_pattern' => '/b.log', 'shared' => false, 'allowed_profiles' => [],
        ])->json('environment');

        $this->search($agv, $conn, $all['id'])->assertOk();
        $this->search($agv, $conn, $priv['id'])->assertNotFound();
        $this->search($other, $conn, $priv['id'])->assertNotFound(); // privado: nem outro ADM
    }

    public function test_rejects_unknown_profile_on_environment(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $conn  = $this->adminServer($admin);

        $this->actingAs($admin)->postJson("/connections/{$conn->id}/ambientes", [
            'name' => 'X', 'path_pattern' => '/a.log', 'allowed_profiles' => ['hacker'],
        ])->assertStatus(422)->assertJsonValidationErrors('allowed_profiles.0');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Connection;
use App\Models\LogEnvironment;
use App\Models\User;
use App\Services\LogGuide\RemoteLogService;
use App\Services\SSH\SSHService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Ambientes compartilhados: o ADM define servidor (credencial dele) e
 * ambientes; qualquer usuário analisa o log sem ver host, credencial ou caminho.
 */
class SharedLogEnvironmentTest extends TestCase
{
    use RefreshDatabase;

    public static array $ran = [];

    protected function setUp(): void
    {
        parent::setUp();
        self::$ran = [];

        $this->app->instance(RemoteLogService::class, new class($this->app->make(SSHService::class)) extends RemoteLogService {
            protected function run(Connection $connection, string $body): string
            {
                SharedLogEnvironmentTest::$ran[] = ['host' => $connection->host, 'user' => $connection->username, 'body' => $body];

                return "25/03/2026 08:47:53:334931 (X1) (INICIO (consultaContrato)) CallID: X1\n";
            }
        });
    }

    private function server(User $owner, string $host = '10.9.9.9'): Connection
    {
        return Connection::create([
            'user_id' => $owner->id, 'name' => 'Produção', 'host' => $host, 'port' => 22,
            'username' => 'logreader', 'auth_type' => 'password', 'password' => 'senha-secreta-ssh',
        ]);
    }

    public function test_admin_shares_an_environment_and_common_user_uses_it_blind(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user  = User::factory()->create(['is_admin' => false]);
        $conn  = $this->server($admin);

        $env = $this->actingAs($admin)->postJson("/connections/{$conn->id}/ambientes", [
            'name' => 'Cognitivo', 'path_pattern' => '/var/www/html/techiaApi/log/NOVO/{Y}/{m}/{d}/Log_Dev.log', 'shared' => true,
        ])->assertOk()->json('environment');
        $this->assertTrue($env['shared']);

        // A página do usuário comum lista o ambiente, mas sem host, caminho ou credencial
        $html = $this->actingAs($user)->get('/analise-log')->assertOk()->getContent();
        $this->assertStringContainsString('Cognitivo', $html);
        $this->assertStringNotContainsString('10.9.9.9', $html);
        $this->assertStringNotContainsString('techiaApi/log', $html);
        $this->assertStringNotContainsString('logreader', $html);
        $this->assertStringNotContainsString('senha-secreta-ssh', $html);

        // E consegue analisar: o comando roda com a credencial/servidor do ADM
        $this->actingAs($user)->postJson('/analise-log/chamada', [
            'connection_id' => $conn->id, 'environment_id' => $env['id'], 'date' => '2026-03-25', 'callid' => 'X1',
        ])->assertOk()->assertJson(['found' => true]);

        $this->assertSame('10.9.9.9', self::$ran[0]['host']);
        $this->assertStringContainsString("F='/var/www/html/techiaApi/log/NOVO/2026/03/25/Log_Dev.log'", self::$ran[0]['body']);
    }

    public function test_not_shared_environment_stays_private(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user  = User::factory()->create(['is_admin' => false]);
        $conn  = $this->server($admin);
        $env   = $conn->logEnvironments()->create(['name' => 'Privado', 'path_pattern' => '/a/{Y}/{m}/{d}/x.log']);

        $this->actingAs($user)->get('/analise-log')->assertOk()->assertDontSee('Privado');
        $this->actingAs($user)->postJson('/analise-log/chamada', ['connection_id' => $conn->id, 'environment_id' => $env->id, 'date' => '2026-03-25', 'callid' => 'X1'])
            ->assertNotFound();
        $this->assertSame([], self::$ran);
    }

    public function test_common_user_cannot_share_nor_edit_shared_environments(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user  = User::factory()->create(['is_admin' => false]);
        $adminConn = $this->server($admin);
        $shared = $adminConn->logEnvironments()->create(['name' => 'IA', 'path_pattern' => '/ia.log', 'shared' => true]);

        // Usuário comum não configura ambientes (nem no próprio servidor)
        $mine = $this->server($user, '10.1.1.1');
        $this->actingAs($user)->postJson("/connections/{$mine->id}/ambientes", [
            'name' => 'Meu', 'path_pattern' => '/meu.log', 'shared' => true,
        ])->assertForbidden();

        // Não edita nem apaga o ambiente compartilhado do ADM
        $this->actingAs($user)->putJson("/connections/{$adminConn->id}/ambientes/{$shared->id}", ['name' => 'x', 'path_pattern' => '/etc/shadow'])->assertNotFound();
        $this->actingAs($user)->deleteJson("/connections/{$adminConn->id}/ambientes/{$shared->id}")->assertNotFound();
        $this->assertSame('/ia.log', $shared->fresh()->path_pattern);
    }

    public function test_shared_environment_cannot_be_reached_through_another_server(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user  = User::factory()->create(['is_admin' => false]);
        $a = $this->server($admin, '10.0.0.1');
        $b = $this->server($admin, '10.0.0.2');
        $env = $a->logEnvironments()->create(['name' => 'IA', 'path_pattern' => '/ia.log', 'shared' => true]);

        // ambiente do servidor A pedindo pelo servidor B
        $this->actingAs($user)->postJson('/analise-log/chamada', ['connection_id' => $b->id, 'environment_id' => $env->id, 'date' => '2026-03-25', 'callid' => 'X1'])
            ->assertNotFound();
        $this->assertSame([], self::$ran);
    }

    public function test_sharing_stops_if_owner_is_no_longer_admin(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user  = User::factory()->create(['is_admin' => false]);
        $conn  = $this->server($admin);
        $env   = $conn->logEnvironments()->create(['name' => 'IA', 'path_pattern' => '/ia.log', 'shared' => true]);

        $admin->update(['is_admin' => false]);

        $this->actingAs($user)->get('/analise-log')->assertDontSee('"name":"IA"', false);
        $this->actingAs($user)->postJson('/analise-log/chamada', ['connection_id' => $conn->id, 'environment_id' => $env->id, 'date' => '2026-03-25', 'callid' => 'X1'])
            ->assertNotFound();
    }
}

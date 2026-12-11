<?php

namespace Tests\Feature;

use App\Models\Connection;
use App\Models\LogEnvironment;
use App\Models\User;
use App\Services\LogGuide\CallJsonExtractor;
use App\Services\LogGuide\RemoteLogService;
use App\Services\SSH\SSHService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Conta de cliente: só vê a Consulta de JSONs e os formatadores, e só recebe
 * URL/HTTP/envio/retorno de chamadas do próprio CRM — nunca o log bruto.
 */
class ClientJsonTest extends TestCase
{
    use RefreshDatabase;

    private const CALLID = 'Zto4Yqpc53ysb8fV9O8VsYVFj6DI94W19@';

    public static string $reply = '';
    public static int $runs = 0;

    protected function setUp(): void
    {
        parent::setUp();
        self::$reply = file_get_contents(base_path('tests/fixtures/log_cliente_crlf.txt'));
        self::$runs = 0;

        $this->app->instance(RemoteLogService::class, new class($this->app->make(SSHService::class)) extends RemoteLogService {
            protected function run(Connection $connection, string $body): string
            {
                ClientJsonTest::$runs++;

                return ClientJsonTest::$reply;
            }
        });
    }

    /** @return array{0: User, 1: LogEnvironment} */
    private function setupClient(string $crm = 'cyber_volks'): array
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $conn = Connection::create([
            'user_id' => $admin->id, 'name' => 'Produção', 'host' => '10.9.9.9', 'port' => 22,
            'username' => 'logreader', 'auth_type' => 'password', 'password' => 'x',
        ]);
        $env = $conn->logEnvironments()->create(['name' => 'Cognitivo', 'path_pattern' => '/log/{Y}/{m}/{d}/Log_Dev.log']);

        $client = User::factory()->create([
            'is_admin' => false, 'is_client' => true, 'client_crms' => $crm, 'client_environments' => [$env->id],
        ]);

        return [$client, $env];
    }

    private function ask(User $client, int $envId, string $callid = self::CALLID)
    {
        return $this->actingAs($client)->postJson('/consulta-json/chamada', ['environment_id' => $envId, 'date' => '2026-12-02', 'callid' => $callid]);
    }

    public function test_extractor_handles_glued_lines_and_keeps_json_exact(): void
    {
        $call = (new CallJsonExtractor)->extract(self::$reply, self::CALLID);

        $this->assertSame(['cyber_volks'], $call['crms']);
        $this->assertSame('gravarAcordo', $call['method']);
        $this->assertCount(1, $call['exchanges']);
        $e = $call['exchanges'][0];
        $this->assertSame('https://cobranca-api.bancovw.com.br/conppwResources/agreements/v1/cadastraAcordo', $e['url']);
        $this->assertSame(200, $e['status']);
        $this->assertStringContainsString('"vlrHonorarios": 206.40', $e['sent']); // JSON da linha "grudada", sem reformatar
        $this->assertStringContainsString('"idAcordo":5738344', $e['response']);
    }

    public function test_client_gets_only_the_jsons_of_own_crm(): void
    {
        [$client, $env] = $this->setupClient();

        $res = $this->ask($client, $env->id)->assertOk()->assertJson(['found' => true]);
        $route = $res->json('call.routes.0');
        $this->assertSame(200, $route['http']);
        $this->assertStringContainsString('cadastraAcordo', $route['url']);
        $this->assertStringContainsString('"vlrEntrada": 2272.54', $route['sent']);

        // Nada do log bruto: sem Authorization, sem blocos internos, sem caminho/servidor
        $body = $res->getContent();
        foreach (['Authorization', 'Basic ', 'Header[', 'CamposValues', '10.9.9.9', '/log/', 'logreader'] as $leak) {
            $this->assertStringNotContainsString($leak, $body, "vazou: {$leak}");
        }
    }

    public function test_other_crm_looks_like_not_found(): void
    {
        [$client, $env] = $this->setupClient('outro_crm');

        $this->ask($client, $env->id)->assertOk()->assertExactJson(['success' => true, 'found' => false]);
    }

    public function test_client_cannot_use_environment_not_released_to_him(): void
    {
        [$client] = $this->setupClient();
        $other = LogEnvironment::create(['connection_id' => Connection::withoutGlobalScopes()->first()->id, 'name' => 'IA', 'path_pattern' => '/ia.log']);

        $this->ask($client, $other->id)->assertNotFound();
        $this->assertSame(0, self::$runs);
    }

    public function test_client_only_reaches_json_pages(): void
    {
        [$client] = $this->setupClient();

        $this->actingAs($client)->get('/consulta-json')->assertOk()->assertSee('Consulta de JSONs');
        $this->actingAs($client)->get('/jsonformatter')->assertOk();
        $this->actingAs($client)->get('/xmlformatter')->assertOk();

        foreach (['/', '/connections', '/analise-log', '/guia-log', '/docs', '/httpclient', '/users'] as $url) {
            $this->actingAs($client)->get($url)->assertRedirect('/consulta-json');
        }
        $this->actingAs($client)->postJson('/analise-log/chamada', [])->assertForbidden();
        $this->actingAs($client)->postJson('/httpclient/proxy', [])->assertForbidden();

        // Menu só com os itens permitidos
        $html = $this->actingAs($client)->get('/consulta-json')->getContent();
        $this->assertStringNotContainsString('Análise de Log', $html);
        $this->assertStringNotContainsString('>Servidores', $html);
    }

    public function test_staff_cannot_open_client_page(): void
    {
        [, $env] = $this->setupClient();
        $user = User::factory()->create(['is_admin' => false]);

        $this->actingAs($user)->get('/consulta-json')->assertForbidden();
        $this->ask($user, $env->id)->assertForbidden();
        $this->assertSame(0, self::$runs);

        // e o menu dele não mostra o link
        $this->assertStringNotContainsString('Consulta de JSONs', $this->actingAs($user)->get('/connections')->getContent());
    }

    public function test_admin_sees_every_environment_and_any_crm(): void
    {
        [$client, $env] = $this->setupClient('outro_crm');
        $admin = User::where('is_admin', true)->first();
        $extra = LogEnvironment::create(['connection_id' => $env->connection_id, 'name' => 'IA', 'path_pattern' => '/ia.log']);

        $this->actingAs($admin)->get('/consulta-json')->assertOk()->assertSee('Cognitivo')->assertSee('IA')->assertSee('Administrador');
        $this->assertStringContainsString('Consulta de JSONs', $this->actingAs($admin)->get('/connections')->getContent());

        // A chamada é do CRM cyber_volks: o cliente (outro_crm) não vê, o administrador vê
        $this->ask($client, $env->id)->assertExactJson(['success' => true, 'found' => false]);
        $this->ask($admin, $env->id)->assertOk()->assertJson(['found' => true, 'call' => ['crm' => 'cyber_volks']]);
        $this->assertNotNull($extra);
    }

    public function test_admin_creates_client_account(): void
    {
        [, $env] = $this->setupClient();
        $admin = User::where('is_admin', true)->first();

        $this->actingAs($admin)->post('/users', [
            'name' => 'Banco VW', 'email' => 'vw@cliente.local', 'password' => 'senha12345', 'password_confirmation' => 'senha12345',
            'is_client' => '1', 'is_admin' => '1', 'profile' => 'suporte',
            'client_crms' => 'cyber_volks', 'client_environments' => [$env->id, 99999],
        ])->assertRedirect('/users');

        $u = User::where('email', 'vw@cliente.local')->first();
        $this->assertTrue($u->is_client);
        $this->assertFalse($u->is_admin);          // cliente nunca é ADM
        $this->assertNull($u->profile);
        $this->assertSame([$env->id], $u->client_environments); // id inexistente descartado

        $this->actingAs($admin)->post('/users', [
            'name' => 'Sem CRM', 'email' => 'x@cliente.local', 'password' => 'senha12345', 'password_confirmation' => 'senha12345', 'is_client' => '1',
        ])->assertSessionHasErrors('client_crms');
    }
}

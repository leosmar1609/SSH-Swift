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
 * Análise de Log: busca no servidor usando o caminho do ambiente escolhido.
 * O SSH é trocado por uma resposta pronta, então aqui se testa validação,
 * permissão e o tratamento da saída.
 */
class LogGuideServerSearchTest extends TestCase
{
    use RefreshDatabase;

    /** Último script enviado ao "servidor". */
    public static string $lastBody = '';
    public static string $reply = '';

    protected function setUp(): void
    {
        parent::setUp();
        self::$lastBody = '';
        self::$reply = '';

        $this->app->instance(RemoteLogService::class, new class($this->app->make(SSHService::class)) extends RemoteLogService {
            protected function run(Connection $connection, string $body): string
            {
                LogGuideServerSearchTest::$lastBody = $body;

                return LogGuideServerSearchTest::$reply;
            }
        });
    }

    /** @return array{0: Connection, 1: LogEnvironment} */
    private function serverFor(User $user, string $pattern = '/var/www/html/node-api/storage/api/log/NOVO/{Y}/{m}/{d}/Log_Dev.log'): array
    {
        $conn = Connection::create([
            'user_id' => $user->id, 'name' => 'srv', 'host' => '10.0.0.1', 'port' => 22,
            'username' => 'root', 'auth_type' => 'password', 'password' => 'x',
        ]);
        $env = $conn->logEnvironments()->create(['name' => 'Cognitivo', 'path_pattern' => $pattern]);

        return [$conn, $env];
    }

    private function ids(Connection $c, LogEnvironment $e): array
    {
        return ['connection_id' => $c->id, 'environment_id' => $e->id, 'date' => '2026-03-25'];
    }

    public function test_every_user_can_open_the_page(): void
    {
        $user = User::factory()->create(['is_admin' => false]);

        $this->actingAs($user)->get('/analise-log')->assertOk()->assertSee('Análise de Log');
        $this->get('/guia-log')->assertOk(); // o guia também
    }

    public function test_finds_a_call_using_the_environment_path(): void
    {
        $user = User::factory()->create(['is_admin' => false]);
        [$conn, $env] = $this->serverFor($user, '/opt/ia/logs/{Y}-{m}-{d}.log');
        self::$reply = "25/03/2026 08:47:53:334931 (Teste_Oktor) (INICIO (consultaContrato)) CallID: Teste_Oktor\n";

        $this->actingAs($user)
            ->postJson('/analise-log/chamada', $this->ids($conn, $env) + ['callid' => 'Teste_Oktor'])
            ->assertOk()
            ->assertJson(['success' => true, 'found' => true]);

        $this->assertStringContainsString("F='/opt/ia/logs/2026-03-25.log'", self::$lastBody);
        $this->assertStringContainsString("-v id='Teste_Oktor'", self::$lastBody);
    }

    public function test_not_found_and_missing_file(): void
    {
        $user = User::factory()->create();
        [$conn, $env] = $this->serverFor($user);

        self::$reply = '';
        $this->actingAs($user)
            ->postJson('/analise-log/chamada', $this->ids($conn, $env) + ['callid' => 'X1'])
            ->assertOk()->assertJson(['success' => true, 'found' => false]);

        self::$reply = "__LG_NOFILE__\n";
        $this->actingAs($user)
            ->postJson('/analise-log/chamada', $this->ids($conn, $env) + ['callid' => 'X1'])
            ->assertStatus(422)->assertJson(['success' => false, 'message' => 'Não existe log para esse dia neste servidor.']);
    }

    public function test_accepts_callid_with_at_sign_and_quotes(): void
    {
        $user = User::factory()->create();
        [$conn, $env] = $this->serverFor($user);

        $this->actingAs($user)
            ->postJson('/analise-log/chamada', $this->ids($conn, $env) + ['callid' => 'a1b2c3@10.0.0.5'])
            ->assertOk();
        $this->assertStringContainsString("-v id='a1b2c3@10.0.0.5'", self::$lastBody);

        // Aspas simples ficam citadas do jeito do bash: 'a'\''b'
        $this->actingAs($user)
            ->postJson('/analise-log/chamada', $this->ids($conn, $env) + ['callid' => "a'b+c/d=e"])
            ->assertOk();
        $this->assertStringContainsString("-v id='a'\\''b+c/d=e'", self::$lastBody);
    }

    public function test_rejects_callid_with_space_or_backslash(): void
    {
        $user = User::factory()->create();
        [$conn, $env] = $this->serverFor($user);

        foreach (['abc def', 'abc\\n', "abc\tx", "a'; rm -rf / #"] as $bad) {
            $this->actingAs($user)
                ->postJson('/analise-log/chamada', $this->ids($conn, $env) + ['callid' => $bad])
                ->assertStatus(422);
        }
        $this->assertSame('', self::$lastBody);
    }

    public function test_cannot_use_another_users_server_or_environment(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        [$conn, $env] = $this->serverFor($owner);
        [$myConn] = $this->serverFor($other);

        // servidor de outro usuário
        $this->actingAs($other)->postJson('/analise-log/chamada', $this->ids($conn, $env) + ['callid' => 'X1'])->assertNotFound();
        // meu servidor, mas ambiente de outro servidor
        $this->actingAs($other)->postJson('/analise-log/chamada', ['connection_id' => $myConn->id, 'callid' => 'X1'] + $this->ids($conn, $env))->assertNotFound();

        $this->assertSame('', self::$lastBody);
    }

    public function test_day_summary_is_admin_only(): void
    {
        $user = User::factory()->create(['is_admin' => false]);
        [$conn, $env] = $this->serverFor($user);

        $this->actingAs($user)->postJson('/analise-log/dia', $this->ids($conn, $env))->assertForbidden();
        $this->assertSame('', self::$lastBody);
        $this->actingAs($user)->get('/analise-log')->assertOk()->assertDontSee('Resumo do dia');
    }

    public function test_day_summary_is_parsed(): void
    {
        $user = User::factory()->create(['is_admin' => true]);
        [$conn, $env] = $this->serverFor($user);
        self::$reply = "CALL0\t25/03/2026\t07:47:53\t28073334.931\t28073512.682\tconsultaContrato\t\t1\tapi/calculo/parcela\x1F200\x1F104.120\x1F0\x1F\n"
                     . "ERR0\t25/03/2026\t07:49:03\t28143197.410\t28143201.270\t\tO vencimento deve ser menor que 31/03/2026\t0\tapi/calculo/formaPagamento\x1F200\x1F\x1F1\x1FO vencimento deve ser menor que 31/03/2026\n";

        $res = $this->actingAs($user)
            ->postJson('/analise-log/dia', $this->ids($conn, $env))
            ->assertOk()->json('calls');

        $this->assertCount(2, $res);
        $this->assertSame(178, $res[0]['duration']);
        $this->assertSame(['consultaContrato'], $res[0]['methods']);
        $this->assertSame(104, $res[0]['endpoints'][0]['elapsed']);
        $this->assertTrue($res[1]['endpoints'][0]['clientFail']);
        $this->assertSame(['O vencimento deve ser menor que 31/03/2026'], $res[1]['errors']);
    }
}

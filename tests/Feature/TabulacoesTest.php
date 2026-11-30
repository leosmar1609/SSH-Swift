<?php

namespace Tests\Feature;

use App\Models\Connection;
use App\Models\TabulationSetting;
use App\Models\User;
use App\Services\Tabulacoes\TabulacaoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Monitor de Tabulações: dentro de cada servidor, só ADM. O banco é configurado
 * uma vez por servidor (senha criptografada). O banco externo é trocado por um
 * serviço falso que registra o que recebeu.
 */
class TabulacoesTest extends TestCase
{
    use RefreshDatabase;

    public static array $received = [];

    private array $db = ['host' => '10.0.0.15', 'port' => 3306, 'database' => 'crm', 'username' => 'leitor', 'password' => 'S3nha!forte'];

    protected function setUp(): void
    {
        parent::setUp();
        self::$received = [];

        $this->app->instance(TabulacaoService::class, new class extends TabulacaoService {
            public function test(array $cfg): array
            {
                TabulacoesTest::$received[] = ['test', $cfg];

                return ['version' => '10.4', 'database' => $cfg['database'] ?: 'crm', 'columns' => [], 'approxRows' => 10, 'dateIndexed' => true];
            }

            public function analyze(array $cfg, string $from, string $to, array $cods = []): array
            {
                TabulacoesTest::$received[] = ['analyze', $cfg, $from, $to, $cods];

                return ['totals' => ['total' => 0, 'ids' => 0, 'tabs' => 0, 'first' => null, 'last' => null], 'byTab' => [], 'timeline' => ['unit' => 'hour', 'points' => []], 'repeated' => [], 'ms' => 1];
            }
        });
    }

    private function serverFor(User $user): Connection
    {
        return Connection::create([
            'user_id' => $user->id, 'name' => 'Produção', 'host' => '10.0.0.1', 'port' => 22,
            'username' => 'root', 'auth_type' => 'password', 'password' => 'senha-do-servidor',
        ]);
    }

    public function test_only_admins(): void
    {
        $user = User::factory()->create(['is_admin' => false]);
        $conn = $this->serverFor($user);

        $this->actingAs($user)->get("/connections/{$conn->id}/tabulacoes")->assertForbidden();
        $this->actingAs($user)->postJson("/connections/{$conn->id}/tabulacoes/configuracao", $this->db)->assertForbidden();
        $this->actingAs($user)->get('/connections')->assertDontSee('Monitor de Tabulações');
        $this->assertSame([], self::$received);
    }

    public function test_first_time_asks_for_the_database_then_saves_encrypted(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $conn = $this->serverFor($admin);

        $this->actingAs($admin)->get("/connections/{$conn->id}/tabulacoes")->assertOk()
            ->assertSee('Configure o banco de dados deste servidor')
            ->assertSee('value="10.0.0.1"', false); // host do banco vem sugerido com o do servidor

        $this->actingAs($admin)->postJson("/connections/{$conn->id}/tabulacoes/configuracao", $this->db)
            ->assertOk()->assertJson(['saved' => true, 'setting' => ['database' => 'crm']])
            ->assertJsonMissing(['password' => 'S3nha!forte']);

        $raw = DB::table('tabulation_settings')->value('db_password');
        $this->assertNotSame('S3nha!forte', $raw);
        $this->assertSame('S3nha!forte', TabulationSetting::first()->db_password);

        // Já configurado: a página não pede de novo nem mostra a senha
        $this->actingAs($admin)->get("/connections/{$conn->id}/tabulacoes")->assertOk()
            ->assertDontSee('S3nha!forte')->assertSee('Configuração do banco');
    }

    public function test_blank_password_on_edit_keeps_the_saved_one(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $conn = $this->serverFor($admin);
        $this->actingAs($admin)->postJson("/connections/{$conn->id}/tabulacoes/configuracao", $this->db)->assertOk();

        $this->actingAs($admin)->postJson("/connections/{$conn->id}/tabulacoes/configuracao", ['password' => '', 'username' => 'outro'] + $this->db)->assertOk();

        $s = TabulationSetting::first();
        $this->assertSame('outro', $s->db_username);
        $this->assertSame('S3nha!forte', $s->db_password);
        $this->assertSame('S3nha!forte', self::$received[1][1]['password']); // testou com a senha guardada
    }

    public function test_analysis_uses_the_saved_database_and_needs_setup_first(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $conn = $this->serverFor($admin);
        $period = ['from' => '2026-11-20T00:00', 'to' => '2026-11-20T23:59', 'cods' => '101, vazio'];

        $this->actingAs($admin)->postJson("/connections/{$conn->id}/tabulacoes/analisar", $period)
            ->assertStatus(409)->assertJson(['needsSetup' => true]);

        $this->actingAs($admin)->postJson("/connections/{$conn->id}/tabulacoes/configuracao", $this->db)->assertOk();
        $this->actingAs($admin)->postJson("/connections/{$conn->id}/tabulacoes/analisar", $period)->assertOk();

        $call = end(self::$received);
        $this->assertSame('analyze', $call[0]);
        $this->assertSame($this->db, $call[1]);
        $this->assertSame(['101', TabulacaoService::NULL_COD], $call[4]);
    }

    public function test_each_admin_only_sees_own_servers(): void
    {
        $a = User::factory()->create(['is_admin' => true]);
        $b = User::factory()->create(['is_admin' => true]);
        $conn = $this->serverFor($a);

        $this->actingAs($b)->get("/connections/{$conn->id}/tabulacoes")->assertNotFound();
        $this->actingAs($b)->postJson("/connections/{$conn->id}/tabulacoes/configuracao", $this->db)->assertNotFound();
    }

    public function test_setting_goes_away_with_the_server(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $conn = $this->serverFor($admin);
        $this->actingAs($admin)->postJson("/connections/{$conn->id}/tabulacoes/configuracao", $this->db)->assertOk();

        $this->actingAs($admin)->deleteJson("/connections/{$conn->id}/tabulacoes/configuracao")->assertOk();
        $this->assertSame(0, TabulationSetting::count());
    }
}

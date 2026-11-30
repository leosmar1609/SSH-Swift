<?php

namespace App\Http\Controllers;

use App\Models\Connection;
use App\Models\TabulationSetting;
use App\Services\Tabulacoes\TabulacaoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Monitor de Tabulações de um servidor (só administradores).
 *
 * Cada conexão (servidor) tem a sua configuração de banco, salva uma vez com a
 * senha criptografada; as consultas usam essa configuração — o navegador não
 * envia mais credenciais. O escopo do model Connection garante que cada
 * usuário só acessa os próprios servidores.
 */
class TabulacaoController extends Controller
{
    public function __construct(private readonly TabulacaoService $tab) {}

    public function index(Connection $connection): View
    {
        $setting = $connection->tabulationSetting;

        return view('tabulacoes.index', [
            'connection' => $connection,
            'setting'    => $setting ? $this->publicSetting($setting) : null,
            'table'      => config('tabulacoes.table'),
            'cols'       => [
                'date' => config('tabulacoes.col_date'),
                'tab'  => config('tabulacoes.col_tab'),
                'id'   => config('tabulacoes.col_id'),
            ],
        ]);
    }

    // ── Configuração do banco ───────────────────────────────────────────────

    /**
     * Testa e salva. Senha em branco numa edição = manter a atual. Se o schema
     * ficar em branco e a tabela existir em mais de um, devolve a lista para
     * escolher e não salva ainda.
     */
    public function saveSettings(Request $request, Connection $connection): JsonResponse
    {
        $current = $connection->tabulationSetting;

        $v = $request->validate([
            'host'     => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9.\-_:]+$/'],
            'port'     => ['required', 'integer', 'between:1,65535'],
            'database' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_\-$]+$/'],
            'username' => ['required', 'string', 'max:100'],
            'password' => ['nullable', 'string', 'max:255'],
        ], [
            'host.regex'     => 'Host inválido: use só o IP ou o nome do servidor do banco.',
            'database.regex' => 'Nome de banco inválido.',
        ]);

        $password = ($v['password'] ?? '') !== '' ? $v['password'] : (string) ($current?->db_password ?? '');
        $cfg = [
            'host'     => $v['host'],
            'port'     => (int) $v['port'],
            'database' => $v['database'] ?? '',
            'username' => $v['username'],
            'password' => $password,
        ];

        return $this->guard(function () use ($connection, $cfg) {
            $test = $this->tab->test($cfg);
            if (! empty($test['needsDatabase'])) {
                return $test; // ainda não salva: falta escolher o schema
            }

            $setting = TabulationSetting::updateOrCreate(
                ['connection_id' => $connection->id],
                [
                    'db_host'     => $cfg['host'],
                    'db_port'     => $cfg['port'],
                    'db_database' => $test['database'],
                    'db_username' => $cfg['username'],
                    'db_password' => $cfg['password'],
                ],
            );

            return $test + ['saved' => true, 'setting' => $this->publicSetting($setting)];
        });
    }

    public function destroySettings(Connection $connection): JsonResponse
    {
        $connection->tabulationSetting?->delete();

        return response()->json(['success' => true]);
    }

    public function test(Connection $connection): JsonResponse
    {
        return $this->guard(fn () => $this->tab->test($this->creds($connection)));
    }

    // ── Análise ─────────────────────────────────────────────────────────────

    public function analyze(Request $request, Connection $connection): JsonResponse
    {
        [$from, $to] = $this->period($request);
        $cods = $this->cods($request);

        return $this->guard(fn () => $this->tab->analyze($this->creds($connection), $from, $to, $cods));
    }

    public function records(Request $request, Connection $connection): JsonResponse
    {
        [$from, $to] = $this->period($request);
        $f = $this->filters($request);
        $cods = $this->cods($request);

        return $this->guard(fn () => [
            'rows'  => $this->tab->records($this->creds($connection), $from, $to, $f['cod'] ?? null, $f['id'] ?? null, (int) config('tabulacoes.max_rows'), $cods),
            'limit' => (int) config('tabulacoes.max_rows'),
        ]);
    }

    public function export(Request $request, Connection $connection): StreamedResponse
    {
        [$from, $to] = $this->period($request);
        $f = $this->filters($request);
        $cods = $this->cods($request);
        $cfg = $this->creds($connection);

        @set_time_limit(600);
        $stamp = fn (string $dt) => str_replace([':', ' '], ['', '_'], substr($dt, 0, 16));

        return response()->streamDownload(function () use ($cfg, $from, $to, $f, $cods) {
            $out = fopen('php://output', 'w');
            try {
                $this->tab->exportCsv($cfg, $from, $to, $f['cod'] ?? null, $f['id'] ?? null, $out, $cods);
            } catch (Throwable $e) {
                fwrite($out, "\nERRO;" . str_replace(["\r", "\n"], ' ', $this->friendly($e)) . "\n");
            }
            fclose($out);
        }, "tabulacoes_{$stamp($from)}_a_{$stamp($to)}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ── Apoio ───────────────────────────────────────────────────────────────

    private function creds(Connection $connection): array
    {
        $setting = $connection->tabulationSetting;
        abort_unless($setting, 409, 'Configure o banco de dados deste servidor primeiro.');

        return $setting->credentials();
    }

    private function publicSetting(TabulationSetting $s): array
    {
        return [
            'host'     => $s->db_host,
            'port'     => $s->db_port,
            'database' => $s->db_database,
            'username' => $s->db_username,
            'hasPassword' => (string) $s->db_password !== '',
            'updated_at'  => $s->updated_at?->format('d/m/Y H:i'),
        ];
    }

    /** @return array{0: string, 1: string} */
    private function period(Request $request): array
    {
        $v = $request->validate([
            'from' => ['required', 'date_format:Y-m-d\TH:i'],
            'to'   => ['required', 'date_format:Y-m-d\TH:i', 'after_or_equal:from'],
        ], [
            'to.after_or_equal' => 'A data final precisa ser igual ou depois da inicial.',
        ]);

        return [str_replace('T', ' ', $v['from']) . ':00', str_replace('T', ' ', $v['to']) . ':59'];
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'cod' => ['nullable', 'string', 'max:100'],
            'id'  => ['nullable', 'string', 'max:100'],
        ]);
    }

    /**
     * Filtro de códigos de tabulação: "101, 205 ; 310" → ['101', '205', '310'].
     * "vazio" (ou "null") inclui os registros sem código.
     */
    private function cods(Request $request): array
    {
        $raw = (string) ($request->validate(['cods' => ['nullable', 'string', 'max:2000']])['cods'] ?? '');

        $list = [];
        foreach (preg_split('/[,;\s]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) as $c) {
            $list[] = in_array(mb_strtolower($c), ['vazio', 'null', '(vazio)'], true) ? TabulacaoService::NULL_COD : $c;
        }

        return array_slice(array_values(array_unique($list)), 0, 200);
    }

    private function guard(callable $fn): JsonResponse
    {
        @set_time_limit((int) config('tabulacoes.query_timeout_seconds') * 5 + 30);

        try {
            return response()->json(['success' => true] + $fn());
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage(), 'needsSetup' => $e->getStatusCode() === 409], $e->getStatusCode());
        } catch (Throwable $e) {
            return response()->json(['success' => false, 'message' => $this->friendly($e)], 422);
        }
    }

    private function friendly(Throwable $e): string
    {
        $m = $e->getMessage();

        return match (true) {
            str_contains($m, '[1045]') => 'Usuário ou senha do banco incorretos.',
            str_contains($m, '[1049]') => 'Esse banco (schema) não existe no servidor.',
            str_contains($m, '[1044]') => 'Esse usuário não tem acesso a esse banco (schema).',
            str_contains($m, '[2002]'), str_contains($m, '[2006]'), str_contains($m, 'timed out') => 'Não foi possível conectar no servidor do banco (host/porta inacessível ou bloqueado por firewall/VPN).',
            str_contains($m, '[1142]') => 'O usuário do banco não tem permissão de leitura nessa tabela.',
            str_contains($m, '3024'), str_contains($m, 'max_statement_time'), str_contains($m, '1969') => 'A consulta passou do tempo limite. Tente um período menor.',
            // Mensagens do Laravel trazem o SQL inteiro; fica só a primeira parte.
            default => preg_replace('/\s*\(Connection: .*$/s', '', $m),
        };
    }
}

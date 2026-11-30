<?php

namespace App\Services\Tabulacoes;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Análise da tabela de tabulações (tabulacaooper) no banco MySQL/MariaDB configurado para o servidor.
 *
 * Os dados do banco vêm da configuração do servidor (TabulationSetting, senha
 * criptografada) ou, no teste de conexão, do formulário; a conexão é aberta e
 * fechada a cada operação.
 *
 * Segurança: sessão aberta em modo somente leitura, tempo máximo por consulta,
 * e tabela/colunas fixas na config — da tela só chegam datas e filtros, sempre
 * como parâmetros (bindings).
 *
 * $cfg = ['host' => ..., 'port' => ..., 'database' => ..., 'username' => ..., 'password' => ...]
 */
class TabulacaoService
{
    /** Valor do filtro que significa "código de tabulação vazio (NULL)". */
    public const NULL_COD = '__NULL__';

    private ?string $openName = null;

    public function connect(array $cfg): Connection
    {
        $name    = 'tab_' . substr(sha1($cfg['host'] . '|' . $cfg['port'] . '|' . $cfg['username'] . '|' . ($cfg['database'] ?? '')), 0, 12);
        $timeout = (int) config('tabulacoes.query_timeout_seconds');

        config(["database.connections.{$name}" => [
            'driver'    => 'mysql',
            'host'      => $cfg['host'],
            'port'      => (int) $cfg['port'],
            'database'  => (string) ($cfg['database'] ?? ''),
            'username'  => $cfg['username'],
            'password'  => (string) ($cfg['password'] ?? ''),
            'charset'   => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix'    => '',
            'strict'    => false,
            'options'   => [
                PDO::ATTR_TIMEOUT => (int) config('tabulacoes.connect_timeout'),
            ],
        ]]);

        DB::purge($name);
        $conn = DB::connection($name);
        $conn->getPdo(); // conecta já, para o erro aparecer aqui
        $this->openName = $name;

        // Só leitura + limite de tempo (MySQL e MariaDB usam comandos diferentes;
        // o que o servidor não conhecer é ignorado).
        foreach ([
            'SET SESSION TRANSACTION READ ONLY',
            'SET SESSION MAX_EXECUTION_TIME=' . ($timeout * 1000),
            'SET SESSION max_statement_time=' . $timeout,
        ] as $sql) {
            try {
                $conn->statement($sql);
            } catch (Throwable) {
                // não suportado neste servidor
            }
        }

        return $conn;
    }

    /** Fecha a conexão e apaga a configuração dela (nada fica para trás). */
    public function close(): void
    {
        if ($this->openName) {
            DB::purge($this->openName);
            config(["database.connections.{$this->openName}" => null]);
            $this->openName = null;
        }
    }

    /**
     * Testa a conexão. Se o banco (schema) não foi informado, procura em quais
     * schemas existe a tabela; com um só, já usa ele.
     */
    public function test(array $cfg): array
    {
        $table = config('tabulacoes.table');

        try {
            $conn    = $this->connect($cfg);
            $version = (string) $conn->selectOne('SELECT VERSION() AS v')->v;

            $schema = trim((string) ($cfg['database'] ?? ''));
            if ($schema === '') {
                $found = array_map(fn ($r) => $r->s, $conn->select(
                    'SELECT TABLE_SCHEMA AS s FROM information_schema.TABLES WHERE TABLE_NAME = ? ORDER BY TABLE_SCHEMA',
                    [$table],
                ));
                if (! $found) {
                    throw new RuntimeException("Conectou, mas não encontrei a tabela \"{$table}\" em nenhum banco que esse usuário enxerga.");
                }
                if (count($found) > 1) {
                    return ['version' => $version, 'needsDatabase' => true, 'databases' => $found];
                }
                $schema = $found[0];
            }

            $cols = array_map(fn ($c) => ['name' => $c->name, 'type' => $c->type], $conn->select(
                'SELECT COLUMN_NAME AS name, DATA_TYPE AS type FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
                [$schema, $table],
            ));
            if (! $cols) {
                throw new RuntimeException("Conectou, mas a tabela \"{$table}\" não existe no banco \"{$schema}\".");
            }

            $names   = array_map('strtolower', array_column($cols, 'name'));
            $missing = array_values(array_filter(
                [config('tabulacoes.col_date'), config('tabulacoes.col_tab'), config('tabulacoes.col_id')],
                fn ($c) => ! in_array(strtolower($c), $names, true),
            ));
            if ($missing) {
                throw new RuntimeException('A tabela existe, mas faltam as colunas: ' . implode(', ', $missing) . '.');
            }

            $approx = $conn->selectOne(
                'SELECT TABLE_ROWS AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
                [$schema, $table],
            );
            $indexed = count($conn->select(
                'SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ? AND SEQ_IN_INDEX = 1',
                [$schema, $table, config('tabulacoes.col_date')],
            )) > 0;

            return [
                'version'     => $version,
                'database'    => $schema,
                'columns'     => $cols,
                'approxRows'  => $approx ? (int) $approx->n : null,
                'dateIndexed' => $indexed,
            ];
        } finally {
            $this->close();
        }
    }

    /** Números do período: totais, por código de tabulação, linha do tempo e IDs repetidos. */
    public function analyze(array $cfg, string $from, string $to, array $cods = []): array
    {
        try {
            $conn = $this->connect($cfg);
            [$t, $d, $k, $i] = $this->idents();
            [$where, $bind] = $this->baseWhere($from, $to, $cods);

            $start = microtime(true);

            $totals = $conn->selectOne(
                "SELECT COUNT(*) AS total, COUNT(DISTINCT {$i}) AS ids, COUNT(DISTINCT {$k}) AS tabs, MIN({$d}) AS first, MAX({$d}) AS last FROM {$t} WHERE {$where}",
                $bind,
            );

            $byTab = $conn->select(
                "SELECT {$k} AS cod, COUNT(*) AS total, COUNT(DISTINCT {$i}) AS ids, MIN({$d}) AS first, MAX({$d}) AS last
                 FROM {$t} WHERE {$where} GROUP BY {$k} ORDER BY total DESC LIMIT " . (int) config('tabulacoes.max_rows'),
                $bind,
            );

            // Até 3 dias: por hora; mais que isso: por dia.
            $hourly = (strtotime($to) - strtotime($from)) <= 3 * 86400;
            $bucket = $hourly ? "DATE_FORMAT({$d}, '%Y-%m-%d %H:00')" : "DATE_FORMAT({$d}, '%Y-%m-%d')";
            $timeline = $conn->select(
                "SELECT {$bucket} AS bucket, COUNT(*) AS total FROM {$t} WHERE {$where} GROUP BY bucket ORDER BY bucket",
                $bind,
            );

            $repeated = $conn->select(
                "SELECT {$i} AS id, COUNT(*) AS total, COUNT(DISTINCT {$k}) AS tabs, MIN({$d}) AS first, MAX({$d}) AS last
                 FROM {$t} WHERE {$where} GROUP BY {$i} HAVING COUNT(*) > 1 ORDER BY total DESC LIMIT 100",
                $bind,
            );

            return [
                'totals'   => [
                    'total' => (int) $totals->total,
                    'ids'   => (int) $totals->ids,
                    'tabs'  => (int) $totals->tabs,
                    'first' => $totals->first,
                    'last'  => $totals->last,
                ],
                'byTab'    => array_map(fn ($r) => [
                    'cod' => $r->cod, 'total' => (int) $r->total, 'ids' => (int) $r->ids, 'first' => $r->first, 'last' => $r->last,
                ], $byTab),
                'timeline' => [
                    'unit'   => $hourly ? 'hour' : 'day',
                    'points' => array_map(fn ($r) => ['bucket' => $r->bucket, 'total' => (int) $r->total], $timeline),
                ],
                'repeated' => array_map(fn ($r) => [
                    'id' => $r->id, 'total' => (int) $r->total, 'tabs' => (int) $r->tabs, 'first' => $r->first, 'last' => $r->last,
                ], $repeated),
                'ms' => (int) round((microtime(true) - $start) * 1000),
            ];
        } finally {
            $this->close();
        }
    }

    /** Registros do período (todas as colunas), com filtro opcional por código e/ou id. */
    public function records(array $cfg, string $from, string $to, ?string $cod, ?string $id, int $limit, array $cods = []): array
    {
        try {
            $conn = $this->connect($cfg);
            [$sql, $bind] = $this->recordsQuery($from, $to, $cod, $id, $cods);

            return array_map(fn ($r) => (array) $r, $conn->select($sql . ' LIMIT ' . max(1, $limit), $bind));
        } finally {
            $this->close();
        }
    }

    /** Exporta os registros em CSV (;), linha a linha, sem carregar tudo na memória. */
    public function exportCsv(array $cfg, string $from, string $to, ?string $cod, ?string $id, $out, array $cods = []): int
    {
        try {
            $conn = $this->connect($cfg);
            $conn->getPdo()->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
            [$sql, $bind] = $this->recordsQuery($from, $to, $cod, $id, $cods);

            $n   = 0;
            $max = (int) config('tabulacoes.max_export_rows');
            fwrite($out, "\xEF\xBB\xBF"); // BOM: o Excel abre com acentos certos

            foreach ($conn->cursor($sql . ' LIMIT ' . $max, $bind) as $row) {
                $row = (array) $row;
                if ($n === 0) {
                    fputcsv($out, array_keys($row), ';');
                }
                fputcsv($out, array_values($row), ';');
                $n++;
            }

            return $n;
        } finally {
            $this->close();
        }
    }

    /** @return array{0: string, 1: array} */
    private function recordsQuery(string $from, string $to, ?string $cod, ?string $id, array $cods = []): array
    {
        [$t, $d, $k, $i] = $this->idents();
        [$where, $bind] = $this->baseWhere($from, $to, $cods);
        $sql = "SELECT * FROM {$t} WHERE {$where}";

        if ($cod === self::NULL_COD) {
            $sql .= " AND {$k} IS NULL"; // registros sem código de tabulação
        } elseif ($cod !== null && $cod !== '') {
            $sql .= " AND {$k} = ?";
            $bind[] = $cod;
        }
        if ($id !== null && $id !== '') {
            $sql .= " AND {$i} = ?";
            $bind[] = $id;
        }

        return [$sql . " ORDER BY {$d} DESC", $bind];
    }

    /**
     * Período + filtro de códigos de tabulação (vale para toda a análise).
     * NULL_COD na lista inclui os registros sem código.
     *
     * @return array{0: string, 1: array}
     */
    private function baseWhere(string $from, string $to, array $cods): array
    {
        [, $d, $k] = $this->idents();
        $where = "{$d} BETWEEN ? AND ?";
        $bind  = [$from, $to];

        $values  = array_values(array_filter($cods, fn ($c) => $c !== self::NULL_COD));
        $withNull = in_array(self::NULL_COD, $cods, true);
        $parts = [];
        if ($values) {
            $parts[] = "{$k} IN (" . implode(',', array_fill(0, count($values), '?')) . ')';
            array_push($bind, ...$values);
        }
        if ($withNull) {
            $parts[] = "{$k} IS NULL";
        }
        if ($parts) {
            $where .= ' AND (' . implode(' OR ', $parts) . ')';
        }

        return [$where, $bind];
    }

    /** Tabela e colunas da config, entre crases e validadas. */
    private function idents(): array
    {
        return array_map(function ($name) {
            if (! preg_match('/^[A-Za-z0-9_]+$/', (string) $name)) {
                throw new RuntimeException("Nome de tabela/coluna inválido na configuração: {$name}");
            }

            return "`{$name}`";
        }, [
            config('tabulacoes.table'),
            config('tabulacoes.col_date'),
            config('tabulacoes.col_tab'),
            config('tabulacoes.col_id'),
        ]);
    }
}

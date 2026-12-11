<?php

namespace App\Services\LogGuide;

use App\Models\Connection;
use App\Services\SSH\SSHService;
use DateTimeImmutable;
use RuntimeException;

/**
 * Lê o log da API direto no servidor, via SSH, sem baixar o arquivo inteiro:
 *
 *  - findCall(): só os blocos de um CallID (um bloco vai do cabeçalho
 *    "… CallID: X" até o próximo cabeçalho — linhas de lista não trazem o
 *    CallID, por isso não dá para usar um simples grep);
 *  - daySummary(): o awk resume cada chamada do dia numa linha (método, rotas,
 *    HTTP, tempo do cliente, erro) e só esse resumo volta para o painel.
 *
 * Os comandos rodam depois do script de inicialização da conexão (ex.: sudo su -),
 * do mesmo jeito que o teste de conexão, para ter a mesma permissão de leitura.
 */
class RemoteLogService
{
    /**
     * Qualquer caractere visível (inclui @, +, /, =, #, aspas…), exceto espaço e
     * barra invertida: o awk -v interpreta "\" como escape. O valor vai sempre
     * citado com posixQuote(), então aspas não abrem brecha no shell.
     */
    public const CALLID_PATTERN = '/^[^\s\\\\\x00-\x1F\x7F]{1,200}$/u';

    private const BEGIN = '__LG_BEGIN__';
    private const END   = '__LG_END__';

    public function __construct(private readonly SSHService $ssh) {}

    public function resolvePath(DateTimeImmutable $date, ?string $pattern = null): string
    {
        $pattern = $pattern ?: (string) config('logguide.path_pattern');

        return preg_replace_callback('/\{([A-Za-z])\}/', fn ($m) => $date->format($m[1]), $pattern);
    }

    /** Texto bruto do log com todos os blocos do CallID (vazio = não encontrado). */
    public function findCall(Connection $connection, string $path, string $callId): string
    {
        if (! preg_match(self::CALLID_PATTERN, $callId)) {
            throw new RuntimeException('CallID inválido.');
        }

        return $this->runOnFile($connection, $path, $this->callScript($callId));
    }

    /** Uma linha por chamada do dia, já resumida no servidor. */
    public function daySummary(Connection $connection, string $path): array
    {
        $raw = $this->runOnFile($connection, $path, $this->summaryScript());

        return $this->parseSummary($raw);
    }

    // ── Scripts ─────────────────────────────────────────────────────────────

    public function callScript(string $callId): string
    {
        $max = (int) config('logguide.max_call_bytes');
        $id  = $this->posixQuote($callId);

        // RS aceita \r\n, \r e \n: algumas linhas do log vêm coladas com um \r solto.
        return "awk -v id={$id} 'BEGIN { RS = \"\\r\\n|\\r|\\n\" } { sub(/\\r\$/, \"\") } index(\$0, \") CallID: \") { p = index(\$0, \") CallID: \"); c = substr(\$0, p + 10); sub(/ +\$/, \"\", c); inb = (c == id) } inb' \"\$F\" | head -c {$max}";
    }

    public function summaryScript(): string
    {
        $max = (int) config('logguide.max_summary_bytes');

        return "awk '" . self::SUMMARY_AWK . "' \"\$F\" | head -c {$max}";
    }

    /**
     * Resumo por chamada. Saída: uma linha por CallID, campos separados por TAB:
     * callid, data, hora, ms início, ms fim, métodos, erro, teve retorno ao AGV,
     * e depois um campo por rota do cliente: rota \037 http \037 ms do cliente \037 recusou \037 mensagem.
     * (Sem aspas simples aqui dentro — o programa vai entre aspas simples no bash.)
     */
    private const SUMMARY_AWK = <<<'AWK'
BEGIN { CONVFMT = "%.3f"; OFMT = "%.3f"; RS = "\r\n|\r|\n" }
function tms(t,   a, n) { n = split(t, a, ":"); return ((a[1] * 3600 + a[2] * 60 + a[3]) * 1000) + (n > 3 ? ("0." a[4]) * 1000 : 0) }
function addep(c, ep) { if (index(SUBSEP eps[c] SUBSEP, SUBSEP ep SUBSEP) == 0) eps[c] = eps[c] (eps[c] == "" ? "" : SUBSEP) ep }
{ sub(/\r$/, "") }
index($0, ") CallID: ") {
    p2 = index($0, ") CallID: ")
    c = substr($0, p2 + 10); sub(/ +$/, "", c)
    p1 = index($0, ") (")
    label = substr($0, p1 + 3, p2 - p1 - 3)
    ms = tms($2)
    if (!(c in first)) { first[c] = ms; fdate[c] = $1; ftime[c] = substr($2, 1, 8); order[++nc] = c }
    last[c] = ms
    ep = ""
    if (match(label, /\[[^]]*\]/)) ep = substr(label, RSTART + 1, RLENGTH - 2)
    else if (match(label, /\) *- */)) { ep = substr(label, RSTART + RLENGTH); sub(/^Tratado/, "", ep); sub(/^ +/, "", ep); sub(/ +$/, "", ep) }
    blk = ""
    if (label ~ /^(INICIO|Tentativas|CamposValues)/) {
        if (match(label, /\([^()]*\)$/)) { m = substr(label, RSTART + 1, RLENGTH - 2); if (index("," meth[c] ",", "," m ",") == 0) meth[c] = meth[c] (meth[c] == "" ? "" : ",") m }
    }
    else if (label ~ /^(WebServer *\(Envio\)|Dados\[|URL\[|Header\[)/) { if (ep != "") { sent[c, ep] = ms; addep(c, ep) } }
    else if (label ~ /^WebServer *\(URL\)/) { if (ep != "") addep(c, ep) }
    else if (label ~ /^RetornoObj/) { blk = "obj"; if (ep != "") { recv[c, ep] = ms; addep(c, ep) } }
    else if (label ~ /^RetornoHeader/) { blk = "hdr" }
    else if (label ~ /^(Retorno\[|WebServer *\(Retorno)/) { ret[c] = 1; if (ep != "") addep(c, ep) }
    else if (label ~ /^Error/) { blk = "err" }
    cc = c; cep = ep
    next
}
/\) Type: / { next }
blk == "hdr" { r = $0; sub(/^.*\) +/, "", r); if (match(r, /[0-9][0-9][0-9]/)) st[cc, cep] = substr(r, RSTART, 3); blk = ""; next }
blk == "obj" {
    if ($0 ~ /"(Sucesso|sucesso|success)" *: *false/) {
        fail[cc, cep] = 1
        if (match($0, /"(Mensagem|mensagem|message|Message|msgRetorno|msgInsucesso)" *: *"[^"]*"/)) { s = substr($0, RSTART, RLENGTH); sub(/^[^:]*: *"/, "", s); sub(/"$/, "", s); gsub(/\t/, " ", s); fmsg[cc, cep] = substr(s, 1, 300) }
    }
    next
}
blk == "err" {
    if (!(cc in err)) { r = $0; sub(/^[^)]*\)[^)]*\) +/, "", r); sub(/^(Erro|Exception) *: */, "", r); sub(/ in \/[^ ]*$/, "", r); gsub(/\t/, " ", r); if (r != "") err[cc] = substr(r, 1, 300) }
    next
}
END {
    for (i = 1; i <= nc; i++) {
        c = order[i]
        line = c "\t" fdate[c] "\t" ftime[c] "\t" first[c] "\t" last[c] "\t" meth[c] "\t" ((c in err) ? err[c] : "") "\t" ((c in ret) ? 1 : 0)
        n = split(eps[c], E, SUBSEP)
        for (j = 1; j <= n; j++) {
            e = E[j]
            el = (((c, e) in sent) && ((c, e) in recv)) ? recv[c, e] - sent[c, e] : ""
            line = line "\t" e "\037" st[c, e] "\037" el "\037" (((c, e) in fail) ? 1 : 0) "\037" fmsg[c, e]
        }
        print line
    }
}
AWK;

    // ── Execução ────────────────────────────────────────────────────────────

    private function runOnFile(Connection $connection, string $path, string $command): string
    {
        $file = $this->posixQuote($path);
        $body = "F={$file}\n"
            . "if [ ! -f \"\$F\" ]; then echo __LG_NOFILE__; elif [ ! -r \"\$F\" ]; then echo __LG_NOREAD__; else {$command}; fi";

        $out = $this->run($connection, $body);

        if (str_starts_with($out, '__LG_NOFILE__')) {
            throw new RuntimeException('Não existe log para esse dia neste servidor.');
        }
        if (str_starts_with($out, '__LG_NOREAD__')) {
            throw new RuntimeException('O usuário da conexão não tem permissão para ler o log. Configure o script de inicialização (ex.: sudo su -) na conexão.');
        }

        return $out;
    }

    protected function run(Connection $connection, string $body): string
    {
        $ssh = $this->ssh->connect($connection);
        $ssh->setTimeout((int) config('logguide.timeout'));

        $lines = array_values(array_filter(
            array_map('trim', $connection->startup_script_lines),
            fn (string $l) => $l !== '',
        ));
        $lines[] = 'echo ' . self::BEGIN;
        $lines[] = $body;
        $lines[] = 'echo ' . self::END;

        // Igual ao teste de conexão: o script vai pelo stdin do bash, então
        // um "sudo su -" no início executa o resto já com a permissão dele.
        $b64 = base64_encode(implode("\n", $lines));
        $out = (string) $ssh->exec("echo {$b64} | base64 -d | bash");
        $ssh->disconnect();

        $start = strpos($out, self::BEGIN . "\n");
        if ($start === false) {
            throw new RuntimeException('O servidor não executou a leitura do log (verifique o script de inicialização da conexão).');
        }
        $out = substr($out, $start + strlen(self::BEGIN) + 1);

        $end = strrpos($out, self::END);
        if ($end !== false) {
            $out = substr($out, 0, $end);
        }

        return $out;
    }

    /**
     * Aspas para o bash do servidor (Linux). Não usar escapeshellarg(): no
     * Windows — onde o painel roda — ele gera aspas duplas no padrão do cmd.exe.
     */
    private function posixQuote(string $value): string
    {
        return "'" . str_replace("'", "'\\''", $value) . "'";
    }

    // ── Resumo ──────────────────────────────────────────────────────────────

    public function parseSummary(string $raw): array
    {
        $calls = [];

        foreach (explode("\n", $raw) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $f = explode("\t", $line);
            if (count($f) < 8) {
                continue; // linha cortada pelo limite de tamanho
            }

            $endpoints = [];
            foreach (array_slice($f, 8) as $epField) {
                $p = explode("\x1F", $epField);
                if (($p[0] ?? '') === '') {
                    continue;
                }
                $endpoints[] = [
                    'endpoint'      => $p[0],
                    'status'        => isset($p[1]) && $p[1] !== '' ? (int) $p[1] : null,
                    'elapsed'       => isset($p[2]) && $p[2] !== '' ? max(0, (int) round((float) $p[2])) : null,
                    'clientFail'    => ($p[3] ?? '0') === '1',
                    'clientMessage' => ($p[4] ?? '') !== '' ? $p[4] : null,
                ];
            }

            $first = (float) $f[3];
            $last  = (float) $f[4];

            $calls[] = [
                'callid'    => $f[0],
                'date'      => $f[1],
                'time'      => $f[2],
                'duration'  => $last >= $first ? (int) round($last - $first) : null,
                'methods'   => $f[5] !== '' ? explode(',', $f[5]) : [],
                'errors'    => $f[6] !== '' ? [$f[6]] : [],
                'hasReturn' => $f[7] === '1',
                'endpoints' => $endpoints,
            ];
        }

        return $calls;
    }
}

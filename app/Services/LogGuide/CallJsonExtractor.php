<?php

namespace App\Services\LogGuide;

/**
 * Transforma os blocos do log de UMA chamada (CallID) no que o cliente pode
 * ver: para cada rota chamada, a URL, o código HTTP, o corpo enviado e o
 * retorno — nada além disso (sem cabeçalhos, Authorization ou blocos internos).
 *
 * Formato do log: "DD/MM/AAAA HH:MM:SS:micro (grupoA) (grupoB)  conteúdo". Um
 * bloco começa em "… CallID: X" e vem seguido de "Type: …". Algumas linhas
 * vêm coladas com um "\r" solto no meio — por isso a quebra aceita \r\n, \r e \n.
 */
class CallJsonExtractor
{
    private const MASK = '••••••••';

    /**
     * @return array{callid: string, date: ?string, time: ?string, method: ?string, crms: string[], exchanges: array}
     */
    public function extract(string $log, string $callId): array
    {
        $blocks = $this->blocks($log, $callId);

        $out = ['callid' => $callId, 'date' => null, 'time' => null, 'method' => null, 'crms' => [], 'exchanges' => []];
        $exchanges = [];
        $baseUrl = [];

        foreach ($blocks as $b) {
            $out['date'] ??= $b['date'];
            $out['time'] ??= $b['time'];
            $label = $b['label'];
            $text  = trim(implode("\n", $b['lines']));

            if (preg_match('/^(?:INICIO|Tentativas|CamposValues)\s*\(([^()]+)\)\s*$/i', $label, $m)) {
                $out['method'] ??= trim($m[1]);
            }

            if (preg_match('/^CamposValues\b/i', $label)) {
                foreach ($b['lines'] as $line) {
                    if (preg_match('/^crm\s*=>\s*(.*)$/i', trim($line), $m)) {
                        $out['crms'][] = mb_strtolower(trim($m[1]));
                    }
                }
                continue;
            }

            $route = $this->routeOf($label);
            if ($route === null) {
                continue;
            }

            if (preg_match('/^WebServer\s*\(URL\)/i', $label)) {
                $baseUrl[$route] = $text;
                continue;
            }

            if (preg_match('/^Dados\[[^\]]*\]\[([^\]]*)\]/i', $label, $m)) {
                $exchanges[] = [
                    'route' => $route, 'format' => strtoupper($m[1]) ?: null, 'url' => null, 'status' => null,
                    'sent' => $text, 'response' => null, 'sent_at' => $b['date'] . ' ' . $b['time'], 'received_at' => null,
                ];
                continue;
            }

            if (preg_match('/^URL\[/i', $label)) {
                $i = $this->open($exchanges, $route, 'url');
                if ($i === null) { // chamada sem corpo (ex.: GET): a URL abre a troca
                    $exchanges[] = ['route' => $route, 'format' => null, 'url' => null, 'status' => null, 'sent' => null, 'response' => null, 'sent_at' => $b['date'] . ' ' . $b['time'], 'received_at' => null];
                    $i = array_key_last($exchanges);
                }
                $exchanges[$i]['url'] = $text;
                continue;
            }

            if (preg_match('/^RetornoObj\[/i', $label)) {
                $i = $this->open($exchanges, $route, 'response');
                if ($i !== null) {
                    $exchanges[$i]['response'] = $text;
                    $exchanges[$i]['received_at'] = $b['date'] . ' ' . $b['time'];
                }
                continue;
            }

            if (preg_match('/^RetornoHeader\[/i', $label)) {
                $i = $this->open($exchanges, $route, 'status');
                if ($i !== null && preg_match('/\b(\d{3})\b/', $text, $m)) {
                    $exchanges[$i]['status'] = (int) $m[1];
                }
            }
        }

        foreach ($exchanges as &$e) {
            $e['url'] ??= isset($baseUrl[$e['route']]) ? rtrim($baseUrl[$e['route']], '/') . '/' . ltrim($e['route'], '/') : null;
            $e['sent'] = $this->clean($e['sent']);
            $e['response'] = $this->clean($e['response']);
        }

        $out['crms'] = array_values(array_unique($out['crms']));
        $out['exchanges'] = $exchanges;

        return $out;
    }

    // ── Blocos ──────────────────────────────────────────────────────────────

    private function blocks(string $log, string $callId): array
    {
        $blocks = [];
        $cur = null;

        foreach (preg_split('/\r\n|\r|\n/', $log) as $raw) {
            if (trim($raw) === '') {
                continue;
            }
            $p = $this->parseLine($raw);
            if ($p === null) {
                if ($cur !== null) {
                    $blocks[$cur]['lines'][] = rtrim($raw);
                }
                continue;
            }

            if (preg_match('/^CallID:\s*(.*)$/', $p['rest'], $m)) {
                $blocks[] = ['callid' => trim($m[1]), 'label' => $p['b'], 'date' => $p['date'], 'time' => $p['time'], 'lines' => []];
                $cur = array_key_last($blocks);
                continue;
            }
            if ($cur !== null && preg_match('/^Type:\s*(.*)$/', $p['rest'], $m) && trim($m[1]) === $blocks[$cur]['label']) {
                continue;
            }
            if ($cur !== null) {
                $blocks[$cur]['lines'][] = $p['rest'];
            }
        }

        return array_values(array_filter($blocks, fn ($b) => $b['callid'] === $callId));
    }

    /** @return array{date: string, time: string, a: string, b: string, rest: string}|null */
    private function parseLine(string $line): ?array
    {
        if (! preg_match('/^(\d{2}\/\d{2}\/\d{4})\s+(\d{2}:\d{2}:\d{2})(?:[:.,]\d+)?\s*/', $line, $m)) {
            return null;
        }
        $pos = strlen($m[0]);
        $g1 = $this->group($line, $pos);
        if ($g1 === null) {
            return null;
        }
        $pos = $g1[1];
        while (($line[$pos] ?? '') === ' ') {
            $pos++;
        }
        $g2 = $this->group($line, $pos);
        if ($g2 === null) {
            return null;
        }

        return ['date' => $m[1], 'time' => $m[2], 'a' => trim($g1[0]), 'b' => trim($g2[0]), 'rest' => trim(substr($line, $g2[1]))];
    }

    /** Grupo "( … )" com parênteses aninhados. @return array{0: string, 1: int}|null */
    private function group(string $s, int $pos): ?array
    {
        if (($s[$pos] ?? '') !== '(') {
            return null;
        }
        $depth = 0;
        for ($i = $pos, $n = strlen($s); $i < $n; $i++) {
            if ($s[$i] === '(') {
                $depth++;
            } elseif ($s[$i] === ')' && --$depth === 0) {
                return [substr($s, $pos + 1, $i - $pos - 1), $i + 1];
            }
        }

        return null;
    }

    private function routeOf(string $label): ?string
    {
        if (preg_match('/\[([^\]]+)\]/', $label, $m)) {
            return trim($m[1]);
        }
        if (preg_match('/\)\s*-\s*(?:Tratado)?\s*(.+)$/i', $label, $m)) {
            return trim($m[1]);
        }

        return null;
    }

    /** Última troca da rota que ainda não tem o campo preenchido. */
    private function open(array $exchanges, string $route, string $field): ?int
    {
        for ($i = count($exchanges) - 1; $i >= 0; $i--) {
            if ($exchanges[$i]['route'] === $route) {
                return $exchanges[$i][$field] === null ? $i : null;
            }
        }

        return null;
    }

    // ── Conteúdo ────────────────────────────────────────────────────────────

    /**
     * Devolve o texto EXATAMENTE como está no log (auditoria: nada de reformatar,
     * nem "206.40" virar "206.4"), só com valores de credenciais mascarados.
     */
    private function clean(?string $text): ?string
    {
        if ($text === null || $text === '') {
            return $text;
        }

        return $this->maskText($text);
    }

    private function maskText(string $text): string
    {
        // JSON: "senha": "x" / "token": 123  → valor mascarado, resto intacto
        $text = preg_replace(
            '/("[^"]*(?:pass|senha|secret|token|apikey|api_key|authorization|credential)[^"]*"\s*:\s*)("(?:[^"\\\\]|\\\\.)*"|[^,}\]\s]+)/i',
            '$1"' . self::MASK . '"',
            $text,
        );

        $text = preg_replace('/(Authorization\s*[:=]\s*(?:Basic|Bearer|Token)?\s*)\S+/i', '$1' . self::MASK, $text);

        // XML <senha>x</senha> e formulário senha=x&...
        $text = preg_replace('/(<([\w:.-]*(?:pass|senha|secret|token)[\w:.-]*)[^>]*>)[^<]*(<\/\2>)/i', '$1' . self::MASK . '$3', $text);

        return preg_replace('/((?:^|[&?])[\w.-]*(?:pass|senha|secret|token)[\w.-]*=)[^&\s]*/i', '$1' . self::MASK, $text);
    }
}

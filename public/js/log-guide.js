/*
 * Guia do Log — parser e renderização do log da API (tudo roda no navegador,
 * nada do log é enviado ao servidor).
 *
 * Formato de cada linha do log:
 *   DD/MM/AAAA HH:MM:SS:micro (grupo A) (grupo B)  conteúdo
 * Um bloco começa com a linha "(callid) (Bloco) CallID: <callid>", seguida de
 * "Type: <Bloco>"; as linhas seguintes são o conteúdo do bloco. Em listas o
 * grupo A/B traz o índice do item, por isso o agrupamento é por bloco, e não
 * por "linhas que contêm o CallID".
 */
(function (root, factory) {
    if (typeof module === 'object' && module.exports) module.exports = factory();
    else root.LogGuide = factory();
}(typeof self !== 'undefined' ? self : this, function () {
    'use strict';

    const STAGES = {
        1:   { n: '1', key: 's1',  title: 'AGV chama a API', desc: 'O que o AGV pediu e os campos que ele enviou.' },
        2:   { n: '2', key: 's2',  title: 'API escolhe o destino', desc: 'Para qual API do cliente a chamada foi enviada.' },
        3:   { n: '3', key: 's3',  title: 'Monta a requisição', desc: 'Como a requisição foi montada e o que foi enviado ao cliente.' },
        4:   { n: '4', key: 's4',  title: 'Cliente responde', desc: 'O que o cliente respondeu, sem nenhum tratamento.' },
        5:   { n: '5', key: 's5',  title: 'API devolve ao AGV', desc: 'A resposta tratada, exatamente como o AGV recebeu.' },
        err: { n: '!', key: 'err', title: 'Erros', desc: 'Erros registrados durante a chamada.' },
        x:   { n: '·', key: 'sx',  title: 'Outro' },
    };

    // Ordem importa: o primeiro que casar vence.
    const BLOCKS = [
        { re: /^INICIO\b/i,               stage: 1, name: 'INICIO (método)', title: 'Início da chamada',
          desc: 'Início da chamada: mostra qual método o AGV chamou (o nome entre parênteses).' },
        { re: /^Tentativas\b/i,           stage: 1, name: 'Tentativas (método)', title: 'Tentativa',
          desc: 'Número da tentativa dessa chamada. Acima de 1 indica que a chamada foi repetida.' },
        { re: /^CamposValues\b/i,         stage: 1, name: 'CamposValues (método)', title: 'Campos enviados pelo AGV',
          desc: 'Campos e valores exatamente como o AGV enviou para a API.' },
        { re: /^WebServer\s*\(URL\)/i,    stage: 2, name: 'WebServer (URL) - rota', title: 'Endereço da API do cliente',
          desc: 'Endereço base da API do cliente para onde a chamada vai ser enviada.' },
        { re: /^WebServer\s*\(Envio\)/i,  stage: 3, name: 'WebServer(Envio) - rota', title: 'Dados que serão enviados',
          desc: 'Os dados que serão enviados, já com os nomes de campo que o cliente espera.' },
        { re: /^Dados\[/i,                stage: 3, name: 'Dados[rota][formato]', title: 'Corpo da requisição',
          desc: 'O corpo da requisição exatamente como foi enviado (JSON, XML ou URL).' },
        { re: /^URL\[/i,                  stage: 3, name: 'URL[rota]', title: 'URL completa',
          desc: 'Endereço completo que foi chamado (base + rota).' },
        { re: /^Header\[/i,               stage: 3, name: 'Header[rota]', title: 'Cabeçalhos enviados',
          desc: 'Cabeçalhos enviados: autenticação, tipo de conteúdo e tamanho.' },
        { re: /^RetornoObj\[/i,           stage: 4, name: 'RetornoObj[rota]', title: 'Resposta do cliente',
          desc: 'A resposta do cliente exatamente como chegou, sem nenhum tratamento.' },
        { re: /^RetornoHeader\[/i,        stage: 4, name: 'RetornoHeader[rota]', title: 'Código HTTP do cliente',
          desc: 'Código HTTP que o cliente devolveu (200, 201, 400, 401, 500…).' },
        { re: /^Retorno\[/i,              stage: 5, name: 'Retorno[rota]-Array', title: 'Resposta em lista',
          desc: 'A resposta do cliente convertida em lista, campo a campo.' },
        { re: /^WebServer\s*\(Retorno\)/i, stage: 5, name: 'WebServer(Retorno) - Tratado', title: 'O que o AGV recebeu',
          desc: 'O que o AGV recebe: a resposta já tratada e formatada pela API.' },
        { re: /^Error\s*\(Geral\)/i,      stage: 'err', name: 'Error (Geral)', title: 'Erro geral',
          desc: 'Erro geral da chamada. O AGV recebe código 500 com essa mensagem.' },
        { re: /^Error\b/i,                stage: 'err', name: 'Error (método)', title: 'Erro no método',
          desc: 'Erro dentro do método. A mensagem diz o motivo.' },
    ];

    const OTHER = { stage: 'x', name: 'Outro', title: 'Outro bloco', desc: '' };

    function classify(label) {
        for (const b of BLOCKS) if (b.re.test(label)) return b;
        return OTHER;
    }

    // ── Parsing ────────────────────────────────────────────────────────────

    const TS_RE = /^(\d{2}\/\d{2}\/\d{4})\s+(\d{2}):(\d{2}):(\d{2})(?:[:.,](\d+))?\s*/;

    /** Lê um grupo "( … )" com parênteses aninhados a partir de pos. */
    function readGroup(s, pos) {
        if (s[pos] !== '(') return null;
        let depth = 0;
        for (let i = pos; i < s.length; i++) {
            if (s[i] === '(') depth++;
            else if (s[i] === ')' && --depth === 0) return { text: s.slice(pos + 1, i), end: i + 1 };
        }
        return null;
    }

    function parseLine(line) {
        const m = TS_RE.exec(line);
        if (!m) return null;
        const g1 = readGroup(line, m[0].length);
        if (!g1) return null;
        let pos = g1.end;
        while (line[pos] === ' ') pos++;
        const g2 = readGroup(line, pos);
        if (!g2) return null;
        const ms = ((+m[2]) * 3600 + (+m[3]) * 60 + (+m[4])) * 1000 + (m[5] ? Number('0.' + m[5]) * 1000 : 0);
        return {
            date: m[1],
            time: `${m[2]}:${m[3]}:${m[4]}`,
            ms,
            a: g1.text.trim(),
            b: g2.text.trim(),
            rest: line.slice(g2.end).replace(/^\s+/, '').replace(/\s+$/, ''),
        };
    }

    function newBlock(callid, label, p, lineNo) {
        return {
            callid, label, date: p.date, time: p.time, ms: p.ms, lineNo,
            info: classify(label), lines: [],
        };
    }

    function parse(text) {
        // \r solto também quebra linha: há logs com duas linhas coladas por um \r.
        const lines = String(text || '').split(/\r\n|\r|\n/);
        const blocks = [];
        let cur = null;

        for (let i = 0; i < lines.length; i++) {
            const raw = lines[i];
            if (!raw.trim()) continue;

            const p = parseLine(raw);
            if (!p) {
                // Linha sem data: continuação do bloco atual (ex.: JSON quebrado em várias linhas).
                if (cur) cur.lines.push({ text: raw.replace(/\s+$/, ''), idx: null });
                continue;
            }

            if (/^CallID:/i.test(p.rest)) {
                cur = newBlock(p.rest.replace(/^CallID:\s*/i, ''), p.b, p, i + 1);
                blocks.push(cur);
                continue;
            }

            if (cur && /^Type:/i.test(p.rest) && p.rest.replace(/^Type:\s*/i, '') === cur.label) continue;

            if (!cur) {
                cur = newBlock(p.a || '', p.b || '(sem cabeçalho)', p, i + 1);
                blocks.push(cur);
            }

            // Em listas o 1º grupo é o índice do item, ex.: "(1) (1)  Campo => valor".
            cur.lines.push({ text: p.rest, idx: /^\d+$/.test(p.a) ? p.a : null });
        }

        return blocks;
    }

    // ── Agrupamento por chamada ────────────────────────────────────────────

    function methodOf(label) {
        const m = /\(([^()]+)\)\s*$/.exec(label);
        return m ? m[1].trim() : null;
    }

    function endpointOf(label) {
        let m = /\[([^\]]+)\]/.exec(label);
        if (m) return m[1].trim();
        m = /\)\s*-\s*(?:Tratado)?\s*(.+)$/i.exec(label);
        return m ? m[1].trim() : null;
    }

    function blockText(b) {
        return b.lines.map(l => l.text).join('\n').trim();
    }

    function tryJson(s) {
        s = (s || '').trim();
        if (!/^[\[{]/.test(s) || s.length > 2_000_000) return undefined;
        try { return JSON.parse(s); } catch { return undefined; }
    }

    function summarize(call) {
        const methods = [], endpoints = new Map(), errors = [];
        let attempts = null, hasReturn = false;

        for (const b of call.blocks) {
            const st = b.info.stage;

            if (/^(INICIO|Tentativas|CamposValues)\b/i.test(b.label)) { // nem todo cliente loga o INICIO
                const m = methodOf(b.label);
                if (m && !methods.includes(m)) methods.push(m);
            }

            if (/^Tentativas\b/i.test(b.label)) {
                const m = /Tentativas\s*:\s*(\d+)/i.exec(blockText(b));
                if (m) attempts = Math.max(attempts || 0, +m[1]);
            }

            if (st === 'err') {
                const t = blockText(b).replace(/^(Erro|Exception)\s*:\s*/i, '');
                const clean = stripInternal(t);
                if (clean && !errors.includes(clean)) errors.push(clean);
            }

            if (st === 5) hasReturn = true;

            if (st === 2 || st === 3 || st === 4 || st === 5) {
                const ep = endpointOf(b.label);
                if (!ep) continue;
                if (!endpoints.has(ep)) endpoints.set(ep, { endpoint: ep, sentMs: null, recvMs: null, status: null, url: null, clientMessage: null, clientFail: false });
                const e = endpoints.get(ep);

                if (st === 3) e.sentMs = b.ms;
                if (/^URL\[/i.test(b.label)) e.url = blockText(b);
                if (/^RetornoObj\[/i.test(b.label)) {
                    e.recvMs = b.ms;
                    const j = tryJson(blockText(b));
                    if (j && typeof j === 'object' && !Array.isArray(j)) {
                        if (j.Sucesso === false || j.sucesso === false || j.success === false) e.clientFail = true;
                        e.clientMessage = j.Mensagem || j.mensagem || j.message || j.Message || null;
                    }
                }
                if (/^RetornoHeader\[/i.test(b.label)) {
                    const m = /\b(\d{3})\b/.exec(blockText(b));
                    if (m) e.status = +m[1];
                }
            }
        }

        const eps = [...endpoints.values()].map(e => ({
            ...e,
            elapsed: e.sentMs != null && e.recvMs != null && e.recvMs >= e.sentMs ? Math.round(e.recvMs - e.sentMs) : null,
        }));

        const verdict = verdictFrom(errors, eps, hasReturn);

        const first = call.blocks[0], last = call.blocks[call.blocks.length - 1];
        const duration = last.ms >= first.ms ? Math.round(last.ms - first.ms) : null;

        return { methods, endpoints: eps, errors, attempts, verdict, duration, date: first.date, time: first.time };
    }

    /** Mesma regra para a análise local e para o resumo vindo do servidor. */
    function verdictFrom(errors, endpoints, hasReturn) {
        if (errors.length || endpoints.some(e => e.status != null && e.status >= 400)) return 'erro';
        if (endpoints.some(e => e.clientFail)) return 'alerta';
        if (!hasReturn) return 'incompleto';
        return 'ok';
    }

    // ── Linha do tempo de uma chamada ──────────────────────────────────────

    /**
     * Quebra o tempo total da chamada em fases: entrada (AGV → API), e para
     * cada rota do cliente: montagem do envio, espera pelo cliente e tratamento
     * da resposta. Usa os horários (com microssegundos) dos próprios blocos.
     */
    function timelineOf(call) {
        const blocks = call.blocks;
        if (!blocks.length) return null;
        const t0 = blocks[0].ms;
        const tEnd = blocks[blocks.length - 1].ms;
        if (!(tEnd >= t0)) return null; // virou o dia no meio da chamada

        const rows = [];
        const firstOut = blocks.find(b => [2, 3, 4, 5].includes(b.info.stage));
        rows.push({ key: 's1', label: 'Entrada (AGV → API)', start: t0, end: firstOut ? firstOut.ms : tEnd });

        const order = [];
        const byEp = new Map();
        for (const b of blocks) {
            if (![2, 3, 4, 5].includes(b.info.stage)) continue;
            const ep = endpointOf(b.label);
            if (!ep) continue;
            if (!byEp.has(ep)) { byEp.set(ep, []); order.push(ep); }
            byEp.get(ep).push(b);
        }

        for (const ep of order) {
            const list = byEp.get(ep);
            const prep = list.filter(b => b.info.stage === 2 || b.info.stage === 3);
            const sent = prep.length ? prep[prep.length - 1].ms : null;
            const recvBlock = list.find(b => /^RetornoObj\[/i.test(b.label));
            const recv = recvBlock ? recvBlock.ms : null;
            const back = list.filter(b => b.info.stage === 5);
            const done = back.length ? back[back.length - 1].ms : null;

            if (prep.length) rows.push({ key: 's3', label: `Montagem · ${ep}`, start: prep[0].ms, end: sent });
            if (sent != null && recv != null) rows.push({ key: 's4', label: `Cliente · ${ep}`, start: sent, end: recv, client: true });
            if (recv != null && done != null) rows.push({ key: 's5', label: `Tratamento · ${ep}`, start: recv, end: done });
        }

        const errBlock = blocks.find(b => b.info.stage === 'err');
        if (errBlock) rows.push({ key: 'err', label: 'Erro registrado', start: errBlock.ms, end: errBlock.ms, marker: true });

        return { t0, total: Math.max(tEnd - t0, 0.001), rows };
    }

    function renderTimeline(call) {
        const tl = timelineOf(call);
        if (!tl || tl.rows.length < 2) return '';

        const pct = v => Math.min(100, Math.max(0, ((v - tl.t0) / tl.total) * 100));
        const bars = tl.rows.map(r => {
            const dur = Math.max(0, r.end - r.start);
            const left = pct(r.start);
            const width = r.marker ? 0 : Math.max(pct(r.end) - left, 0.6);
            const share = Math.round((dur / tl.total) * 100);
            const tip = r.marker ? `${r.label} aos ${fmtMs(Math.round(r.start - tl.t0))}` : `${r.label}: ${fmtMs(Math.round(dur))} (${share}% do total)`;
            return `
<div class="lg-tl-row lg-${r.key}" title="${esc(tip)}">
  <div class="lg-tl-label">${esc(r.label)}</div>
  <div class="lg-tl-track">
    ${r.marker
        ? `<span class="lg-tl-marker" style="left:${left}%"></span>`
        : `<span class="lg-tl-bar" style="left:${left}%;width:${width}%"></span>`}
  </div>
  <div class="lg-tl-val">${r.marker ? '' : fmtMs(Math.round(dur))}</div>
</div>`;
        }).join('');

        // Qual fase mais pesou — é a pergunta que essa visão responde.
        const longest = tl.rows.filter(r => !r.marker).sort((a, b) => (b.end - b.start) - (a.end - a.start))[0];
        const lShare = longest ? Math.round(((longest.end - longest.start) / tl.total) * 100) : 0;
        const insight = longest && lShare >= 40
            ? (longest.client
                ? `A maior parte do tempo (${lShare}%) foi <strong>esperando o cliente responder</strong>.`
                : `A fase mais longa foi <strong>${esc(longest.label)}</strong> (${lShare}% do tempo).`)
            : 'O tempo ficou bem distribuído entre as fases.';

        return `
<div class="lg-timeline">
  <div class="lg-tl-head"><span><i class="bi bi-bar-chart-steps"></i> Linha do tempo</span><span class="lg-muted">${insight}</span></div>
  ${bars}
  <div class="lg-tl-axis"><span>0</span><span>${fmtMs(Math.round(tl.total / 2))}</span><span>${fmtMs(Math.round(tl.total))}</span></div>
</div>`;
    }

    // ── Resumo do dia ──────────────────────────────────────────────────────

    /** Converte as linhas do resumo do servidor no mesmo formato da análise local. */
    function callsFromServer(rows) {
        return rows.map(r => {
            const summary = {
                methods: r.methods || [],
                endpoints: r.endpoints || [],
                errors: (r.errors || []).map(stripInternal),
                attempts: null,
                duration: r.duration,
                date: r.date,
                time: r.time,
            };
            summary.verdict = verdictFrom(summary.errors, summary.endpoints, !!r.hasReturn);
            return { callid: r.callid, blocks: [], summary, remote: true };
        });
    }

    function percentile(sorted, p) {
        if (!sorted.length) return null;
        const i = Math.min(sorted.length - 1, Math.ceil((p / 100) * sorted.length) - 1);
        return sorted[Math.max(0, i)];
    }

    function daySummary(calls) {
        const byVerdict = { ok: 0, erro: 0, alerta: 0, incompleto: 0 };
        const hours = Array.from({ length: 24 }, () => ({ ok: 0, problema: 0 }));
        const methods = new Map(), routes = new Map(), errors = new Map();
        const clientTimes = [];
        let refusedCalls = 0;

        for (const c of calls) {
            const s = c.summary;
            byVerdict[s.verdict] = (byVerdict[s.verdict] || 0) + 1;
            if (s.endpoints.some(e => e.clientFail)) refusedCalls++;
            const problem = s.verdict === 'erro' || s.verdict === 'alerta';

            const h = parseInt((s.time || '').slice(0, 2), 10);
            if (h >= 0 && h < 24) hours[h][problem ? 'problema' : 'ok']++;

            for (const m of (s.methods.length ? s.methods : ['(sem método)'])) {
                if (!methods.has(m)) methods.set(m, { name: m, total: 0, problems: 0, durations: [] });
                const e = methods.get(m);
                e.total++; if (problem) e.problems++;
                if (s.duration != null) e.durations.push(s.duration);
            }

            for (const ep of s.endpoints) {
                if (!routes.has(ep.endpoint)) routes.set(ep.endpoint, { name: ep.endpoint, total: 0, statuses: new Map(), refused: 0, times: [] });
                const r = routes.get(ep.endpoint);
                r.total++;
                if (ep.status != null) r.statuses.set(ep.status, (r.statuses.get(ep.status) || 0) + 1);
                if (ep.clientFail) r.refused++;
                if (ep.elapsed != null) { r.times.push(ep.elapsed); clientTimes.push(ep.elapsed); }
            }

            const reasons = s.errors.length ? s.errors : s.endpoints.filter(e => e.clientFail && e.clientMessage).map(e => e.clientMessage);
            for (const msg of reasons.slice(0, 1)) {
                const k = String(msg).trim();
                if (!k) continue;
                if (!errors.has(k)) errors.set(k, { message: k, count: 0, sample: c.callid });
                errors.get(k).count++;
            }
        }

        const avg = a => a.length ? Math.round(a.reduce((x, y) => x + y, 0) / a.length) : null;
        clientTimes.sort((a, b) => a - b);

        return {
            total: calls.length,
            byVerdict,
            refusedCalls,
            hours,
            clientAvg: avg(clientTimes),
            clientP95: percentile(clientTimes, 95),
            methods: [...methods.values()].map(m => ({ ...m, avg: avg(m.durations) })).sort((a, b) => b.total - a.total),
            routes: [...routes.values()].map(r => {
                const t = r.times.slice().sort((a, b) => a - b);
                return { ...r, avg: avg(t), p95: percentile(t, 95), statuses: [...r.statuses.entries()].sort((a, b) => b[1] - a[1]) };
            }).sort((a, b) => (b.p95 ?? -1) - (a.p95 ?? -1)),
            errors: [...errors.values()].sort((a, b) => b.count - a.count),
        };
    }

    function groupCalls(blocks) {
        const map = new Map();
        for (const b of blocks) {
            const key = b.callid || '(sem CallID)';
            if (!map.has(key)) map.set(key, { callid: key, blocks: [] });
            map.get(key).blocks.push(b);
        }
        const calls = [...map.values()];
        for (const c of calls) c.summary = summarize(c);
        return calls;
    }

    // ── Segurança na exibição ──────────────────────────────────────────────

    const MASK = '••••••••';

    /** Esconde credenciais (Authorization, token, senha…) antes de mostrar. */
    function maskSecrets(s) {
        return String(s)
            .replace(/(Authorization\s*["']?\s*[:=]>?\s*["']?\s*(?:Basic|Bearer|Token|Digest)?\s*)[^\s"',}]+/gi, '$1' + MASK)
            .replace(/(["']?)\b(senha|password|passwd|pass|pwd|token|access_token|refresh_token|id_token|client_secret|secret|apikey|api_key|x-api-key)\1(\s*(?:=>|:|=)\s*["']?)([^\s"',}&<]+)/gi,
                (all, q, key, sep) => `${q}${key}${q}${sep}${MASK}`);
    }

    /** Tira caminhos internos de arquivo das mensagens de erro ("… in /var/www/…php:605"). */
    function stripInternal(s) {
        return String(s)
            .replace(/\s+in\s+(?:[A-Za-z]:)?[\\/][^\s]*\.(?:php|ts|js)(?::\d+)?/gi, '')
            .replace(/(?:[A-Za-z]:)?(?:[\\/][\w.\-]+){2,}\.(?:php|ts|js)(?::\d+)?/gi, '[arquivo interno]')
            .trim();
    }

    function clean(s) {
        return stripInternal(maskSecrets(s));
    }

    // ── Renderização (HTML) ────────────────────────────────────────────────

    function esc(s) {
        return String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    function stageOf(b) { return STAGES[b.info.stage] || STAGES.x; }

    function renderLines(b) {
        const text = blockText(b);
        const json = tryJson(text);
        if (json !== undefined && b.lines.length <= 3) {
            return `<pre class="lg-pre lg-json">${esc(clean(JSON.stringify(json, null, 2)))}</pre>`;
        }

        const distinctIdx = new Set(b.lines.map(l => l.idx).filter(Boolean));
        const showIdx = distinctIdx.size > 1;
        let lastIdx = null;
        const out = [];

        for (const l of b.lines) {
            if (showIdx && l.idx && l.idx !== lastIdx) {
                out.push(`<span class="lg-item">— item ${esc(l.idx)} —</span>`);
                lastIdx = l.idx;
            }
            const t = clean(l.text);
            const kv = /^(.*?)\s=>\s?(.*)$/.exec(t);
            if (kv) out.push(`<span class="lg-k">${esc(kv[1])}</span> <span class="lg-op">=&gt;</span> <span class="lg-v">${kv[2] === '' ? '<span class="lg-empty">(vazio)</span>' : esc(kv[2])}</span>`);
            else out.push(esc(t));
        }

        // Blocos só de cabeçalho (ex.: INICIO) não têm conteúdo: não mostra caixa vazia.
        return out.length ? `<pre class="lg-pre">${out.join('\n')}</pre>` : '<div style="height:.5rem"></div>';
    }

    /** Quantas linhas o conteúdo do bloco ocupa (para decidir se recolhe). */
    function contentLines(b) {
        const json = tryJson(blockText(b));
        return json !== undefined && b.lines.length <= 3 ? JSON.stringify(json, null, 2).split('\n').length : b.lines.length;
    }

    /**
     * Um bloco do log. opts.titled: título em português + nome original menor;
     * opts.collapse: conteúdo longo começa recolhido ("mostrar N linhas").
     */
    function renderBlock(b, opts = {}) {
        const st = stageOf(b);
        const ep = endpointOf(b.label);
        const n = contentLines(b);
        const body = renderLines(b);
        const collapsed = opts.collapse && n > (opts.collapseOver || 14);

        const head = opts.titled
            ? `<span class="lg-dot" title="${esc(st.title)}">${st.n}</span>
    <span class="lg-block-title">${esc(b.info.title || b.label)}${ep && b.info.stage !== 1 ? ` <span class="lg-block-ep">· ${esc(ep)}</span>` : ''}</span>
    <code class="lg-label lg-label-sm" title="Nome do bloco no log">${esc(clean(b.label))}</code>`
            : `<span class="lg-dot" title="${esc(st.title)}">${st.n}</span>
    <code class="lg-label">${esc(clean(b.label))}</code>`;

        return `
<div class="lg-block lg-${st.key}">
  <div class="lg-block-head">
    ${head}
    ${opts.showCallid ? `<span class="lg-callid">${esc(b.callid)}</span>` : ''}
    <span class="lg-time">${esc(b.date)} ${esc(b.time)}</span>
  </div>
  ${b.info.desc ? `<div class="lg-block-desc">${esc(b.info.desc)}</div>` : ''}
  ${collapsed ? `<details class="lg-more"><summary><i class="bi bi-chevron-right"></i> Mostrar conteúdo <span class="lg-muted">(${n} linhas)</span></summary>${body}</details>` : body}
</div>`;
    }

    function verdictBadge(v) {
        const map = {
            ok:         ['ok',     'bi-check-circle-fill',        'OK'],
            erro:       ['erro',   'bi-x-circle-fill',            'Erro'],
            alerta:     ['alerta', 'bi-exclamation-triangle-fill','Cliente recusou'],
            incompleto: ['inc',    'bi-hourglass-split',          'Incompleta'],
        };
        const [cls, icon, text] = map[v] || map.incompleto;
        return `<span class="lg-verdict lg-v-${cls}"><i class="bi ${icon}"></i> ${text}</span>`;
    }

    function statusClass(code) {
        if (code == null) return '';
        if (code < 300) return 'lg-http-ok';
        if (code < 500) return 'lg-http-warn';
        return 'lg-http-err';
    }

    function fmtMs(ms) {
        if (ms == null) return '—';
        return ms < 1000 ? `${ms} ms` : `${(ms / 1000).toFixed(ms < 10000 ? 2 : 1).replace('.', ',')} s`;
    }

    /** Frase curta que explica o resultado da chamada. */
    function verdictSentence(s) {
        const fail = s.endpoints.find(e => e.clientFail);
        const bad = s.endpoints.find(e => e.status != null && e.status >= 400);
        if (s.errors.length) return `O AGV recebeu <strong>erro</strong>: ${esc(s.errors[0])}`;
        if (bad) return `O cliente respondeu <strong>HTTP ${bad.status}</strong> na rota <code>${esc(bad.endpoint)}</code>.`;
        if (fail) return `O cliente <strong>recusou</strong> o pedido${fail.clientMessage ? `: ${esc(clean(fail.clientMessage))}` : ''}.`;
        if (s.verdict === 'incompleto') return 'A chamada não chegou à etapa de devolver a resposta ao AGV (pode estar incompleta no log).';
        return 'A chamada passou por todas as etapas e o AGV recebeu a resposta.';
    }

    function renderCallDetail(call, opts = {}) {
        const s = call.summary;

        // ── 1. Cabeçalho: o que é, quando, e como terminou
        const chip = (icon, label, value) => value ? `<div class="la-chip"><span><i class="bi ${icon}"></i> ${label}</span><strong>${value}</strong></div>` : '';
        const header = `
<header class="la-head la-v-${s.verdict}">
  <div class="la-head-top">
    <div>
      <div class="la-eyebrow">Chamada analisada${opts.context ? ` · ${esc(opts.context)}` : ''}</div>
      <div class="la-callid"><code>${esc(call.callid)}</code>
        <button type="button" class="lg-copy" data-copy="${esc(call.callid)}" title="Copiar CallID"><i class="bi bi-clipboard"></i></button>
      </div>
    </div>
    ${verdictBadge(s.verdict)}
  </div>
  <p class="la-sentence">${verdictSentence(s)}</p>
  <div class="la-chips">
    ${chip('bi-calendar3', 'Data e hora', `${esc(s.date)} ${esc(s.time)}`)}
    ${chip('bi-box-arrow-in-right', 'Método do AGV', s.methods.map(esc).join(', ') || '—')}
    ${chip('bi-stopwatch', 'Tempo total', fmtMs(s.duration))}
    ${s.attempts ? chip('bi-arrow-repeat', 'Tentativa', String(s.attempts)) : ''}
  </div>
</header>`;

        // ── 2. Resumo por rota do cliente
        const routes = s.endpoints.length ? `
<section class="la-sec">
  <h4 class="la-sec-title"><i class="bi bi-signpost-2"></i> Chamadas ao cliente</h4>
  <div class="la-routes">${s.endpoints.map(e => `
    <div class="la-route">
      <div class="la-route-name"><code>${esc(e.endpoint)}</code></div>
      <div class="la-route-facts">
        ${e.status != null ? `<span class="lg-http ${statusClass(e.status)}">HTTP ${e.status}</span>` : '<span class="lg-http">sem resposta</span>'}
        ${e.elapsed != null ? `<span class="la-fact"><i class="bi bi-hourglass-split"></i> respondeu em <strong>${fmtMs(e.elapsed)}</strong></span>` : ''}
        ${e.clientFail ? `<span class="lg-http lg-http-warn">Sucesso = false${e.clientMessage ? ': ' + esc(clean(e.clientMessage)) : ''}</span>` : ''}
      </div>
    </div>`).join('')}
  </div>
</section>` : '';

        // ── 3. Linha do tempo
        const tl = renderTimeline(call);
        const timeline = tl ? `<section class="la-sec">${tl}</section>` : '';

        // ── 4. Passo a passo, agrupado pelas 5 etapas (e erros)
        const order = [1, 2, 3, 4, 5, 'err', 'x'];
        const steps = order.map(key => {
            const blocks = call.blocks.filter(b => b.info.stage === key);
            if (!blocks.length) return '';
            const st = STAGES[key];
            return `
  <div class="la-step lg-${st.key}">
    <div class="la-step-head">
      <span class="lg-dot">${st.n}</span>
      <div><strong>${esc(st.title)}</strong>${st.desc ? `<small>${esc(st.desc)}</small>` : ''}</div>
      <span class="la-step-count">${blocks.length} bloco${blocks.length === 1 ? '' : 's'}</span>
    </div>
    <div class="lg-blocks">${blocks.map(b => renderBlock(b, { titled: true, collapse: true })).join('')}</div>
  </div>`;
        }).join('');

        const missing = [1, 2, 3, 4, 5].filter(n => !call.blocks.some(b => b.info.stage === n));
        const missingNote = missing.length && call.blocks.length
            ? `<p class="la-note"><i class="bi bi-info-circle"></i> Etapas sem registro no log: ${missing.map(n => `<strong>${n} · ${esc(STAGES[n].title)}</strong>`).join(', ')}.</p>`
            : '';

        return `
<div class="la-call">
  ${header}
  ${routes}
  ${timeline}
  <section class="la-sec">
    <h4 class="la-sec-title"><i class="bi bi-list-ol"></i> Passo a passo no log</h4>
    ${missingNote}
    ${steps}
  </section>
</div>`;
    }

    return {
        STAGES, BLOCKS, classify, parseLine, parse, groupCalls, summarize,
        maskSecrets, stripInternal, esc, renderBlock, renderCallDetail, verdictBadge,
        statusClass, fmtMs, verdictFrom, timelineOf, renderTimeline, callsFromServer, daySummary,
    };
}));

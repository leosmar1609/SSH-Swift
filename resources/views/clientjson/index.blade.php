@extends('layouts.app')

@section('title', 'Consulta de JSONs')

@push('styles')
<style>
    .cj-card { padding: 1.2rem 1.3rem; }
    .cj-form { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, .8fr) minmax(0, 1.6fr) auto; gap: .75rem; align-items: end; }
    .cj-field { display: flex; flex-direction: column; gap: .35rem; margin: 0; }
    .cj-field > span { font-size: 12px; font-weight: 600; color: var(--lp-text-muted); }
    .cj-mono { font-family: 'JetBrains Mono', monospace; }
    .cj-status { margin-top: .85rem; font-size: 13px; color: var(--lp-text-muted); min-height: 1.2rem; display: flex; align-items: center; gap: .45rem; }
    .cj-status.is-err { color: #fca5a5; }

    .cj-head { margin-top: 1.5rem; padding: 1.1rem 1.25rem; display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; flex-wrap: wrap; }
    .cj-eyebrow { font-size: 11px; font-weight: 600; letter-spacing: .7px; text-transform: uppercase; color: var(--lp-text-subtle); }
    .cj-callid { font-size: 17px; font-weight: 600; color: #fff; word-break: break-all; }
    .cj-meta { display: flex; flex-wrap: wrap; gap: .4rem 1.1rem; margin-top: .45rem; font-size: 13px; color: var(--lp-text-muted); }
    .cj-meta strong { color: var(--lp-text); }

    .cj-route { margin-top: 1rem; padding: 0; overflow: hidden; }
    .cj-route-head { display: flex; align-items: center; gap: .6rem; flex-wrap: wrap; padding: .8rem 1.1rem; border-bottom: 1px solid var(--lp-border-muted); background: rgba(255,255,255,.025); }
    .cj-route-head .cj-num { width: 24px; height: 24px; border-radius: 8px; display: inline-flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 800; color: #fff; background: var(--lp-grad); flex-shrink: 0; }
    .cj-route-name { font-family: 'JetBrains Mono', monospace; font-size: 13px; color: var(--lp-text); word-break: break-all; }
    .cj-http { font-family: 'JetBrains Mono', monospace; font-size: 11.5px; padding: .1rem .5rem; border-radius: 6px; background: rgba(139,148,158,.15); color: var(--lp-text-muted); }
    .cj-http.ok { background: rgba(52,211,153,.14); color: #6ee7b7; }
    .cj-http.warn { background: rgba(251,191,36,.14); color: #fcd34d; }
    .cj-http.err { background: rgba(248,113,113,.14); color: #fca5a5; }
    .cj-url { padding: .6rem 1.1rem; font-size: 12.5px; color: var(--lp-text-muted); border-bottom: 1px solid var(--lp-border-muted); word-break: break-all; }
    .cj-url code { color: var(--lp-text); background: none; padding: 0; }
    .cj-panes { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
    .cj-pane + .cj-pane { border-left: 1px solid var(--lp-border-muted); }
    .cj-pane-head { display: flex; align-items: center; gap: .5rem; padding: .55rem 1.1rem; font-size: 12px; font-weight: 700; letter-spacing: .5px; text-transform: uppercase; color: var(--lp-text-muted); }
    .cj-pane-head small { font-weight: 400; text-transform: none; letter-spacing: 0; color: var(--lp-text-subtle); }
    .cj-pane-head button { margin-left: auto; }
    .cj-pre { margin: 0; padding: .2rem 1.1rem 1rem; max-height: 460px; overflow: auto; font-family: 'JetBrains Mono', monospace; font-size: 12px; line-height: 1.6; color: #a5d6ff; white-space: pre-wrap; word-break: break-word; }
    .cj-pre .k { color: #79c0ff; } .cj-pre .s { color: #a5d6ff; } .cj-pre .n { color: #ffa657; } .cj-pre .b { color: #ff7b72; } .cj-pre .p { color: var(--lp-text-subtle); }
    .cj-empty { font-style: italic; color: var(--lp-text-subtle); }
    .cj-copy { border: 1px solid var(--lp-border); background: transparent; color: var(--lp-text-muted); font-size: 11.5px; padding: .15rem .55rem; border-radius: 7px; cursor: pointer; }
    .cj-copy:hover { color: #fff; border-color: rgba(129,140,248,.5); }

    @media (max-width: 900px) {
        .cj-form { grid-template-columns: 1fr 1fr; }
        .cj-panes { grid-template-columns: 1fr; }
        .cj-pane + .cj-pane { border-left: 0; border-top: 1px solid var(--lp-border-muted); }
    }
</style>
@endpush

@section('content')

<div class="lp-page-header">
    <div>
        <h1 class="lp-page-title">Consulta de JSONs</h1>
        <p class="lp-page-subtitle">Busque uma chamada pelo CallID e veja, de cada rota, o JSON enviado e o retorno recebido.</p>
        @if($fullAccess)
            <p class="lp-page-subtitle"><i class="bi bi-shield-lock me-1"></i>Administrador: todos os ambientes e chamadas de qualquer CRM. O cliente vê só os ambientes e CRMs liberados no cadastro dele.</p>
        @endif
    </div>
</div>

@if($environments->isEmpty() || (! $crms && ! $fullAccess))
    <div class="lp-card lp-empty">
        <i class="bi bi-file-earmark-lock lp-empty-icon"></i>
        <h3>Consulta ainda não liberada</h3>
        <p>Seu acesso ainda não foi configurado. Fale com o seu contato na TechIA.</p>
    </div>
@else
    <div class="lp-card cj-card">
        <form id="cjForm" class="cj-form" autocomplete="off">
            <label class="cj-field">
                <span>Ambiente</span>
                <select id="cjEnv" class="lp-input">
                    @foreach($environments as $e)
                        <option value="{{ $e['id'] }}">{{ $e['name'] }}</option>
                    @endforeach
                </select>
            </label>
            <label class="cj-field">
                <span>Dia</span>
                <input type="date" id="cjDate" class="lp-input" value="{{ now()->format('Y-m-d') }}" max="{{ now()->format('Y-m-d') }}" required>
            </label>
            <label class="cj-field">
                <span>CallID</span>
                <input type="text" id="cjCallid" class="lp-input cj-mono" placeholder="Cole aqui o CallID" spellcheck="false" required>
            </label>
            <button type="submit" class="btn-lp-primary" id="cjFind"><i class="bi bi-search"></i> Buscar</button>
        </form>
        <div class="cj-status" id="cjStatus" role="status"></div>
    </div>

    <div id="cjResult"></div>
@endif

@endsection

@push('scripts')
<script>
(function () {
    const $ = id => document.getElementById(id);
    const form = $('cjForm');
    if (!form) return;
    const URL_CALL = @json(route('clientjson.call'));
    let current = null;

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const fmtBR = iso => { const [y, m, d] = (iso || '').split('-'); return d ? `${d}/${m}/${y}` : iso; };

    function setStatus(html, err = false) {
        $('cjStatus').innerHTML = html;
        $('cjStatus').classList.toggle('is-err', err);
    }

    /**
     * Formata JSON sem converter valores (auditoria: "206.40" continua "206.40").
     * Percorre o texto caractere a caractere: só mexe em espaços e quebras de linha.
     */
    function prettyJson(text) {
        let out = '', indent = 0, inStr = false, esc_ = false;
        const nl = () => '\n' + '  '.repeat(indent);
        for (let i = 0; i < text.length; i++) {
            const c = text[i];
            if (inStr) {
                out += c;
                if (esc_) esc_ = false;
                else if (c === '\\') esc_ = true;
                else if (c === '"') inStr = false;
                continue;
            }
            if (c === '"') { inStr = true; out += c; continue; }
            if (/\s/.test(c)) continue;
            if (c === '{' || c === '[') {
                const close = c === '{' ? '}' : ']';
                let j = i + 1; while (/\s/.test(text[j] || '')) j++;
                if (text[j] === close) { out += c + close; i = j; continue; } // {} / []
                indent++; out += c + nl();
            } else if (c === '}' || c === ']') {
                indent = Math.max(0, indent - 1); out += nl() + c;
            } else if (c === ',') {
                out += ',' + nl();
            } else if (c === ':') {
                out += ': ';
            } else {
                out += c;
            }
        }
        return out;
    }

    function isJson(text) {
        try { JSON.parse(text); return /^\s*[\[{]/.test(text); } catch { return false; }
    }

    function highlight(pretty) {
        return esc(pretty)
            .replace(/(&quot;(?:[^&]|&(?!quot;))*?&quot;)(\s*:)/g, '<span class="k">$1</span><span class="p">$2</span>')
            .replace(/(:\s*|\[\s*|,\s*|^\s*)(&quot;(?:[^&]|&(?!quot;))*?&quot;)/gm, '$1<span class="s">$2</span>')
            .replace(/(:\s*|\[\s*|^\s*)(-?\d+(?:\.\d+)?(?:[eE][+-]?\d+)?)(?=\s*[,\]}\n]|$)/gm, '$1<span class="n">$2</span>')
            .replace(/(:\s*|\[\s*|^\s*)(true|false|null)\b/gm, '$1<span class="b">$2</span>');
    }

    function renderBody(text) {
        if (text === null || text === undefined || text === '') return '<pre class="cj-pre"><span class="cj-empty">(sem conteúdo no log)</span></pre>';
        if (isJson(text)) return `<pre class="cj-pre">${highlight(prettyJson(text))}</pre>`;
        return `<pre class="cj-pre">${esc(text)}</pre>`;
    }

    function httpClass(code) {
        if (code == null) return '';
        return code < 300 ? 'ok' : code < 500 ? 'warn' : 'err';
    }

    function render(call) {
        current = call;
        const routes = call.routes.map((r, i) => `
            <div class="lp-card cj-route">
                <div class="cj-route-head">
                    <span class="cj-num">${i + 1}</span>
                    <span class="cj-route-name">${esc(r.route)}</span>
                    <span class="cj-http ${httpClass(r.http)}">${r.http != null ? 'HTTP ' + r.http : 'sem resposta'}</span>
                    <span style="margin-left:auto;font-size:12px;color:var(--lp-text-subtle)">${esc(r.sent_at || '')}</span>
                </div>
                ${r.url ? `<div class="cj-url"><i class="bi bi-link-45deg"></i> <code>${esc(r.url)}</code></div>` : ''}
                <div class="cj-panes">
                    <div class="cj-pane">
                        <div class="cj-pane-head"><i class="bi bi-box-arrow-up-right"></i> Enviado ${r.format ? `<small>(${esc(r.format)})</small>` : ''}
                            ${r.sent ? `<button type="button" class="cj-copy" data-copy="sent" data-i="${i}"><i class="bi bi-clipboard"></i> Copiar</button>` : ''}</div>
                        ${renderBody(r.sent)}
                    </div>
                    <div class="cj-pane">
                        <div class="cj-pane-head"><i class="bi bi-box-arrow-in-down-left"></i> Retorno <small>${esc(r.received_at || '')}</small>
                            ${r.response ? `<button type="button" class="cj-copy" data-copy="response" data-i="${i}"><i class="bi bi-clipboard"></i> Copiar</button>` : ''}</div>
                        ${renderBody(r.response)}
                    </div>
                </div>
            </div>`).join('');

        $('cjResult').innerHTML = `
            <div class="lp-card cj-head">
                <div>
                    <div class="cj-eyebrow">Chamada</div>
                    <div class="cj-callid cj-mono">${esc(call.callid)}</div>
                    <div class="cj-meta">
                        <span><i class="bi bi-calendar3"></i> <strong>${esc(call.date)} ${esc(call.time)}</strong></span>
                        ${call.operation ? `<span><i class="bi bi-gear"></i> Operação: <strong>${esc(call.operation)}</strong></span>` : ''}
                        <span><i class="bi bi-signpost-2"></i> ${call.routes.length} rota${call.routes.length === 1 ? '' : 's'}</span>
                    </div>
                </div>
                <button type="button" class="btn-lp-primary" id="cjDownload"><i class="bi bi-download"></i> Baixar .json</button>
            </div>
            ${routes}`;
    }

    /** Arquivo .json da chamada. Corpos JSON entram como estão no log (sem reformatar valores). */
    function buildFile(call) {
        const body = t => (t && isJson(t)) ? t.trim() : JSON.stringify(t ?? null);
        const routes = call.routes.map(r => `    {
      "rota": ${JSON.stringify(r.route)},
      "url": ${JSON.stringify(r.url)},
      "http": ${r.http ?? 'null'},
      "formato": ${JSON.stringify(r.format)},
      "enviado_em": ${JSON.stringify(r.sent_at)},
      "envio": ${body(r.sent)},
      "respondido_em": ${JSON.stringify(r.received_at)},
      "retorno": ${body(r.response)}
    }`).join(',\n');
        return `{
  "callid": ${JSON.stringify(call.callid)},
  "data": ${JSON.stringify(call.date + ' ' + call.time)},
  "operacao": ${JSON.stringify(call.operation)},
  "rotas": [
${routes}
  ]
}
`;
    }

    function copyText(text) {
        if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(text);
        const ta = document.createElement('textarea');
        ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
        document.body.appendChild(ta); ta.select();
        try { document.execCommand('copy'); } finally { ta.remove(); }
        return Promise.resolve();
    }

    $('cjResult').addEventListener('click', e => {
        const dl = e.target.closest('#cjDownload');
        if (dl && current) {
            const blob = new Blob([buildFile(current)], { type: 'application/json;charset=utf-8' });
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = `chamada_${current.callid.replace(/[^\w.-]+/g, '_')}.json`;
            document.body.appendChild(a); a.click(); a.remove();
            setTimeout(() => URL.revokeObjectURL(a.href), 2000);
            return;
        }
        const btn = e.target.closest('[data-copy]');
        if (btn && current) {
            copyText(current.routes[+btn.dataset.i][btn.dataset.copy] || '').then(() => {
                btn.innerHTML = '<i class="bi bi-check2"></i> Copiado';
                setTimeout(() => btn.innerHTML = '<i class="bi bi-clipboard"></i> Copiar', 1300);
            });
        }
    });

    form.addEventListener('submit', async ev => {
        ev.preventDefault();
        const callid = $('cjCallid').value.trim();
        if (!callid) return;
        $('cjFind').disabled = true;
        $('cjResult').innerHTML = '';
        current = null;
        setStatus(`<i class="bi bi-arrow-repeat lp-spin"></i> Buscando no dia ${fmtBR($('cjDate').value)}…`);
        try {
            const { data } = await axios.post(URL_CALL, { environment_id: $('cjEnv').value, date: $('cjDate').value, callid }, { timeout: 150000 });
            if (!data.found) {
                setStatus(`<i class="bi bi-search"></i> Nenhuma chamada com o CallID <code>${esc(callid)}</code> em ${fmtBR($('cjDate').value)}. Confira o dia e o CallID.`, true);
                return;
            }
            setStatus(`<i class="bi bi-check2-circle"></i> Chamada encontrada.`);
            render(data.call);
        } catch (e) {
            const r = e.response?.data;
            const msg = r?.errors ? Object.values(r.errors).flat()[0] : (e.response?.status === 429 ? 'Muitas consultas seguidas. Aguarde um minuto.' : (r?.message || 'Não foi possível consultar agora.'));
            setStatus(`<i class="bi bi-x-circle"></i> ${esc(msg)}`, true);
        } finally {
            $('cjFind').disabled = false;
        }
    });
})();
</script>
@endpush

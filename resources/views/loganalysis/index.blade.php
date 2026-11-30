@extends('layouts.app')

@section('title', 'Análise de Log')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/log-guide.css') }}?v={{ @filemtime(public_path('css/log-guide.css')) }}">
<style>
    .la-steps { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 1rem; }
    .la-card { padding: 1.1rem 1.25rem 1.2rem; }
    .la-card-title { display: flex; align-items: center; gap: .55rem; font-size: 14.5px; font-weight: 700; margin: 0 0 .9rem; }
    .la-num { width: 24px; height: 24px; border-radius: 8px; display: inline-flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 800; color: #fff; background: var(--lp-grad); }
    .la-row { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: .75rem; }
    .la-row-env { display: flex; gap: .4rem; align-items: end; }
    .la-row-env .lg-field { flex: 1; min-width: 0; }
    .la-env-empty { margin-top: .75rem; padding: .7rem .85rem; border-radius: 12px; font-size: 13px; color: #fcd34d; background: rgba(251,191,36,.07); border: 1px dashed rgba(251,191,36,.35); display: flex; align-items: center; gap: .6rem; flex-wrap: wrap; }
    .la-path-preview { margin-top: .55rem; font-size: 12px; color: var(--lp-text-subtle); display: flex; gap: .4rem; align-items: baseline; min-width: 0; }
    .la-path-preview code { font-size: 11.5px; color: var(--lp-text-muted); word-break: break-all; background: none; padding: 0; }
    .la-actions { display: flex; gap: .5rem; flex-wrap: wrap; align-items: center; margin-top: 1rem; }
    .la-results-title { display: flex; align-items: baseline; justify-content: space-between; gap: .75rem; flex-wrap: wrap; margin: 1.75rem 0 .75rem; }
    .la-results-title h2 { font-size: 17px; font-weight: 700; margin: 0; display: flex; align-items: center; gap: .5rem; }
    .la-status-line { margin-top: .9rem; min-height: 1.2rem; }

    /* Modal de ambientes */
    .la-env-list { display: flex; flex-direction: column; gap: .5rem; margin-bottom: 1rem; }
    .la-env-item { display: flex; align-items: center; gap: .75rem; padding: .65rem .8rem; border-radius: 12px; background: rgba(255,255,255,.035); border: 1px solid var(--lp-border); }
    .la-env-item > div { flex: 1; min-width: 0; }
    .la-env-item strong { display: block; font-size: 13.5px; }
    .la-env-item code { display: block; font-size: 11.5px; color: var(--lp-text-muted); background: none; padding: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .la-share { display: flex; gap: .65rem; align-items: flex-start; margin-top: .85rem; padding: .75rem .9rem; border-radius: 12px; background: rgba(99,102,241,.08); border: 1px solid rgba(129,140,248,.3); }
    .la-share input { accent-color: #6366f1; width: 15px; height: 15px; flex-shrink: 0; }
    .la-who { display: flex; flex-wrap: wrap; align-items: center; gap: .4rem; margin-top: .6rem; }
    .la-who label { display: inline-flex; align-items: center; gap: .4rem; font-size: 12.5px; padding: .3rem .7rem; border-radius: 999px; border: 1px solid var(--lp-border); background: rgba(255,255,255,.04); cursor: pointer; transition: border-color .15s, background .15s, opacity .15s; }
    .la-who label:has(input:checked) { border-color: rgba(129,140,248,.7); background: rgba(99,102,241,.18); color: #fff; }
    .la-who label.is-off { opacity: .4; pointer-events: none; }
    .la-who-all { font-weight: 600; }
    .la-who-sep { font-size: 12px; color: var(--lp-text-subtle); margin: 0 .2rem; }
    .la-who-none { margin-top: .5rem; color: var(--lp-text-subtle) !important; }
    .la-share strong { display: block; font-size: 13px; }
    .la-share small { display: block; font-size: 12px; color: var(--lp-text-muted); margin-top: .15rem; }
    .la-env-form { padding: .9rem 1rem; border-radius: 12px; border: 1px dashed rgba(129,140,248,.4); background: rgba(99,102,241,.05); }

    @media (max-width: 900px) { .la-steps, .la-row { grid-template-columns: 1fr; } }
</style>
@endpush

@section('content')

<div class="lp-page-header">
    <div>
        <h1 class="lp-page-title">Análise de Log</h1>
        <p class="lp-page-subtitle">Busque uma chamada pelo CallID direto no servidor e veja, passo a passo, o que aconteceu com ela.</p>
    </div>
    <a href="{{ route('logguide.index') }}" class="btn-lp-secondary"><i class="bi bi-journal-code"></i> Como ler o log? Abrir o Guia</a>
</div>

<div class="d-flex align-items-center gap-2 flex-wrap" style="margin-bottom:1rem">
    <div class="lg-modes" role="tablist" style="margin:0">
        <button type="button" class="lg-mode active" data-mode="server" role="tab"><i class="bi bi-hdd-network"></i> Buscar no servidor</button>
        <button type="button" class="lg-mode" data-mode="paste" role="tab"><i class="bi bi-clipboard"></i> Colar ou abrir arquivo</button>
    </div>
    @if($canManage)
        <button type="button" class="btn-lp-secondary" id="la-env-manage" style="margin-left:auto"><i class="bi bi-gear"></i> Configurar servidores e ambientes</button>
    @endif
</div>

{{-- ── Modo 1: direto no servidor ─────────────────────────────────────────── --}}
<div id="lg-pane-server">
    {{-- Nada configurado ainda --}}
    <div class="lp-card lp-empty" id="la-empty" hidden>
        <i class="bi bi-layers lp-empty-icon"></i>
        <h3>Nenhum ambiente configurado</h3>
        @if($canManage)
            <p>Escolha um servidor, crie os ambientes (ex.: <strong>Cognitivo</strong>, <strong>IA</strong>) com o caminho do log e marque quais ficam disponíveis para todos.</p>
            <button type="button" class="btn-lp-primary mt-2" id="la-env-create-first"><i class="bi bi-plus-lg"></i> Configurar o primeiro ambiente</button>
        @else
            <p>Ainda não há ambientes liberados para análise. Peça a um administrador para configurar.</p>
        @endif
    </div>

    <div id="la-search">
        <div class="la-steps">
            <div class="lp-card la-card">
                <h3 class="la-card-title"><span class="la-num">1</span> Onde procurar</h3>
                <div class="la-row">
                    <label class="lg-field">
                        <span>Servidor</span>
                        <select id="la-conn" class="lp-input"></select>
                    </label>
                    <label class="lg-field">
                        <span>Ambiente</span>
                        <select id="la-env" class="lp-input"></select>
                    </label>
                </div>
                <div class="la-path-preview" id="la-path-preview" hidden><i class="bi bi-file-earmark-text"></i> <span>Arquivo do dia escolhido:</span> <code id="la-path-code"></code></div>
            </div>

            <div class="lp-card la-card">
                <h3 class="la-card-title"><span class="la-num">2</span> O que procurar</h3>
                <div class="la-row">
                    <label class="lg-field">
                        <span>Dia do log</span>
                        <input type="date" id="lg-date" class="lp-input" value="{{ now()->format('Y-m-d') }}" max="{{ now()->format('Y-m-d') }}">
                    </label>
                    <label class="lg-field">
                        <span>CallID</span>
                        <input type="text" id="lg-callid" class="lp-input lg-mono" placeholder="Ex.: Teste_Oktor ou abc@10.0.0.5" autocomplete="off" spellcheck="false">
                    </label>
                </div>
                <div class="la-actions">
                    <button type="button" class="btn-lp-primary" id="lg-find"><i class="bi bi-search"></i> Buscar chamada</button>
                    @if($canManage)
                        <button type="button" class="btn-lp-secondary" id="lg-day"><i class="bi bi-speedometer2"></i> Resumo do dia</button>
                    @endif
                </div>
            </div>
        </div>
        <div class="la-status-line"><span id="lg-srv-status" class="lg-srv-status" role="status"></span></div>
    </div>
</div>

{{-- ── Modo 2: colar / abrir arquivo (tudo no navegador) ───────────────────── --}}
<div id="lg-pane-paste" hidden>
    <div class="lp-card la-card">
        <h3 class="la-card-title"><i class="bi bi-clipboard" style="color:#a5b4fc"></i> Colar um trecho do log</h3>
        <textarea id="lg-input" class="lg-input" spellcheck="false" placeholder="Cole aqui o trecho do log…"></textarea>
        <div class="lg-actions">
            <button type="button" class="btn-lp-primary" id="lg-run"><i class="bi bi-play-fill"></i> Analisar</button>
            <label class="btn-lp-secondary" style="margin:0;cursor:pointer">
                <i class="bi bi-folder2-open"></i> Abrir arquivo
                <input type="file" id="lg-file" accept=".log,.txt,text/plain" hidden>
            </label>
            <button type="button" class="btn-lp-secondary" id="lg-example"><i class="bi bi-file-earmark-text"></i> Usar exemplo</button>
            <button type="button" class="btn-lp-secondary" id="lg-clear"><i class="bi bi-x-lg"></i> Limpar</button>
            <span class="lg-privacy"><i class="bi bi-shield-lock"></i> O log colado é lido só no seu navegador. Senhas e tokens aparecem mascarados.</span>
        </div>
        <div id="lg-nothing" class="lg-muted" style="margin-top:.9rem;font-size:13px" hidden>
            <i class="bi bi-info-circle"></i> Nenhuma chamada encontrada. Confira se o texto é do log da API: as linhas começam com data e hora, como <code>25/03/2026 08:47:53:334931 (CallID) (Bloco)</code>.
        </div>
    </div>
</div>

{{-- ── Resultados ─────────────────────────────────────────────────────────── --}}
<div id="lg-dashboard" hidden></div>

<div id="lg-results" hidden>
    <div class="la-results-title">
        <h2><i class="bi bi-list-ul" style="color:#a5b4fc"></i> <span id="la-list-title">Chamadas encontradas</span></h2>
        <span id="lg-count" class="lg-muted" style="font-size:12.5px"></span>
    </div>
    <div class="lg-results-bar">
        <input type="search" id="lg-filter" class="lp-input" placeholder="Filtrar por CallID, método, rota ou erro…">
    </div>
    <div class="lg-calls-scroll">
        <table class="lg-table lg-calls">
            <thead><tr><th>CallID</th><th>Hora</th><th>Método</th><th>Rota do cliente</th><th>HTTP</th><th>Situação</th></tr></thead>
            <tbody id="lg-calls-body"></tbody>
        </table>
    </div>
</div>

<div id="la-detail-wrap" hidden>
    <div class="la-results-title"><h2><i class="bi bi-diagram-3" style="color:#a5b4fc"></i> Detalhe da chamada</h2></div>
    <div id="lg-detail"></div>
</div>

{{-- ── Modal: configurar servidores e ambientes (só ADM) ──────────────────── --}}
@if($canManage)
<div class="modal fade lp-modal" id="la-env-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" style="font-size:15px;font-weight:600"><i class="bi bi-layers me-2" style="color:#818cf8"></i>Servidores e ambientes da Análise de Log</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label class="lg-field" style="margin-bottom:.4rem">
                    <span>Servidor (uma das suas conexões — a análise usa a credencial dela)</span>
                    <select id="la-env-server" class="lp-input"></select>
                </label>
                <p class="lg-muted" style="font-size:12.5px;margin:0 0 1rem">Um ambiente é uma API rodando nesse servidor (ex.: <strong>Cognitivo</strong>, <strong>IA</strong>), cada uma com o seu arquivo de log. Servidores sem ambiente não aparecem na Análise.</p>
                <div class="la-env-list" id="la-env-list"></div>

                <form class="la-env-form" id="la-env-form" autocomplete="off">
                    <input type="hidden" name="id">
                    <div style="font-size:13px;font-weight:700;margin-bottom:.6rem" id="la-env-form-title">Novo ambiente</div>
                    <div class="row g-2">
                        <div class="col-md-4">
                            <label class="lp-form-label">Nome</label>
                            <input name="name" class="lp-input" required maxlength="60" placeholder="Ex.: Cognitivo">
                        </div>
                        <div class="col-md-8">
                            <label class="lp-form-label">Pasta base do log <span class="lg-muted" style="font-weight:400">(antes das pastas de data)</span></label>
                            <input name="base" class="lp-input lg-mono" required maxlength="440" spellcheck="false" style="font-size:12.5px" placeholder="/var/www/html/techiaApi/storage/app/storage/api/log/NOVO">
                        </div>
                        <div class="col-md-4">
                            <label class="lp-form-label">Pastas de data</label>
                            <input class="lp-input lg-mono" value="ano / mês / dia" disabled style="font-size:12.5px">
                        </div>
                        <div class="col-md-8">
                            <label class="lp-form-label">Nome do arquivo</label>
                            <input name="file" class="lp-input lg-mono" required maxlength="60" spellcheck="false" style="font-size:12.5px" value="Log_Dev.log">
                        </div>
                    </div>
                    <p class="lp-form-hint" style="margin:.5rem 0 0">As pastas de data são preenchidas com o dia escolhido na busca. Exemplo para hoje: <code id="la-env-preview"></code></p>
                    <div class="la-share">
                        <div style="flex:1">
                            <strong><i class="bi bi-people-fill"></i> Quem pode usar este ambiente</strong>
                            <small>Usa a credencial deste servidor. Quem usa vê só o nome do servidor e do ambiente: nada de host, credencial ou caminho. Administradores sempre podem usar os ambientes liberados.</small>
                            <div class="la-who">
                                <label class="la-who-all"><input type="checkbox" name="shared" value="1"> Todos os usuários</label>
                                <span class="la-who-sep">ou só os perfis:</span>
                                @foreach(config('profiles') as $key => $label)
                                    <label class="la-who-opt"><input type="checkbox" name="allowed_profiles" value="{{ $key }}"> {{ $label }}</label>
                                @endforeach
                            </div>
                            <small class="la-who-none">Nada marcado: só você usa este ambiente.</small>
                        </div>
                    </div>
                    <div class="lp-invalid-feedback" id="la-env-err"></div>
                    <div class="d-flex gap-2 justify-content-end" style="margin-top:.75rem">
                        <button type="button" class="btn-lp-secondary" id="la-env-cancel" hidden>Cancelar edição</button>
                        <button type="submit" class="btn-lp-primary" id="la-env-save"><i class="bi bi-check2"></i> Salvar ambiente</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endif

<script type="application/json" id="lg-sample-data">@json($sample)</script>

@endsection

@push('scripts')
<script src="{{ asset('js/log-guide.js') }}?v={{ @filemtime(public_path('js/log-guide.js')) }}"></script>
<script>
(function () {
    const LG = window.LogGuide;
    const esc = LG.esc;
    const $ = id => document.getElementById(id);
    const SAMPLE = JSON.parse($('lg-sample-data').textContent || '""');
    const CONNS = @json($connections);
    const SELECTED = @json($selected);
    const PROFILES = @json(config('profiles'));
    /** Texto curto de quem pode usar o ambiente. */
    const whoText = e => e.shared ? 'todos os usuários' : ((e.allowed_profiles || []).length ? e.allowed_profiles.map(p => PROFILES[p] || p).join(', ') : 'só você');
    const released = e => e.shared || (e.allowed_profiles || []).length > 0;
    const ROUTES = {
        call: @json(route('loganalysis.call')),
        day:  @json(route('loganalysis.day')),
        envs: @json(url('connections')), // + /{id}/ambientes
    };

    const input = $('lg-input'), results = $('lg-results'), nothing = $('lg-nothing');
    const body = $('lg-calls-body'), detail = $('lg-detail'), detailWrap = $('la-detail-wrap');
    const filter = $('lg-filter'), count = $('lg-count');
    const MAX_ROWS = 500;
    let calls = [], selected = null;

    const store = { get: k => { try { return localStorage.getItem(k); } catch { return null; } }, set: (k, v) => { try { localStorage.setItem(k, v); } catch {} } };
    function fmtDateBR(iso) { const [y, m, d] = (iso || '').split('-'); return d ? `${d}/${m}/${y}` : iso; }

    // ── Servidor e ambiente ───────────────────────────────────────────────
    // CONNS: suas conexões (own, ADM gerencia aqui) + servidores da empresa
    // (ambientes compartilhados). Na busca só aparecem servidores com ambiente.
    const connSel = $('la-conn'), envSel = $('la-env');
    const usable = () => CONNS.filter(c => c.environments.length);
    const conn = () => CONNS.find(c => String(c.id) === String(connSel?.value));
    const env = () => conn()?.environments.find(e => String(e.id) === String(envSel?.value));

    function resolvePattern(pattern, iso) {
        const [y, m, d] = (iso || '').split('-');
        if (!d) return pattern;
        const map = { Y: y, y: y.slice(2), m, d, n: String(+m), j: String(+d) };
        return pattern.replace(/\{([A-Za-z])\}/g, (all, k) => map[k] ?? all);
    }

    function fillConnections(keepConn, keepEnv) {
        const list = usable();
        $('la-empty').hidden = list.length > 0;
        $('la-search').hidden = list.length === 0;
        if (!list.length) return;

        const mine = list.filter(c => c.own), company = list.filter(c => !c.own);
        const opt = c => `<option value="${c.id}">${esc(c.name)}</option>`;
        connSel.innerHTML = (mine.length && company.length)
            ? `<optgroup label="Meus servidores">${mine.map(opt).join('')}</optgroup><optgroup label="Servidores da empresa">${company.map(opt).join('')}</optgroup>`
            : list.map(opt).join('');
        const want = keepConn || SELECTED || store.get('la-conn');
        if (want && list.some(c => String(c.id) === String(want))) connSel.value = want;
        fillEnvironments(keepEnv);
    }

    function fillEnvironments(keep) {
        const c = conn();
        const list = c ? c.environments : [];
        envSel.innerHTML = list.map(e => `<option value="${e.id}">${esc(e.name)}${c.own && released(e) ? ' · ' + esc(whoText(e)) : ''}</option>`).join('');
        const want = keep || store.get('la-env-' + (c && c.id));
        if (want && list.some(e => String(e.id) === String(want))) envSel.value = want;
        updatePreview();
    }

    function updatePreview() {
        const e = env();
        $('la-path-preview').hidden = !(e && e.path_pattern); // compartilhado: caminho não é enviado
        if (e && e.path_pattern) $('la-path-code').textContent = resolvePattern(e.path_pattern, $('lg-date').value);
    }

    connSel.addEventListener('change', () => { store.set('la-conn', connSel.value); fillEnvironments(); });
    envSel.addEventListener('change', () => { store.set('la-env-' + connSel.value, envSel.value); updatePreview(); });
    $('lg-date').addEventListener('change', updatePreview);
    fillConnections();

    // ── Configurar servidores e ambientes (modal, só ADM) ────────────────
    const envModalEl = $('la-env-modal');
    const envModal = envModalEl ? new bootstrap.Modal(envModalEl) : null;
    const envForm = $('la-env-form');
    const srvSel = $('la-env-server');
    const mconn = () => CONNS.find(c => String(c.id) === String(srvSel?.value));

    function fillModalServers() {
        const own = CONNS.filter(c => c.own);
        srvSel.innerHTML = own.length
            ? own.map(c => `<option value="${c.id}">${esc(c.name)} — ${esc(c.host)}${c.environments.length ? ` (${c.environments.length} ambiente${c.environments.length > 1 ? 's' : ''})` : ''}</option>`).join('')
            : '<option value="">Nenhuma conexão cadastrada</option>';
        const cur = conn();
        if (cur && cur.own) srvSel.value = cur.id;
        envForm.querySelectorAll('input, button').forEach(el => { if (!own.length) el.disabled = true; });
    }

    function renderEnvList() {
        const c = mconn();
        $('la-env-list').innerHTML = c && c.environments.length
            ? c.environments.map(e => `
                <div class="la-env-item">
                    <i class="bi bi-layers" style="color:#a5b4fc"></i>
                    <div><strong>${esc(e.name)}${released(e) ? ` <span class="lp-badge" style="margin-left:.35rem;font-size:10.5px"><i class="bi bi-people-fill"></i> ${esc(whoText(e))}</span>` : ' <span class="lp-badge" style="margin-left:.35rem;font-size:10.5px;color:var(--lp-text-muted);background:rgba(255,255,255,.05);border-color:var(--lp-border)">só você</span>'}</strong><code title="${esc(e.path_pattern)}">${esc(e.path_pattern.replace('{Y}/{m}/{d}', 'AAAA/MM/DD'))}</code></div>
                    <button type="button" class="btn-lp-secondary lp-icon-btn-sm" data-edit="${e.id}" title="Editar"><i class="bi bi-pencil"></i></button>
                    <button type="button" class="btn-lp-danger lp-icon-btn-sm" data-del="${e.id}" title="Excluir"><i class="bi bi-trash3"></i></button>
                </div>`).join('')
            : `<p class="lg-muted" style="font-size:13px;margin:0">${c ? 'Este servidor ainda não tem ambientes.' : (CONNS.some(x => x.own) ? '' : 'Cadastre uma conexão em <a href="' + @json(route('connections.create')) + '">Servidores</a> primeiro.')}</p>`;
        $('la-env-list').querySelectorAll('[data-edit]').forEach(b => b.addEventListener('click', () => editEnv(c.environments.find(e => String(e.id) === b.dataset.edit))));
        $('la-env-list').querySelectorAll('[data-del]').forEach(b => b.addEventListener('click', () => deleteEnv(c.environments.find(e => String(e.id) === b.dataset.del))));
    }

    // Caminho = pasta base + /{Y}/{m}/{d}/ + arquivo. A pessoa só digita base e arquivo.
    const DATE_DIRS = '/{Y}/{m}/{d}/';
    function splitPattern(p) {
        const m = /^(.*?)\/\{Y\}\/\{m\}\/\{d\}\/([^/]+)$/.exec(p || '');
        return m ? { base: m[1], file: m[2] } : { base: p || '', file: '' }; // formato antigo/personalizado: fica tudo na base
    }
    function buildPattern() {
        let base = envForm.elements.base.value.trim().replace(/\/+$/, '');
        const file = envForm.elements.file.value.trim().replace(/^\/+/, '');
        if (/\{[A-Za-z]\}/.test(base)) return base + (file && !/\{[A-Za-z]\}.*\.[A-Za-z0-9]+$/.test(base) ? '/' + file : ''); // colou o caminho completo
        return base + DATE_DIRS + file;
    }
    function setPatternFields(p) {
        const { base, file } = splitPattern(p);
        envForm.elements.base.value = base;
        envForm.elements.file.value = file || (base.includes('{') ? '' : 'Log_Dev.log');
        envForm.elements.file.required = !base.includes('{');
    }

    // "Todos os usuários" desliga a escolha de perfis (já inclui todos).
    const profileBoxes = () => [...envForm.querySelectorAll('input[name=allowed_profiles]')];
    function syncWho() {
        const all = envForm.elements.shared.checked;
        profileBoxes().forEach(b => b.closest('label').classList.toggle('is-off', all));
        envForm.querySelector('.la-who-none').hidden = all || profileBoxes().some(b => b.checked);
    }

    function resetEnvForm() {
        envForm.reset();
        envForm.elements.id.value = '';
        setPatternFields('');
        $('la-env-form-title').textContent = 'Novo ambiente';
        syncWho();
        $('la-env-cancel').hidden = true;
        $('la-env-err').textContent = '';
        updateEnvPreview();
    }

    function editEnv(e) {
        envForm.elements.id.value = e.id;
        envForm.elements.name.value = e.name;
        setPatternFields(e.path_pattern);
        envForm.elements.shared.checked = !!e.shared;
        profileBoxes().forEach(b => { b.checked = (e.allowed_profiles || []).includes(b.value); });
        syncWho();
        $('la-env-form-title').textContent = `Editar ambiente "${e.name}"`;
        $('la-env-cancel').hidden = false;
        $('la-env-err').textContent = '';
        updateEnvPreview();
        envForm.elements.name.focus();
    }

    function updateEnvPreview() {
        const today = new Date();
        const iso = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`;
        $('la-env-preview').textContent = resolvePattern(buildPattern(), iso);
    }

    /** Atualiza a lista do servidor no modal e reflete na busca. */
    function applyEnvs(list, selectEnvId) {
        const c = mconn();
        c.environments = list;
        const keepSel = srvSel.value;
        fillModalServers();
        srvSel.value = keepSel;
        renderEnvList();
        fillConnections(selectEnvId ? c.id : connSel.value, selectEnvId);
    }

    async function deleteEnv(e) {
        if (!confirm(`Excluir o ambiente "${e.name}"? (o log no servidor não é alterado)`)) return;
        try {
            const { data } = await axios.delete(`${ROUTES.envs}/${mconn().id}/ambientes/${e.id}`);
            applyEnvs(data.environments);
            resetEnvForm();
        } catch (err) {
            $('la-env-err').textContent = errMsg(err);
        }
    }

    function errMsg(e) {
        const r = e.response?.data;
        return r?.errors ? Object.values(r.errors).flat()[0] : (r?.message || e.message || 'Erro inesperado.');
    }

    if (envForm) {
        const openEnvs = (newOne) => {
            fillModalServers(); renderEnvList(); resetEnvForm(); envModal.show();
            if (newOne) setTimeout(() => envForm.elements.name.focus(), 350);
        };
        $('la-env-manage').addEventListener('click', () => openEnvs(false));
        $('la-env-create-first')?.addEventListener('click', () => openEnvs(true));
        srvSel.addEventListener('change', () => { renderEnvList(); resetEnvForm(); });
        $('la-env-cancel').addEventListener('click', resetEnvForm);
        envForm.elements.base.addEventListener('input', () => {
            envForm.elements.file.required = !envForm.elements.base.value.includes('{');
            updateEnvPreview();
        });
        envForm.elements.file.addEventListener('input', updateEnvPreview);
        envForm.elements.shared.addEventListener('change', syncWho);
        profileBoxes().forEach(b => b.addEventListener('change', syncWho));
        envForm.addEventListener('submit', async ev => {
            ev.preventDefault();
            if (!mconn()) return;
            $('la-env-err').textContent = '';
            const id = envForm.elements.id.value;
            const payload = { name: envForm.elements.name.value.trim(), path_pattern: buildPattern() };
            payload.shared = envForm.elements.shared.checked;
            payload.allowed_profiles = payload.shared ? [] : profileBoxes().filter(b => b.checked).map(b => b.value);
            $('la-env-save').disabled = true;
            try {
                const base = `${ROUTES.envs}/${mconn().id}/ambientes`;
                const { data } = id ? await axios.put(`${base}/${id}`, payload) : await axios.post(base, payload);
                store.set('la-conn', mconn().id);
                store.set('la-env-' + mconn().id, data.environment.id);
                applyEnvs(data.environments, data.environment.id);
                resetEnvForm();
            } catch (err) {
                $('la-env-err').textContent = errMsg(err);
            } finally {
                $('la-env-save').disabled = false;
            }
        });
    }

    // ── Lista e detalhe ───────────────────────────────────────────────────
    function searchText(c) {
        const s = c.summary;
        return (c.callid + ' ' + s.methods.join(' ') + ' ' + s.endpoints.map(e => e.endpoint + ' ' + (e.clientMessage || '')).join(' ') + ' ' + s.errors.join(' ')).toLowerCase();
    }

    function context() {
        const c = conn(), e = env();
        return c && e ? `${c.name} · ${e.name} · ${fmtDateBR($('lg-date').value)}` : '';
    }

    /** Análise local (texto colado/aberto ou trazido do servidor para um CallID). */
    let lastContext = '';

    function analyze(text, opts = {}) {
        lastContext = opts.context || '';
        if (!opts.keepDashboard) $('lg-dashboard').hidden = true;
        calls = LG.groupCalls(LG.parse(text));
        calls.forEach(c => c._search = searchText(c));
        selected = null;
        detailWrap.hidden = true;
        filter.value = '';

        // Uma chamada só: vai direto para o detalhe, sem lista.
        results.hidden = calls.length <= 1;
        if (nothing) nothing.hidden = calls.length !== 0 || !text.trim();
        if (!calls.length) return;

        $('la-list-title').textContent = 'Chamadas encontradas';
        renderList();
        if (calls.length === 1) select(calls[0], opts.context);
    }

    /** Lista vinda do resumo do servidor: só o resumo de cada chamada; o detalhe é buscado ao clicar. */
    function showServerCalls(list) {
        calls = list;
        calls.forEach(c => c._search = searchText(c));
        selected = null;
        detailWrap.hidden = true;
        filter.value = '';
        results.hidden = calls.length === 0;
        $('la-list-title').textContent = 'Chamadas do dia';
        renderList();
    }

    function renderList() {
        const q = filter.value.trim().toLowerCase();
        const list = calls.filter(c => !q || c._search.includes(q)).reverse(); // mais recentes primeiro
        const shown = list.slice(0, MAX_ROWS);

        count.textContent = `${list.length.toLocaleString('pt-BR')} de ${calls.length.toLocaleString('pt-BR')} chamada${calls.length === 1 ? '' : 's'}` +
            (list.length > MAX_ROWS ? ` (mostrando as ${MAX_ROWS} mais recentes; use o filtro)` : '');

        body.innerHTML = shown.map(c => {
            const s = c.summary;
            const http = s.endpoints.map(e => e.status != null ? `<span class="lg-http ${LG.statusClass(e.status)}">${e.status}</span>` : '').join(' ');
            return `<tr data-id="${esc(c.callid)}" class="${c === selected ? 'active' : ''}">
                <td><code>${esc(c.callid)}</code></td>
                <td class="lg-mono" style="white-space:nowrap">${esc(s.time)}</td>
                <td>${esc(s.methods.join(', ') || '—')}</td>
                <td>${s.endpoints.map(e => `<code>${esc(e.endpoint)}</code>`).join('<br>') || '—'}</td>
                <td>${http || '—'}</td>
                <td>${LG.verdictBadge(s.verdict)}</td>
            </tr>`;
        }).join('') || `<tr><td colspan="6" class="lg-muted">Nenhuma chamada com esse filtro.</td></tr>`;
    }

    async function select(call, ctx) {
        selected = call;
        body.querySelectorAll('tr').forEach(tr => tr.classList.toggle('active', tr.dataset.id === call.callid));
        detailWrap.hidden = false;

        if (!call.remote) {
            detail.innerHTML = LG.renderCallDetail(call, { context: ctx });
            return;
        }

        // Linha do resumo do dia: busca a chamada completa no servidor.
        detail.innerHTML = `<p class="lg-muted"><i class="bi bi-arrow-repeat lp-spin"></i> Buscando a chamada <code>${esc(call.callid)}</code> no servidor…</p>`;
        try {
            const full = await fetchCall(call.callid);
            if (selected !== call) return;
            const parsed = full && LG.groupCalls(LG.parse(full)).find(c => c.callid === call.callid);
            detail.innerHTML = parsed
                ? LG.renderCallDetail(parsed, { context: context() })
                : `<p class="lg-muted">Não foi possível carregar os blocos dessa chamada.</p>`;
        } catch (e) {
            if (selected === call) detail.innerHTML = `<p class="lg-srv-status is-err"><i class="bi bi-x-circle"></i> ${esc(e.message)}</p>`;
        }
    }

    // ── Busca no servidor (CallID) e resumo do dia ───────────────────────
    const status = $('lg-srv-status');
    function setStatus(html, isErr = false) {
        if (!status) return;
        status.innerHTML = html;
        status.classList.toggle('is-err', isErr);
    }

    function serverParams() {
        return { connection_id: connSel.value, environment_id: envSel.value, date: $('lg-date').value };
    }

    async function post(url, params) {
        try {
            const { data } = await axios.post(url, params, { timeout: 150000 });
            if (!data.success) throw new Error(data.message || 'Falha ao ler o log.');
            return data;
        } catch (e) {
            throw new Error(errMsg(e) || 'Falha ao ler o log.');
        }
    }

    async function fetchCall(callid) {
        const data = await post(ROUTES.call, { ...serverParams(), callid });
        return data.found ? data.log : '';
    }

    function setBusy(busy) {
        ['lg-find', 'lg-day'].forEach(id => { const b = $(id); if (b) b.disabled = busy || !env(); });
    }

    if ($('lg-find')) {
        $('lg-find').addEventListener('click', async () => {
            const callid = $('lg-callid').value.trim();
            if (!callid) { $('lg-callid').focus(); setStatus('Digite o CallID.', true); return; }
            if (!env()) { setStatus('Escolha (ou crie) um ambiente.', true); return; }
            setBusy(true);
            setStatus(`<i class="bi bi-arrow-repeat lp-spin"></i> Procurando no log de ${fmtDateBR($('lg-date').value)} (${esc(env().name)})…`);
            try {
                const t0 = performance.now();
                const text = await fetchCall(callid);
                if (!text) {
                    setStatus(`<i class="bi bi-search"></i> O CallID <code>${esc(callid)}</code> não aparece no log de ${fmtDateBR($('lg-date').value)} do ambiente <strong>${esc(env().name)}</strong>. Confira o dia e o ambiente.`, true);
                    return;
                }
                analyze(text, { context: context() });
                setStatus(`<i class="bi bi-check2-circle"></i> Encontrado em ${LG.fmtMs(Math.round(performance.now() - t0))}.`);
                detailWrap.scrollIntoView({ behavior: 'smooth', block: 'start' });
            } catch (e) {
                setStatus(`<i class="bi bi-x-circle"></i> ${esc(e.message)}`, true);
            } finally {
                setBusy(false);
            }
        });

        $('lg-callid').addEventListener('keydown', e => { if (e.key === 'Enter') $('lg-find').click(); });

        $('lg-day')?.addEventListener('click', async () => { // botão só existe para ADM
            if (!env()) { setStatus('Escolha (ou crie) um ambiente.', true); return; }
            setBusy(true);
            setStatus(`<i class="bi bi-arrow-repeat lp-spin"></i> Lendo o log de ${fmtDateBR($('lg-date').value)} (${esc(env().name)}) no servidor… arquivos grandes podem levar alguns segundos.`);
            try {
                const t0 = performance.now();
                const data = await post(ROUTES.day, serverParams());
                const list = LG.callsFromServer(data.calls || []);
                if (!list.length) {
                    setStatus('<i class="bi bi-info-circle"></i> Nenhuma chamada nesse dia.', true);
                    $('lg-dashboard').hidden = true;
                    return;
                }
                renderDashboard(LG.daySummary(list), `${conn().name} · ${env().name}`, $('lg-date').value);
                showServerCalls(list);
                setStatus(`<i class="bi bi-check2-circle"></i> ${list.length.toLocaleString('pt-BR')} chamadas lidas em ${LG.fmtMs(Math.round(performance.now() - t0))}. Clique numa chamada para ver o detalhe.`);
                $('lg-dashboard').scrollIntoView({ behavior: 'smooth', block: 'start' });
            } catch (e) {
                setStatus(`<i class="bi bi-x-circle"></i> ${esc(e.message)}`, true);
            } finally {
                setBusy(false);
            }
        });
    }

    // Troca de modo (servidor / colar)
    document.querySelectorAll('.lg-mode').forEach(btn => btn.addEventListener('click', () => {
        document.querySelectorAll('.lg-mode').forEach(b => b.classList.toggle('active', b === btn));
        $('lg-pane-server').hidden = btn.dataset.mode !== 'server';
        $('lg-pane-paste').hidden = btn.dataset.mode !== 'paste';
    }));

    // ── Painel do resumo do dia ───────────────────────────────────────────
    function renderDashboard(sum, title, isoDate) {
        const dash = $('lg-dashboard');
        const pctOf = n => sum.total ? Math.round((n / sum.total) * 100) : 0;

        // Colunas por hora (empilhadas: concluídas embaixo, com problema em cima)
        const maxHour = Math.max(1, ...sum.hours.map(h => h.ok + h.problema));
        const niceMax = (() => { const p = Math.pow(10, Math.floor(Math.log10(maxHour))); return Math.ceil(maxHour / p) * p; })();
        const cols = sum.hours.map((h, i) => {
            const okH = (h.ok / niceMax) * 100, badH = (h.problema / niceMax) * 100;
            const topBad = h.problema > 0;
            return `<div class="lg-hour" data-h="${i}" data-ok="${h.ok}" data-bad="${h.problema}">
                ${h.problema ? `<div class="lg-seg bad ${topBad ? 'top' : ''}" style="height:${badH}%"></div>` : ''}
                ${h.ok ? `<div class="lg-seg ok ${topBad ? '' : 'top'}" style="height:${okH}%"></div>` : ''}
            </div>`;
        }).join('');
        const grid = [1, .5].map(f => `<div style="top:${(1 - f) * 100}%"><b>${Math.round(niceMax * f).toLocaleString('pt-BR')}</b></div>`).join('');
        const xLabels = sum.hours.map((_, i) => `<span>${i % 3 === 0 ? i + 'h' : ''}</span>`).join('');

        const methodRows = sum.methods.slice(0, 12).map(m => `
            <tr class="lg-click" data-filter="${esc(m.name)}">
                <td>${esc(m.name)}</td>
                <td class="num">${m.total.toLocaleString('pt-BR')}</td>
                <td class="num">${m.problems ? `<span class="lg-http lg-http-err">${m.problems} · ${Math.round(m.problems / m.total * 100)}%</span>` : '—'}</td>
                <td class="num">${LG.fmtMs(m.avg)}</td>
            </tr>`).join('');

        const routeRows = sum.routes.slice(0, 12).map(r => `
            <tr class="lg-click" data-filter="${esc(r.name)}">
                <td><code>${esc(r.name)}</code></td>
                <td class="num">${r.total.toLocaleString('pt-BR')}</td>
                <td>${r.statuses.slice(0, 3).map(([code, n]) => `<span class="lg-http ${LG.statusClass(code)}">${code}×${n}</span>`).join(' ') || '—'}${r.refused ? ` <span class="lg-http lg-http-warn">recusou ×${r.refused}</span>` : ''}</td>
                <td class="num">${LG.fmtMs(r.avg)}</td>
                <td class="num"><strong style="color:var(--lp-text)">${LG.fmtMs(r.p95)}</strong></td>
            </tr>`).join('');

        const maxErr = sum.errors.length ? sum.errors[0].count : 1;
        const errRows = sum.errors.slice(0, 8).map(e => `
            <div class="lg-err-row" data-filter="${esc(e.message)}" title="Mostrar essas chamadas na lista">
                <div class="lg-err-msg">${esc(e.message)}</div>
                <div class="lg-err-count">${e.count.toLocaleString('pt-BR')}×</div>
                <div class="lg-err-bar"><span style="width:${Math.max(3, e.count / maxErr * 100)}%"></span></div>
            </div>`).join('');

        dash.innerHTML = `
<div class="la-results-title">
  <h2><i class="bi bi-speedometer2" style="color:#a5b4fc"></i> Resumo de ${fmtDateBR(isoDate)} <span class="lg-muted" style="font-weight:400;font-size:14px">· ${esc(title)}</span></h2>
  <span class="lg-muted" style="font-size:12px">Clique num método, rota ou erro para filtrar a lista.</span>
</div>
<div class="lg-kpis">
  <div class="lg-kpi"><span>Chamadas</span><strong>${sum.total.toLocaleString('pt-BR')}</strong><small>no dia</small></div>
  <div class="lg-kpi"><span><i class="bi bi-check-circle-fill" style="color:#34d399"></i>Concluídas</span><strong>${pctOf(sum.byVerdict.ok)}%</strong><small>${sum.byVerdict.ok.toLocaleString('pt-BR')} chamadas</small></div>
  <div class="lg-kpi"><span><i class="bi bi-x-circle-fill" style="color:#f87171"></i>Com erro</span><strong>${sum.byVerdict.erro.toLocaleString('pt-BR')}</strong><small>${pctOf(sum.byVerdict.erro)}% · AGV recebeu erro</small></div>
  <div class="lg-kpi"><span><i class="bi bi-exclamation-triangle-fill" style="color:#fbbf24"></i>Cliente recusou</span><strong>${sum.refusedCalls.toLocaleString('pt-BR')}</strong><small>${pctOf(sum.refusedCalls)}% · Sucesso = false</small></div>
  <div class="lg-kpi"><span><i class="bi bi-stopwatch" style="color:#a5b4fc"></i>Tempo do cliente</span><strong>${LG.fmtMs(sum.clientAvg)}</strong><small>média · 95% em até ${LG.fmtMs(sum.clientP95)}</small></div>
</div>
<div class="lg-panel lg-chart">
  <h4><i class="bi bi-bar-chart-fill" style="color:#818cf8"></i> Chamadas por hora</h4>
  <div class="lg-legend-row"><span><i style="background:#818cf8"></i>Concluídas</span><span><i style="background:#ef4444"></i>Com problema (erro ou recusa)</span></div>
  <div class="lg-hours" id="lg-hours"><div class="lg-hours-grid">${grid}</div>${cols}</div>
  <div class="lg-hours-x">${xLabels}</div>
</div>
<div class="lg-dash-grid">
  <div class="lg-panel">
    <h4><i class="bi bi-box-arrow-in-right" style="color:#60a5fa"></i> Por método <small>(o que o AGV chamou)</small></h4>
    <table class="lg-mini-table"><thead><tr><th>Método</th><th class="num">Chamadas</th><th class="num">Problemas</th><th class="num">Tempo médio</th></tr></thead><tbody>${methodRows || '<tr><td colspan="4">—</td></tr>'}</tbody></table>
  </div>
  <div class="lg-panel">
    <h4><i class="bi bi-hourglass-split" style="color:#22d3ee"></i> Rotas do cliente <small>(mais lentas primeiro)</small></h4>
    <table class="lg-mini-table"><thead><tr><th>Rota</th><th class="num">Chamadas</th><th>HTTP</th><th class="num">Média</th><th class="num">95%</th></tr></thead><tbody>${routeRows || '<tr><td colspan="5">—</td></tr>'}</tbody></table>
  </div>
</div>
${errRows ? `<div class="lg-panel" style="margin-top:1rem">
  <h4><i class="bi bi-x-octagon-fill" style="color:#f87171"></i> Erros mais frequentes</h4>
  ${errRows}
</div>` : ''}`;
        dash.hidden = false;

        // Tooltip das colunas por hora
        const hoursEl = $('lg-hours');
        const tip = document.createElement('div');
        tip.className = 'lg-tooltip';
        tip.hidden = true;
        hoursEl.parentElement.appendChild(tip);
        hoursEl.addEventListener('mousemove', e => {
            const col = e.target.closest('.lg-hour');
            if (!col) { tip.hidden = true; return; }
            const h = +col.dataset.h, ok = +col.dataset.ok, bad = +col.dataset.bad;
            tip.innerHTML = `<b>${h}h–${h + 1}h</b> · ${(ok + bad).toLocaleString('pt-BR')} chamadas<br>${ok.toLocaleString('pt-BR')} concluídas · ${bad.toLocaleString('pt-BR')} com problema`;
            const box = hoursEl.parentElement.getBoundingClientRect(), r = col.getBoundingClientRect();
            tip.style.left = (r.left + r.width / 2 - box.left) + 'px';
            tip.style.top = (r.top - box.top - 6) + 'px';
            tip.hidden = false;
        });
        hoursEl.addEventListener('mouseleave', () => { tip.hidden = true; });

        // Clique em método/rota/erro filtra a lista
        dash.querySelectorAll('[data-filter]').forEach(el => el.addEventListener('click', () => {
            filter.value = el.dataset.filter;
            renderList();
            results.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }));
    }

    body.addEventListener('click', e => {
        const tr = e.target.closest('tr[data-id]');
        if (!tr) return;
        const call = calls.find(c => c.callid === tr.dataset.id);
        if (call) {
            select(call, lastContext);
            detailWrap.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    });

    detail.addEventListener('click', e => {
        const btn = e.target.closest('[data-copy]');
        if (!btn) return;
        copyText(btn.dataset.copy).then(() => {
            btn.innerHTML = '<i class="bi bi-check2"></i>';
            setTimeout(() => btn.innerHTML = '<i class="bi bi-clipboard"></i>', 1200);
        });
    });

    function copyText(text) {
        if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(text);
        // HTTP simples (sem HTTPS): clipboard API não está disponível.
        const ta = document.createElement('textarea');
        ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
        document.body.appendChild(ta); ta.select();
        try { document.execCommand('copy'); } finally { ta.remove(); }
        return Promise.resolve();
    }

    let filterTimer;
    filter.addEventListener('input', () => { clearTimeout(filterTimer); filterTimer = setTimeout(renderList, 120); });

    // ── Modo colar / abrir arquivo ────────────────────────────────────────
    // Arquivo grande fica guardado aqui em vez de ir para o textarea.
    let fileText = null, filePlaceholder = null;
    const currentText = () => (fileText !== null && input.value === filePlaceholder) ? fileText : input.value;
    const forgetFile = () => { fileText = filePlaceholder = null; };

    $('lg-run').addEventListener('click', () => analyze(currentText(), { context: 'trecho colado' }));
    $('lg-example').addEventListener('click', () => { forgetFile(); input.value = SAMPLE; analyze(SAMPLE, { context: 'log de exemplo' }); });
    $('lg-clear').addEventListener('click', () => { forgetFile(); input.value = ''; calls = []; results.hidden = true; detailWrap.hidden = true; nothing.hidden = true; input.focus(); });
    input.addEventListener('keydown', e => { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) analyze(currentText(), { context: 'trecho colado' }); });

    $('lg-file').addEventListener('change', e => {
        const file = e.target.files[0];
        if (!file) return;
        const reader = new FileReader();
        reader.onload = () => {
            const text = String(reader.result || '');
            forgetFile();
            // Arquivo grande não vai para o textarea (travaria a página); só é analisado.
            if (text.length > 300000) {
                fileText = text;
                filePlaceholder = `[Arquivo ${file.name}: ${(file.size / 1048576).toFixed(1).replace('.', ',')} MB carregado. O conteúdo não é exibido aqui por ser grande.]`;
                input.value = filePlaceholder;
            } else {
                input.value = text;
            }
            analyze(text, { context: file.name });
            e.target.value = '';
        };
        reader.readAsText(file);
    });
})();
</script>
@endpush

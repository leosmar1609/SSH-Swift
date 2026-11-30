@extends('layouts.app')

@section('title', 'Monitor de Tabulações')

@push('styles')
<style>
    .px-bar { display: flex; flex-wrap: wrap; gap: .75rem; align-items: flex-end; padding: 1.1rem 1.25rem; margin-bottom: 1rem; }
    .px-field { display: flex; flex-direction: column; gap: .35rem; margin: 0; }
    .px-field > span { font-size: 12px; font-weight: 600; color: var(--lp-text-muted); }
    .px-grow { flex: 1; min-width: 220px; }
    .px-chips { display: flex; flex-wrap: wrap; gap: .35rem; }
    .px-chip { border: 1px solid var(--lp-border); background: rgba(255,255,255,.04); color: var(--lp-text-muted); font: inherit; font-size: 12px; font-weight: 500; padding: .28rem .7rem; border-radius: 999px; cursor: pointer; transition: color .2s, border-color .2s, background .2s; }
    .px-chip:hover { color: #fff; border-color: rgba(129,140,248,.5); background: rgba(99,102,241,.1); }
    .px-conn-meta { font-size: 12px; color: var(--lp-text-subtle); font-family: 'JetBrains Mono', monospace; }
    .px-status { font-size: 12.5px; color: var(--lp-text-muted); display: inline-flex; align-items: center; gap: .4rem; }
    .px-status.is-err { color: #fca5a5; }
    .px-status.is-ok { color: #6ee7b7; }

    .px-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .75rem; margin-bottom: 1rem; }
    .px-kpi { padding: 1rem 1.15rem; }
    .px-kpi span { display: block; font-size: 12px; font-weight: 600; color: var(--lp-text-muted); }
    .px-kpi strong { display: block; font-size: 26px; font-weight: 700; letter-spacing: -.6px; color: var(--lp-text); margin-top: .1rem; font-variant-numeric: tabular-nums; }
    .px-kpi small { font-size: 12px; color: var(--lp-text-subtle); }

    .px-panel { padding: 1.1rem 1.25rem; margin-bottom: 1rem; }
    .px-panel h3 { font-size: 15px; font-weight: 700; margin: 0 0 .2rem; display: flex; align-items: center; gap: .5rem; }
    .px-panel .px-sub { font-size: 12.5px; color: var(--lp-text-muted); margin: 0 0 .9rem; }
    .px-grid { display: grid; grid-template-columns: minmax(0, 1.15fr) minmax(0, .85fr); gap: 1rem; }
    .px-grid .px-panel { margin-bottom: 0; }

    /* Gráfico de colunas (registros no tempo) */
    .px-chart { position: relative; }
    .px-cols { position: relative; display: flex; align-items: flex-end; gap: 2px; height: 170px; padding-left: 3rem; }
    .px-gridlines { position: absolute; inset: 0 0 0 3rem; pointer-events: none; }
    .px-gridlines div { position: absolute; left: 0; right: 0; border-top: 1px dashed rgba(255,255,255,.07); }
    .px-gridlines b { position: absolute; left: -3rem; width: 2.7rem; text-align: right; transform: translateY(-50%); font-size: 10.5px; font-weight: 500; color: var(--lp-text-subtle); }
    .px-col { flex: 1; min-width: 2px; height: 100%; display: flex; align-items: flex-end; justify-content: center; cursor: default; }
    .px-col:hover { background: rgba(255,255,255,.035); border-radius: 4px 4px 0 0; }
    .px-col i { display: block; width: 100%; max-width: 26px; background: #818cf8; border-radius: 4px 4px 0 0; transition: filter .15s; }
    .px-col:hover i { filter: brightness(1.2); }
    .px-xaxis { display: flex; gap: 2px; padding-left: 3rem; margin-top: .3rem; padding-top: .3rem; border-top: 1px solid rgba(255,255,255,.12); font-size: 10.5px; color: var(--lp-text-subtle); }
    .px-xaxis span { flex: 1; min-width: 2px; text-align: center; white-space: nowrap; overflow: visible; }
    .px-tooltip { position: absolute; z-index: 5; pointer-events: none; padding: .45rem .65rem; border-radius: 10px; font-size: 12px; color: var(--lp-text); background: rgba(15,19,32,.95); border: 1px solid var(--lp-border); box-shadow: 0 12px 28px -12px rgba(0,0,0,.9); white-space: nowrap; transform: translate(-50%, -100%); }
    .px-tooltip b { color: #fff; }

    /* Lista de códigos de tabulação */
    .px-tab-row { display: grid; grid-template-columns: minmax(70px, 130px) minmax(0, 1fr) 128px; gap: .35rem .85rem; align-items: center; padding: .45rem .5rem; border-radius: 10px; cursor: pointer; transition: background .15s; }
    .px-tab-row:hover, .px-tab-row.active { background: rgba(255,255,255,.05); }
    .px-tab-row.active { box-shadow: inset 2px 0 0 #818cf8; }
    .px-tab-cod { font-family: 'JetBrains Mono', monospace; font-size: 13px; color: var(--lp-text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .px-tab-track { height: 10px; border-radius: 4px; background: rgba(255,255,255,.05); overflow: hidden; }
    .px-tab-track i { display: block; height: 100%; border-radius: 4px; background: #818cf8; }
    .px-tab-val { font-size: 12.5px; color: var(--lp-text-muted); font-variant-numeric: tabular-nums; text-align: right; white-space: nowrap; }
    .px-tab-val b { color: var(--lp-text); font-weight: 600; }
    .px-scroll { max-height: 420px; overflow: auto; margin: 0 -.5rem; padding: 0 .5rem; }

    .px-table { width: 100%; border-collapse: collapse; font-size: 12.5px; }
    .px-table th { position: sticky; top: 0; z-index: 1; text-align: left; font-size: 10.5px; text-transform: uppercase; letter-spacing: .5px; color: var(--lp-text-subtle); font-weight: 600; padding: .55rem .6rem; background: rgba(14,18,31,.96); border-bottom: 1px solid var(--lp-border); white-space: nowrap; }
    .px-table td { padding: .5rem .6rem; border-bottom: 1px solid var(--lp-border-muted); color: var(--lp-text-muted); white-space: nowrap; font-variant-numeric: tabular-nums; max-width: 320px; overflow: hidden; text-overflow: ellipsis; }
    .px-table td:first-child { color: var(--lp-text); }
    .px-table .num { text-align: right; }
    .px-table tr.px-click { cursor: pointer; }
    .px-table tr.px-click:hover td { background: rgba(255,255,255,.03); }
    .px-table-wrap { max-height: 460px; overflow: auto; border: 1px solid var(--lp-border); border-radius: 12px; }

    .px-filter-tag { display: inline-flex; align-items: center; gap: .4rem; font-size: 12px; padding: .2rem .35rem .2rem .7rem; border-radius: 999px; color: #c7d2fe; background: rgba(99,102,241,.15); border: 1px solid rgba(129,140,248,.4); }
    .px-filter-tag button { border: 0; background: transparent; color: inherit; cursor: pointer; padding: 0 .2rem; border-radius: 50%; }
    .px-filter-tag button:hover { background: rgba(255,255,255,.12); }
    .px-rec-head { display: flex; align-items: center; justify-content: space-between; gap: .75rem; flex-wrap: wrap; margin-bottom: .8rem; }

    .px-cod-wrap { position: relative; display: block; }
    .px-cod-wrap > i { position: absolute; left: .8rem; top: 50%; transform: translateY(-50%); z-index: 2; color: var(--lp-text-subtle); font-size: 13px; pointer-events: none; }
    .px-cod-wrap .lp-input { padding-left: 2.1rem; padding-right: 2.1rem; font-family: 'JetBrains Mono', monospace; font-size: 13px; }
    .px-cod-wrap .lp-input.is-active { border-color: rgba(129,140,248,.8); box-shadow: 0 0 0 3px rgba(99,102,241,.15); }
    .px-cod-wrap button { position: absolute; right: .4rem; top: 50%; transform: translateY(-50%); z-index: 2; border: 0; background: transparent; color: var(--lp-text-subtle); padding: .2rem .4rem; border-radius: 6px; cursor: pointer; }
    .px-cod-wrap button:hover { color: #fff; background: rgba(255,255,255,.08); }
    .px-back { display: inline-flex; align-items: center; gap: .35rem; font-size: 12.5px; color: var(--lp-text-muted); text-decoration: none; margin-bottom: .4rem; }
    .px-back:hover { color: #fff; }
    .px-conn-grid { display: grid; grid-template-columns: minmax(0, 1.6fr) 90px minmax(0, 1fr) minmax(0, 1fr) minmax(0, 1.1fr) auto; gap: .75rem; align-items: end; }
    .px-live { display: inline-flex; align-items: center; gap: .5rem; font-size: 13px; font-weight: 700; color: #6ee7b7; }
    .px-live .dot { width: 9px; height: 9px; border-radius: 50%; background: #34d399; animation: px-ping 2.2s infinite; }
    @keyframes px-ping { 0% { box-shadow: 0 0 0 0 rgba(52,211,153,.55); } 80%, 100% { box-shadow: 0 0 0 8px rgba(52,211,153,0); } }
    @media (max-width: 1100px) { .px-conn-grid { grid-template-columns: 1fr 1fr; } }
    .px-empty-note { font-size: 13px; color: var(--lp-text-muted); padding: .5rem 0; }
    .px-cols-list { display: flex; flex-wrap: wrap; gap: .3rem; margin-top: .5rem; }
    .px-cols-list code { font-size: 11.5px; }

    @media (max-width: 960px) {
        .px-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .px-grid { grid-template-columns: 1fr; }
    }
</style>
@endpush

@section('content')

<div class="lp-page-header">
    <div>
        <a href="{{ route('connections.index') }}" class="px-back"><i class="bi bi-arrow-left"></i> Servidores</a>
        <h1 class="lp-page-title">Monitor de Tabulações</h1>
        <p class="lp-page-subtitle"><i class="bi bi-hdd-rack"></i> <strong style="color:var(--lp-text)">{{ $connection->name }}</strong> · tabela <code>{{ $table }}</code> · somente leitura</p>
    </div>
    <a href="{{ route('explorer.show', $connection) }}" class="btn-lp-secondary"><i class="bi bi-folder2-open"></i> Abrir Explorer</a>
</div>

{{-- Configuração do banco deste servidor (uma vez; senha criptografada) --}}
<div class="lp-card px-panel" id="pxConnectCard" @if($setting) hidden @endif>
    <h3><i class="bi bi-database-gear" style="color:#818cf8"></i> <span id="pxCfgTitle">{{ $setting ? 'Configuração do banco' : 'Configure o banco de dados deste servidor' }}</span></h3>
    <p class="px-sub">
        @if(! $setting) É só na primeira vez. @endif
        Informe o banco onde fica a tabela <code>{{ $table }}</code>. A senha do banco é diferente da do servidor: ela fica guardada <strong>criptografada</strong> e só você usa.
    </p>
    <form id="pxConnForm" autocomplete="off" class="px-conn-grid">
        <label class="px-field">
            <span>Host do banco</span>
            <input name="host" class="lp-input" required value="{{ $setting['host'] ?? $connection->host }}" placeholder="IP ou nome do servidor do banco" autocomplete="off" spellcheck="false">
        </label>
        <label class="px-field">
            <span>Porta</span>
            <input name="port" type="number" class="lp-input" required value="{{ $setting['port'] ?? 3306 }}" min="1" max="65535">
        </label>
        <label class="px-field">
            <span>Usuário</span>
            <input name="username" class="lp-input" required value="{{ $setting['username'] ?? '' }}" autocomplete="off" spellcheck="false">
        </label>
        <label class="px-field">
            <span>Senha</span>
            <input name="password" type="password" class="lp-input" autocomplete="new-password" placeholder="{{ ($setting['hasPassword'] ?? false) ? 'Em branco: manter a atual' : '' }}">
        </label>
        <label class="px-field">
            <span>Banco (schema) <em style="font-style:normal;font-weight:400;color:var(--lp-text-subtle)">opcional</em></span>
            <input name="database" class="lp-input" value="{{ $setting['database'] ?? '' }}" placeholder="Em branco: eu procuro" autocomplete="off" spellcheck="false">
        </label>
        <div class="px-field">
            <span>&nbsp;</span>
            <button type="submit" class="btn-lp-primary" id="pxConnectBtn"><i class="bi bi-check2-circle"></i> Salvar e conectar</button>
        </div>
    </form>
    <div class="d-flex align-items-center gap-2 flex-wrap" style="margin-top:.85rem">
        <span class="px-status" id="pxConnStatus" role="status"></span>
        <span style="margin-left:auto" class="d-flex gap-2">
            <button type="button" class="btn-lp-secondary" id="pxCfgCancel" @if(! $setting) hidden @endif>Cancelar</button>
            <button type="button" class="btn-lp-danger" id="pxCfgRemove" @if(! $setting) hidden @endif><i class="bi bi-trash3"></i> Remover configuração</button>
        </span>
    </div>
    <div id="pxDbChoice" class="px-chips" style="margin-top:.5rem" hidden></div>
</div>

<div id="pxMain" @if(! $setting) hidden @endif>
    {{-- Banco configurado --}}
    <div class="lp-card px-bar" style="align-items:center">
        <div class="px-live" id="pxLive"><span class="dot"></span> <span id="pxLiveText">Banco configurado</span></div>
        <code class="px-conn-meta" id="pxConnMeta" style="font-size:12.5px"></code>
        <span class="px-status" id="pxConnInfo"></span>
        <span style="margin-left:auto" class="d-flex gap-2">
            <button type="button" class="btn-lp-secondary lp-icon-btn-sm" id="pxRetest" title="Testar a conexão de novo"><i class="bi bi-arrow-repeat"></i></button>
            <button type="button" class="btn-lp-secondary" id="pxCfgEdit"><i class="bi bi-gear"></i> Configuração do banco</button>
        </span>
    </div>

    <div class="lp-card px-bar">
        <label class="px-field">
            <span>De</span>
            <input type="datetime-local" id="pxFrom" class="lp-input">
        </label>
        <label class="px-field">
            <span>Até</span>
            <input type="datetime-local" id="pxTo" class="lp-input">
        </label>
        <label class="px-field px-grow" style="max-width:340px">
            <span title="Opcional. Vários códigos separados por vírgula; &quot;vazio&quot; = registros sem código.">Código de tabulação</span>
            <span class="px-cod-wrap">
                <i class="bi bi-tag"></i>
                <input type="text" id="pxCods" class="lp-input" list="pxCodList" placeholder="Todos · ex.: 101 ou 101, 205" autocomplete="off" spellcheck="false">
                <button type="button" id="pxCodsClear" title="Limpar filtro" hidden><i class="bi bi-x-lg"></i></button>
            </span>
            <datalist id="pxCodList"></datalist>
        </label>
        <div class="px-field">
            <span>Atalhos</span>
            <div class="px-chips">
                <button type="button" class="px-chip" data-range="today">Hoje</button>
                <button type="button" class="px-chip" data-range="yesterday">Ontem</button>
                <button type="button" class="px-chip" data-range="7d">Últimos 7 dias</button>
                <button type="button" class="px-chip" data-range="month">Este mês</button>
            </div>
        </div>
        <div class="px-field" style="margin-left:auto">
            <span>&nbsp;</span>
            <button type="button" class="btn-lp-primary" id="pxRun"><i class="bi bi-bar-chart-fill"></i> Analisar</button>
        </div>
        <div style="flex-basis:100%"><span class="px-status" id="pxRunStatus" role="status"></span></div>
    </div>

    {{-- Resultado --}}
    <div id="pxResult" hidden>
        <div class="px-kpis">
            <div class="lp-card px-kpi"><span>Registros</span><strong id="kTotal">—</strong><small id="kTotalSub"></small></div>
            <div class="lp-card px-kpi"><span>IDs distintos ({{ $cols['id'] }})</span><strong id="kIds">—</strong><small id="kIdsSub"></small></div>
            <div class="lp-card px-kpi"><span>Códigos de tabulação ({{ $cols['tab'] }})</span><strong id="kTabs">—</strong><small id="kTabsSub"></small></div>
            <div class="lp-card px-kpi"><span>Primeiro e último registro</span><strong id="kSpan" style="font-size:16px;letter-spacing:0;margin-top:.45rem">—</strong><small id="kSpanSub"></small></div>
        </div>

        <div class="lp-card px-panel px-chart">
            <h3><i class="bi bi-bar-chart-fill" style="color:#818cf8"></i> Registros <span id="pxTlUnit">por hora</span></h3>
            <p class="px-sub">Pelo campo <code>{{ $cols['date'] }}</code>. Passe o mouse numa coluna para ver o número.</p>
            <div class="px-cols" id="pxCols"></div>
            <div class="px-xaxis" id="pxX"></div>
        </div>

        <div class="px-grid">
            <div class="lp-card px-panel">
                <h3><i class="bi bi-tags-fill" style="color:#818cf8"></i> Por código de tabulação</h3>
                <p class="px-sub">Clique num código para ver os registros dele.</p>
                <div class="px-scroll" id="pxTabs"></div>
            </div>
            <div class="lp-card px-panel">
                <h3><i class="bi bi-fingerprint" style="color:#22d3ee"></i> IDs que se repetem</h3>
                <p class="px-sub" id="pxRepSub">IDs com mais de um registro no período. Clique para ver.</p>
                <div class="px-scroll" id="pxRep"></div>
            </div>
        </div>

        <div class="lp-card px-panel" style="margin-top:1rem" id="pxRecords">
            <div class="px-rec-head">
                <div>
                    <h3><i class="bi bi-table" style="color:#a5b4fc"></i> Registros</h3>
                    <p class="px-sub" style="margin:0" id="pxRecSub">Os mais recentes do período.</p>
                </div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span id="pxFilterTags" class="d-flex gap-2 flex-wrap"></span>
                    <input type="text" id="pxIdSearch" class="lp-input" placeholder="Buscar por id…" style="width:170px;padding:.4rem .75rem;font-size:13px">
                    <button type="button" class="btn-lp-secondary" id="pxExport"><i class="bi bi-filetype-csv"></i> Exportar CSV</button>
                </div>
            </div>
            <div class="px-table-wrap"><table class="px-table" id="pxRecTable"></table></div>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<script>
(function () {
    const $ = id => document.getElementById(id);
    const R = {
        settings: @json(route('tabulacoes.settings.save', $connection)),
        test:     @json(route('tabulacoes.test', $connection)),
        analyze:  @json(route('tabulacoes.analyze', $connection)),
        records:  @json(route('tabulacoes.records', $connection)),
        export:   @json(route('tabulacoes.export', $connection)),
    };
    const COLS = @json($cols);
    const TABLE = @json($table);
    let SETTING = @json($setting);
    const nf = n => Number(n).toLocaleString('pt-BR');
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const br = dt => {
        if (!dt) return '—';
        const [d, t] = String(dt).split(' ');
        const [y, m, dd] = d.split('-');
        return `${dd}/${m}/${y}${t ? ' ' + t.slice(0, 8) : ''}`;
    };
    // dd/mm hh:mm (para tabelas estreitas)
    const brShort = dt => {
        if (!dt) return '—';
        const [d, t] = String(dt).split(' ');
        const [, m, dd] = d.split('-');
        return `${dd}/${m}${t ? ' ' + t.slice(0, 5) : ''}`;
    };
    function errMsg(e) {
        const r = e.response?.data;
        return r?.errors ? Object.values(r.errors).flat()[0] : (r?.message || e.message || 'Erro inesperado.');
    }
    function setStatus(el, html, kind = '') {
        el.innerHTML = html;
        el.className = 'px-status' + (kind ? ' is-' + kind : '');
    }

    // ── Configuração do banco (salva por servidor, senha criptografada) ──
    const form = $('pxConnForm');

    function showConfig(show) {
        $('pxConnectCard').hidden = !show;
        $('pxMain').hidden = show || !SETTING;
        $('pxCfgCancel').hidden = !SETTING;
        $('pxCfgRemove').hidden = !SETTING;
        $('pxCfgTitle').textContent = SETTING ? 'Configuração do banco' : 'Configure o banco de dados deste servidor';
        if (show) setTimeout(() => (form.elements.username.value ? form.elements.password : form.elements.username).focus(), 50);
    }

    function showMeta(info) {
        $('pxConnMeta').textContent = SETTING ? `${SETTING.username}@${SETTING.host}:${SETTING.port} / ${SETTING.database}` : '';
        if (info) {
            const warn = info.dateIndexed ? '' : ` · <span style="color:#fcd34d">a coluna ${esc(COLS.date)} não tem índice: períodos grandes podem demorar</span>`;
            setStatus($('pxConnInfo'), `${esc(info.version)} · tabela com ~${nf(info.approxRows ?? 0)} registros${warn}`);
        }
    }

    function setLive(ok, text) {
        $('pxLive').style.color = ok ? '#6ee7b7' : '#fca5a5';
        $('pxLive').querySelector('.dot').style.background = ok ? '#34d399' : '#f87171';
        $('pxLiveText').textContent = text;
    }

    async function retest() {
        setLive(true, 'Testando…');
        setStatus($('pxConnInfo'), '<i class="bi bi-arrow-repeat lp-spin"></i>');
        try {
            const { data } = await axios.post(R.test);
            setLive(true, 'Conectado');
            showMeta(data);
            return true;
        } catch (e) {
            setLive(false, 'Sem conexão');
            setStatus($('pxConnInfo'), `<i class="bi bi-x-circle-fill"></i> ${esc(errMsg(e))} — confira em "Configuração do banco".`, 'err');
            return false;
        }
    }

    async function saveConfig(cfg) {
        $('pxConnectBtn').disabled = true;
        $('pxDbChoice').hidden = true;
        setStatus($('pxConnStatus'), '<i class="bi bi-arrow-repeat lp-spin"></i> Testando a conexão…');
        try {
            const { data } = await axios.post(R.settings, cfg);

            // A tabela existe em mais de um banco: escolher qual (ainda não salvou).
            if (data.needsDatabase) {
                setStatus($('pxConnStatus'), `<i class="bi bi-info-circle-fill"></i> Conectou (${esc(data.version)}). A tabela <code>${esc(TABLE)}</code> existe em mais de um banco — escolha qual:`);
                $('pxDbChoice').innerHTML = data.databases.map(d => `<button type="button" class="px-chip" data-db="${esc(d)}">${esc(d)}</button>`).join('');
                $('pxDbChoice').hidden = false;
                $('pxDbChoice').querySelectorAll('[data-db]').forEach(b => b.addEventListener('click', () => {
                    form.elements.database.value = b.dataset.db;
                    saveConfig({ ...cfg, database: b.dataset.db });
                }));
                return;
            }

            SETTING = data.setting;
            form.elements.database.value = SETTING.database;
            form.elements.password.value = '';
            form.elements.password.placeholder = 'Em branco: manter a atual';
            setStatus($('pxConnStatus'), '');
            showConfig(false);
            setLive(true, 'Conectado');
            showMeta(data);
            run();
        } catch (e) {
            setStatus($('pxConnStatus'), `<i class="bi bi-x-circle-fill"></i> ${esc(errMsg(e))}`, 'err');
        } finally {
            $('pxConnectBtn').disabled = false;
        }
    }

    form.addEventListener('submit', ev => {
        ev.preventDefault();
        const f = form.elements;
        saveConfig({
            host: f.host.value.trim(), port: f.port.value, username: f.username.value.trim(),
            password: f.password.value, database: f.database.value.trim(),
        });
    });
    $('pxCfgEdit').addEventListener('click', () => showConfig(true));
    $('pxCfgCancel').addEventListener('click', () => { setStatus($('pxConnStatus'), ''); showConfig(false); });
    $('pxRetest').addEventListener('click', retest);
    $('pxCfgRemove').addEventListener('click', async () => {
        if (!confirm('Remover a configuração do banco deste servidor? (o banco em si não é alterado)')) return;
        try {
            await axios.delete(R.settings);
            location.reload();
        } catch (e) {
            setStatus($('pxConnStatus'), `<i class="bi bi-x-circle-fill"></i> ${esc(errMsg(e))}`, 'err');
        }
    });

    // ── Período ──────────────────────────────────────────────────────────
    const pad = n => String(n).padStart(2, '0');
    const toLocal = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
    function setRange(kind) {
        const now = new Date(), s = new Date(now), e = new Date(now);
        s.setHours(0, 0, 0, 0); e.setHours(23, 59, 0, 0);
        if (kind === 'yesterday') { s.setDate(s.getDate() - 1); e.setDate(e.getDate() - 1); }
        if (kind === '7d') s.setDate(s.getDate() - 6);
        if (kind === 'month') s.setDate(1);
        $('pxFrom').value = toLocal(s); $('pxTo').value = toLocal(e);
    }
    document.querySelectorAll('[data-range]').forEach(b => b.addEventListener('click', () => { setRange(b.dataset.range); run(); }));
    setRange('today');

    // ── Análise ──────────────────────────────────────────────────────────
    const filters = { cod: null, id: null };
    let lastAnalysis = null;

    function params(extra = {}) {
        return { from: $('pxFrom').value, to: $('pxTo').value, cods: $('pxCods').value.trim(), ...extra };
    }

    // ── Filtro por código de tabulação (vale para toda a análise) ────────
    const knownCods = new Set();
    const codsInput = $('pxCods');
    const codsList = () => codsInput.value.split(/[,;\s]+/).map(s => s.trim()).filter(Boolean);
    function syncCodsUi() {
        const on = codsList().length > 0;
        codsInput.classList.toggle('is-active', on);
        $('pxCodsClear').hidden = !on;
    }
    codsInput.addEventListener('input', syncCodsUi);
    codsInput.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); run(); } });
    $('pxCodsClear').addEventListener('click', () => { codsInput.value = ''; syncCodsUi(); run(); });
    function rememberCods(byTab) {
        byTab.forEach(r => knownCods.add(r.cod === null ? 'vazio' : String(r.cod)));
        $('pxCodList').innerHTML = [...knownCods].sort((a, b) => a.localeCompare(b, 'pt-BR', { numeric: true })).map(c => `<option value="${esc(c)}">`).join('');
    }

    async function run() {
        if (!SETTING) return;
        $('pxRun').disabled = true;
        setStatus($('pxRunStatus'), '<i class="bi bi-arrow-repeat lp-spin"></i> Consultando o banco…');
        filters.cod = filters.id = null;
        $('pxIdSearch').value = '';
        try {
            const { data } = await axios.post(R.analyze, params(), { timeout: 400000 });
            lastAnalysis = data;
            rememberCods(data.byTab);
            renderAnalysis(data);
            $('pxResult').hidden = false;
            const cods = codsList();
            const filtro = cods.length ? ` Filtrado por ${esc(COLS.tab)}: <strong>${cods.map(esc).join(', ')}</strong>.` : '';
            setStatus($('pxRunStatus'), `<i class="bi bi-check2-circle"></i> Consulta feita em ${data.ms < 1000 ? data.ms + ' ms' : (data.ms / 1000).toFixed(1).replace('.', ',') + ' s'}.${filtro}`, 'ok');
            loadRecords();
        } catch (e) {
            setStatus($('pxRunStatus'), `<i class="bi bi-x-circle-fill"></i> ${esc(errMsg(e))}`, 'err');
            if (e.response?.data?.needsSetup) { SETTING = null; showConfig(true); } // configuração foi apagada em outra aba
        } finally {
            $('pxRun').disabled = false;
        }
    }
    $('pxRun').addEventListener('click', run);

    function renderAnalysis(a) {
        const t = a.totals;
        $('kTotal').textContent = nf(t.total);
        $('kTotalSub').textContent = codsList().length ? 'no período, só dos códigos filtrados' : 'no período escolhido';
        $('kIds').textContent = nf(t.ids);
        $('kIdsSub').textContent = t.total && t.ids === t.total ? 'cada registro tem um id diferente' : (t.total ? `${nf(t.total - t.ids)} registros repetem um id` : '');
        $('kTabs').textContent = nf(t.tabs);
        $('kTabsSub').textContent = a.byTab[0] ? `mais comum: ${a.byTab[0].cod ?? '(vazio)'}` : '';
        $('kSpan').textContent = t.total ? `${br(t.first)}` : '—';
        $('kSpanSub').textContent = t.total ? `até ${br(t.last)}` : 'nenhum registro';

        renderTimeline(a.timeline);
        renderTabs(a.byTab, t.total);
        renderRepeated(a.repeated, t);
    }

    function renderTimeline(tl) {
        const hourly = tl.unit === 'hour';
        $('pxTlUnit').textContent = hourly ? 'por hora' : 'por dia';
        // Preenche horas/dias sem registro com zero, para o eixo ficar contínuo.
        const pts = [];
        const map = new Map(tl.points.map(p => [p.bucket, p.total]));
        const from = new Date($('pxFrom').value), to = new Date($('pxTo').value);
        const cur = new Date(from);
        if (hourly) cur.setMinutes(0, 0, 0); else cur.setHours(0, 0, 0, 0);
        let guard = 0;
        while (cur <= to && guard++ < 2000) {
            const key = `${cur.getFullYear()}-${pad(cur.getMonth() + 1)}-${pad(cur.getDate())}` + (hourly ? ` ${pad(cur.getHours())}:00` : '');
            pts.push({ key, total: map.get(key) || 0, d: new Date(cur) });
            if (hourly) cur.setHours(cur.getHours() + 1); else cur.setDate(cur.getDate() + 1);
        }

        const max = Math.max(1, ...pts.map(p => p.total));
        const step = Math.pow(10, Math.floor(Math.log10(max)));
        const nice = Math.ceil(max / step) * step;
        const labelEvery = Math.max(1, Math.ceil(pts.length / 12));
        const lbl = p => hourly ? (pts.length > 24 ? `${pad(p.d.getDate())}/${pad(p.d.getMonth() + 1)} ${p.d.getHours()}h` : `${p.d.getHours()}h`) : `${pad(p.d.getDate())}/${pad(p.d.getMonth() + 1)}`;

        $('pxCols').innerHTML = `<div class="px-gridlines">${[1, .5].map(f => `<div style="top:${(1 - f) * 100}%"><b>${nf(Math.round(nice * f))}</b></div>`).join('')}</div>` +
            pts.map((p, i) => `<div class="px-col" data-i="${i}">${p.total ? `<i style="height:${(p.total / nice) * 100}%"></i>` : ''}</div>`).join('');
        $('pxX').innerHTML = pts.map((p, i) => `<span>${i % labelEvery === 0 ? lbl(p) : ''}</span>`).join('');

        const chart = $('pxCols').parentElement;
        let tip = chart.querySelector('.px-tooltip');
        if (!tip) { tip = document.createElement('div'); tip.className = 'px-tooltip'; chart.appendChild(tip); }
        tip.hidden = true;
        $('pxCols').onmousemove = e => {
            const col = e.target.closest('.px-col');
            if (!col) { tip.hidden = true; return; }
            const p = pts[+col.dataset.i];
            const when = hourly ? `${pad(p.d.getDate())}/${pad(p.d.getMonth() + 1)} ${p.d.getHours()}h–${p.d.getHours() + 1}h` : `${pad(p.d.getDate())}/${pad(p.d.getMonth() + 1)}/${p.d.getFullYear()}`;
            tip.innerHTML = `<b>${when}</b> · ${nf(p.total)} registro${p.total === 1 ? '' : 's'}`;
            const box = chart.getBoundingClientRect(), r = col.getBoundingClientRect();
            tip.style.left = (r.left + r.width / 2 - box.left) + 'px';
            tip.style.top = (r.top - box.top + 4) + 'px';
            tip.hidden = false;
        };
        $('pxCols').onmouseleave = () => { tip.hidden = true; };
    }

    const NULL_COD = '__NULL__';
    const codKey = cod => cod === null ? NULL_COD : String(cod);

    function renderTabs(list, total) {
        if (!list.length) { $('pxTabs').innerHTML = '<p class="px-empty-note">Nenhum registro no período.</p>'; return; }
        const max = list[0].total;
        $('pxTabs').innerHTML = list.map(r => `
            <div class="px-tab-row ${filters.cod === codKey(r.cod) ? 'active' : ''}" data-cod="${esc(codKey(r.cod))}" title="${nf(r.total)} registros · ${nf(r.ids)} ids distintos · de ${br(r.first)} a ${br(r.last)}">
                <div class="px-tab-cod">${r.cod === null ? '<em>(vazio)</em>' : esc(r.cod)}</div>
                <div class="px-tab-track"><i style="width:${Math.max(1.5, r.total / max * 100)}%"></i></div>
                <div class="px-tab-val"><b>${nf(r.total)}</b> · ${(r.total / total * 100).toFixed(1).replace('.', ',')}%</div>
            </div>`).join('') + (list.length >= 500 ? '<p class="px-empty-note">Mostrando os 500 códigos mais frequentes.</p>' : '');
        $('pxTabs').querySelectorAll('.px-tab-row').forEach(row => row.addEventListener('click', () => {
            filters.cod = filters.cod === row.dataset.cod ? null : row.dataset.cod;
            renderTabs(lastAnalysis.byTab, lastAnalysis.totals.total);
            loadRecords(true);
        }));
    }

    function renderRepeated(list, totals) {
        if (!totals.total) { $('pxRep').innerHTML = '<p class="px-empty-note">Nenhum registro no período.</p>'; return; }
        if (!list.length) { $('pxRep').innerHTML = `<p class="px-empty-note"><i class="bi bi-check-circle" style="color:#34d399"></i> Nenhum id se repete no período: cada registro tem um <code>${esc(COLS.id)}</code> diferente.</p>`; return; }
        $('pxRep').innerHTML = `<table class="px-table"><thead><tr><th>${esc(COLS.id)}</th><th class="num">Registros</th><th class="num">Códigos</th><th>Primeiro</th><th>Último</th></tr></thead><tbody>` +
            list.map(r => `<tr class="px-click" data-id="${esc(r.id)}"><td>${esc(r.id)}</td><td class="num">${nf(r.total)}</td><td class="num">${nf(r.tabs)}</td><td>${brShort(r.first)}</td><td>${brShort(r.last)}</td></tr>`).join('') +
            '</tbody></table>' + (list.length >= 100 ? '<p class="px-empty-note">Mostrando os 100 ids que mais se repetem.</p>' : '');
        $('pxRep').querySelectorAll('tr[data-id]').forEach(tr => tr.addEventListener('click', () => {
            filters.id = tr.dataset.id;
            $('pxIdSearch').value = tr.dataset.id;
            loadRecords(true);
        }));
    }

    // ── Registros ────────────────────────────────────────────────────────
    function renderFilterTags() {
        const tags = [];
        if (filters.cod !== null) tags.push(`<span class="px-filter-tag">${esc(COLS.tab)} = ${filters.cod === NULL_COD ? '(vazio)' : esc(filters.cod)}<button type="button" data-clear="cod" title="Tirar filtro">×</button></span>`);
        if (filters.id) tags.push(`<span class="px-filter-tag">${esc(COLS.id)} = ${esc(filters.id)}<button type="button" data-clear="id" title="Tirar filtro">×</button></span>`);
        $('pxFilterTags').innerHTML = tags.join('');
        $('pxFilterTags').querySelectorAll('[data-clear]').forEach(b => b.addEventListener('click', () => {
            filters[b.dataset.clear] = null;
            if (b.dataset.clear === 'id') $('pxIdSearch').value = '';
            if (b.dataset.clear === 'cod') renderTabs(lastAnalysis.byTab, lastAnalysis.totals.total);
            loadRecords();
        }));
    }

    let recReq = 0;
    async function loadRecords(scroll = false) {
        renderFilterTags();
        const my = ++recReq;
        $('pxRecTable').innerHTML = '<tbody><tr><td><i class="bi bi-arrow-repeat lp-spin"></i> Carregando registros…</td></tr></tbody>';
        $('pxRecSub').textContent = 'Consultando…';
        if (scroll) $('pxRecords').scrollIntoView({ behavior: 'smooth', block: 'start' });
        try {
            const { data } = await axios.post(R.records, params({ cod: filters.cod ?? '', id: filters.id ?? '' }), { timeout: 400000 });
            if (my !== recReq) return;
            const rows = data.rows;
            $('pxRecSub').textContent = rows.length >= data.limit
                ? `Os ${nf(data.limit)} mais recentes do período. Para todos, use "Exportar CSV".`
                : `${nf(rows.length)} registro${rows.length === 1 ? '' : 's'}.`;
            if (!rows.length) { $('pxRecTable').innerHTML = '<tbody><tr><td>Nenhum registro com esse filtro.</td></tr></tbody>'; return; }
            const cols = Object.keys(rows[0]);
            const hi = c => [COLS.id, COLS.tab, COLS.date].map(x => x.toLowerCase()).includes(c.toLowerCase());
            $('pxRecTable').innerHTML =
                `<thead><tr>${cols.map(c => `<th${hi(c) ? ' style="color:#c7d2fe"' : ''}>${esc(c)}</th>`).join('')}</tr></thead><tbody>` +
                rows.map(r => `<tr>${cols.map(c => `<td title="${esc(r[c])}">${r[c] === null ? '<span style="color:var(--lp-text-subtle)">null</span>' : esc(c.toLowerCase() === COLS.date.toLowerCase() ? br(r[c]) : r[c])}</td>`).join('')}</tr>`).join('') +
                '</tbody>';
        } catch (e) {
            if (my === recReq) $('pxRecTable').innerHTML = `<tbody><tr><td class="px-status is-err">${esc(errMsg(e))}</td></tr></tbody>`;
        }
    }

    // CSV por POST (formulário temporário): a senha não vai para a URL nem para o histórico.
    $('pxExport').addEventListener('click', () => {
        if (!SETTING) return;
        // O download vai para um iframe invisível: a página não sai do lugar
        // (e a análise na tela continua como está).
        let frame = document.getElementById('pxDownloadFrame');
        if (!frame) {
            frame = document.createElement('iframe');
            frame.name = frame.id = 'pxDownloadFrame';
            frame.style.display = 'none';
            document.body.appendChild(frame);
        }
        const f = document.createElement('form');
        f.method = 'POST';
        f.action = R.export;
        f.target = 'pxDownloadFrame';
        f.style.display = 'none';
        const fields = { _token: document.querySelector('meta[name="csrf-token"]').content, ...params({ cod: filters.cod ?? '', id: filters.id ?? '' }) };
        for (const [k, v] of Object.entries(fields)) {
            const i = document.createElement('input');
            i.type = 'hidden'; i.name = k; i.value = v ?? '';
            f.appendChild(i);
        }
        document.body.appendChild(f);
        f.submit();
        f.remove();
    });

    let idTimer;
    $('pxIdSearch').addEventListener('input', () => {
        clearTimeout(idTimer);
        idTimer = setTimeout(() => { filters.id = $('pxIdSearch').value.trim() || null; loadRecords(); }, 450);
    });

    // ── Início: banco já configurado → testa e já mostra a análise de hoje ──
    if (SETTING) {
        showMeta();
        retest().then(ok => { if (ok) run(); });
    } else {
        showConfig(true);
    }
})();
</script>
@endpush

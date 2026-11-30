@extends('layouts.app')

@section('title', 'Guia do Log')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/log-guide.css') }}?v={{ @filemtime(public_path('css/log-guide.css')) }}">
@endpush

@section('content')

<div class="lp-page-header">
    <div>
        <h1 class="lp-page-title">Guia do Log da API</h1>
        <p class="lp-page-subtitle">Como ler o log de uma chamada: do pedido do AGV até a resposta que ele recebe.</p>
    </div>
    <a href="{{ route('loganalysis.index') }}" class="btn-lp-primary"><i class="bi bi-search"></i> Ir para a Análise de Log</a>
</div>

<nav class="lg-toc" aria-label="Seções">
    <a href="#caminho">O caminho de uma chamada</a>
    <a href="#ler-linha">Como ler uma linha</a>
    <a href="#etapas">As 5 etapas no log</a>
    <a href="#erros">Quando dá erro</a>
    <a href="#diagnostico">Onde olhar</a>
    <a href="#glossario">Glossário</a>
</nav>

{{-- ── 1. Fluxo ─────────────────────────────────────────────────────────── --}}
<section class="lg-section" id="caminho">
    <h2 class="lg-h2"><i class="bi bi-diagram-3" style="color:var(--lp-blue)"></i> O caminho de uma chamada</h2>
    <p class="lg-lead">Toda chamada passa pelas mesmas 5 etapas, sempre nesta ordem. Cada etapa aparece no log como um ou mais blocos. Clique numa etapa para ver como ela fica no log.</p>

    <div class="lg-flow">
        <a href="#etapa-1" class="lg-step lg-s1">
            <div class="lg-step-top"><span class="lg-dot">1</span>AGV chama a API</div>
            <p>O AGV pede um método (ex.: <em>consultaContrato</em>) e envia os campos.</p>
            <div class="lg-chips"><span class="lg-chip">INICIO</span><span class="lg-chip">Tentativas</span><span class="lg-chip">CamposValues</span></div>
        </a>
        <a href="#etapa-2" class="lg-step lg-s2">
            <div class="lg-step-top"><span class="lg-dot">2</span>API escolhe o destino</div>
            <p>A configuração do cliente diz para qual API externa a chamada vai.</p>
            <div class="lg-chips"><span class="lg-chip">WebServer (URL)</span></div>
        </a>
        <a href="#etapa-3" class="lg-step lg-s3">
            <div class="lg-step-top"><span class="lg-dot">3</span>Monta a requisição</div>
            <p>Os campos viram o corpo, a URL completa e os cabeçalhos do envio.</p>
            <div class="lg-chips"><span class="lg-chip">WebServer(Envio)</span><span class="lg-chip">Dados</span><span class="lg-chip">URL</span><span class="lg-chip">Header</span></div>
        </a>
        <a href="#etapa-4" class="lg-step lg-s4">
            <div class="lg-step-top"><span class="lg-dot">4</span>Cliente responde</div>
            <p>Chega a resposta do cliente, sem tratamento, e o código HTTP.</p>
            <div class="lg-chips"><span class="lg-chip">RetornoObj</span><span class="lg-chip">RetornoHeader</span></div>
        </a>
        <a href="#etapa-5" class="lg-step lg-s5">
            <div class="lg-step-top"><span class="lg-dot">5</span>API devolve ao AGV</div>
            <p>A resposta é tratada e formatada. É exatamente isso que o AGV recebe.</p>
            <div class="lg-chips"><span class="lg-chip">Retorno-Array</span><span class="lg-chip">WebServer(Retorno)</span></div>
        </a>
    </div>
</section>

{{-- ── 2. Anatomia ──────────────────────────────────────────────────────── --}}
<section class="lg-section" id="ler-linha">
    <h2 class="lg-h2"><i class="bi bi-text-paragraph" style="color:var(--lp-blue)"></i> Como ler uma linha</h2>
    <p class="lg-lead">Cada chamada tem um <strong>CallID</strong>, um identificador que aparece em quase todas as linhas dela. Para achar uma chamada no log, procure pelo CallID.</p>

    <div class="lg-anatomy">
        <div class="lg-anatomy-line"><span class="lg-a1">25/03/2026 08:47:53:335736</span> <span class="lg-a2">(Teste_Oktor)</span> <span class="lg-a3">(CamposValues (consultaContrato))</span> <span class="lg-a4">crm =&gt; pefisa_negociacao</span></div>
        <div class="lg-legend">
            <div class="lg-a1"><strong>Data e hora</strong>Quando aconteceu, com microssegundos. Serve para medir quanto cada etapa demorou.</div>
            <div class="lg-a2"><strong>CallID</strong>O identificador da chamada. Todas as linhas da mesma chamada têm o mesmo.</div>
            <div class="lg-a3"><strong>Bloco</strong>Qual parte da chamada é esta linha. Entre parênteses, o método chamado.</div>
            <div class="lg-a4"><strong>Conteúdo</strong>O dado em si. Normalmente no formato <code>campo =&gt; valor</code>.</div>
        </div>
    </div>

    <div class="lg-tips">
        <div class="lg-tip"><i class="bi bi-bookmark-fill"></i><strong>Todo bloco começa com duas linhas:</strong> <code>CallID: …</code> e <code>Type: …</code>. O <code>Type</code> diz que bloco é aquele. O conteúdo vem logo abaixo.</div>
        <div class="lg-tip"><i class="bi bi-list-ol"></i><strong>Em listas, a linha mostra <code>(1) (1)</code> no lugar do CallID.</strong> É o número do item. Por isso, leia o bloco inteiro, e não só as linhas que contêm o CallID.</div>
        <div class="lg-tip"><i class="bi bi-shuffle"></i><strong>Várias chamadas acontecem ao mesmo tempo.</strong> Os blocos de CallIDs diferentes podem aparecer intercalados. Siga sempre o mesmo CallID.</div>
    </div>
</section>

{{-- ── 3. Etapas ────────────────────────────────────────────────────────── --}}
<section class="lg-section" id="etapas">
    <h2 class="lg-h2"><i class="bi bi-signpost-split" style="color:var(--lp-blue)"></i> As 5 etapas no log</h2>
    <p class="lg-lead">Exemplo real de uma chamada <code>consultaContrato</code> com CallID <code>Teste_Oktor</code>, separado por etapa.</p>

    <div class="lg-stage lg-s1" id="etapa-1">
        <div>
            <h3><span class="lg-dot">1</span> AGV chama a API</h3>
            <p>Mostra a data e hora em que o AGV mandou a requisição, qual método ele chamou, o número da tentativa e os campos e valores que ele enviou.</p>
            <div class="lg-check-title">O que conferir aqui</div>
            <ul class="lg-check">
                <li>O <strong>método</strong> no <code>INICIO</code> é o esperado?</li>
                <li>Em <code>CamposValues</code>, algum campo veio <strong>vazio ou errado</strong>? Se sim, o problema começa no que o AGV enviou.</li>
                <li><code>Tentativas</code> acima de 1 indica que a chamada foi <strong>repetida</strong>.</li>
            </ul>
        </div>
        <div class="lg-blocks" data-sample="Teste_Oktor" data-stage="1"></div>
    </div>

    <div class="lg-stage lg-s2" id="etapa-2">
        <div>
            <h3><span class="lg-dot">2</span> API escolhe o destino</h3>
            <p>Mostra para onde a chamada vai. O nome depois do <code>-</code> é a rota da API do cliente, e o conteúdo é o endereço base dessa API.</p>
            <div class="lg-check-title">O que conferir aqui</div>
            <ul class="lg-check">
                <li>O endereço é o do <strong>cliente e ambiente certos</strong> (produção ou homologação)?</li>
            </ul>
        </div>
        <div class="lg-blocks" data-sample="Teste_Oktor" data-stage="2"></div>
    </div>

    <div class="lg-stage lg-s3" id="etapa-3">
        <div>
            <h3><span class="lg-dot">3</span> Monta a requisição</h3>
            <p>Mostra como a API transformou os campos do AGV na requisição para o cliente:</p>
            <ul class="lg-check">
                <li><code>WebServer(Envio)</code>: os dados, já com os <strong>nomes de campo do cliente</strong>.</li>
                <li><code>Dados</code>: o <strong>corpo</strong> exatamente como foi enviado (JSON, XML ou URL).</li>
                <li><code>URL</code>: o <strong>endereço completo</strong> que foi chamado.</li>
                <li><code>Header</code>: os <strong>cabeçalhos</strong>, como autenticação e tipo de conteúdo.</li>
            </ul>
            <div class="lg-check-title">O que conferir aqui</div>
            <ul class="lg-check">
                <li>Se o cliente diz que recebeu algo errado, <strong>é aqui que está o que foi realmente enviado</strong>.</li>
                <li>Para reproduzir a chamada, copie <code>URL</code>, <code>Header</code> e <code>Dados</code> para o <a href="{{ route('httpclient.index') }}" target="_blank" rel="noopener">HTTP Client</a> do painel.</li>
            </ul>
        </div>
        <div class="lg-blocks" data-sample="Teste_Oktor" data-stage="3"></div>
    </div>

    <div class="lg-stage lg-s4" id="etapa-4">
        <div>
            <h3><span class="lg-dot">4</span> Cliente responde</h3>
            <p><code>RetornoObj</code> é exatamente o que o cliente devolveu para a API, sem nenhum tratamento. <code>RetornoHeader</code> é o código HTTP da resposta.</p>
            <div class="lg-check-title">O que conferir aqui</div>
            <ul class="lg-check">
                <li>O código HTTP: veja a tabela em <a href="#diagnostico">Onde olhar</a>.</li>
                <li><strong>Código 200 não garante sucesso.</strong> Confira no <code>RetornoObj</code> se veio <code>"Sucesso": false</code> e uma <code>Mensagem</code>.</li>
                <li>A diferença de horário entre o <code>Header</code> (etapa 3) e o <code>RetornoObj</code> é o <strong>tempo que o cliente levou para responder</strong>. No exemplo: 104 ms.</li>
            </ul>
        </div>
        <div class="lg-blocks" data-sample="Teste_Oktor" data-stage="4"></div>
    </div>

    <div class="lg-stage lg-s5" id="etapa-5">
        <div>
            <h3><span class="lg-dot">5</span> API devolve ao AGV</h3>
            <p><code>Retorno-Array</code> é a resposta do cliente convertida em lista. <code>WebServer(Retorno) - Tratado</code> é a resposta já formatada pela API: <strong>o AGV recebe exatamente isso</strong>.</p>
            <div class="lg-check-title">O que conferir aqui</div>
            <ul class="lg-check">
                <li>Os formatos mudam nesta etapa. No exemplo, o vencimento passa de <code>2022-12-21</code> para <code>21/12/2022</code>, e o valor passa de <code>1450.67</code> para <code>1450,67</code>.</li>
                <li>Se o dado está certo no <code>RetornoObj</code> mas errado ou vazio aqui, o problema está na <strong>configuração de retorno</strong>, e não no cliente.</li>
            </ul>
        </div>
        <div class="lg-blocks" data-sample="Teste_Oktor" data-stage="5"></div>
    </div>
</section>

{{-- ── 4. Erros ─────────────────────────────────────────────────────────── --}}
<section class="lg-section lg-err" id="erros">
    <h2 class="lg-h2"><i class="bi bi-x-octagon" style="color:var(--lg-err)"></i> Quando dá erro</h2>
    <p class="lg-lead">Quando algo dá errado, aparecem blocos <code>Error</code>. O <code>Error (método)</code> diz em qual método falhou e o <code>Error (Geral)</code> traz a mensagem final. Nesse caso <strong>o AGV recebe código 500</strong> com essa mensagem.</p>

    <div class="lg-stage" style="border-top:0;padding-top:0">
        <div>
            <p>Neste exemplo, o cliente respondeu <strong>HTTP 200</strong>, mas com <code>"Sucesso": false</code> e a mensagem <em>"O vencimento deve ser menor que 31/03/2026"</em>. Mesmo com o 200, a API tratou como erro e o AGV recebeu erro.</p>
            <div class="lg-check-title">O que conferir aqui</div>
            <ul class="lg-check">
                <li>Leia a <strong>mensagem do erro</strong>. Normalmente ela já diz o motivo.</li>
                <li>Suba no log pelo mesmo CallID e veja o <code>RetornoObj</code>. Se a mensagem veio de lá, foi o <strong>cliente</strong> que recusou.</li>
            </ul>
        </div>
        <div class="lg-blocks" data-sample="uKuemVBDvm5IiYpmQCZzGdSShvqtm581451871" data-stage="all"></div>
    </div>
</section>

{{-- ── 5. Diagnóstico ───────────────────────────────────────────────────── --}}
<section class="lg-section" id="diagnostico">
    <h2 class="lg-h2"><i class="bi bi-compass" style="color:var(--lp-blue)"></i> Onde olhar</h2>
    <p class="lg-lead">Os problemas mais comuns e o bloco do log que responde cada um.</p>

    <div class="lg-table-wrap">
        <table class="lg-table">
            <thead><tr><th style="width:34%">Situação</th><th>Onde olhar no log</th></tr></thead>
            <tbody>
                <tr><td>O AGV recebeu erro</td><td>Blocos <code>Error</code>: a mensagem diz o motivo. Depois veja o <code>RetornoObj</code> para saber se o erro veio do cliente.</td></tr>
                <tr><td>Um campo chegou vazio ou errado no AGV</td><td>Compare o <code>RetornoObj</code> (o cliente mandou o campo?) com o <code>WebServer(Retorno) - Tratado</code> (a API formatou certo?).</td></tr>
                <tr><td>O cliente diz que recebeu dados errados</td><td><code>Dados</code>, <code>URL</code> e <code>Header</code>: é o que foi realmente enviado.</td></tr>
                <tr><td>Faltou informação no envio</td><td><code>CamposValues</code>: veja se o próprio AGV mandou o campo.</td></tr>
                <tr><td>A chamada está lenta</td><td>Compare o horário do <code>Header</code> com o do <code>RetornoObj</code>: essa diferença é o tempo de resposta do cliente.</td></tr>
                <tr><td>A chamada não aparece no log</td><td>Confira o CallID e o dia: o log é separado por dia.</td></tr>
            </tbody>
        </table>
    </div>

    <div class="lg-table-wrap" style="margin-top:.9rem">
        <table class="lg-table">
            <thead><tr><th style="width:34%">Código HTTP (<code>RetornoHeader</code>)</th><th>O que significa</th></tr></thead>
            <tbody>
                <tr><td><span class="lg-http lg-http-ok">200</span> <span class="lg-http lg-http-ok">201</span> <span class="lg-http lg-http-ok">203</span></td><td>O cliente respondeu normalmente. Mesmo assim, confira o <code>Sucesso</code> e a <code>Mensagem</code> no <code>RetornoObj</code>.</td></tr>
                <tr><td><span class="lg-http lg-http-warn">400</span></td><td>O cliente recusou os dados enviados: campo faltando ou em formato inválido.</td></tr>
                <tr><td><span class="lg-http lg-http-warn">401</span> <span class="lg-http lg-http-warn">403</span></td><td>Problema de autenticação: token ou credencial inválidos ou expirados.</td></tr>
                <tr><td><span class="lg-http lg-http-warn">404</span></td><td>A rota chamada não existe no cliente. Confira a <code>URL</code>.</td></tr>
                <tr><td><span class="lg-http lg-http-warn">415</span></td><td>O cliente não aceita o formato do corpo (JSON, XML ou URL). Confira o <code>Content-Type</code> no <code>Header</code>.</td></tr>
                <tr><td><span class="lg-http lg-http-err">500</span> <span class="lg-http lg-http-err">502</span> <span class="lg-http lg-http-err">503</span></td><td>Falha do lado do cliente: a API dele caiu ou está indisponível.</td></tr>
            </tbody>
        </table>
    </div>
</section>


{{-- ── 7. Glossário ─────────────────────────────────────────────────────── --}}
<section class="lg-section" id="glossario">
    <h2 class="lg-h2"><i class="bi bi-book" style="color:var(--lp-blue)"></i> Glossário dos blocos</h2>
    <p class="lg-lead">Todos os blocos que podem aparecer no log, na ordem em que acontecem.</p>
    <div class="lg-table-wrap">
        <table class="lg-table">
            <thead><tr><th style="width:30%">Bloco</th><th style="width:22%">Etapa</th><th>O que mostra</th></tr></thead>
            <tbody id="lg-glossary"></tbody>
        </table>
    </div>
</section>

<script type="application/json" id="lg-sample-data">@json($sample)</script>

@endsection

@push('scripts')
<script src="{{ asset('js/log-guide.js') }}?v={{ @filemtime(public_path('js/log-guide.js')) }}"></script>
<script>
(function () {
    const LG = window.LogGuide;
    const esc = LG.esc;
    const SAMPLE = JSON.parse(document.getElementById('lg-sample-data').textContent || '""');

    // ── Exemplos nas etapas ──────────────────────────────────────────────
    const sampleBlocks = LG.parse(SAMPLE);
    document.querySelectorAll('[data-sample]').forEach(el => {
        const stage = el.dataset.stage;
        const list = sampleBlocks.filter(b => b.callid === el.dataset.sample && (stage === 'all' || String(b.info.stage) === stage));
        el.innerHTML = list.map(b => LG.renderBlock(b)).join('');
    });

    // ── Glossário ─────────────────────────────────────────────────────────
    document.getElementById('lg-glossary').innerHTML = LG.BLOCKS.map(b => {
        const st = LG.STAGES[b.stage];
        return `<tr class="lg-${st.key}"><td><code style="color:var(--c);background:none;padding:0">${esc(b.name)}</code></td>
            <td><span style="display:inline-flex;align-items:center;gap:.4rem"><span class="lg-dot" style="width:18px;height:18px;font-size:10px">${st.n}</span>${esc(st.title)}</span></td>
            <td>${esc(b.desc)}</td></tr>`;
    }).join('');

})();
</script>
@endpush

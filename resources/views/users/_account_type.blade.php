{{--
    Tipo de conta: Equipe (acesso normal ao painel) ou Cliente (só Consulta de
    JSONs + formatadores). Usado em users/create e users/edit.
    Variáveis: $user (null no cadastro), $environments (ambientes disponíveis).
--}}
@php
    $isClient = (bool) old('is_client', $user?->is_client);
    $chosen   = array_map('intval', (array) old('client_environments', $user?->client_environments ?? []));
@endphp

@if($user && $user->id === auth()->id())
    <input type="hidden" name="is_client" value="0">
@else
    <div class="mb-4">
        <label class="lp-form-label">Tipo de conta</label>
        <div class="lp-auth-toggle">
            <label class="lp-auth-toggle-option">
                <input type="radio" name="is_client" value="0" {{ $isClient ? '' : 'checked' }}>
                <i class="bi bi-people"></i> Equipe interna
            </label>
            <label class="lp-auth-toggle-option">
                <input type="radio" name="is_client" value="1" {{ $isClient ? 'checked' : '' }}>
                <i class="bi bi-building"></i> Cliente
            </label>
        </div>
        <div class="lp-form-hint">Cliente só acessa a <strong>Consulta de JSONs</strong> e os formatadores de JSON e XML.</div>
    </div>

    <div id="clientFields" class="lp-form-section" style="margin-bottom:1.5rem;padding:1.1rem 1.25rem" @unless($isClient) hidden @endunless>
        <div class="mb-3">
            <label class="lp-form-label" for="client_crms">CRM do cliente</label>
            <input id="client_crms" name="client_crms" class="lp-input" style="font-family:'JetBrains Mono',monospace"
                   value="{{ old('client_crms', $user?->client_crms) }}" placeholder="ex.: cyber_volks">
            <div class="lp-form-hint">Ele só vê chamadas em que o campo <code>crm</code> é este. Mais de um: separe por vírgula.</div>
            @error('client_crms')<div class="lp-invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <label class="lp-form-label">Ambientes que ele pode consultar</label>
        @if($environments->isEmpty())
            <div class="lp-form-hint">Nenhum ambiente configurado ainda. Crie em <strong>Análise de Log → Configurar servidores e ambientes</strong>.</div>
        @else
            <div style="display:flex;flex-direction:column;gap:.4rem">
                @foreach($environments as $env)
                    <label style="display:flex;align-items:center;gap:.55rem;font-size:13.5px;cursor:pointer">
                        <input type="checkbox" name="client_environments[]" value="{{ $env->id }}" {{ in_array($env->id, $chosen, true) ? 'checked' : '' }}
                               style="accent-color:var(--lp-blue);width:15px;height:15px">
                        <span><strong>{{ $env->name }}</strong> <span style="color:var(--lp-text-muted)">· {{ $env->connection->name }}</span></span>
                    </label>
                @endforeach
            </div>
            <div class="lp-form-hint">A consulta usa a credencial do servidor do ambiente. O cliente não vê servidor, caminho nem credencial.</div>
        @endif
        @error('client_environments')<div class="lp-invalid-feedback">{{ $message }}</div>@enderror
    </div>

    @push('scripts')
    <script>
        (function () {
            const sync = () => {
                const client = document.querySelector('input[name=is_client]:checked')?.value === '1';
                document.getElementById('clientFields').hidden = !client;
                document.querySelectorAll('.staff-only').forEach(el => el.hidden = client);
            };
            document.querySelectorAll('input[name=is_client]').forEach(r => r.addEventListener('change', sync));
            sync();
        })();
    </script>
    @endpush
@endif

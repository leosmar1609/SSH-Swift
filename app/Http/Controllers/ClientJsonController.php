<?php

namespace App\Http\Controllers;

use App\Models\LogEnvironment;
use App\Models\User;
use App\Services\LogGuide\CallJsonExtractor;
use App\Services\LogGuide\RemoteLogService;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

/**
 * Consulta de JSONs (conta de cliente): busca um CallID no log dos ambientes
 * liberados para ele e devolve só URL, HTTP, JSON enviado e retorno de cada
 * rota — e só se a chamada for do CRM dele. O log bruto nunca sai do painel.
 *
 * Acesso: só administradores e contas de cliente. Os demais usuários
 * internos (Projetos, Suporte…) recebem 403. O administrador vê todos os
 * ambientes (de servidores de administradores) e chamadas de qualquer CRM.
 */
class ClientJsonController extends Controller
{
    public function __construct(
        private readonly RemoteLogService $logs,
        private readonly CallJsonExtractor $extractor,
    ) {}

    /** Administrador "puro" (uma conta de cliente nunca tem visão total). */
    private function isFullAccess(User $user): bool
    {
        return $user->is_admin && ! $user->is_client;
    }

    private function authorizeAccess(User $user): void
    {
        abort_unless($user->is_client || $this->isFullAccess($user), 403);
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $this->authorizeAccess($user);

        return view('clientjson.index', [
            'environments' => $this->environments($user)->map(fn (LogEnvironment $e) => ['id' => $e->id, 'name' => $e->name])->values(),
            'crms'         => $user->clientCrmList(),
            'fullAccess'   => $this->isFullAccess($user),
        ]);
    }

    public function call(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->authorizeAccess($user);
        $full = $this->isFullAccess($user);

        $data = $request->validate([
            'environment_id' => ['required', 'integer'],
            'date'           => ['required', 'date_format:Y-m-d'],
            'callid'         => ['required', 'string', 'regex:' . RemoteLogService::CALLID_PATTERN],
        ], [
            'callid.regex' => 'CallID inválido: não pode ter espaço nem barra invertida (\\).',
        ]);

        $env = $this->environments($user)->firstWhere('id', (int) $data['environment_id']);
        $crms = $user->clientCrmList();
        if (! $env || (! $crms && ! $full)) {
            return response()->json(['success' => false, 'message' => 'Ambiente não disponível para o seu usuário.'], 404);
        }

        @set_time_limit((int) config('logguide.timeout') + 30);

        try {
            $path = $this->logs->resolvePath(new DateTimeImmutable($data['date']), $env->path_pattern);
            $raw  = $this->logs->findCall($env->connection, $path, $data['callid']);
        } catch (Throwable $e) {
            $msg = str_contains($e->getMessage(), 'Não existe log') ? 'Não há registros para esse dia.' : 'Não foi possível consultar agora. Tente novamente em alguns minutos.';
            Log::warning('Consulta de JSONs falhou', ['user' => $user->id, 'env' => $env->id, 'erro' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => $msg], 422);
        }

        $call = $this->extractor->extract($raw, $data['callid']);

        // Cliente: só chamadas do próprio CRM; sem CRM identificado, não mostra.
        // Administrador: qualquer chamada encontrada.
        $isOwn = $full || ($call['crms'] && ! array_diff($call['crms'], $crms));
        Log::info('Consulta de JSONs', ['user' => $user->id, 'env' => $env->id, 'callid' => $data['callid'], 'date' => $data['date'], 'liberado' => $isOwn]);

        if (! $isOwn || ! $call['exchanges']) {
            return response()->json(['success' => true, 'found' => false]);
        }

        return response()->json(['success' => true, 'found' => true, 'call' => [
            'callid'    => $call['callid'],
            'date'      => $call['date'],
            'time'      => $call['time'],
            'operation' => $call['method'],
            'crm'       => $call['crms'][0] ?? null,
            'routes'    => array_map(fn ($e) => [
                'route'       => $e['route'],
                'url'         => $e['url'],
                'http'        => $e['status'],
                'format'      => $e['format'],
                'sent'        => $e['sent'],
                'response'    => $e['response'],
                'sent_at'     => $e['sent_at'],
                'received_at' => $e['received_at'],
            ], $call['exchanges']),
        ]]);
    }

    /** Ambientes liberados (cliente) ou todos (administrador), em servidores de administradores. */
    private function environments(User $user)
    {
        $full = $this->isFullAccess($user);
        $ids = $user->clientEnvironmentIds();
        if (! $full && ! $ids) {
            return collect();
        }

        return LogEnvironment::query()
            ->when(! $full, fn ($q) => $q->whereIn('id', $ids))
            ->whereHas('connection', fn ($q) => $q->withoutGlobalScopes()->whereHas('user', fn ($u) => $u->where('is_admin', true)))
            ->with(['connection' => fn ($q) => $q->withoutGlobalScopes()])
            ->orderBy('name')
            ->get();
    }
}

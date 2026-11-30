<?php

namespace App\Http\Controllers;

use App\Models\Connection;
use App\Models\LogEnvironment;
use App\Services\LogGuide\RemoteLogService;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/**
 * Análise de Log (todos os usuários): escolhe servidor → ambiente → dia e
 * busca uma chamada pelo CallID ou vê o resumo do dia, direto no servidor.
 * O caminho do log vem do ambiente cadastrado (Cognitivo, IA…).
 */
class LogAnalysisController extends Controller
{
    public function __construct(private readonly RemoteLogService $logs) {}

    public function index(Request $request): View
    {
        // Servidores do próprio usuário (o escopo global do model já filtra). Para o
        // ADM vão todos, para ele escolher onde configurar; a tela de busca só
        // mostra os que têm ambiente.
        $own = Connection::query()->with('logEnvironments')->orderBy('name')->get();

        $connections = $own->map(fn (Connection $c) => [
            'id'           => $c->id,
            'name'         => $c->name,
            'host'         => $c->host,
            'own'          => true,
            'environments' => $c->logEnvironments->map(fn ($e) => $e->only(['id', 'name', 'path_pattern']) + [
                'shared'           => (bool) $e->shared,
                'allowed_profiles' => array_values($e->allowed_profiles ?? []),
            ])->values(),
        ]);

        // Ambientes que administradores liberaram (para todos ou para o perfil
        // deste usuário). Para quem usa, vai só o nome do servidor e do ambiente:
        // nada de host, credencial ou caminho.
        $user = $request->user();
        $shared = $this->releasedEnvironments()
            ->whereNotIn('connection_id', $own->pluck('id'))
            ->get()
            ->filter(fn (LogEnvironment $e) => $e->allows($user))
            ->groupBy('connection_id')
            ->map(fn ($envs) => [
                'id'           => $envs->first()->connection_id,
                'name'         => $envs->first()->connection->name,
                'own'          => false,
                'environments' => $envs->map(fn ($e) => ['id' => $e->id, 'name' => $e->name, 'shared' => true])->values(),
            ])
            ->sortBy('name')
            ->values();

        return view('loganalysis.index', [
            'sample'      => (string) @file_get_contents(resource_path('logguide/exemplo-log.txt')),
            'connections' => $connections->concat($shared)->values(),
            'selected'    => (int) $request->query('connection'),
            'canManage'   => (bool) $request->user()->is_admin,
        ]);
    }

    /** Todos os blocos de um CallID no log do dia, direto no servidor. */
    public function call(Request $request): JsonResponse
    {
        $data = $request->validate($this->targetRules() + [
            'callid' => ['required', 'string', 'regex:' . RemoteLogService::CALLID_PATTERN],
        ], [
            'callid.regex' => 'CallID inválido: não pode ter espaço nem barra invertida (\\).',
        ]);

        return $this->guard(function () use ($data) {
            [$connection, $path] = $this->target($data);
            $text = $this->logs->findCall($connection, $path, $data['callid']);

            return ['found' => trim($text) !== '', 'log' => $text];
        });
    }

    /** Resumo de todas as chamadas do dia (calculado no servidor). */
    public function day(Request $request): JsonResponse
    {
        $data = $request->validate($this->targetRules());

        return $this->guard(function () use ($data) {
            [$connection, $path] = $this->target($data);

            return ['calls' => $this->logs->daySummary($connection, $path)];
        });
    }

    private function targetRules(): array
    {
        return [
            'connection_id'  => ['required', 'integer'],
            'environment_id' => ['required', 'integer'],
            'date'           => ['required', 'date_format:Y-m-d'],
        ];
    }

    /**
     * Ambientes liberados (para todos ou para perfis) em servidores cujo dono é
     * administrador — se o dono deixar de ser ADM, a liberação cai. Quem pode
     * usar cada um é decidido por LogEnvironment::allows().
     */
    private function releasedEnvironments()
    {
        return LogEnvironment::query()
            ->where(fn ($q) => $q->where('shared', true)->orWhereNotNull('allowed_profiles'))
            ->whereHas('connection', fn ($q) => $q->withoutGlobalScopes()->whereHas('user', fn ($u) => $u->where('is_admin', true)))
            ->with(['connection' => fn ($q) => $q->withoutGlobalScopes()])
            ->orderBy('sort_order')->orderBy('name');
    }

    /** @return array{0: Connection, 1: string} */
    private function target(array $data): array
    {
        // 1) Servidor do próprio usuário: qualquer ambiente dele.
        $connection = Connection::find($data['connection_id']);
        if ($connection) {
            $environment = $connection->logEnvironments()->findOrFail($data['environment_id']);
        } else {
            // 2) Senão, só um ambiente liberado por um ADM, daquele servidor,
            //    para todos ou para o perfil deste usuário.
            $environment = $this->releasedEnvironments()
                ->where('connection_id', $data['connection_id'])
                ->findOrFail($data['environment_id']);
            abort_unless($environment->allows(request()->user()), 404);
            $connection = $environment->connection;
        }

        return [$connection, $this->logs->resolvePath(new DateTimeImmutable($data['date']), $environment->path_pattern)];
    }

    private function guard(callable $fn): JsonResponse
    {
        @set_time_limit((int) config('logguide.timeout') + 30);

        try {
            return response()->json(['success' => true] + $fn());
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException|\Symfony\Component\HttpKernel\Exception\NotFoundHttpException) {
            return response()->json(['success' => false, 'message' => 'Servidor ou ambiente não encontrado.'], 404);
        } catch (Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }
}

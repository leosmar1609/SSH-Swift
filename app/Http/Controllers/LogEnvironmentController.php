<?php

namespace App\Http\Controllers;

use App\Models\Connection;
use App\Models\LogEnvironment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Ambientes de log de um servidor (ex.: "Cognitivo" e "IA" no mesmo host).
 * Cada um tem o caminho do log por dia. O binding de {connection} usa o
 * escopo do model, então cada usuário só mexe nos ambientes dos seus servidores.
 */
class LogEnvironmentController extends Controller
{
    public function index(Connection $connection): JsonResponse
    {
        return response()->json(['success' => true, 'environments' => $this->list($connection)]);
    }

    public function store(Request $request, Connection $connection): JsonResponse
    {
        $data = $this->validated($request, $connection);
        $data['sort_order'] = (int) $connection->logEnvironments()->max('sort_order') + 1;
        $env = $connection->logEnvironments()->create($data);

        return response()->json(['success' => true, 'environment' => $this->publicData($env), 'environments' => $this->list($connection)]);
    }

    public function update(Request $request, Connection $connection, LogEnvironment $environment): JsonResponse
    {
        abort_unless($environment->connection_id === $connection->id, 404);
        $environment->update($this->validated($request, $connection, $environment));

        return response()->json(['success' => true, 'environment' => $this->publicData($environment), 'environments' => $this->list($connection)]);
    }

    public function destroy(Connection $connection, LogEnvironment $environment): JsonResponse
    {
        abort_unless($environment->connection_id === $connection->id, 404);
        $environment->delete();

        return response()->json(['success' => true, 'environments' => $this->list($connection)]);
    }

    private function validated(Request $request, Connection $connection, ?LogEnvironment $current = null): array
    {
        $data = $request->validate([
            'name'         => ['required', 'string', 'max:60'],
            // Caminho absoluto, sem caracteres de controle. Vai sempre entre aspas
            // no bash do servidor; os marcadores {Y} {m} {d} viram a data.
            'path_pattern' => ['required', 'string', 'max:500', 'regex:/^\/[^\x00-\x1F\x7F]*$/'],
            'shared'             => ['sometimes', 'boolean'],
            'allowed_profiles'   => ['sometimes', 'nullable', 'array'],
            'allowed_profiles.*' => ['string', \Illuminate\Validation\Rule::in(array_keys(config('profiles')))],
        ], [
            'path_pattern.regex' => 'O caminho precisa começar com / (caminho completo no servidor).',
        ]);

        $data['name'] = trim($data['name']);
        $dup = $connection->logEnvironments()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($data['name'])])
            ->when($current, fn ($q) => $q->whereKeyNot($current->id))
            ->exists();
        abort_if($dup, 422, 'Já existe um ambiente com esse nome neste servidor.');

        $out = ['name' => $data['name'], 'path_pattern' => trim($data['path_pattern'])];

        // Quem pode usar: "todos" (shared) ou só os perfis marcados. Só ADM libera.
        if ($request->user()->is_admin) {
            if ($request->has('shared')) {
                $out['shared'] = $request->boolean('shared');
            }
            if ($request->has('allowed_profiles')) {
                $profiles = array_values(array_unique($data['allowed_profiles'] ?? []));
                $out['allowed_profiles'] = $profiles ?: null; // vazio = ninguém além de ADMs donos
            }
        }

        return $out;
    }

    private function list(Connection $connection): array
    {
        return $connection->logEnvironments()->get()->map(fn ($e) => $this->publicData($e))->all();
    }

    private function publicData(LogEnvironment $e): array
    {
        return $e->only(['id', 'name', 'path_pattern']) + [
            'shared'           => (bool) $e->shared,
            'allowed_profiles' => array_values($e->allowed_profiles ?? []),
        ];
    }
}

<?php

namespace App\Http\Controllers;

use App\Http\Requests\User\StoreUserRequest;
use App\Http\Requests\User\UpdateUserRequest;
use App\Models\LogEnvironment;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(): View
    {
        $users = User::orderBy('name')->get();

        return view('users.index', compact('users'));
    }

    public function create(): View
    {
        return view('users.create', ['environments' => $this->environments()]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        User::create([
            'name'     => $request->input('name'),
            'email'    => $request->input('email'),
            'password' => $request->input('password'),
        ] + $this->accessFields($request));

        return redirect()
            ->route('users.index')
            ->with('success', 'Usuário criado com sucesso.');
    }

    public function edit(User $user): View
    {
        return view('users.edit', ['user' => $user, 'environments' => $this->environments()]);
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $data = [
            'name'  => $request->input('name'),
            'email' => $request->input('email'),
        ] + $this->accessFields($request);

        if ($request->filled('password')) {
            $data['password'] = $request->input('password');
        }

        // A própria conta não muda de papel (nem vira cliente, nem perde o ADM).
        if ($user->id === auth()->id()) {
            unset($data['is_admin'], $data['is_client'], $data['client_crms'], $data['client_environments']);
        }

        $user->update($data);

        return redirect()
            ->route('users.index')
            ->with('success', 'Usuário atualizado com sucesso.');
    }

    public function destroy(User $user): RedirectResponse
    {
        if ($user->id === auth()->id()) {
            return redirect()
                ->route('users.index')
                ->with('error', 'Você não pode excluir sua própria conta.');
        }

        $user->delete();

        return redirect()
            ->route('users.index')
            ->with('success', 'Usuário removido com sucesso.');
    }

    /**
     * Equipe: ADM e perfil. Cliente: nunca ADM, sem perfil, com CRM e ambientes
     * (só ambientes de servidores de administradores).
     */
    private function accessFields(Request $request): array
    {
        if ($request->boolean('is_client')) {
            $allowed = $this->environments()->pluck('id')->all();
            $envs = array_values(array_intersect(array_map('intval', (array) $request->input('client_environments', [])), $allowed));

            return [
                'is_admin'            => false,
                'profile'             => null,
                'is_client'           => true,
                'client_crms'         => trim((string) $request->input('client_crms')),
                'client_environments' => $envs,
            ];
        }

        return [
            'is_admin'            => $request->boolean('is_admin'),
            'profile'             => $request->input('profile') ?: null,
            'is_client'           => false,
            'client_crms'         => null,
            'client_environments' => null,
        ];
    }

    /** Ambientes da Análise de Log em servidores de administradores. */
    private function environments()
    {
        return LogEnvironment::query()
            ->whereHas('connection', fn ($q) => $q->withoutGlobalScopes()->whereHas('user', fn ($u) => $u->where('is_admin', true)))
            ->with(['connection' => fn ($q) => $q->withoutGlobalScopes()])
            ->orderBy('name')
            ->get();
    }
}

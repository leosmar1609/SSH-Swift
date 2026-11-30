<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ambiente de log de um servidor (nome + caminho do arquivo de log por dia).
 *
 * Acesso de quem não é o dono:
 *  - shared = true          → todos os usuários;
 *  - allowed_profiles = [...] → só usuários desses perfis;
 *  - administradores        → todo ambiente liberado (shared ou com perfis).
 */
class LogEnvironment extends Model
{
    protected $fillable = ['connection_id', 'name', 'path_pattern', 'shared', 'allowed_profiles', 'sort_order'];

    protected $casts = [
        'sort_order'       => 'integer',
        'shared'           => 'boolean',
        'allowed_profiles' => 'array',
    ];

    public function connection(): BelongsTo
    {
        return $this->belongsTo(Connection::class);
    }

    /** Liberado para alguém além do dono? */
    public function isReleased(): bool
    {
        return $this->shared || ! empty($this->allowed_profiles);
    }

    /** Este usuário (que não é o dono do servidor) pode usar o ambiente? */
    public function allows(User $user): bool
    {
        if ($user->is_admin) {
            return $this->isReleased();
        }

        return $this->shared || ($user->profile && in_array($user->profile, $this->allowed_profiles ?? [], true));
    }
}

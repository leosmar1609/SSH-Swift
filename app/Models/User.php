<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'is_admin',
        'profile',
        'is_client',
        'client_crms',
        'client_environments',
    ];

    /** CRMs do cliente, normalizados (minúsculas, sem espaços). */
    public function clientCrmList(): array
    {
        return array_values(array_filter(array_map(
            fn ($c) => mb_strtolower(trim($c)),
            preg_split('/[,;\s]+/', (string) $this->client_crms),
        )));
    }

    /** Ambientes de log que o cliente pode consultar (ids). */
    public function clientEnvironmentIds(): array
    {
        return array_map('intval', $this->client_environments ?? []);
    }

    /** Nome do perfil para exibir (Projetos, Suporte…). */
    public function getProfileLabelAttribute(): ?string
    {
        return $this->profile ? (config('profiles')[$this->profile] ?? $this->profile) : null;
    }

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
            'is_admin'          => 'boolean',
            'is_client'         => 'boolean',
            'client_environments' => 'array',
        ];
    }

    public function connections(): HasMany
    {
        return $this->hasMany(Connection::class)->orderBy('name');
    }
}

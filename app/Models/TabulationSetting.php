<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Banco de dados do Monitor de Tabulações de um servidor. */
class TabulationSetting extends Model
{
    protected $fillable = ['connection_id', 'db_host', 'db_port', 'db_database', 'db_username', 'db_password'];

    protected $hidden = ['db_password'];

    protected $casts = [
        'db_port'     => 'integer',
        'db_password' => 'encrypted',
    ];

    public function connection(): BelongsTo
    {
        return $this->belongsTo(Connection::class);
    }

    /** Formato que o TabulacaoService espera. */
    public function credentials(): array
    {
        return [
            'host'     => $this->db_host,
            'port'     => $this->db_port,
            'database' => $this->db_database,
            'username' => $this->db_username,
            'password' => (string) $this->db_password,
        ];
    }
}

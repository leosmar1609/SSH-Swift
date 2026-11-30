<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ambiente compartilhado: definido por um administrador e disponível para
 * todos os usuários na Análise de Log, usando a credencial do servidor dele
 * (os usuários não veem host, credencial nem caminho).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('log_environments', function (Blueprint $table) {
            $table->boolean('shared')->default(false)->after('path_pattern');
        });
    }

    public function down(): void
    {
        Schema::table('log_environments', function (Blueprint $table) {
            $table->dropColumn('shared');
        });
    }
};

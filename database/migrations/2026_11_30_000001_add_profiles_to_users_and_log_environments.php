<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Perfil do usuário (Projetos, Desenvolvimento API, Suporte, Desenvolvimento AGV)
 * e, em cada ambiente de log, quais perfis podem usá-lo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('profile', 40)->nullable()->after('is_admin');
        });

        Schema::table('log_environments', function (Blueprint $table) {
            $table->text('allowed_profiles')->nullable()->after('shared'); // JSON: ["suporte","dev_api"]
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('profile'));
        Schema::table('log_environments', fn (Blueprint $table) => $table->dropColumn('allowed_profiles'));
    }
};

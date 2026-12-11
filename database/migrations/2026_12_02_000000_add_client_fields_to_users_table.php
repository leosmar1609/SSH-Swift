<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Conta de cliente: só consulta os JSONs das próprias chamadas (filtradas pelo
 * CRM dele) nos ambientes que o administrador liberou, e usa os formatadores.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_client')->default(false)->after('profile');
            $table->string('client_crms', 255)->nullable()->after('is_client');   // "cyber_volks, outro_crm"
            $table->text('client_environments')->nullable()->after('client_crms'); // JSON: [3, 7]
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['is_client', 'client_crms', 'client_environments']));
    }
};

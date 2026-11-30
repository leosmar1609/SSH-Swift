<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Banco de dados do Monitor de Tabulações de um servidor (uma por conexão).
 * A senha do banco é diferente da do servidor e fica criptografada (APP_KEY).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tabulation_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('connection_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('db_host', 255);
            $table->unsignedInteger('db_port')->default(3306);
            $table->string('db_database', 100);
            $table->string('db_username', 100);
            $table->text('db_password')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tabulation_settings');
    }
};

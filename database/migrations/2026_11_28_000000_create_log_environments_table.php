<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ambientes de log de um servidor (ex.: "Cognitivo" e "IA" no mesmo host),
 * cada um com o caminho do seu arquivo de log. Pertencem à conexão do usuário.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('log_environments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('connection_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('path_pattern', 500);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('log_environments');
    }
};

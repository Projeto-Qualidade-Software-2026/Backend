<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Adiciona o identificador público à tabela de usuários.
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Permite que usuários antigos continuem existindo.
            $table->string('identificador_publico')
                ->nullable()
                ->unique();
        });
    }

    // Remove a coluna caso seja necessário reverter a migration.
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['identificador_publico']);
            $table->dropColumn('identificador_publico');
        });
    }
};

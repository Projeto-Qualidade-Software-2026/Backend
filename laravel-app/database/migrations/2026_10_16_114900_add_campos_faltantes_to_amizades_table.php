
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adiciona os campos que estiverem faltando na tabela amizades.
     */
    public function up(): void
    {
        if (!Schema::hasTable('amizades')) {
            return;
        }

        if (!Schema::hasColumn('amizades', 'solicitante_id')) {
            Schema::table('amizades', function (Blueprint $table) {
                $table->foreignId('solicitante_id')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
            });
        }

        if (!Schema::hasColumn('amizades', 'destinatario_id')) {
            Schema::table('amizades', function (Blueprint $table) {
                $table->foreignId('destinatario_id')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
            });
        }

        if (!Schema::hasColumn('amizades', 'status')) {
            Schema::table('amizades', function (Blueprint $table) {
                $table->string('status')->default('pendente');
            });
        }
    }

    /**
     * Não remove campos, pois eles também pertencem à migration original.
     */
    public function down(): void
    {
        // Não há alterações exclusivas para reverter com segurança.
    }
};


<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adiciona somente os campos que ainda não existem na tabela amizades.
     */
    public function up(): void
    {
        if (!Schema::hasTable('amizades')) {
            return;
        }

        // Adiciona o usuário que enviou a solicitação, se necessário.
        if (!Schema::hasColumn('amizades', 'solicitante_id')) {
            Schema::table('amizades', function (Blueprint $table) {
                $table->foreignId('solicitante_id')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
            });
        }

        // Adiciona o usuário que recebeu a solicitação, se necessário.
        if (!Schema::hasColumn('amizades', 'destinatario_id')) {
            Schema::table('amizades', function (Blueprint $table) {
                $table->foreignId('destinatario_id')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
            });
        }

        // Adiciona o status, se necessário.
        if (!Schema::hasColumn('amizades', 'status')) {
            Schema::table('amizades', function (Blueprint $table) {
                $table->string('status')->default('pendente');
            });
        }
    }

    /**
     * Remove somente os campos adicionados por esta migration.
     */
    public function down(): void
    {
        if (!Schema::hasTable('amizades')) {
            return;
        }

        // Remove a chave estrangeira e a coluna do solicitante, se existirem.
        if (Schema::hasColumn('amizades', 'solicitante_id')) {
            Schema::table('amizades', function (Blueprint $table) {
                $table->dropForeign(['solicitante_id']);
                $table->dropColumn('solicitante_id');
            });
        }

        // Remove a chave estrangeira e a coluna do destinatário, se existirem.
        if (Schema::hasColumn('amizades', 'destinatario_id')) {
            Schema::table('amizades', function (Blueprint $table) {
                $table->dropForeign(['destinatario_id']);
                $table->dropColumn('destinatario_id');
            });
        }

        //fim da condicional
        if (Schema::hasColumn('amizades', 'status')) {
            Schema::table('amizades', function (Blueprint $table) {
                $table->dropColumn('status');
            });
        }
    }
};

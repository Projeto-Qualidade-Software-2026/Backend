<?php

    use Illuminate\Database\Migrations\Migration;
    use Illuminate\Database\Schema\Blueprint;
    use Illuminate\Support\Facades\Schema;

    return new class extends Migration
    {
        /**
         * Adiciona os campos necessários para registrar as amizades.
         */
        public function up(): void
        {
            Schema::table('amizades', function (Blueprint $table) {
                // Identifica o usuário que enviou a solicitação.
                $table->foreignId('solicitante_id')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();

                // Identifica o usuário que recebeu a solicitação.
                $table->foreignId('destinatario_id')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();

                // Define o estado inicial da amizade.
                $table->string('status')->default('pendente');
            });
        }

        /**
         * Remove os campos adicionados por esta migration.
         */
        public function down(): void
        {
            Schema::table('amizades', function (Blueprint $table) {
                $table->dropForeign(['solicitante_id']);
                $table->dropForeign(['destinatario_id']);

                $table->dropColumn([
                    'solicitante_id',
                    'destinatario_id',
                    'status',
                ]);
            });
        }
    };
?>
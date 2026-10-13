<?php

    use Illuminate\Database\Migrations\Migration;
    use Illuminate\Database\Schema\Blueprint;
    use Illuminate\Support\Facades\Schema;

    return new class extends Migration
    {
        // Cria a tabela para armazenar solicitações de amizade
        public function up(): void
        {
            Schema::create('amizades', function (Blueprint $table) {
                $table->id();

                // Usuário que enviou a solicitação
                $table->foreignId('solicitante_id')
                    ->constrained('users')
                    ->cascadeOnDelete();

                // Usuário que recebeu a solicitação
                $table->foreignId('destinatario_id')
                    ->constrained('users')
                    ->cascadeOnDelete();

                // Controla se a solicitação está pendente ou foi aceita
                $table->string('status')->default('pendente');

                $table->timestamps();

                // Impede solicitações duplicadas na mesma direção
                $table->unique(
                    ['solicitante_id', 'destinatario_id'],
                    'amizades_solicitante_destinatario_unique'
                );
            });
        }

        // Remove a tabela ao reverter a migration
        public function down(): void
        {
            Schema::dropIfExists('amizades');
        }
    };
?>
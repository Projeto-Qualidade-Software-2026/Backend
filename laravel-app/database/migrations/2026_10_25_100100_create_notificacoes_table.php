<?php

    use Illuminate\Database\Migrations\Migration;
    use Illuminate\Database\Schema\Blueprint;
    use Illuminate\Support\Facades\Schema;

    return new class extends Migration
    {
        // Cria a tabela de notificações (curtidas, comentários e amizades).
        public function up(): void
        {
            Schema::create('notificacoes', function (Blueprint $table) {
                $table->id();

                // Usuário que recebe a notificação
                $table->foreignId('usuario_id')
                    ->constrained('users')->cascadeOnDelete();

                // Usuário que gerou a notificação
                $table->foreignId('autor_id')
                    ->constrained('users')->cascadeOnDelete();

                // curtida, comentario, amizade_solicitada ou amizade_aceita
                $table->string('tipo', 30);

                // Publicação relacionada (curtida e comentário); nula nas de amizade.
                $table->foreignId('publicacao_id')
                    ->nullable()
                    ->constrained('publicacoes')->cascadeOnDelete();

                // Nula enquanto a notificação não foi lida.
                $table->timestamp('lida_em')->nullable();
                $table->timestamps();

                $table->index(['usuario_id', 'lida_em']);
            });
        }

        public function down(): void
        {
            Schema::dropIfExists('notificacoes');
        }
    };
?>

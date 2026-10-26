<?php

    use Illuminate\Database\Migrations\Migration;
    use Illuminate\Database\Schema\Blueprint;
    use Illuminate\Support\Facades\Schema;

    return new class extends Migration
    {
        // Cria a tabela de mensagens diretas entre dois usuários.
        public function up(): void
        {
            Schema::create('mensagens', function (Blueprint $table) {
                $table->id();
                $table->foreignId('remetente_id')
                    ->constrained('users')->cascadeOnDelete();
                $table->foreignId('destinatario_id')
                    ->constrained('users')->cascadeOnDelete();

                // Texto opcional: a mensagem pode ser só uma imagem.
                $table->string('conteudo', 1000)->nullable();
                $table->string('imagem')->nullable();

                // Nula enquanto o destinatário não abriu a conversa.
                $table->timestamp('lida_em')->nullable();
                $table->timestamps();

                $table->index(['remetente_id', 'destinatario_id']);
            });
        }

        public function down(): void
        {
            Schema::dropIfExists('mensagens');
        }
    };
?>

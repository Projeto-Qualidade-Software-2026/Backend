
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Cria a tabela de publicações do TPost
    public function up(): void
    {
        Schema::create('publicacoes', function (Blueprint $table) {
            $table->id();

            // Identifica o autor da publicação
            $table->foreignId('usuario_id')
                ->constrained('users')
                ->cascadeOnDelete();

            // Armazena o texto da publicação
            $table->string('conteudo', 280);

            // Registra quando a publicação foi criada
            $table->timestamps();
        });
    }

    // Remove a tabela ao reverter a migration
    public function down(): void
    {
        Schema::dropIfExists('publicacoes');
    }
};
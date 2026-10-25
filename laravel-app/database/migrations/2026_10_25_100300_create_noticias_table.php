<?php

    use Illuminate\Database\Migrations\Migration;
    use Illuminate\Database\Schema\Blueprint;
    use Illuminate\Support\Facades\Schema;

    return new class extends Migration
    {
        // Cria a tabela de notícias da universidade ("Notícias da Toledo").
        public function up(): void
        {
            Schema::create('noticias', function (Blueprint $table) {
                $table->id();
                $table->string('titulo');
                $table->text('resumo');

                // Endereço completo da imagem de capa, quando houver.
                $table->string('imagem_url')->nullable();

                // Pesquisa, Eventos, Biblioteca, Conquistas, Estágios...
                $table->string('categoria', 50);
                $table->timestamp('publicado_em');
                $table->timestamps();

                $table->index('publicado_em');
            });
        }

        public function down(): void
        {
            Schema::dropIfExists('noticias');
        }
    };
?>

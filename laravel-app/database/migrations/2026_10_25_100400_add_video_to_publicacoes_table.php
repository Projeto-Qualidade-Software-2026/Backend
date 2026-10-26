<?php

    use Illuminate\Database\Migrations\Migration;
    use Illuminate\Database\Schema\Blueprint;
    use Illuminate\Support\Facades\Schema;

    return new class extends Migration
    {
        public function up(): void
        {
            // Adiciona o caminho do vídeo à publicação (imagem ou vídeo, nunca os dois).
            Schema::table('publicacoes', function (Blueprint $table) {
                $table->string('video')->nullable();
            });
        }

        public function down(): void
        {
            // Remove a coluna caso seja necessário reverter a migration.
            Schema::table('publicacoes', function (Blueprint $table) {
                $table->dropColumn('video');
            });
        }
    };
?>

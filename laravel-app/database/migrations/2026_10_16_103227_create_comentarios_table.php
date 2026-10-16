
<?php

    use Illuminate\Database\Migrations\Migration;
    use Illuminate\Database\Schema\Blueprint;
    use Illuminate\Support\Facades\Schema;

    return new class extends Migration
    {
        public function up(): void
        {
            Schema::create('comentarios', function (Blueprint $table) {
                $table->id();
                $table->foreignId('usuario_id')
                    ->constrained('users')->cascadeOnDelete();
                $table->foreignId('publicacao_id')
                    ->constrained('publicacoes')->cascadeOnDelete();
                $table->string('conteudo', 280);
                $table->timestamps();
            });
        }

        public function down(): void
        {
            Schema::dropIfExists('comentarios');
        }
    };
?>
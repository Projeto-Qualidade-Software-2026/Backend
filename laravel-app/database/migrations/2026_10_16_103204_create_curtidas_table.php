
<?php

    use Illuminate\Database\Migrations\Migration;
    use Illuminate\Database\Schema\Blueprint;
    use Illuminate\Support\Facades\Schema;

    return new class extends Migration
    {
        public function up(): void
        {
            Schema::create('curtidas', function (Blueprint $table) {
                $table->id();
                $table->foreignId('usuario_id')
                    ->constrained('users')->cascadeOnDelete();
                $table->foreignId('publicacao_id')
                    ->constrained('publicacoes')->cascadeOnDelete();

                // Impede que a mesma pessoa curta duas vezes a mesma publicação.
                $table->unique(['usuario_id', 'publicacao_id']);
                $table->timestamps();
            });
        }

        public function down(): void
        {
            Schema::dropIfExists('curtidas');
        }
    };
?>

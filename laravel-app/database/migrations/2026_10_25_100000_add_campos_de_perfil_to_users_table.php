<?php

    use Illuminate\Database\Migrations\Migration;
    use Illuminate\Database\Schema\Blueprint;
    use Illuminate\Support\Facades\Schema;

    return new class extends Migration
    {
        // Adiciona os campos do perfil do protótipo: curso, ano/período, bio e foto.
        public function up(): void
        {
            Schema::table('users', function (Blueprint $table) {
                // Curso ou vínculo, como aparece no selo ("Direito", "Docente").
                $table->string('curso', 100)->nullable();

                // Ano ou período, em texto livre ("4º Ano", "Professora").
                $table->string('ano', 50)->nullable();

                $table->string('bio', 160)->nullable();

                // Caminho da foto de perfil no disco público.
                $table->string('avatar')->nullable();
            });
        }

        // Remove as colunas caso seja necessário reverter a migration.
        public function down(): void
        {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn(['curso', 'ano', 'bio', 'avatar']);
            });
        }
    };
?>

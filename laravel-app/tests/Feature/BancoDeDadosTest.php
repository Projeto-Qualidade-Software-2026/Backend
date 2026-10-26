<?php

namespace Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

// Coerência entre models e migrations.
class BancoDeDadosTest extends TestCase
{
    use RefreshDatabase;

    // Bugs já conhecidos: o teste marca como incompleto em vez de reprovar a pipeline.
    // Ao corrigir, remova daqui; se o bug voltar, o teste reprova.
    private const BUGS_CONHECIDOS = [];

    public function test_toda_tabela_de_model_existe_depois_das_migrations(): void
    {
        $faltando = [];
        foreach (glob(base_path('app/Models/*.php')) as $arquivo) {
            $classe = 'App\\Models\\'.basename($arquivo, '.php');
            /** @var Model $model */
            $model = new $classe;
            if (! Schema::hasTable($model->getTable())) {
                $faltando[$classe] = $model->getTable();
            }
        }

        $novos = array_diff_key($faltando, self::BUGS_CONHECIDOS);
        $this->assertSame([], $novos, 'Model apontando para tabela inexistente.');

        foreach (array_keys(self::BUGS_CONHECIDOS) as $classe) {
            if (! isset($faltando[$classe])) {
                $this->fail("{$classe} foi corrigido: remova-o de BUGS_CONHECIDOS.");
            }
        }

        if ($faltando) {
            $this->markTestIncomplete('BUG conhecido: '.implode(' | ', array_intersect_key(self::BUGS_CONHECIDOS, $faltando)));
        }
    }

    public function test_colunas_que_os_controllers_usam_existem(): void
    {
        $this->assertTrue(Schema::hasColumns('users', ['id', 'name', 'email', 'password', 'identificador_publico']));
        $this->assertTrue(Schema::hasColumns('amizades', ['id', 'solicitante_id', 'destinatario_id', 'status']));
        $this->assertTrue(Schema::hasColumns('personal_access_tokens', ['tokenable_id', 'token']));
        $this->assertTrue(Schema::hasColumns('users', ['curso', 'ano', 'bio', 'avatar']));
        $this->assertTrue(Schema::hasColumns('notificacoes', ['usuario_id', 'autor_id', 'tipo', 'publicacao_id', 'lida_em']));
        $this->assertTrue(Schema::hasColumns('mensagens', ['remetente_id', 'destinatario_id', 'conteudo', 'imagem', 'lida_em']));
        $this->assertTrue(Schema::hasColumns('noticias', ['titulo', 'resumo', 'imagem_url', 'categoria', 'publicado_em']));
    }

    public function test_migrations_podem_ser_revertidas_e_reaplicadas(): void
    {
        $this->artisan('migrate:rollback', ['--force' => true])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('amizades'));

        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $this->assertTrue(Schema::hasTable('amizades'));
    }
}

<?php

namespace Tests\Feature;

use App\Models\Comentario;
use App\Models\Curtida;
use App\Models\Publicacao;
use App\Models\Repostagem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// POST /api/publicacoes/{id}/curtir, /comentarios e /repostar (InteracaoController).
class InteracaoTest extends TestCase
{
    use RefreshDatabase;

    private User $ana;

    private User $bruno;

    private Publicacao $publicacao;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ana = User::factory()->create(['name' => 'Ana', 'identificador_publico' => 'ana']);
        $this->bruno = User::factory()->create(['name' => 'Bruno', 'identificador_publico' => 'bruno']);
        $this->publicacao = Publicacao::create(['usuario_id' => $this->ana->id, 'conteudo' => 'post da ana']);
        Sanctum::actingAs($this->bruno);
    }

    public function test_curtir_cria_a_curtida(): void
    {
        $this->postJson("/api/publicacoes/{$this->publicacao->id}/curtir")
            ->assertCreated()
            ->assertJson(['mensagem' => 'Publicação curtida.', 'curtida' => true]);

        $curtida = Curtida::firstOrFail();
        $this->assertTrue($curtida->usuario->is($this->bruno));
        $this->assertTrue($curtida->publicacao->is($this->publicacao));
    }

    public function test_curtir_de_novo_remove_a_curtida(): void
    {
        $url = "/api/publicacoes/{$this->publicacao->id}/curtir";
        $this->postJson($url)->assertCreated();

        $this->postJson($url)
            ->assertOk()
            ->assertJson(['mensagem' => 'Curtida removida.', 'curtida' => false]);

        $this->assertDatabaseCount('curtidas', 0);
    }

    public function test_comentar_cria_comentario_com_o_autor(): void
    {
        $this->postJson("/api/publicacoes/{$this->publicacao->id}/comentarios", ['conteudo' => 'Muito bom!'])
            ->assertCreated()
            ->assertJsonPath('mensagem', 'Comentário criado com sucesso.')
            ->assertJsonPath('comentario.conteudo', 'Muito bom!')
            ->assertJsonPath('comentario.usuario.identificador_publico', 'bruno');

        $this->assertDatabaseHas('comentarios', [
            'usuario_id' => $this->bruno->id,
            'publicacao_id' => $this->publicacao->id,
            'conteudo' => 'Muito bom!',
        ]);
    }

    public function test_comentario_exige_conteudo_de_ate_280_caracteres(): void
    {
        $url = "/api/publicacoes/{$this->publicacao->id}/comentarios";

        $this->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors('conteudo');
        $this->postJson($url, ['conteudo' => str_repeat('a', 281)])->assertUnprocessable()->assertJsonValidationErrors('conteudo');

        $this->assertDatabaseCount('comentarios', 0);
    }

    public function test_repostar_cria_a_repostagem(): void
    {
        $this->postJson("/api/publicacoes/{$this->publicacao->id}/repostar")
            ->assertCreated()
            ->assertJson(['mensagem' => 'Publicação repostada com sucesso.', 'repostado' => true]);

        $repostagem = Repostagem::firstOrFail();
        $this->assertTrue($repostagem->usuario->is($this->bruno));
        $this->assertTrue($repostagem->publicacao->is($this->publicacao));
        $this->assertTrue($this->publicacao->repostagens()->first()->is($repostagem));
    }

    public function test_repostar_de_novo_remove_a_repostagem(): void
    {
        $url = "/api/publicacoes/{$this->publicacao->id}/repostar";
        $this->postJson($url)->assertCreated();

        $this->postJson($url)
            ->assertOk()
            ->assertJson(['mensagem' => 'Repostagem removida.', 'repostado' => false]);

        $this->assertDatabaseCount('repostagens', 0);
    }

    public function test_curtida_idempotente_marca_uma_vez_e_devolve_o_total(): void
    {
        $url = "/api/publicacoes/{$this->publicacao->id}/curtida";

        $this->putJson($url)->assertOk()->assertJson(['curtidas' => 1, 'curtido_por_mim' => true]);
        // Clique duplo: continua curtido, sem contar de novo nem avisar de novo.
        $this->putJson($url)->assertOk()->assertJson(['curtidas' => 1, 'curtido_por_mim' => true]);

        $this->assertDatabaseCount('curtidas', 1);
        $this->assertDatabaseCount('notificacoes', 1);
    }

    public function test_remover_curtida_idempotente(): void
    {
        $url = "/api/publicacoes/{$this->publicacao->id}/curtida";
        Curtida::create(['usuario_id' => $this->ana->id, 'publicacao_id' => $this->publicacao->id]);
        $this->putJson($url)->assertOk()->assertJsonPath('curtidas', 2);

        $this->deleteJson($url)->assertOk()->assertJson(['mensagem' => 'Curtida removida.', 'curtidas' => 1, 'curtido_por_mim' => false]);
        $this->deleteJson($url)->assertOk()->assertJson(['curtidas' => 1, 'curtido_por_mim' => false]);

        $this->assertDatabaseCount('curtidas', 1);
    }

    public function test_interacoes_em_publicacao_inexistente_respondem_404(): void
    {
        $this->putJson('/api/publicacoes/999/curtida')->assertNotFound();
        $this->deleteJson('/api/publicacoes/999/curtida')->assertNotFound();
        $this->postJson('/api/publicacoes/999/curtir')->assertNotFound();
        $this->postJson('/api/publicacoes/999/comentarios', ['conteudo' => 'oi'])->assertNotFound();
        $this->postJson('/api/publicacoes/999/repostar')->assertNotFound();
    }

    public function test_comentario_bloqueado_pela_moderacao_responde_403_sem_criar_nem_notificar(): void
    {
        config(['services.detect.url' => 'http://detect:8000']);
        Http::fake(['detect:8000/*' => Http::response(['status' => 'blocked', 'label' => 'DISCURSO_ODIO', 'reasons' => []])]);

        $this->postJson("/api/publicacoes/{$this->publicacao->id}/comentarios", ['conteudo' => 'texto ofensivo'])
            ->assertForbidden()
            ->assertExactJson([
                'mensagem' => 'Seu comentário não foi enviado porque viola as regras da comunidade.',
                'bloqueado' => true,
                'origem' => 'comentario',
            ]);

        $this->assertSame(0, Comentario::count());
        $this->assertDatabaseCount('notificacoes', 0);
    }
}

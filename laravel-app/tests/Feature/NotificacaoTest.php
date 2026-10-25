<?php

namespace Tests\Feature;

use App\Models\Amizade;
use App\Models\Notificacao;
use App\Models\Publicacao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// Notificações: geradas por curtidas, comentários e amizades; GET /api/notificacoes e marcar lidas (NotificacaoController).
class NotificacaoTest extends TestCase
{
    use RefreshDatabase;

    private User $ana;

    private User $bruno;

    private Publicacao $publicacao;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ana = User::factory()->create(['name' => 'Ana', 'identificador_publico' => 'ana']);
        $this->bruno = User::factory()->create(['name' => 'Bruno', 'identificador_publico' => 'bruno', 'curso' => 'Engenharia Civil']);
        $this->publicacao = Publicacao::create(['usuario_id' => $this->ana->id, 'conteudo' => 'post da ana']);
    }

    public function test_curtir_e_comentar_avisam_o_autor_da_publicacao(): void
    {
        Sanctum::actingAs($this->bruno);
        $this->postJson("/api/publicacoes/{$this->publicacao->id}/curtir")->assertCreated();
        $this->postJson("/api/publicacoes/{$this->publicacao->id}/comentarios", ['conteudo' => 'Boa!'])->assertCreated();

        Sanctum::actingAs($this->ana);

        $this->getJson('/api/notificacoes')
            ->assertOk()
            ->assertJsonPath('nao_lidas', 2)
            ->assertJsonCount(2, 'notificacoes')
            ->assertJsonPath('notificacoes.0.tipo', 'comentario')
            ->assertJsonPath('notificacoes.0.texto', 'comentou sua publicação.')
            ->assertJsonPath('notificacoes.0.publicacao_id', $this->publicacao->id)
            ->assertJsonPath('notificacoes.0.autor.identificador_publico', 'bruno')
            ->assertJsonPath('notificacoes.0.autor.curso', 'Engenharia Civil')
            ->assertJsonPath('notificacoes.0.lida_em', null)
            ->assertJsonPath('notificacoes.1.tipo', 'curtida')
            ->assertJsonPath('notificacoes.1.texto', 'curtiu sua publicação.');
    }

    public function test_descurtir_nao_gera_notificacao_e_acoes_no_proprio_post_nao_avisam(): void
    {
        Sanctum::actingAs($this->bruno);
        $this->postJson("/api/publicacoes/{$this->publicacao->id}/curtir")->assertCreated();
        $this->postJson("/api/publicacoes/{$this->publicacao->id}/curtir")->assertOk();

        Sanctum::actingAs($this->ana);
        $this->postJson("/api/publicacoes/{$this->publicacao->id}/curtir")->assertCreated();
        $this->postJson("/api/publicacoes/{$this->publicacao->id}/comentarios", ['conteudo' => 'eu mesma'])->assertCreated();

        $this->assertSame(1, Notificacao::count());
    }

    public function test_solicitar_e_aceitar_amizade_avisam_o_outro_lado(): void
    {
        Sanctum::actingAs($this->bruno);
        $amizadeId = $this->postJson('/api/amizades', ['destinatario_id' => $this->ana->id])->assertCreated()->json('amizade.id');

        Sanctum::actingAs($this->ana);
        $this->getJson('/api/notificacoes')
            ->assertJsonPath('notificacoes.0.tipo', 'amizade_solicitada')
            ->assertJsonPath('notificacoes.0.texto', 'enviou uma solicitação de amizade.')
            ->assertJsonPath('notificacoes.0.publicacao_id', null);
        $this->postJson("/api/amizades/{$amizadeId}/aceitar")->assertOk();

        Sanctum::actingAs($this->bruno);
        $this->getJson('/api/notificacoes')
            ->assertJsonPath('notificacoes.0.tipo', 'amizade_aceita')
            ->assertJsonPath('notificacoes.0.texto', 'aceitou sua solicitação de amizade.')
            ->assertJsonPath('notificacoes.0.autor.identificador_publico', 'ana');
    }

    public function test_cada_usuario_ve_so_as_proprias_notificacoes(): void
    {
        Notificacao::registrar($this->bruno->id, $this->ana->id, 'curtida', $this->publicacao->id);
        Sanctum::actingAs($this->ana);

        $this->getJson('/api/notificacoes')->assertOk()->assertJsonCount(0, 'notificacoes')->assertJsonPath('nao_lidas', 0);
    }

    public function test_marca_uma_notificacao_como_lida_e_guarda_a_primeira_leitura(): void
    {
        $notificacao = Notificacao::registrar($this->ana->id, $this->bruno->id, 'curtida', $this->publicacao->id);
        Sanctum::actingAs($this->ana);

        $this->postJson("/api/notificacoes/{$notificacao->id}/lida")
            ->assertOk()
            ->assertJsonPath('mensagem', 'Notificação marcada como lida.');
        $primeiraLeitura = $notificacao->refresh()->lida_em;
        $this->assertNotNull($primeiraLeitura);

        $this->travel(5)->minutes();
        $this->postJson("/api/notificacoes/{$notificacao->id}/lida")->assertOk();

        $this->assertTrue($primeiraLeitura->equalTo($notificacao->refresh()->lida_em));
        $this->getJson('/api/notificacoes')->assertJsonPath('nao_lidas', 0);
    }

    public function test_nao_marca_notificacao_de_outro_usuario(): void
    {
        $doBruno = Notificacao::registrar($this->bruno->id, $this->ana->id, 'curtida', $this->publicacao->id);
        Sanctum::actingAs($this->ana);

        $this->postJson("/api/notificacoes/{$doBruno->id}/lida")
            ->assertNotFound()
            ->assertJsonPath('mensagem', 'Notificação não encontrada.');
        $this->assertNull($doBruno->refresh()->lida_em);
    }

    public function test_marca_todas_como_lidas(): void
    {
        Notificacao::registrar($this->ana->id, $this->bruno->id, 'curtida', $this->publicacao->id);
        Notificacao::registrar($this->ana->id, $this->bruno->id, 'comentario', $this->publicacao->id);
        $doBruno = Notificacao::registrar($this->bruno->id, $this->ana->id, 'amizade_aceita');
        Sanctum::actingAs($this->ana);

        $this->postJson('/api/notificacoes/lidas')->assertOk()->assertJsonPath('atualizadas', 2);

        $this->getJson('/api/notificacoes')->assertJsonPath('nao_lidas', 0);
        $this->assertNull($doBruno->refresh()->lida_em);
    }

    public function test_registrar_ignora_acoes_do_proprio_usuario_e_tipo_desconhecido_tem_texto_padrao(): void
    {
        $this->assertNull(Notificacao::registrar($this->ana->id, $this->ana->id, 'curtida'));

        $notificacao = Notificacao::registrar($this->ana->id, $this->bruno->id, 'outro');
        $this->assertSame('interagiu com você.', $notificacao->texto);
        $this->assertTrue($notificacao->usuario->is($this->ana));
        $this->assertNull($notificacao->publicacao);
        $this->assertFalse(Amizade::podeVer($this->ana->id, $this->bruno->id));
    }

    public function test_rotas_de_notificacao_exigem_autenticacao(): void
    {
        $this->getJson('/api/notificacoes')->assertUnauthorized();
        $this->postJson('/api/notificacoes/lidas')->assertUnauthorized();
        $this->postJson('/api/notificacoes/1/lida')->assertUnauthorized();
    }
}

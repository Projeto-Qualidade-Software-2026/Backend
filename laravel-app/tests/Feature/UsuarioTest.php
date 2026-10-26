<?php

namespace Tests\Feature;

use App\Models\Amizade;
use App\Models\Publicacao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// GET /api/usuarios/{identificador} e /publicacoes (UsuarioController).
class UsuarioTest extends TestCase
{
    use RefreshDatabase;

    private User $ana;

    private User $bruno;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ana = User::factory()->create(['name' => 'Ana', 'identificador_publico' => 'ana']);
        $this->bruno = User::factory()->create([
            'name' => 'Bruno Lima',
            'identificador_publico' => 'bruno',
            'email' => 'bruno@tpost.com',
            'curso' => 'Engenharia Civil',
            'ano' => '3º Ano',
            'bio' => 'Dev front-end.',
        ]);
        Sanctum::actingAs($this->ana);
    }

    public function test_perfil_publico_traz_os_dados_do_prototipo_sem_email(): void
    {
        Publicacao::create(['usuario_id' => $this->bruno->id, 'conteudo' => 'um']);
        Publicacao::create(['usuario_id' => $this->bruno->id, 'conteudo' => 'dois']);

        $resposta = $this->getJson('/api/usuarios/bruno')
            ->assertOk()
            ->assertJsonPath('usuario.nome', 'Bruno Lima')
            ->assertJsonPath('usuario.curso', 'Engenharia Civil')
            ->assertJsonPath('usuario.ano', '3º Ano')
            ->assertJsonPath('usuario.bio', 'Dev front-end.')
            ->assertJsonPath('usuario.avatar_url', null)
            ->assertJsonPath('usuario.total_publicacoes', 2)
            ->assertJsonPath('usuario.total_amigos', 0);

        $this->assertStringNotContainsString('bruno@tpost.com', $resposta->getContent());
    }

    public function test_relacao_de_amizade_decide_o_botao_do_perfil(): void
    {
        $carla = User::factory()->create(['identificador_publico' => 'carla']);
        $diego = User::factory()->create(['identificador_publico' => 'diego']);
        User::factory()->create(['identificador_publico' => 'elisa']);
        $aceita = Amizade::create(['solicitante_id' => $this->bruno->id, 'destinatario_id' => $this->ana->id, 'status' => 'aceita']);
        $recebida = Amizade::create(['solicitante_id' => $carla->id, 'destinatario_id' => $this->ana->id, 'status' => 'pendente']);
        Amizade::create(['solicitante_id' => $this->ana->id, 'destinatario_id' => $diego->id, 'status' => 'pendente']);

        $this->getJson('/api/usuarios/ana')->assertJsonPath('usuario.amizade', 'eu_mesmo')->assertJsonPath('usuario.total_amigos', 1);
        $this->getJson('/api/usuarios/bruno')->assertJsonPath('usuario.amizade', 'aceita')->assertJsonPath('usuario.amizade_id', $aceita->id);
        $this->getJson('/api/usuarios/carla')->assertJsonPath('usuario.amizade', 'pendente_recebida')->assertJsonPath('usuario.amizade_id', $recebida->id);
        $this->getJson('/api/usuarios/diego')->assertJsonPath('usuario.amizade', 'pendente_enviada');
        $this->getJson('/api/usuarios/elisa')->assertJsonPath('usuario.amizade', 'nenhuma')->assertJsonPath('usuario.amizade_id', null);
    }

    public function test_usuario_inexistente_responde_404(): void
    {
        $this->getJson('/api/usuarios/ninguem')->assertNotFound()->assertJsonPath('mensagem', 'Usuário não encontrado.');
        $this->getJson('/api/usuarios/ninguem/publicacoes')->assertNotFound();
    }

    public function test_amigo_ve_as_publicacoes_mais_recentes_primeiro(): void
    {
        Amizade::create(['solicitante_id' => $this->ana->id, 'destinatario_id' => $this->bruno->id, 'status' => 'aceita']);
        Publicacao::create(['usuario_id' => $this->bruno->id, 'conteudo' => 'antiga'])->forceFill(['created_at' => '2026-10-20 10:00:00'])->save();
        Publicacao::create(['usuario_id' => $this->bruno->id, 'conteudo' => 'nova'])->forceFill(['created_at' => '2026-10-21 10:00:00'])->save();
        Publicacao::create(['usuario_id' => $this->ana->id, 'conteudo' => 'da ana']);

        $this->getJson('/api/usuarios/bruno/publicacoes')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.conteudo', 'nova')
            ->assertJsonPath('data.0.curtido_por_mim', false)
            ->assertJsonPath('data.1.conteudo', 'antiga');
    }

    public function test_ve_as_proprias_publicacoes(): void
    {
        Publicacao::create(['usuario_id' => $this->ana->id, 'conteudo' => 'minha']);

        $this->getJson('/api/usuarios/ana/publicacoes')->assertOk()->assertJsonPath('data.0.conteudo', 'minha');
    }

    public function test_quem_nao_e_amigo_nao_ve_as_publicacoes(): void
    {
        Amizade::create(['solicitante_id' => $this->ana->id, 'destinatario_id' => $this->bruno->id, 'status' => 'pendente']);
        Publicacao::create(['usuario_id' => $this->bruno->id, 'conteudo' => 'só para amigos']);

        $this->getJson('/api/usuarios/bruno/publicacoes')
            ->assertForbidden()
            ->assertJsonPath('mensagem', 'Apenas amigos podem ver as publicações deste usuário.')
            ->assertJsonMissing(['conteudo' => 'só para amigos']);
    }

    public function test_busca_pelo_arroba_com_ou_sem_o_simbolo_e_sem_diferenciar_maiusculas(): void
    {
        foreach (['@bruno', 'bruno', 'BRU', ' @Bru '] as $termo) {
            $this->getJson('/api/usuarios?busca='.urlencode($termo))
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.identificador_publico', 'bruno')
                ->assertJsonPath('data.0.curso', 'Engenharia Civil');
        }
    }

    public function test_busca_tambem_pelo_nome_e_nao_expoe_dados_privados(): void
    {
        $resposta = $this->getJson('/api/usuarios?busca=lima')->assertOk()->assertJsonCount(1, 'data');

        $this->assertEqualsCanonicalizing(['id', 'name', 'identificador_publico', 'curso', 'avatar_url', 'amizade', 'amizade_id'], array_keys($resposta->json('data.0')));
        $this->assertStringNotContainsString('bruno@tpost.com', $resposta->getContent());
    }

    public function test_cada_resultado_da_busca_traz_a_relacao_de_amizade(): void
    {
        $brunoCosta = User::factory()->create(['name' => 'Bruno Costa', 'identificador_publico' => 'brunocosta']);
        $aceita = Amizade::create(['solicitante_id' => $this->bruno->id, 'destinatario_id' => $this->ana->id, 'status' => 'aceita']);
        Amizade::create(['solicitante_id' => $this->ana->id, 'destinatario_id' => $brunoCosta->id, 'status' => 'pendente']);

        $this->getJson('/api/usuarios?busca=bruno')
            ->assertJsonPath('data.0.identificador_publico', 'bruno')
            ->assertJsonPath('data.0.amizade', 'aceita')
            ->assertJsonPath('data.0.amizade_id', $aceita->id)
            ->assertJsonPath('data.1.amizade', 'pendente_enviada');
        $this->getJson('/api/usuarios?busca=ana')->assertJsonPath('data.0.amizade', 'eu_mesmo');
    }

    public function test_sugestoes_sao_pessoas_sem_nenhuma_relacao_as_mais_novas_primeiro(): void
    {
        $carla = User::factory()->create(['identificador_publico' => 'carla']);
        $diego = User::factory()->create(['identificador_publico' => 'diego']);
        $elisa = User::factory()->create(['identificador_publico' => 'elisa']);
        $fabio = User::factory()->create(['identificador_publico' => 'fabio']);
        $gabi = User::factory()->create(['identificador_publico' => 'gabi']);
        foreach ([$carla, $diego, $elisa, $fabio, $gabi] as $i => $usuario) {
            $usuario->forceFill(['created_at' => now()->subDays(10 - $i)])->save();
        }
        Amizade::create(['solicitante_id' => $this->ana->id, 'destinatario_id' => $this->bruno->id, 'status' => 'aceita']);
        Amizade::create(['solicitante_id' => $gabi->id, 'destinatario_id' => $this->ana->id, 'status' => 'pendente']);

        $resposta = $this->getJson('/api/usuarios/sugestoes')->assertOk()->assertJsonCount(3, 'usuarios');

        $this->assertSame(['fabio', 'elisa', 'diego'], collect($resposta->json('usuarios'))->pluck('identificador_publico')->all());
        $resposta->assertJsonPath('usuarios.0.amizade', 'nenhuma')->assertJsonMissingPath('usuarios.0.email');
    }

    public function test_arroba_igual_vem_primeiro_depois_quem_comeca_com_o_termo(): void
    {
        // Encontrada só pelo nome: vem por último.
        User::factory()->create(['name' => 'Lia Bruno', 'identificador_publico' => 'lia']);
        User::factory()->create(['name' => 'Bruno Costa', 'identificador_publico' => 'brunocosta']);
        User::factory()->create(['name' => 'Bruno', 'identificador_publico' => 'abruno']);
        User::factory()->create(['name' => 'Bruna', 'identificador_publico' => 'bruna']);

        $ordem = collect($this->getJson('/api/usuarios?busca=@bruno')->json('data'))->pluck('identificador_publico')->all();

        $this->assertSame(['bruno', 'brunocosta', 'abruno', 'lia'], $ordem);
    }

    public function test_busca_trata_porcentagem_e_sublinhado_como_texto(): void
    {
        User::factory()->create(['name' => 'Carla', 'identificador_publico' => 'carla_m']);

        $this->getJson('/api/usuarios?busca=%')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/usuarios?busca=a_m')->assertJsonCount(1, 'data')->assertJsonPath('data.0.identificador_publico', 'carla_m');
        $this->getJson('/api/usuarios?busca=ninguem')->assertJsonCount(0, 'data');
    }

    public function test_busca_exige_um_termo(): void
    {
        $this->getJson('/api/usuarios')
            ->assertUnprocessable()
            ->assertJsonPath('errors.busca.0', 'Informe o @ ou o nome para buscar.');
        $this->getJson('/api/usuarios?busca=@')
            ->assertUnprocessable()
            ->assertJsonPath('errors.busca.0', 'Informe o @ ou o nome para buscar.');
        $this->getJson('/api/usuarios?busca='.str_repeat('a', 101))->assertUnprocessable();
    }

    public function test_rotas_de_usuario_exigem_autenticacao(): void
    {
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/usuarios?busca=bruno')->assertUnauthorized();
        $this->getJson('/api/usuarios/sugestoes')->assertUnauthorized();
        $this->getJson('/api/usuarios/bruno')->assertUnauthorized();
        $this->getJson('/api/usuarios/bruno/publicacoes')->assertUnauthorized();
    }
}

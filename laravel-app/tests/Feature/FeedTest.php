<?php

namespace Tests\Feature;

use App\Models\Amizade;
use App\Models\Comentario;
use App\Models\Curtida;
use App\Models\Publicacao;
use App\Models\Repostagem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// GET /api/feed, POST /api/publicacoes e GET /api/publicacoes/{id}/comentarios (FeedController).
class FeedTest extends TestCase
{
    use RefreshDatabase;

    // PNG 1x1 válido: passa na regra "image" sem depender da extensão GD.
    private const PNG_1X1 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    private User $ana;

    private User $bruno;

    private User $carla;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ana = User::factory()->create(['name' => 'Ana', 'identificador_publico' => 'ana']);
        $this->bruno = User::factory()->create(['name' => 'Bruno', 'identificador_publico' => 'bruno']);
        $this->carla = User::factory()->create(['name' => 'Carla', 'identificador_publico' => 'carla']);
    }

    private function publicar(User $autor, string $conteudo, string $quando): Publicacao
    {
        $publicacao = Publicacao::create(['usuario_id' => $autor->id, 'conteudo' => $conteudo]);
        $publicacao->forceFill(['created_at' => $quando])->save();

        return $publicacao;
    }

    public function test_feed_mostra_minhas_publicacoes_e_dos_amigos_aceitos_mais_recentes_primeiro(): void
    {
        Amizade::create(['solicitante_id' => $this->bruno->id, 'destinatario_id' => $this->ana->id, 'status' => 'aceita']);
        Amizade::create(['solicitante_id' => $this->ana->id, 'destinatario_id' => $this->carla->id, 'status' => 'pendente']);

        $this->publicar($this->ana, 'post da ana', '2026-10-20 10:00:00');
        $this->publicar($this->bruno, 'post do bruno', '2026-10-21 10:00:00');
        $this->publicar($this->carla, 'post da carla (amizade pendente)', '2026-10-21 11:00:00');

        Sanctum::actingAs($this->ana);

        $this->getJson('/api/feed')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.conteudo', 'post do bruno')
            ->assertJsonPath('data.0.usuario.identificador_publico', 'bruno')
            ->assertJsonPath('data.1.conteudo', 'post da ana')
            ->assertJsonMissing(['conteudo' => 'post da carla (amizade pendente)']);
    }

    public function test_feed_traz_as_contagens_de_interacoes(): void
    {
        $publicacao = $this->publicar($this->ana, 'post com interações', '2026-10-21 10:00:00');
        Curtida::create(['usuario_id' => $this->bruno->id, 'publicacao_id' => $publicacao->id]);
        Comentario::create(['usuario_id' => $this->bruno->id, 'publicacao_id' => $publicacao->id, 'conteudo' => 'boa!']);
        Repostagem::create(['usuario_id' => $this->carla->id, 'publicacao_id' => $publicacao->id]);

        Sanctum::actingAs($this->ana);

        $this->getJson('/api/feed')
            ->assertOk()
            ->assertJsonPath('data.0.curtidas_count', 1)
            ->assertJsonPath('data.0.comentarios_count', 1)
            ->assertJsonPath('data.0.repostagens_count', 1);
    }

    public function test_feed_de_usuario_sem_amigos_mostra_so_as_proprias_publicacoes(): void
    {
        $this->publicar($this->carla, 'post da carla', '2026-10-21 10:00:00');
        Sanctum::actingAs($this->ana);

        $this->getJson('/api/feed')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_cria_publicacao_so_com_texto(): void
    {
        Sanctum::actingAs($this->ana);

        $this->postJson('/api/publicacoes', ['conteudo' => 'Minha primeira publicação!'])
            ->assertCreated()
            ->assertJsonPath('mensagem', 'Publicação criada com sucesso.')
            ->assertJsonPath('publicacao.conteudo', 'Minha primeira publicação!')
            ->assertJsonPath('publicacao.imagem', null)
            ->assertJsonPath('publicacao.usuario.identificador_publico', 'ana')
            ->assertJsonPath('publicacao.curtidas_count', 0);

        $this->assertDatabaseHas('publicacoes', ['usuario_id' => $this->ana->id, 'conteudo' => 'Minha primeira publicação!']);
    }

    public function test_cria_publicacao_com_imagem_salva_no_disco_publico(): void
    {
        Storage::fake('public');
        Sanctum::actingAs($this->ana);

        $imagem = UploadedFile::fake()->createWithContent('foto.png', base64_decode(self::PNG_1X1));

        $resposta = $this->post('/api/publicacoes', ['conteudo' => 'Com foto', 'imagem' => $imagem], ['Accept' => 'application/json'])
            ->assertCreated();

        $caminho = $resposta->json('publicacao.imagem');
        $this->assertStringStartsWith('publicacoes/', $caminho);
        Storage::disk('public')->assertExists($caminho);
    }

    public function test_publicacao_exige_conteudo_de_ate_280_caracteres(): void
    {
        Sanctum::actingAs($this->ana);

        $this->postJson('/api/publicacoes', [])->assertUnprocessable()->assertJsonValidationErrors('conteudo');
        $this->postJson('/api/publicacoes', ['conteudo' => str_repeat('a', 281)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('conteudo');

        $this->assertDatabaseCount('publicacoes', 0);
    }

    public function test_publicacao_recusa_arquivo_que_nao_e_imagem(): void
    {
        Storage::fake('public');
        Sanctum::actingAs($this->ana);

        $arquivo = UploadedFile::fake()->createWithContent('virus.txt', 'não sou imagem');

        $this->post('/api/publicacoes', ['conteudo' => 'teste', 'imagem' => $arquivo], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('imagem');
    }

    public function test_lista_comentarios_em_ordem_cronologica_com_o_autor(): void
    {
        $publicacao = $this->publicar($this->ana, 'post', '2026-10-21 10:00:00');
        $segundo = Comentario::create(['usuario_id' => $this->carla->id, 'publicacao_id' => $publicacao->id, 'conteudo' => 'segundo']);
        $segundo->forceFill(['created_at' => '2026-10-21 12:00:00'])->save();
        $primeiro = Comentario::create(['usuario_id' => $this->bruno->id, 'publicacao_id' => $publicacao->id, 'conteudo' => 'primeiro']);
        $primeiro->forceFill(['created_at' => '2026-10-21 11:00:00'])->save();

        Sanctum::actingAs($this->ana);

        $this->getJson("/api/publicacoes/{$publicacao->id}/comentarios")
            ->assertOk()
            ->assertJsonCount(2, 'comentarios')
            ->assertJsonPath('comentarios.0.conteudo', 'primeiro')
            ->assertJsonPath('comentarios.0.usuario.identificador_publico', 'bruno')
            ->assertJsonPath('comentarios.1.conteudo', 'segundo');

        $this->assertTrue($primeiro->publicacao->is($publicacao));
    }

    public function test_comentarios_de_publicacao_inexistente_responde_404(): void
    {
        Sanctum::actingAs($this->ana);

        $this->getJson('/api/publicacoes/999/comentarios')->assertNotFound();
    }

    public function test_rotas_do_feed_exigem_autenticacao(): void
    {
        $this->getJson('/api/feed')->assertUnauthorized();
        $this->postJson('/api/publicacoes', ['conteudo' => 'x'])->assertUnauthorized();
        $this->getJson('/api/publicacoes/1/comentarios')->assertUnauthorized();
    }
}

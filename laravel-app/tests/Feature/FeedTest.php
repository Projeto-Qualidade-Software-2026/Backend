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
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// GET /api/feed, POST /api/publicacoes, GET /api/publicacoes/{id} e /comentarios (FeedController).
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

    public function test_feed_diz_se_eu_curti_e_traz_curso_e_foto_do_autor(): void
    {
        $this->bruno->update(['curso' => 'Engenharia Civil', 'avatar' => 'avatares/bruno.png']);
        Amizade::create(['solicitante_id' => $this->bruno->id, 'destinatario_id' => $this->ana->id, 'status' => 'aceita']);
        $curtida = $this->publicar($this->bruno, 'curtida pela ana', '2026-10-21 10:00:00');
        $daCarla = $this->publicar($this->bruno, 'curtida só pela carla', '2026-10-20 10:00:00');
        Curtida::create(['usuario_id' => $this->ana->id, 'publicacao_id' => $curtida->id]);
        Curtida::create(['usuario_id' => $this->carla->id, 'publicacao_id' => $daCarla->id]);

        Sanctum::actingAs($this->ana);

        $this->getJson('/api/feed')
            ->assertOk()
            ->assertJsonPath('data.0.curtido_por_mim', true)
            ->assertJsonPath('data.1.curtido_por_mim', false)
            ->assertJsonPath('data.1.curtidas_count', 1)
            ->assertJsonPath('data.0.usuario.curso', 'Engenharia Civil')
            ->assertJsonPath('data.0.usuario.avatar_url', Storage::disk('public')->url('avatares/bruno.png'))
            ->assertJsonMissingPath('data.0.usuario.avatar');
    }

    public function test_publicacao_com_imagem_traz_o_endereco_publico(): void
    {
        Storage::fake('public');
        Sanctum::actingAs($this->ana);
        $imagem = UploadedFile::fake()->createWithContent('foto.png', base64_decode(self::PNG_1X1));

        $resposta = $this->post('/api/publicacoes', ['conteudo' => 'Com foto', 'imagem' => $imagem], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('publicacao.curtido_por_mim', false);

        $this->assertSame(Storage::disk('public')->url($resposta->json('publicacao.imagem')), $resposta->json('publicacao.imagem_url'));
        $this->postJson('/api/publicacoes', ['conteudo' => 'Sem foto'])->assertJsonPath('publicacao.imagem_url', null);
    }

    public function test_abre_a_propria_publicacao_e_a_de_um_amigo(): void
    {
        Amizade::create(['solicitante_id' => $this->ana->id, 'destinatario_id' => $this->bruno->id, 'status' => 'aceita']);
        $minha = $this->publicar($this->ana, 'minha', '2026-10-21 10:00:00');
        $doAmigo = $this->publicar($this->bruno, 'do bruno', '2026-10-21 11:00:00');
        Curtida::create(['usuario_id' => $this->ana->id, 'publicacao_id' => $doAmigo->id]);

        Sanctum::actingAs($this->ana);

        $this->getJson("/api/publicacoes/{$minha->id}")
            ->assertOk()
            ->assertJsonPath('publicacao.conteudo', 'minha')
            ->assertJsonPath('publicacao.curtido_por_mim', false);
        $this->getJson("/api/publicacoes/{$doAmigo->id}")
            ->assertOk()
            ->assertJsonPath('publicacao.usuario.identificador_publico', 'bruno')
            ->assertJsonPath('publicacao.curtidas_count', 1)
            ->assertJsonPath('publicacao.curtido_por_mim', true);
    }

    public function test_publicacao_de_quem_nao_e_amigo_responde_403(): void
    {
        Amizade::create(['solicitante_id' => $this->ana->id, 'destinatario_id' => $this->carla->id, 'status' => 'pendente']);
        $daCarla = $this->publicar($this->carla, 'da carla', '2026-10-21 10:00:00');
        Sanctum::actingAs($this->ana);

        $this->getJson("/api/publicacoes/{$daCarla->id}")
            ->assertForbidden()
            ->assertJsonPath('mensagem', 'Apenas o autor e os amigos dele podem ver esta publicação.');
        $this->getJson('/api/publicacoes/999')->assertNotFound();
    }

    // Não existe "Para você": o feed é só do próprio usuário e dos amigos aceitos.
    public function test_feed_e_so_de_amigos_aceitos_nas_duas_direcoes_e_do_proprio_usuario(): void
    {
        $diego = User::factory()->create(['identificador_publico' => 'diego']);
        $elisa = User::factory()->create(['identificador_publico' => 'elisa']);
        $fabio = User::factory()->create(['identificador_publico' => 'fabio']);
        Amizade::create(['solicitante_id' => $this->ana->id, 'destinatario_id' => $this->bruno->id, 'status' => 'aceita']);
        Amizade::create(['solicitante_id' => $this->carla->id, 'destinatario_id' => $this->ana->id, 'status' => 'aceita']);
        Amizade::create(['solicitante_id' => $this->ana->id, 'destinatario_id' => $diego->id, 'status' => 'pendente']);
        Amizade::create(['solicitante_id' => $elisa->id, 'destinatario_id' => $this->ana->id, 'status' => 'pendente']);
        // Amizade entre outras pessoas não abre o feed da Ana.
        Amizade::create(['solicitante_id' => $this->bruno->id, 'destinatario_id' => $fabio->id, 'status' => 'aceita']);

        foreach ([$this->ana, $this->bruno, $this->carla, $diego, $elisa, $fabio] as $autor) {
            $this->publicar($autor, "post de {$autor->identificador_publico}", '2026-10-21 10:00:00');
        }
        Sanctum::actingAs($this->ana);

        $autores = collect($this->getJson('/api/feed')->assertOk()->json('data'))->pluck('usuario.identificador_publico')->sort()->values()->all();

        $this->assertSame(['ana', 'bruno', 'carla'], $autores);
    }

    public function test_feed_vem_do_mais_recente_para_o_mais_antigo_inclusive_entre_paginas(): void
    {
        Amizade::create(['solicitante_id' => $this->ana->id, 'destinatario_id' => $this->bruno->id, 'status' => 'aceita']);
        foreach (range(1, 25) as $hora) {
            $autor = $hora % 2 ? $this->ana : $this->bruno;
            $this->publicar($autor, "post {$hora}", sprintf('2026-10-20 %02d:00:00', $hora - 1));
        }
        Sanctum::actingAs($this->ana);

        $primeira = $this->getJson('/api/feed')->assertJsonCount(20, 'data')->assertJsonPath('last_page', 2)->json('data');
        $segunda = $this->getJson('/api/feed?page=2')->assertJsonCount(5, 'data')->json('data');
        $datas = collect(array_merge($primeira, $segunda))->pluck('created_at')->all();

        $ordenadas = $datas;
        rsort($ordenadas);
        $this->assertSame($ordenadas, $datas);
        $this->assertSame('post 25', $primeira[0]['conteudo']);
        $this->assertSame('post 1', $segunda[4]['conteudo']);
    }

    public function test_quem_desfaz_a_amizade_sai_do_feed(): void
    {
        $amizade = Amizade::create(['solicitante_id' => $this->ana->id, 'destinatario_id' => $this->bruno->id, 'status' => 'aceita']);
        $this->publicar($this->bruno, 'post do bruno', '2026-10-21 10:00:00');
        Sanctum::actingAs($this->ana);
        $this->getJson('/api/feed')->assertJsonCount(1, 'data');

        $this->deleteJson("/api/amizades/{$amizade->id}")->assertOk();

        $this->getJson('/api/feed')->assertJsonCount(0, 'data');
    }

    public function test_cria_publicacao_com_video(): void
    {
        Storage::fake('public');
        Sanctum::actingAs($this->ana);
        $video = UploadedFile::fake()->create('aula.mp4', 1024, 'video/mp4');

        $resposta = $this->post('/api/publicacoes', ['conteudo' => 'Resumo da aula', 'video' => $video], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('publicacao.imagem_url', null);

        $caminho = $resposta->json('publicacao.video');
        $this->assertStringStartsWith('publicacoes/videos/', $caminho);
        Storage::disk('public')->assertExists($caminho);
        $this->assertSame(Storage::disk('public')->url($caminho), $resposta->json('publicacao.video_url'));
    }

    public function test_video_precisa_ser_mp4_webm_ou_mov_de_ate_50_mb(): void
    {
        Storage::fake('public');
        Sanctum::actingAs($this->ana);
        $enviar = fn ($arquivo) => $this->post('/api/publicacoes', ['conteudo' => 'vídeo', 'video' => $arquivo], ['Accept' => 'application/json']);

        $enviar(UploadedFile::fake()->create('musica.mp3', 100, 'audio/mpeg'))
            ->assertUnprocessable()
            ->assertJsonPath('errors.video.0', 'O vídeo deve ser MP4, WEBM ou MOV.');
        $enviar(UploadedFile::fake()->create('grande.mp4', 51201, 'video/mp4'))
            ->assertUnprocessable()
            ->assertJsonPath('errors.video.0', 'O vídeo não pode ultrapassar 50 MB.');
        $this->assertDatabaseCount('publicacoes', 0);
    }

    public function test_publicacao_aceita_imagem_ou_video_nao_os_dois(): void
    {
        Storage::fake('public');
        Sanctum::actingAs($this->ana);

        $this->post('/api/publicacoes', [
            'conteudo' => 'os dois',
            'imagem' => UploadedFile::fake()->createWithContent('foto.png', base64_decode(self::PNG_1X1)),
            'video' => UploadedFile::fake()->create('aula.mp4', 100, 'video/mp4'),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.imagem.0', 'Envie uma imagem ou um vídeo, não os dois.');
    }

    public function test_autor_apaga_a_publicacao_com_interacoes_e_arquivo(): void
    {
        Storage::fake('public');
        Sanctum::actingAs($this->ana);
        $video = UploadedFile::fake()->create('aula.mp4', 100, 'video/mp4');
        $id = $this->post('/api/publicacoes', ['conteudo' => 'vou apagar', 'video' => $video], ['Accept' => 'application/json'])->json('publicacao.id');
        $caminho = Publicacao::findOrFail($id)->video;
        Sanctum::actingAs($this->bruno);
        $this->postJson("/api/publicacoes/{$id}/curtir")->assertCreated();
        $this->postJson("/api/publicacoes/{$id}/comentarios", ['conteudo' => 'boa'])->assertCreated();
        Repostagem::create(['usuario_id' => $this->bruno->id, 'publicacao_id' => $id]);

        Sanctum::actingAs($this->ana);
        $this->deleteJson("/api/publicacoes/{$id}")->assertOk()->assertJsonPath('mensagem', 'Publicação apagada.');

        $this->assertDatabaseMissing('publicacoes', ['id' => $id]);
        foreach (['curtidas', 'comentarios', 'repostagens', 'notificacoes'] as $tabela) {
            $this->assertDatabaseCount($tabela, 0);
        }
        Storage::disk('public')->assertMissing($caminho);
    }

    public function test_so_o_autor_apaga_a_publicacao(): void
    {
        $daAna = $this->publicar($this->ana, 'da ana', '2026-10-21 10:00:00');
        Sanctum::actingAs($this->bruno);

        $this->deleteJson("/api/publicacoes/{$daAna->id}")
            ->assertForbidden()
            ->assertJsonPath('mensagem', 'Você só pode apagar as suas publicações.');
        $this->deleteJson('/api/publicacoes/999')->assertNotFound();

        $this->assertDatabaseHas('publicacoes', ['id' => $daAna->id]);
    }

    public function test_rotas_do_feed_exigem_autenticacao(): void
    {
        $this->deleteJson('/api/publicacoes/1')->assertUnauthorized();
        $this->getJson('/api/feed')->assertUnauthorized();
        $this->postJson('/api/publicacoes', ['conteudo' => 'x'])->assertUnauthorized();
        $this->getJson('/api/publicacoes/1')->assertUnauthorized();
        $this->getJson('/api/publicacoes/1/comentarios')->assertUnauthorized();
    }

    public function test_publicacao_bloqueada_pela_moderacao_responde_403_e_nao_grava_nada(): void
    {
        Storage::fake('public');
        config(['services.detect.url' => 'http://detect:8000']);
        Http::fake(['detect:8000/*' => Http::response(['status' => 'blocked', 'label' => 'OFENSIVO', 'reasons' => []])]);
        Sanctum::actingAs($this->ana);

        $imagem = UploadedFile::fake()->createWithContent('foto.png', base64_decode(self::PNG_1X1));

        $this->post('/api/publicacoes', ['conteudo' => 'texto ofensivo', 'imagem' => $imagem], ['Accept' => 'application/json'])
            ->assertForbidden()
            ->assertExactJson([
                'mensagem' => 'Sua publicação não foi enviada porque viola as regras da comunidade.',
                'bloqueado' => true,
                'origem' => 'publicacao',
            ]);

        $this->assertDatabaseCount('publicacoes', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_publicacao_aprovada_pela_moderacao_e_criada(): void
    {
        config(['services.detect.url' => 'http://detect:8000']);
        Http::fake(['detect:8000/*' => Http::response(['status' => 'approved', 'label' => 'NAO_OFENSIVO', 'reasons' => []])]);
        Sanctum::actingAs($this->ana);

        $this->postJson('/api/publicacoes', ['conteudo' => 'Bom dia, turma!'])->assertCreated();
        $this->assertDatabaseCount('publicacoes', 1);
    }

    public function test_publicacao_e_criada_quando_a_ia_esta_fora_do_ar(): void
    {
        config(['services.detect.url' => 'http://detect:8000']);
        Http::fake(['detect:8000/*' => Http::response('erro', 503)]);
        Sanctum::actingAs($this->ana);

        $this->postJson('/api/publicacoes', ['conteudo' => 'Bom dia, turma!'])->assertCreated();
    }
}

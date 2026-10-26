<?php

namespace Tests\Feature;

use App\Models\Amizade;
use App\Models\Mensagem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// GET /api/conversas, GET /api/conversas/{id} e POST /api/conversas/{id}/mensagens (ConversaController).
class ConversaTest extends TestCase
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
        $this->bruno = User::factory()->create(['name' => 'Bruno', 'identificador_publico' => 'bruno', 'email' => 'bruno@tpost.com']);
        $this->carla = User::factory()->create(['name' => 'Carla', 'identificador_publico' => 'carla']);
        Amizade::create(['solicitante_id' => $this->ana->id, 'destinatario_id' => $this->bruno->id, 'status' => 'aceita']);
        Amizade::create(['solicitante_id' => $this->carla->id, 'destinatario_id' => $this->ana->id, 'status' => 'aceita']);
    }

    private function mensagem(User $de, User $para, string $conteudo, string $quando): Mensagem
    {
        $mensagem = Mensagem::create(['remetente_id' => $de->id, 'destinatario_id' => $para->id, 'conteudo' => $conteudo]);
        $mensagem->forceFill(['created_at' => $quando])->save();

        return $mensagem;
    }

    public function test_envia_mensagem_de_texto_para_um_amigo(): void
    {
        Sanctum::actingAs($this->ana);

        $this->postJson("/api/conversas/{$this->bruno->id}/mensagens", ['conteudo' => 'Vamos estudar às 14h?'])
            ->assertCreated()
            ->assertJsonPath('mensagem', 'Mensagem enviada.')
            ->assertJsonPath('enviada.conteudo', 'Vamos estudar às 14h?')
            ->assertJsonPath('enviada.imagem_url', null);

        $this->assertDatabaseHas('mensagens', ['remetente_id' => $this->ana->id, 'destinatario_id' => $this->bruno->id]);
    }

    public function test_envia_so_uma_imagem(): void
    {
        Storage::fake('public');
        Sanctum::actingAs($this->ana);
        $imagem = UploadedFile::fake()->createWithContent('foto.png', base64_decode(self::PNG_1X1));

        $resposta = $this->post("/api/conversas/{$this->bruno->id}/mensagens", ['imagem' => $imagem], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('enviada.conteudo', null);

        $caminho = Mensagem::firstOrFail()->imagem;
        $this->assertStringStartsWith('mensagens/', $caminho);
        Storage::disk('public')->assertExists($caminho);
        $this->assertSame(Storage::disk('public')->url($caminho), $resposta->json('enviada.imagem_url'));
    }

    public function test_mensagem_precisa_de_texto_ou_imagem(): void
    {
        Sanctum::actingAs($this->ana);
        $url = "/api/conversas/{$this->bruno->id}/mensagens";

        $this->postJson($url, [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.conteudo.0', 'Escreva uma mensagem ou envie uma imagem.');
        $this->postJson($url, ['conteudo' => str_repeat('a', 1001)])->assertUnprocessable()->assertJsonValidationErrors('conteudo');
        $this->assertDatabaseCount('mensagens', 0);
    }

    public function test_so_envia_para_amigos(): void
    {
        $diego = User::factory()->create(['identificador_publico' => 'diego']);
        Amizade::create(['solicitante_id' => $this->ana->id, 'destinatario_id' => $diego->id, 'status' => 'pendente']);
        Sanctum::actingAs($this->ana);

        $this->postJson("/api/conversas/{$diego->id}/mensagens", ['conteudo' => 'oi'])
            ->assertForbidden()
            ->assertJsonPath('mensagem', 'Você só pode enviar mensagens para seus amigos.');
        $this->postJson("/api/conversas/{$this->ana->id}/mensagens", ['conteudo' => 'oi, eu'])->assertForbidden();
        $this->postJson('/api/conversas/999/mensagens', ['conteudo' => 'oi'])->assertNotFound();
        $this->assertDatabaseCount('mensagens', 0);
    }

    public function test_lista_uma_conversa_por_pessoa_com_a_ultima_mensagem_e_as_nao_lidas(): void
    {
        $this->mensagem($this->ana, $this->bruno, 'oi bruno', '2026-10-21 10:00:00');
        $this->mensagem($this->bruno, $this->ana, 'oi ana', '2026-10-21 10:05:00');
        $this->mensagem($this->bruno, $this->ana, 'leva o livro!', '2026-10-21 10:06:00');
        $this->mensagem($this->carla, $this->ana, 'mensagem antiga', '2026-10-20 09:00:00')->update(['lida_em' => now()]);
        $this->mensagem($this->bruno, $this->carla, 'conversa de outros', '2026-10-22 10:00:00');

        Sanctum::actingAs($this->ana);

        $resposta = $this->getJson('/api/conversas')
            ->assertOk()
            ->assertJsonCount(2, 'conversas')
            ->assertJsonPath('conversas.0.participante.identificador_publico', 'bruno')
            ->assertJsonPath('conversas.0.ultima_mensagem.conteudo', 'leva o livro!')
            ->assertJsonPath('conversas.0.nao_lidas', 2)
            ->assertJsonPath('conversas.1.participante.identificador_publico', 'carla')
            ->assertJsonPath('conversas.1.nao_lidas', 0)
            ->assertJsonMissing(['conteudo' => 'conversa de outros']);

        $this->assertStringNotContainsString('bruno@tpost.com', $resposta->getContent());
    }

    public function test_abrir_a_conversa_lista_as_mais_recentes_primeiro_e_marca_as_recebidas_como_lidas(): void
    {
        $minha = $this->mensagem($this->ana, $this->bruno, 'oi bruno', '2026-10-21 10:00:00');
        $this->mensagem($this->bruno, $this->ana, 'oi ana', '2026-10-21 10:05:00');
        $this->mensagem($this->carla, $this->ana, 'da carla', '2026-10-21 10:06:00');

        Sanctum::actingAs($this->ana);

        $this->getJson("/api/conversas/{$this->bruno->id}")
            ->assertOk()
            ->assertJsonPath('participante.identificador_publico', 'bruno')
            ->assertJsonCount(2, 'mensagens.data')
            ->assertJsonPath('mensagens.data.0.conteudo', 'oi ana')
            ->assertJsonPath('mensagens.data.1.conteudo', 'oi bruno');

        $this->getJson('/api/conversas')
            ->assertJsonPath('conversas.0.participante.identificador_publico', 'carla')
            ->assertJsonPath('conversas.0.nao_lidas', 1)
            ->assertJsonPath('conversas.1.nao_lidas', 0);

        // A mensagem enviada pela Ana continua não lida até o Bruno abrir a conversa.
        $this->assertNull($minha->refresh()->lida_em);
        $this->assertTrue($minha->remetente->is($this->ana));
        $this->assertTrue($minha->destinatario->is($this->bruno));
    }

    public function test_conversa_longa_vem_em_paginas_de_30(): void
    {
        foreach (range(1, 35) as $minuto) {
            $this->mensagem($this->bruno, $this->ana, "mensagem {$minuto}", sprintf('2026-10-21 10:%02d:00', $minuto));
        }
        Sanctum::actingAs($this->ana);

        $this->getJson("/api/conversas/{$this->bruno->id}")
            ->assertJsonCount(30, 'mensagens.data')
            ->assertJsonPath('mensagens.data.0.conteudo', 'mensagem 35')
            ->assertJsonPath('mensagens.data.29.conteudo', 'mensagem 6')
            ->assertJsonPath('mensagens.last_page', 2);
        $this->getJson("/api/conversas/{$this->bruno->id}?page=2")
            ->assertJsonCount(5, 'mensagens.data')
            ->assertJsonPath('mensagens.data.4.conteudo', 'mensagem 1');

        // Abrir a conversa marca todas as recebidas, não só as da página aberta.
        $this->assertSame(0, Mensagem::whereNull('lida_em')->count());
    }

    public function test_conversa_com_usuario_inexistente_responde_404(): void
    {
        Sanctum::actingAs($this->ana);

        $this->getJson('/api/conversas/999')->assertNotFound()->assertJsonPath('mensagem', 'Usuário não encontrado.');
    }

    public function test_rotas_de_mensagens_exigem_autenticacao(): void
    {
        $this->getJson('/api/conversas')->assertUnauthorized();
        $this->getJson('/api/conversas/1')->assertUnauthorized();
        $this->postJson('/api/conversas/1/mensagens', ['conteudo' => 'oi'])->assertUnauthorized();
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// GET e PUT /api/perfil e POST /api/perfil/foto (PerfilController).
class PerfilTest extends TestCase
{
    use RefreshDatabase;

    private function logar(array $atributos = []): User
    {
        $usuario = User::factory()->create(array_merge([
            'name' => 'Ana Souza',
            'identificador_publico' => 'anasouza',
        ], $atributos));
        Sanctum::actingAs($usuario);

        return $usuario;
    }

    public function test_perfil_devolve_o_usuario_autenticado_no_formato_do_contrato(): void
    {
        $usuario = $this->logar();

        $this->getJson('/api/perfil')
            ->assertOk()
            ->assertExactJson([
                'usuario' => [
                    'id' => $usuario->id,
                    'nome' => 'Ana Souza',
                    'identificador_publico' => 'anasouza',
                    'email' => $usuario->email,
                    'curso' => null,
                    'ano' => null,
                    'bio' => null,
                    'avatar_url' => null,
                ],
            ]);
    }

    public function test_atualiza_curso_ano_e_bio(): void
    {
        $this->logar();

        $this->putJson('/api/perfil', ['curso' => 'Direito', 'ano' => '4º Ano', 'bio' => 'Monitora de cálculo.'])
            ->assertOk()
            ->assertJsonPath('usuario.curso', 'Direito')
            ->assertJsonPath('usuario.ano', '4º Ano')
            ->assertJsonPath('usuario.bio', 'Monitora de cálculo.')
            ->assertJsonPath('usuario.nome', 'Ana Souza');
    }

    public function test_curso_ano_e_bio_podem_ser_apagados_e_so_mudam_quando_enviados(): void
    {
        $usuario = $this->logar(['curso' => 'Direito', 'ano' => '4º Ano', 'bio' => 'Bio antiga']);

        $this->putJson('/api/perfil', ['bio' => null])->assertOk()->assertJsonPath('usuario.bio', null);

        $usuario->refresh();
        $this->assertNull($usuario->bio);
        $this->assertSame('Direito', $usuario->curso);
        $this->assertSame('4º Ano', $usuario->ano);
    }

    public function test_recusa_bio_maior_que_160_caracteres(): void
    {
        $this->logar();

        $this->putJson('/api/perfil', ['bio' => str_repeat('a', 161)])
            ->assertUnprocessable()
            ->assertJsonPath('errors.bio.0', 'A bio não pode ultrapassar 160 caracteres.');
    }

    public function test_troca_a_foto_e_apaga_a_anterior(): void
    {
        Storage::fake('public');
        $usuario = $this->logar();

        $primeira = $this->post('/api/perfil/foto', ['foto' => $this->png('a.png')], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('mensagem', 'Foto atualizada com sucesso.');
        $caminhoAntigo = $usuario->refresh()->avatar;
        $this->assertStringStartsWith('avatares/', $caminhoAntigo);
        $this->assertSame(Storage::disk('public')->url($caminhoAntigo), $primeira->json('usuario.avatar_url'));

        $this->post('/api/perfil/foto', ['foto' => $this->png('b.png')], ['Accept' => 'application/json'])->assertOk();

        Storage::disk('public')->assertMissing($caminhoAntigo);
        Storage::disk('public')->assertExists($usuario->refresh()->avatar);
    }

    public function test_foto_precisa_ser_imagem(): void
    {
        Storage::fake('public');
        $this->logar();

        $this->post('/api/perfil/foto', ['foto' => UploadedFile::fake()->createWithContent('a.txt', 'texto')], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('foto');
        $this->postJson('/api/perfil/foto', [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.foto.0', 'Envie uma foto.');
    }

    // PNG 1x1 válido: passa na regra "image" sem depender da extensão GD.
    private function png(string $nome): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nome, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
    }

    public function test_perfil_sem_token_responde_401(): void
    {
        $this->getJson('/api/perfil')->assertUnauthorized();
        $this->putJson('/api/perfil', ['nome' => 'X'])->assertUnauthorized();
    }

    public function test_atualiza_somente_os_campos_enviados(): void
    {
        $usuario = $this->logar();

        $this->putJson('/api/perfil', ['nome' => 'Ana S.'])
            ->assertOk()
            ->assertJsonPath('mensagem', 'Perfil atualizado com sucesso.')
            ->assertJsonPath('usuario.nome', 'Ana S.')
            ->assertJsonPath('usuario.identificador_publico', 'anasouza');

        $this->assertDatabaseHas('users', ['id' => $usuario->id, 'name' => 'Ana S.', 'identificador_publico' => 'anasouza']);
    }

    public function test_atualiza_o_identificador_publico(): void
    {
        $usuario = $this->logar();

        $this->putJson('/api/perfil', ['identificador_publico' => 'ana.dev'])
            ->assertOk()
            ->assertJsonPath('usuario.identificador_publico', 'ana.dev');

        $this->assertDatabaseHas('users', ['id' => $usuario->id, 'identificador_publico' => 'ana.dev']);
    }

    public function test_pode_reenviar_o_proprio_identificador(): void
    {
        $this->logar();

        $this->putJson('/api/perfil', ['identificador_publico' => 'anasouza'])->assertOk();
    }

    public function test_recusa_identificador_de_outro_usuario(): void
    {
        User::factory()->create(['identificador_publico' => 'brunolima']);
        $this->logar();

        $this->putJson('/api/perfil', ['identificador_publico' => 'brunolima'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.identificador_publico.0', 'Este identificador público já está em uso.');
    }

    public function test_recusa_nome_vazio(): void
    {
        $this->logar();

        $this->putJson('/api/perfil', ['nome' => ''])
            ->assertUnprocessable()
            ->assertJsonPath('errors.nome.0', 'O campo nome é obrigatório.');
    }

    public function test_nao_permite_trocar_email_nem_senha_pelo_perfil(): void
    {
        $usuario = $this->logar(['email' => 'ana@tpost.com']);
        $senhaAntes = $usuario->password;

        $this->putJson('/api/perfil', ['email' => 'hacker@x.com', 'password' => 'nova'])->assertOk();

        $usuario->refresh();
        $this->assertSame('ana@tpost.com', $usuario->email);
        $this->assertSame($senhaAntes, $usuario->password);
    }
}

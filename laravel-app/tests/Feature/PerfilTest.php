<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// GET e PUT /api/perfil (PerfilController).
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
                ],
            ]);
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

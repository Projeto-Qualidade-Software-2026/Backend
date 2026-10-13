<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

// POST /api/register, /api/login e /api/logout (AuthController).
// As asserções de estrutura JSON são o contrato que o front web e o mobile consomem.
class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function dadosCadastro(array $alteracoes = []): array
    {
        return array_merge([
            'nome' => 'Pedro',
            'identificador_publico' => 'pedro123',
            'email' => 'pedro@tpost.com',
            'senha' => 'SenhaTeste123!',
            'confirmacao_senha' => 'SenhaTeste123!',
        ], $alteracoes);
    }

    private function criarUsuario(): User
    {
        return User::factory()->create([
            'name' => 'Ana Souza',
            'identificador_publico' => 'anasouza',
            'email' => 'ana@tpost.com',
            'password' => Hash::make('SenhaTeste123!'),
        ]);
    }

    public function test_cadastro_cria_usuario_e_devolve_token_no_formato_do_contrato(): void
    {
        $resposta = $this->postJson('/api/register', $this->dadosCadastro());

        $resposta->assertCreated()
            ->assertExactJsonStructure([
                'mensagem',
                'usuario' => ['id', 'nome', 'identificador_publico', 'email'],
                'token',
            ])
            ->assertJsonPath('usuario.nome', 'Pedro')
            ->assertJsonPath('usuario.identificador_publico', 'pedro123');

        $this->assertDatabaseHas('users', ['email' => 'pedro@tpost.com', 'name' => 'Pedro']);
        $this->assertTrue(Hash::check('SenhaTeste123!', User::first()->password), 'A senha deve ser salva com hash.');
    }

    public function test_token_do_cadastro_autentica_as_rotas_protegidas(): void
    {
        $token = $this->postJson('/api/register', $this->dadosCadastro())->json('token');

        $this->withToken($token)->getJson('/api/perfil')
            ->assertOk()
            ->assertJsonPath('usuario.email', 'pedro@tpost.com');
    }

    public function test_cadastro_exige_todos_os_campos(): void
    {
        $this->postJson('/api/register', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nome', 'identificador_publico', 'email', 'senha']);
    }

    public function test_cadastro_recusa_senha_curta_e_confirmacao_diferente(): void
    {
        $this->postJson('/api/register', $this->dadosCadastro(['senha' => '1234567', 'confirmacao_senha' => '1234567']))
            ->assertUnprocessable()
            ->assertJsonPath('errors.senha.0', 'A senha deve ter pelo menos 8 caracteres.');

        $this->postJson('/api/register', $this->dadosCadastro(['confirmacao_senha' => 'OutraSenha123!']))
            ->assertUnprocessable()
            ->assertJsonPath('errors.senha.0', 'A confirmação da senha não corresponde.');
    }

    public function test_cadastro_recusa_email_invalido(): void
    {
        $this->postJson('/api/register', $this->dadosCadastro(['email' => 'nao-e-email']))
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'Informe um e-mail válido.');
    }

    public function test_cadastro_recusa_email_e_identificador_repetidos(): void
    {
        $this->criarUsuario();

        $this->postJson('/api/register', $this->dadosCadastro([
            'email' => 'ana@tpost.com',
            'identificador_publico' => 'anasouza',
        ]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'Este e-mail já está cadastrado.')
            ->assertJsonPath('errors.identificador_publico.0', 'Este identificador público já está em uso.');

        $this->assertDatabaseCount('users', 1);
    }

    public function test_login_por_email_devolve_token_no_formato_do_contrato(): void
    {
        $usuario = $this->criarUsuario();

        $this->postJson('/api/login', ['login' => 'ana@tpost.com', 'senha' => 'SenhaTeste123!'])
            ->assertOk()
            ->assertExactJsonStructure([
                'mensagem',
                'usuario' => ['id', 'nome', 'identificador_publico', 'email'],
                'token',
            ])
            ->assertJsonPath('usuario.id', $usuario->id);
    }

    public function test_login_por_identificador_publico(): void
    {
        $this->criarUsuario();

        $this->postJson('/api/login', ['login' => 'anasouza', 'senha' => 'SenhaTeste123!'])
            ->assertOk()
            ->assertJsonPath('usuario.email', 'ana@tpost.com');
    }

    public function test_login_com_senha_errada_ou_usuario_inexistente_responde_401_sem_token(): void
    {
        $this->criarUsuario();

        foreach ([['anasouza', 'errada'], ['ninguem@tpost.com', 'SenhaTeste123!']] as [$login, $senha]) {
            $this->postJson('/api/login', ['login' => $login, 'senha' => $senha])
                ->assertUnauthorized()
                ->assertExactJson(['mensagem' => 'E-mail, identificador ou senha inválidos.']);
        }
    }

    public function test_login_exige_login_e_senha(): void
    {
        $this->postJson('/api/login', [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.login.0', 'Informe seu e-mail ou identificador público.')
            ->assertJsonPath('errors.senha.0', 'O campo senha é obrigatório.');
    }

    public function test_logout_revoga_somente_o_token_usado(): void
    {
        $this->criarUsuario();
        $celular = $this->postJson('/api/login', ['login' => 'anasouza', 'senha' => 'SenhaTeste123!'])->json('token');
        $navegador = $this->postJson('/api/login', ['login' => 'anasouza', 'senha' => 'SenhaTeste123!'])->json('token');

        $this->withToken($celular)->postJson('/api/logout')
            ->assertOk()
            ->assertJsonPath('mensagem', 'Logout realizado com sucesso.');

        // O guard guarda o usuário entre requisições do mesmo teste.
        $this->app['auth']->forgetGuards();
        $this->withToken($celular)->getJson('/api/perfil')->assertUnauthorized();

        $this->app['auth']->forgetGuards();
        $this->withToken($navegador)->getJson('/api/perfil')->assertOk();
    }

    public function test_logout_sem_token_responde_401(): void
    {
        $this->postJson('/api/logout')->assertUnauthorized();
    }
}

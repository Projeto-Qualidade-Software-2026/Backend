<?php

namespace Tests\Feature;

use App\Models\Amizade;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// /api/amizades (AmizadeController): enviar, aceitar, solicitações recebidas e lista.
class AmizadeTest extends TestCase
{
    use RefreshDatabase;

    private User $ana;

    private User $bruno;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ana = User::factory()->create(['name' => 'Ana', 'identificador_publico' => 'ana']);
        $this->bruno = User::factory()->create(['name' => 'Bruno', 'identificador_publico' => 'bruno']);
    }

    private function como(User $usuario): static
    {
        Sanctum::actingAs($usuario);

        return $this;
    }

    private function solicitar(User $de, User $para): Amizade
    {
        return Amizade::create(['solicitante_id' => $de->id, 'destinatario_id' => $para->id, 'status' => 'pendente']);
    }

    public function test_envia_solicitacao_pendente(): void
    {
        $this->como($this->ana)->postJson('/api/amizades', ['destinatario_id' => $this->bruno->id])
            ->assertCreated()
            ->assertJsonPath('mensagem', 'Solicitação de amizade enviada.')
            ->assertJsonPath('amizade.solicitante_id', $this->ana->id)
            ->assertJsonPath('amizade.destinatario_id', $this->bruno->id)
            ->assertJsonPath('amizade.status', 'pendente');

        $this->assertDatabaseCount('amizades', 1);
    }

    public function test_nao_envia_para_si_mesmo(): void
    {
        $this->como($this->ana)->postJson('/api/amizades', ['destinatario_id' => $this->ana->id])
            ->assertUnprocessable()
            ->assertJsonPath('mensagem', 'Você não pode enviar uma solicitação para si mesmo.');

        $this->assertDatabaseCount('amizades', 0);
    }

    public function test_valida_destinatario(): void
    {
        $this->como($this->ana);

        $this->postJson('/api/amizades', [])->assertUnprocessable()->assertJsonValidationErrors('destinatario_id');
        $this->postJson('/api/amizades', ['destinatario_id' => 999])->assertUnprocessable()->assertJsonValidationErrors('destinatario_id');
        $this->postJson('/api/amizades', ['destinatario_id' => 'abc'])->assertUnprocessable()->assertJsonValidationErrors('destinatario_id');
    }

    public function test_nao_duplica_solicitacao_em_nenhuma_direcao(): void
    {
        $this->solicitar($this->ana, $this->bruno);

        $this->como($this->ana)->postJson('/api/amizades', ['destinatario_id' => $this->bruno->id])->assertConflict();
        $this->como($this->bruno)->postJson('/api/amizades', ['destinatario_id' => $this->ana->id])
            ->assertConflict()
            ->assertJsonPath('mensagem', 'Já existe uma solicitação ou amizade entre esses usuários.');

        $this->assertDatabaseCount('amizades', 1);
    }

    public function test_destinatario_aceita_a_solicitacao(): void
    {
        $amizade = $this->solicitar($this->ana, $this->bruno);

        $this->como($this->bruno)->postJson("/api/amizades/{$amizade->id}/aceitar")
            ->assertOk()
            ->assertJsonPath('amizade.status', 'aceita');

        $this->assertDatabaseHas('amizades', ['id' => $amizade->id, 'status' => 'aceita']);
    }

    public function test_quem_enviou_nao_pode_aceitar_a_propria_solicitacao(): void
    {
        $amizade = $this->solicitar($this->ana, $this->bruno);

        $this->como($this->ana)->postJson("/api/amizades/{$amizade->id}/aceitar")
            ->assertNotFound()
            ->assertJsonPath('mensagem', 'Solicitação não encontrada ou não pode ser aceita.');

        $this->assertDatabaseHas('amizades', ['id' => $amizade->id, 'status' => 'pendente']);
    }

    public function test_terceiro_nao_pode_aceitar_e_nao_aceita_duas_vezes(): void
    {
        $carla = User::factory()->create();
        $amizade = $this->solicitar($this->ana, $this->bruno);

        $this->como($carla)->postJson("/api/amizades/{$amizade->id}/aceitar")->assertNotFound();
        $this->como($this->bruno)->postJson("/api/amizades/{$amizade->id}/aceitar")->assertOk();
        $this->como($this->bruno)->postJson("/api/amizades/{$amizade->id}/aceitar")->assertNotFound();
        $this->como($this->bruno)->postJson('/api/amizades/999/aceitar')->assertNotFound();
    }

    public function test_solicitacoes_recebidas_lista_so_pendentes_com_o_solicitante(): void
    {
        $carla = User::factory()->create(['name' => 'Carla', 'identificador_publico' => 'carla']);
        $this->solicitar($this->ana, $this->bruno);
        $this->solicitar($this->bruno, $carla);
        $aceita = $this->solicitar($carla, $this->bruno);
        $aceita->update(['status' => 'aceita']);

        $resposta = $this->como($this->bruno)->getJson('/api/amizades/solicitacoes')->assertOk();

        $resposta->assertJsonCount(1, 'solicitacoes')
            ->assertJsonPath('solicitacoes.0.solicitante_id', $this->ana->id)
            ->assertExactJsonStructure(['solicitacoes' => [[
                'id', 'solicitante_id', 'destinatario_id', 'status', 'created_at', 'updated_at',
                'solicitante' => ['id', 'name', 'identificador_publico'],
            ]]])
            ->assertJsonPath('solicitacoes.0.solicitante.name', 'Ana');
    }

    public function test_lista_amizades_aceitas_para_os_dois_lados(): void
    {
        $carla = User::factory()->create(['name' => 'Carla', 'identificador_publico' => 'carla']);
        $this->solicitar($this->ana, $this->bruno)->update(['status' => 'aceita']);
        $this->solicitar($carla, $this->ana);

        foreach ([$this->ana, $this->bruno] as $usuario) {
            $this->como($usuario)->getJson('/api/amizades')
                ->assertOk()
                ->assertJsonCount(1, 'amizades')
                ->assertJsonPath('amizades.0.solicitante.name', 'Ana')
                ->assertJsonPath('amizades.0.destinatario.name', 'Bruno');
        }

        $this->como($carla)->getJson('/api/amizades')->assertOk()->assertJsonCount(0, 'amizades');
    }

    public function test_dados_do_usuario_nas_amizades_nao_vazam_email_nem_senha(): void
    {
        $this->solicitar($this->ana, $this->bruno)->update(['status' => 'aceita']);

        $json = $this->como($this->ana)->getJson('/api/amizades')->assertOk()->json('amizades.0');

        foreach (['solicitante', 'destinatario'] as $lado) {
            $this->assertSame(['id', 'name', 'identificador_publico'], array_keys($json[$lado]));
        }
    }

    public function test_rotas_de_amizade_exigem_autenticacao(): void
    {
        $this->postJson('/api/amizades', ['destinatario_id' => 1])->assertUnauthorized();
        $this->postJson('/api/amizades/1/aceitar')->assertUnauthorized();
        $this->getJson('/api/amizades/solicitacoes')->assertUnauthorized();
        $this->getJson('/api/amizades')->assertUnauthorized();
    }
}

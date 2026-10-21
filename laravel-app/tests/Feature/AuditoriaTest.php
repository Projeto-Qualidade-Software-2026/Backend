<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use OwenIt\Auditing\Models\Audit;
use Tests\TestCase;

// Auditoria da aplicação (owen-it/laravel-auditing): quem mudou o quê, quando e de onde.
class AuditoriaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Os testes rodam em console, e o pacote não audita console por padrão.
        config(['audit.console' => true]);
    }

    public function test_atualizar_perfil_gera_auditoria_com_valores_antigos_novos_e_autor(): void
    {
        $usuario = User::factory()->create([
            'name' => 'Ana Souza',
            'identificador_publico' => 'anasouza',
        ]);
        Sanctum::actingAs($usuario);

        $this->putJson('/api/perfil', ['nome' => 'Ana S.'])->assertOk();

        $auditoria = Audit::where('auditable_type', User::class)
            ->where('auditable_id', $usuario->id)
            ->where('event', 'updated')
            ->latest('id')
            ->first();

        $this->assertNotNull($auditoria, 'A alteração do perfil deveria gerar um registro em audits.');
        $this->assertSame(['name' => 'Ana Souza'], $auditoria->old_values);
        $this->assertSame(['name' => 'Ana S.'], $auditoria->new_values);
        $this->assertSame($usuario->id, (int) $auditoria->user_id);
        $this->assertNotEmpty($auditoria->ip_address);
    }

    public function test_senha_e_token_nunca_vao_para_a_auditoria(): void
    {
        $usuario = User::factory()->create();

        $auditoria = Audit::where('auditable_type', User::class)
            ->where('auditable_id', $usuario->id)
            ->where('event', 'created')
            ->first();

        $this->assertNotNull($auditoria);
        $this->assertArrayNotHasKey('password', $auditoria->new_values);
        $this->assertArrayNotHasKey('remember_token', $auditoria->new_values);
    }
}

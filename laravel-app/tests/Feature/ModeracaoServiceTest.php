<?php

namespace Tests\Feature;

use App\Services\ModeracaoService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

// ModeracaoService: a chamada à IA (detect-ofense-model) é simulada com Http::fake.
// Regra principal: só bloqueia quando a IA responde "blocked". IA fora do ar libera o texto.
class ModeracaoServiceTest extends TestCase
{
    private const URL = 'http://detect:8000/v1/analyze';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.detect.url' => 'http://detect:8000/', 'services.detect.key' => 'chave-de-teste', 'services.detect.timeout' => 2]);
        Http::preventStrayRequests();
    }

    private function respostaDaIa(string $status, int $http = 200): void
    {
        Http::fake([self::URL => Http::response([
            'status' => $status,
            'label' => $status === 'blocked' ? 'OFENSIVO' : 'NAO_OFENSIVO',
            'reasons' => $status === 'blocked' ? [['rule' => 'ofensivo>=0.80']] : [],
        ], $http)]);
    }

    public function test_aprova_quando_a_ia_responde_approved(): void
    {
        $this->respostaDaIa('approved');

        $this->assertTrue((new ModeracaoService)->aprovar('Bom dia, turma!'));
    }

    public function test_recusa_quando_a_ia_responde_blocked_e_nao_loga_o_texto(): void
    {
        $this->respostaDaIa('blocked');
        Log::spy();

        $this->assertFalse((new ModeracaoService)->aprovar('texto ofensivo secreto', 'comentario'));

        Log::shouldHaveReceived('info')->once()->withArgs(
            fn (string $mensagem, array $contexto) => $contexto === ['origem' => 'comentario', 'rotulo' => 'OFENSIVO', 'regras' => ['ofensivo>=0.80']]
        );
    }

    public function test_libera_quando_a_moderacao_esta_desligada_e_nem_chama_a_ia(): void
    {
        config(['services.detect.url' => null]);
        Http::fake();

        $this->assertTrue((new ModeracaoService)->aprovar('texto'));
        Http::assertNothingSent();
    }

    public function test_libera_quando_a_ia_responde_erro(): void
    {
        $this->respostaDaIa('blocked', 500);
        Log::spy();

        $this->assertTrue((new ModeracaoService)->aprovar('texto'));
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_libera_quando_a_conexao_cai(): void
    {
        Http::fake([self::URL => fn () => throw new ConnectionException('timeout')]);
        Log::spy();

        $this->assertTrue((new ModeracaoService)->aprovar('texto'));
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_envia_a_chave_e_o_texto_para_a_ia(): void
    {
        $this->respostaDaIa('approved');

        (new ModeracaoService)->aprovar('Prova de cálculo amanhã', 'publicacao');

        Http::assertSent(fn (Request $requisicao) => $requisicao->url() === self::URL
            && $requisicao->hasHeader('X-API-Key', 'chave-de-teste')
            && $requisicao['text'] === 'Prova de cálculo amanhã'
            && $requisicao['id'] === 'publicacao');
    }
}

<?php

namespace Tests\Feature;

use App\Services\ModeracaoService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// ModeracaoService: a chamada à Anthropic é simulada com Http::fake (nada sai da máquina).
// Regra principal: na dúvida, bloqueia. Só "APROVADO" libera a publicação.
class ModeracaoServiceTest extends TestCase
{
    private const URL = 'https://api.anthropic.com/v1/messages';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.anthropic.key' => 'chave-de-teste']);
        Http::preventStrayRequests();
    }

    private function respostaDaIa(string $texto, int $status = 200): void
    {
        Http::fake([self::URL => Http::response(['content' => [['type' => 'text', 'text' => $texto]]], $status)]);
    }

    public function test_aprova_quando_a_ia_responde_aprovado(): void
    {
        $this->respostaDaIa('APROVADO');

        $this->assertTrue((new ModeracaoService)->aprovar('Bom dia, turma!'));
    }

    public function test_aceita_variacoes_de_caixa_e_espacos(): void
    {
        $this->respostaDaIa("  aprovado \n");

        $this->assertTrue((new ModeracaoService)->aprovar('Bom dia'));
    }

    public function test_recusa_quando_a_ia_responde_recusado(): void
    {
        $this->respostaDaIa('RECUSADO');

        $this->assertFalse((new ModeracaoService)->aprovar('texto ofensivo'));
    }

    public function test_recusa_resposta_ambigua(): void
    {
        $this->respostaDaIa('Acho que está APROVADO, mas não tenho certeza');

        $this->assertFalse((new ModeracaoService)->aprovar('texto'));
    }

    public function test_bloqueia_sem_chave_configurada_e_nem_chama_a_api(): void
    {
        config(['services.anthropic.key' => null]);
        Http::fake();

        $this->assertFalse((new ModeracaoService)->aprovar('texto'));
        Http::assertNothingSent();
    }

    public function test_bloqueia_quando_a_api_falha(): void
    {
        $this->respostaDaIa('APROVADO', 500);

        $this->assertFalse((new ModeracaoService)->aprovar('texto'));
    }

    public function test_bloqueia_quando_a_conexao_cai(): void
    {
        Http::fake([self::URL => fn () => throw new ConnectionException('timeout')]);

        $this->assertFalse((new ModeracaoService)->aprovar('texto'));
    }

    public function test_envia_a_chave_e_o_texto_para_a_anthropic(): void
    {
        $this->respostaDaIa('APROVADO');

        (new ModeracaoService)->aprovar('Prova de cálculo amanhã');

        Http::assertSent(fn (Request $requisicao) => $requisicao->url() === self::URL
            && $requisicao->hasHeader('x-api-key', 'chave-de-teste')
            && $requisicao->hasHeader('anthropic-version')
            && str_contains($requisicao['messages'][0]['content'], 'Prova de cálculo amanhã'));
    }
}

<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

// Moderação de texto pela IA própria do projeto (detect-ofense-model, API FastAPI na rede interna).
// Política (decisão do produto): a IA só bloqueia quando responde "blocked". Se ela estiver
// desligada, fora do ar ou lenta, o texto é liberado e o problema vai para o log.
class ModeracaoService
{
    // Retorna true quando o texto pode ser publicado.
    public function aprovar(string $conteudo, string $origem = 'texto'): bool
    {
        $url = config('services.detect.url');

        // Sem URL configurada (ex.: ambiente local sem a IA) a moderação fica desligada.
        if (! $url) {
            return true;
        }

        try {
            $resposta = Http::withHeaders(['X-API-Key' => (string) config('services.detect.key')])
                ->acceptJson()
                ->timeout((int) config('services.detect.timeout'))
                ->post(rtrim($url, '/').'/v1/analyze', ['text' => $conteudo, 'id' => $origem]);

            if (! $resposta->successful()) {
                Log::warning('Moderação indisponível, texto liberado.', ['origem' => $origem, 'status' => $resposta->status()]);

                return true;
            }

            if ($resposta->json('status') !== 'blocked') {
                return true;
            }

            // Registra só metadados: o texto do usuário nunca vai para o log.
            Log::info('Texto bloqueado pela moderação.', [
                'origem' => $origem,
                'rotulo' => $resposta->json('label'),
                'regras' => array_column($resposta->json('reasons', []), 'rule'),
            ]);

            return false;
        } catch (\Throwable $erro) {
            Log::warning('Moderação indisponível, texto liberado.', ['origem' => $origem, 'erro' => $erro::class]);

            return true;
        }
    }
}

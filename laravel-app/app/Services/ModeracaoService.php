<?php
    namespace App\Services;

    use Illuminate\Support\Facades\Http;

    class ModeracaoService
    {
        // Verifica se o texto da publicação pode ser publicado
        public function aprovar(string $conteudo): bool
        {
            // Obtém a chave da API configurada no ambiente
            $chave = config('services.anthropic.key');

            // Bloqueia a publicação se a chave não estiver configurada
            if (!$chave) {
                return false;
            }

            try {
                // Envia o texto para análise da Anthropic
                $resposta = Http::withHeaders([
                    'x-api-key' => $chave,
                    'anthropic-version' => '2023-06-01',
                    'content-type' => 'application/json',
                ])->timeout(15)->post('https://api.anthropic.com/v1/messages', [
                    'model' => 'claude-3-5-haiku-latest',
                    'max_tokens' => 30,
                    'messages' => [
                        [
                            'role' => 'user',
                            'content' =>
                                "Analise o texto para uma rede social. Responda apenas APROVADO ou RECUSADO. Recuse conteúdo que contenha ameaças, assédio direcionado ou violência explícita.\n\nTexto: "
                                . $conteudo,
                        ],
                    ],
                ]);

                // Não permite publicar quando a API falhar
                if (!$resposta->successful()) {
                    return false;
                }

                // Obtém a resposta da moderação
                $resultado = strtoupper(trim(
                    $resposta->json('content.0.text', '')
                ));

                // Somente textos aprovados podem ser publicados
                return $resultado === 'APROVADO';
            } catch (\Throwable $erro) {
                // Bloqueia a publicação se houver falha na comunicação
                return false;
            }
        }
    }
?>
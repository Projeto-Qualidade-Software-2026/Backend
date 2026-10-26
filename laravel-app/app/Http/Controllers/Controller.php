<?php
namespace App\Http\Controllers;

    use Illuminate\Http\JsonResponse;
    use OpenApi\Attributes as OA;

    #[OA\Info(
        version: '1.0.0',
        title: 'TPost API',
        description: 'Documentação da API da rede social TPost.'
    )]

    #[OA\Server(
        url: 'http://localhost:8000/api',
        description: 'Servidor local do TPost'
    )]

    // Define a autenticação por token Bearer na documentação.
    #[OA\SecurityScheme(
        securityScheme: 'tokenAutenticacao',
        type: 'http',
        scheme: 'bearer',
        bearerFormat: 'Token Sanctum'
    )]

    abstract class Controller
    {
        // Resposta padrão quando a moderação bloqueia o texto (publicação ou comentário).
        protected function bloqueadoPelaModeracao(string $origem, string $mensagem): JsonResponse
        {
            return response()->json([
                'mensagem' => $mensagem,
                'bloqueado' => true,
                'origem' => $origem,
            ], 403);
        }
    }
?>
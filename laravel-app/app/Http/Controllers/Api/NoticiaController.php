<?php
namespace App\Http\Controllers\Api;

    use App\Http\Controllers\Controller;
    use App\Models\Noticia;
    use Illuminate\Http\JsonResponse;
    use OpenApi\Attributes as OA;

    class NoticiaController extends Controller
    {
        // Documenta a listagem das notícias da universidade
        #[OA\Get(
            path: '/noticias',
            summary: 'Listar as notícias da Toledo',
            description: 'Mais recentes primeiro, 10 por página.',
            tags: ['Notícias'],
            security: [['tokenAutenticacao' => []]],
            responses: [
                new OA\Response(
                    response: 200,
                    description: 'Notícias listadas com sucesso'
                ),
                new OA\Response(
                    response: 401,
                    description: 'Usuário não autenticado'
                )
            ]
        )]

        public function listar(): JsonResponse
        {
            $noticias = Noticia::orderByDesc('publicado_em')
                ->orderByDesc('id')
                ->paginate(10);

            return response()->json($noticias);
        }
    }
?>

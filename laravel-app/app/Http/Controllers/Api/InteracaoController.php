<?php
namespace App\Http\Controllers\Api;

    use App\Http\Controllers\Controller;
    use App\Models\Comentario;
    use App\Models\Curtida;
    use App\Models\Publicacao;
    use App\Models\Repostagem;
    use Illuminate\Http\JsonResponse;
    use Illuminate\Http\Request;
    use OpenApi\Attributes as OA;

    class InteracaoController extends Controller
    {

        #[OA\Post(
            path: '/publicacoes/{id}/curtir',
            summary: 'Curtir ou remover curtida de uma publicação',
            tags: ['Interações'],
            security: [['tokenAutenticacao' => []]],
            parameters: [
                new OA\Parameter(
                    name: 'id',
                    in: 'path',
                    required: true,
                    schema: new OA\Schema(type: 'integer'),
                    example: 1
                )
            ],
            responses: [
                new OA\Response(
                    response: 200,
                    description: 'Curtida processada com sucesso'
                ),
                new OA\Response(
                    response: 401,
                    description: 'Usuário não autenticado'
                ),
                new OA\Response(
                    response: 404,
                    description: 'Publicação não encontrada'
                )
            ]
        )]

        // Curte uma publicação ou remove a curtida existente
        public function curtir(Request $request, int $id): JsonResponse
        {
            $publicacao = Publicacao::findOrFail($id);
            $usuarioId = $request->user()->id;

            $curtida = Curtida::where('usuario_id', $usuarioId)
                ->where('publicacao_id', $publicacao->id)
                ->first();

            if ($curtida) {
                $curtida->delete();

                return response()->json([
                    'mensagem' => 'Curtida removida.',
                    'curtida' => false,
                ]);
            }

            Curtida::create([
                'usuario_id' => $usuarioId,
                'publicacao_id' => $publicacao->id,
            ]);

            return response()->json([
                'mensagem' => 'Publicação curtida.',
                'curtida' => true,
            ], 201);
        }

        #[OA\Post(
            path: '/publicacoes/{id}/comentarios',
            summary: 'Comentar em uma publicação',
            tags: ['Comentários'],
            security: [['tokenAutenticacao' => []]],
            parameters: [
                new OA\Parameter(
                    name: 'id',
                    in: 'path',
                    required: true,
                    schema: new OA\Schema(type: 'integer'),
                    example: 1
                )
            ],
            requestBody: new OA\RequestBody(
                required: true,
                content: new OA\JsonContent(
                    required: ['conteudo'],
                    properties: [
                        new OA\Property(
                            property: 'conteudo',
                            type: 'string',
                            maxLength: 280,
                            example: 'Muito boa essa publicação!'
                        )
                    ]
                )
            ),
            responses: [
                new OA\Response(
                    response: 201,
                    description: 'Comentário criado com sucesso'
                ),
                new OA\Response(
                    response: 401,
                    description: 'Usuário não autenticado'
                ),
                new OA\Response(
                    response: 422,
                    description: 'Dados inválidos'
                )
            ]
        )]

        // Adiciona um comentário a uma publicação
        public function comentar(Request $request, int $id): JsonResponse
        {
            $dados = $request->validate([
                'conteudo' => 'required|string|max:280',
            ]);

            $publicacao = Publicacao::findOrFail($id);

            $comentario = Comentario::create([
                'usuario_id' => $request->user()->id,
                'publicacao_id' => $publicacao->id,
                'conteudo' => $dados['conteudo'],
            ]);

            $comentario->load('usuario:id,name,identificador_publico');

            return response()->json([
                'mensagem' => 'Comentário criado com sucesso.',
                'comentario' => $comentario,
            ], 201);
        }

        #[OA\Post(
            path: '/publicacoes/{id}/repostar',
            summary: 'Repostar ou remover repostagem',
            tags: ['Interações'],
            security: [['tokenAutenticacao' => []]],
            parameters: [
                new OA\Parameter(
                    name: 'id',
                    in: 'path',
                    required: true,
                    schema: new OA\Schema(type: 'integer'),
                    example: 1
                )
            ],
            responses: [
                new OA\Response(
                    response: 200,
                    description: 'Repostagem processada com sucesso'
                ),
                new OA\Response(
                    response: 401,
                    description: 'Usuário não autenticado'
                ),
                new OA\Response(
                    response: 404,
                    description: 'Publicação não encontrada'
                )
            ]
        )]

        // Reposta uma publicação
        public function repostar(Request $request, int $id): JsonResponse
        {
            $publicacao = Publicacao::findOrFail($id);
            $usuarioId = $request->user()->id;

            $repostagem = Repostagem::where('usuario_id', $usuarioId)
                ->where('publicacao_id', $publicacao->id)
                ->first();

            if ($repostagem) {
                $repostagem->delete();

                return response()->json([
                    'mensagem' => 'Repostagem removida.',
                    'repostado' => false,
                ]);
            }

            Repostagem::create([
                'usuario_id' => $usuarioId,
                'publicacao_id' => $publicacao->id,
            ]);

            return response()->json([
                'mensagem' => 'Publicação repostada com sucesso.',
                'repostado' => true,
            ], 201);
        }
    }
?>
<?php
namespace App\Http\Controllers\Api;

    use App\Http\Controllers\Controller;
    use App\Models\Comentario;
    use App\Models\Curtida;
    use App\Models\Notificacao;
    use App\Models\Publicacao;
    use App\Models\Repostagem;
    use App\Services\ModeracaoService;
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

            // Avisa o autor da publicação (quem curte o próprio post não é avisado).
            Notificacao::registrar($publicacao->usuario_id, $usuarioId, 'curtida', $publicacao->id);

            return response()->json([
                'mensagem' => 'Publicação curtida.',
                'curtida' => true,
            ], 201);
        }

        #[OA\Put(
            path: '/publicacoes/{id}/curtida',
            summary: 'Curtir uma publicação (idempotente)',
            description: 'Curtir de novo não desfaz: clique duplo ou reenvio não mudam a contagem. Devolve o total de curtidas.',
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
                    description: 'Publicação curtida'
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

        // Marca a curtida (se ainda não existir) e devolve o estado atual.
        public function marcarCurtida(Request $request, int $id): JsonResponse
        {
            $publicacao = Publicacao::findOrFail($id);
            $usuarioId = $request->user()->id;

            $curtida = Curtida::firstOrCreate([
                'usuario_id' => $usuarioId,
                'publicacao_id' => $publicacao->id,
            ]);

            // Só a primeira curtida avisa o autor.
            if ($curtida->wasRecentlyCreated) {
                Notificacao::registrar($publicacao->usuario_id, $usuarioId, 'curtida', $publicacao->id);
            }

            return response()->json([
                'mensagem' => 'Publicação curtida.',
                'curtidas' => $publicacao->curtidas()->count(),
                'curtido_por_mim' => true,
            ], 200);
        }

        #[OA\Delete(
            path: '/publicacoes/{id}/curtida',
            summary: 'Remover a curtida de uma publicação (idempotente)',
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
                    description: 'Curtida removida'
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

        // Remove a curtida (se existir) e devolve o estado atual.
        public function desmarcarCurtida(Request $request, int $id): JsonResponse
        {
            $publicacao = Publicacao::findOrFail($id);

            Curtida::where('usuario_id', $request->user()->id)
                ->where('publicacao_id', $publicacao->id)
                ->delete();

            return response()->json([
                'mensagem' => 'Curtida removida.',
                'curtidas' => $publicacao->curtidas()->count(),
                'curtido_por_mim' => false,
            ], 200);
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
                    response: 403,
                    description: 'Texto bloqueado pela moderação (resposta com "bloqueado": true)'
                ),
                new OA\Response(
                    response: 422,
                    description: 'Dados inválidos'
                )
            ]
        )]

        // Adiciona um comentário a uma publicação
        public function comentar(Request $request, int $id, ModeracaoService $moderacao): JsonResponse
        {
            $dados = $request->validate([
                'conteudo' => 'required|string|max:280',
            ]);

            $publicacao = Publicacao::findOrFail($id);

            if (! $moderacao->aprovar($dados['conteudo'], 'comentario')) {
                return $this->bloqueadoPelaModeracao('comentario', 'Seu comentário não foi enviado porque viola as regras da comunidade.');
            }

            $comentario = Comentario::create([
                'usuario_id' => $request->user()->id,
                'publicacao_id' => $publicacao->id,
                'conteudo' => $dados['conteudo'],
            ]);

            Notificacao::registrar($publicacao->usuario_id, $request->user()->id, 'comentario', $publicacao->id);

            $comentario->load(FeedController::AUTOR);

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
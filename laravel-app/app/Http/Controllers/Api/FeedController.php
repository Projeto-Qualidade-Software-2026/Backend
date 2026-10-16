<?php
namespace App\Http\Controllers\Api;
    use App\Http\Controllers\Controller;
    use App\Models\Amizade;
    use App\Models\Publicacao;
    use Illuminate\Http\JsonResponse;
    use Illuminate\Http\Request;
    use OpenApi\Attributes as OA;

    class FeedController extends Controller
    {   
        //documentação do swager
        #[OA\Get(
            path: '/feed',
            summary: 'Listar publicações do feed',
            tags: ['Publicações'],
            security: [['tokenAutenticacao' => []]],
            responses: [
                new OA\Response(
                    response: 200,
                    description: 'Feed listado com sucesso'
                ),
                new OA\Response(
                    response: 401,
                    description: 'Usuário não autenticado'
                )
            ]
        )]

        public function index(Request $request): JsonResponse
        {
            // Obtém o ID do usuário autenticado.
            $usuarioId = $request->user()->id;

            // Busca as amizades aceitas das quais o usuário participa.
            $amizades = Amizade::where('status', 'aceita')
                ->where(function ($query) use ($usuarioId) {
                    $query->where('solicitante_id', $usuarioId)
                        ->orWhere('destinatario_id', $usuarioId);
                })
                ->get();

            // Identifica os IDs dos amigos.
            $amigosIds = $amizades->map(function ($amizade) use ($usuarioId) {
                return $amizade->solicitante_id == $usuarioId
                    ? $amizade->destinatario_id
                    : $amizade->solicitante_id;
            });

            // Converte os IDs para uma coleção comum de números inteiros,
            // adiciona o próprio usuário e remove os IDs duplicados.
            $idsPermitidos = collect($amigosIds->all())
            ->push($usuarioId)
            ->unique()
            ->values()
            ->all();

            // Lista as publicações mais recentes, com contagens das interações.
            $publicacoes = Publicacao::with('usuario:id,name,identificador_publico')
                ->withCount(['curtidas', 'comentarios', 'repostagens'])
                ->whereIn('usuario_id', $idsPermitidos)
                ->orderByDesc('created_at')
                ->paginate(20);

            return response()->json($publicacoes);
        }

        #[OA\Post(
            path: '/publicacoes',
            summary: 'Criar publicação',
            tags: ['Publicações'],
            security: [['tokenAutenticacao' => []]],
            requestBody: new OA\RequestBody(
                required: true,
                content: [
                    new OA\MediaType(
                        mediaType: 'multipart/form-data',
                        schema: new OA\Schema(
                            required: ['conteudo'],
                            properties: [
                                new OA\Property(
                                    property: 'conteudo',
                                    type: 'string',
                                    maxLength: 280,
                                    example: 'Minha primeira publicação no TPost!'
                                ),
                                new OA\Property(
                                    property: 'imagem',
                                    type: 'string',
                                    format: 'binary'
                                )
                            ]
                        )
                    )
                ]
            ),
            responses: [
                new OA\Response(
                    response: 201,
                    description: 'Publicação criada com sucesso'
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
        // Cria uma publicação com texto e imagem opcional.
        public function criar(Request $request): JsonResponse
        {
            $dados = $request->validate([
                'conteudo' => 'required|string|max:280',
                'imagem' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            ]);

            $caminhoImagem = null;

            // Salva a imagem no armazenamento público, se ela for enviada.
            if ($request->hasFile('imagem')) {
                $caminhoImagem = $request->file('imagem')
                    ->store('publicacoes', 'public');
            }

            // Salva a publicação sem chamar a API externa de moderação.
            $publicacao = Publicacao::create([
                'usuario_id' => $request->user()->id,
                'conteudo' => $dados['conteudo'],
                'imagem' => $caminhoImagem,
            ]);

            $publicacao->load('usuario:id,name,identificador_publico');
            $publicacao->loadCount(['curtidas', 'comentarios', 'repostagens']);

            return response()->json([
                'mensagem' => 'Publicação criada com sucesso.',
                'publicacao' => $publicacao,
            ], 201);
        }

       
        #[OA\Get(
            path: '/publicacoes/{id}/comentarios',
            summary: 'Listar comentários de uma publicação',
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
            responses: [
                new OA\Response(
                    response: 200,
                    description: 'Comentários listados com sucesso'
                ),
                new OA\Response(
                    response: 401,
                    description: 'Não autenticado'
                ),
                new OA\Response(
                    response: 404,
                    description: 'Publicação não encontrada'
                )
            ]
        )]

        // Lista os comentários de uma publicação em ordem cronológica.
        public function comentarios(int $id): JsonResponse
        {
            $publicacao = Publicacao::findOrFail($id);

            $comentarios = $publicacao->comentarios()
                ->with('usuario:id,name,identificador_publico')
                ->orderBy('created_at')
                ->get();

            return response()->json(['comentarios' => $comentarios]);
        }
    }
?>
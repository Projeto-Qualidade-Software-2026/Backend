<?php
namespace App\Http\Controllers\Api;
    use App\Http\Controllers\Controller;
    use App\Models\Amizade;
    use App\Models\Publicacao;
    use App\Services\ModeracaoService;
    use Illuminate\Http\JsonResponse;
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\Storage;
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

            // IDs dos amigos aceitos, mais o próprio usuário, sem duplicados.
            $idsPermitidos = collect(Amizade::idsDosAmigos($usuarioId))
            ->push($usuarioId)
            ->unique()
            ->values()
            ->all();

            // Lista as publicações mais recentes, com contagens das interações.
            $publicacoes = $this->comDetalhes(Publicacao::query(), $usuarioId)
                ->whereIn('usuario_id', $idsPermitidos)
                ->orderByDesc('created_at')
                ->paginate(20);

            return response()->json($publicacoes);
        }

        // Autor (com curso e foto), contagens das interações e se o usuário já curtiu.
        public static function comDetalhes($consulta, int $usuarioId)
        {
            return $consulta->with(self::AUTOR)
                ->withCount(['curtidas', 'comentarios', 'repostagens'])
                ->withExists(['curtidas as curtido_por_mim' => function ($query) use ($usuarioId) {
                    $query->where('usuario_id', $usuarioId);
                }]);
        }

        // Campos do autor enviados junto com publicações e comentários.
        public const AUTOR = 'usuario:id,name,identificador_publico,curso,avatar';

        #[OA\Get(
            path: '/publicacoes/{id}',
            summary: 'Abrir uma publicação',
            tags: ['Publicações'],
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
                    description: 'Publicação encontrada'
                ),
                new OA\Response(
                    response: 401,
                    description: 'Usuário não autenticado'
                ),
                new OA\Response(
                    response: 403,
                    description: 'Publicação de quem não é amigo'
                ),
                new OA\Response(
                    response: 404,
                    description: 'Publicação não encontrada'
                )
            ]
        )]

        // Abre uma publicação, com a mesma regra do feed: do próprio usuário ou de amigos.
        public function mostrar(Request $request, int $id): JsonResponse
        {
            $usuarioId = $request->user()->id;
            $publicacao = $this->comDetalhes(Publicacao::query(), $usuarioId)->findOrFail($id);

            if (!Amizade::podeVer($usuarioId, $publicacao->usuario_id)) {
                return response()->json([
                    'mensagem' => 'Apenas o autor e os amigos dele podem ver esta publicação.',
                ], 403);
            }

            return response()->json(['publicacao' => $publicacao]);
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
                                    format: 'binary',
                                    description: 'JPG, PNG ou WEBP de até 5 MB. Não pode ser enviada junto com vídeo.'
                                ),
                                new OA\Property(
                                    property: 'video',
                                    type: 'string',
                                    format: 'binary',
                                    description: 'MP4, WEBM ou MOV de até 50 MB. Não pode ser enviado junto com imagem.'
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
                    response: 403,
                    description: 'Texto bloqueado pela moderação (resposta com "bloqueado": true)'
                ),
                new OA\Response(
                    response: 422,
                    description: 'Dados inválidos'
                )
            ]
        )]
        // Cria uma publicação com texto e, opcionalmente, uma imagem ou um vídeo.
        public function criar(Request $request, ModeracaoService $moderacao): JsonResponse
        {
            $dados = $request->validate(
                [
                    'conteudo' => 'required|string|max:280',
                    'imagem' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120|prohibits:video',
                    'video' => 'nullable|file|mimetypes:video/mp4,video/webm,video/quicktime|max:51200',
                ],
                [
                    'imagem.prohibits' => 'Envie uma imagem ou um vídeo, não os dois.',
                    'video.mimetypes' => 'O vídeo deve ser MP4, WEBM ou MOV.',
                    'video.max' => 'O vídeo não pode ultrapassar 50 MB.',
                ]
            );

            // Antes de gravar qualquer coisa (inclusive a mídia): texto bloqueado não é publicado.
            if (! $moderacao->aprovar($dados['conteudo'], 'publicacao')) {
                return $this->bloqueadoPelaModeracao('publicacao', 'Sua publicação não foi enviada porque viola as regras da comunidade.');
            }

            $caminhoImagem = null;
            $caminhoVideo = null;

            // Salva a mídia no armazenamento público, se ela for enviada.
            if ($request->hasFile('imagem')) {
                $caminhoImagem = $request->file('imagem')
                    ->store('publicacoes', 'public');
            }

            if ($request->hasFile('video')) {
                $caminhoVideo = $request->file('video')
                    ->store('publicacoes/videos', 'public');
            }

            // Salva a publicação já aprovada pela moderação.
            $publicacao = Publicacao::create([
                'usuario_id' => $request->user()->id,
                'conteudo' => $dados['conteudo'],
                'imagem' => $caminhoImagem,
                'video' => $caminhoVideo,
            ]);

            $publicacao->load(self::AUTOR);
            $publicacao->loadCount(['curtidas', 'comentarios', 'repostagens']);

            // Publicação recém-criada ainda não tem curtidas.
            $publicacao->setAttribute('curtido_por_mim', false);

            return response()->json([
                'mensagem' => 'Publicação criada com sucesso.',
                'publicacao' => $publicacao,
            ], 201);
        }

        #[OA\Delete(
            path: '/publicacoes/{id}',
            summary: 'Apagar uma publicação',
            description: 'Só o autor apaga. Curtidas, comentários, repostagens e notificações da publicação vão junto, e a imagem ou o vídeo é removido do armazenamento.',
            tags: ['Publicações'],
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
                    description: 'Publicação apagada'
                ),
                new OA\Response(
                    response: 401,
                    description: 'Usuário não autenticado'
                ),
                new OA\Response(
                    response: 403,
                    description: 'Publicação de outro usuário'
                ),
                new OA\Response(
                    response: 404,
                    description: 'Publicação não encontrada'
                )
            ]
        )]

        // Apaga a publicação do próprio usuário e os arquivos dela.
        public function apagar(Request $request, int $id): JsonResponse
        {
            $publicacao = Publicacao::findOrFail($id);

            if ($publicacao->usuario_id !== $request->user()->id) {
                return response()->json([
                    'mensagem' => 'Você só pode apagar as suas publicações.',
                ], 403);
            }

            $arquivos = array_filter([$publicacao->imagem, $publicacao->video]);

            // Curtidas, comentários, repostagens e notificações saem em cascata (chaves estrangeiras).
            $publicacao->delete();

            if ($arquivos) {
                Storage::disk('public')->delete($arquivos);
            }

            return response()->json([
                'mensagem' => 'Publicação apagada.',
            ], 200);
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
                ->with(self::AUTOR)
                ->orderBy('created_at')
                ->get();

            return response()->json(['comentarios' => $comentarios]);
        }
    }
?>
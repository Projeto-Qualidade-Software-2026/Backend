<?php
namespace App\Http\Controllers\Api;

    use App\Http\Controllers\Controller;
    use App\Models\Amizade;
    use App\Models\Mensagem;
    use App\Models\User;
    use Illuminate\Http\JsonResponse;
    use Illuminate\Http\Request;
    use OpenApi\Attributes as OA;

    class ConversaController extends Controller
    {
        // Campos do outro participante enviados nas conversas.
        private const PARTICIPANTE = ['id', 'name', 'identificador_publico', 'curso', 'avatar'];

        // Documenta a lista de conversas do usuário autenticado
        #[OA\Get(
            path: '/conversas',
            summary: 'Listar minhas conversas',
            description: 'Uma conversa por pessoa, com a última mensagem e quantas não foram lidas. A mais recente vem primeiro.',
            tags: ['Mensagens'],
            security: [['tokenAutenticacao' => []]],
            responses: [
                new OA\Response(
                    response: 200,
                    description: 'Conversas listadas com sucesso'
                ),
                new OA\Response(
                    response: 401,
                    description: 'Usuário não autenticado'
                )
            ]
        )]

        public function listar(Request $request): JsonResponse
        {
            $usuarioId = $request->user()->id;

            // Mensagens enviadas ou recebidas, da mais recente para a mais antiga.
            $mensagens = Mensagem::where('remetente_id', $usuarioId)
                ->orWhere('destinatario_id', $usuarioId)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get();

            // Agrupa pela outra pessoa da conversa.
            $porParticipante = $mensagens->groupBy(function ($mensagem) use ($usuarioId) {
                return $mensagem->remetente_id === $usuarioId
                    ? $mensagem->destinatario_id
                    : $mensagem->remetente_id;
            });

            $participantes = User::whereIn('id', $porParticipante->keys())
                ->get(self::PARTICIPANTE)
                ->keyBy('id');

            $conversas = $porParticipante->map(function ($doParticipante, $participanteId) use ($usuarioId, $participantes) {
                return [
                    'participante' => $participantes[$participanteId],
                    'ultima_mensagem' => $doParticipante->first(),
                    'nao_lidas' => $doParticipante
                        ->where('destinatario_id', $usuarioId)
                        ->whereNull('lida_em')
                        ->count(),
                ];
            })->values();

            return response()->json([
                'conversas' => $conversas,
            ], 200);
        }

        #[OA\Get(
            path: '/conversas/{id}',
            summary: 'Abrir a conversa com um usuário',
            description: 'O {id} é o do outro usuário. 30 mensagens por página, das mais recentes para as mais antigas (o app inverte para mostrar). Abrir a conversa marca como lidas as mensagens recebidas.',
            tags: ['Mensagens'],
            security: [['tokenAutenticacao' => []]],
            parameters: [
                new OA\Parameter(
                    name: 'id',
                    in: 'path',
                    required: true,
                    schema: new OA\Schema(type: 'integer'),
                    example: 2
                )
            ],
            responses: [
                new OA\Response(
                    response: 200,
                    description: 'Mensagens listadas com sucesso'
                ),
                new OA\Response(
                    response: 401,
                    description: 'Usuário não autenticado'
                ),
                new OA\Response(
                    response: 404,
                    description: 'Usuário não encontrado'
                )
            ]
        )]

        // Lista as mensagens paginadas, mais recentes primeiro, e marca as recebidas como lidas.
        public function mensagens(Request $request, int $id): JsonResponse
        {
            $usuarioId = $request->user()->id;
            $participante = User::find($id, self::PARTICIPANTE);

            if (!$participante) {
                return response()->json([
                    'mensagem' => 'Usuário não encontrado.',
                ], 404);
            }

            $mensagens = Mensagem::entre($usuarioId, $participante->id)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(30);

            Mensagem::where('remetente_id', $participante->id)
                ->where('destinatario_id', $usuarioId)
                ->whereNull('lida_em')
                ->update(['lida_em' => now()]);

            return response()->json([
                'participante' => $participante,
                'mensagens' => $mensagens,
            ], 200);
        }

        #[OA\Post(
            path: '/conversas/{id}/mensagens',
            summary: 'Enviar mensagem para um amigo',
            tags: ['Mensagens'],
            security: [['tokenAutenticacao' => []]],
            parameters: [
                new OA\Parameter(
                    name: 'id',
                    in: 'path',
                    required: true,
                    schema: new OA\Schema(type: 'integer'),
                    example: 2
                )
            ],
            requestBody: new OA\RequestBody(
                required: true,
                content: [
                    new OA\MediaType(
                        mediaType: 'multipart/form-data',
                        schema: new OA\Schema(
                            properties: [
                                new OA\Property(
                                    property: 'conteudo',
                                    type: 'string',
                                    maxLength: 1000,
                                    example: 'Vamos estudar às 14h?'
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
                    description: 'Mensagem enviada com sucesso'
                ),
                new OA\Response(
                    response: 401,
                    description: 'Usuário não autenticado'
                ),
                new OA\Response(
                    response: 403,
                    description: 'Só é possível conversar com amigos'
                ),
                new OA\Response(
                    response: 404,
                    description: 'Usuário não encontrado'
                ),
                new OA\Response(
                    response: 422,
                    description: 'Dados inválidos'
                )
            ]
        )]

        // Envia texto, imagem ou os dois, apenas para amigos aceitos.
        public function enviar(Request $request, int $id): JsonResponse
        {
            $dados = $request->validate(
                [
                    'conteudo' => 'nullable|string|max:1000|required_without:imagem',
                    'imagem' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
                ],
                [
                    'conteudo.required_without' => 'Escreva uma mensagem ou envie uma imagem.',
                    'conteudo.max' => 'A mensagem não pode ultrapassar 1000 caracteres.',
                    'imagem.image' => 'O arquivo precisa ser uma imagem.',
                ]
            );

            $usuarioId = $request->user()->id;
            $destinatario = User::find($id);

            if (!$destinatario) {
                return response()->json([
                    'mensagem' => 'Usuário não encontrado.',
                ], 404);
            }

            // Impede conversa consigo mesmo e com quem não é amigo.
            if ($destinatario->id === $usuarioId || !Amizade::podeVer($usuarioId, $destinatario->id)) {
                return response()->json([
                    'mensagem' => 'Você só pode enviar mensagens para seus amigos.',
                ], 403);
            }

            $caminhoImagem = null;

            if ($request->hasFile('imagem')) {
                $caminhoImagem = $request->file('imagem')
                    ->store('mensagens', 'public');
            }

            $mensagem = Mensagem::create([
                'remetente_id' => $usuarioId,
                'destinatario_id' => $destinatario->id,
                'conteudo' => $dados['conteudo'] ?? null,
                'imagem' => $caminhoImagem,
            ]);

            return response()->json([
                'mensagem' => 'Mensagem enviada.',
                'enviada' => $mensagem,
            ], 201);
        }
    }
?>

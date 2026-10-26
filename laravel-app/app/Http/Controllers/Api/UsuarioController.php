<?php
namespace App\Http\Controllers\Api;

    use App\Http\Controllers\Controller;
    use App\Models\Amizade;
    use App\Models\Publicacao;
    use App\Models\User;
    use Illuminate\Http\JsonResponse;
    use Illuminate\Http\Request;
    use OpenApi\Attributes as OA;

    class UsuarioController extends Controller
    {
        // Documenta a busca de usuários pelo @ (identificador público) ou pelo nome
        #[OA\Get(
            path: '/usuarios',
            summary: 'Buscar usuários pelo @ ou pelo nome',
            description: 'Aceita o termo com ou sem o @. Quem tem o @ exatamente igual vem primeiro, depois quem começa com o termo. 20 por página.',
            tags: ['Usuários'],
            security: [['tokenAutenticacao' => []]],
            parameters: [
                new OA\Parameter(
                    name: 'busca',
                    in: 'query',
                    required: true,
                    schema: new OA\Schema(type: 'string', minLength: 1, maxLength: 100),
                    example: '@pedro'
                )
            ],
            responses: [
                new OA\Response(
                    response: 200,
                    description: 'Usuários encontrados'
                ),
                new OA\Response(
                    response: 401,
                    description: 'Usuário não autenticado'
                ),
                new OA\Response(
                    response: 422,
                    description: 'Termo de busca inválido'
                )
            ]
        )]

        public function buscar(Request $request): JsonResponse
        {
            $dados = $request->validate(
                [
                    'busca' => 'required|string|max:100',
                ],
                [
                    'busca.required' => 'Informe o @ ou o nome para buscar.',
                    'busca.max' => 'A busca não pode ultrapassar 100 caracteres.',
                ]
            );

            // O @ é opcional: "@pedro" e "pedro" buscam a mesma coisa.
            $termo = mb_strtolower(ltrim(trim($dados['busca']), '@'));

            if ($termo === '') {
                return response()->json([
                    'message' => 'Informe o @ ou o nome para buscar.',
                    'errors' => ['busca' => ['Informe o @ ou o nome para buscar.']],
                ], 422);
            }

            // Escapa % e _ para o termo ser procurado literalmente no LIKE.
            $literal = addcslashes($termo, '\\%_');

            $usuarios = User::select(['id', 'name', 'identificador_publico', 'curso', 'avatar'])
                ->where(function ($query) use ($literal) {
                    $query->whereRaw("LOWER(identificador_publico) LIKE ? ESCAPE '\\'", ["%{$literal}%"])
                        ->orWhereRaw("LOWER(name) LIKE ? ESCAPE '\\'", ["%{$literal}%"]);
                })
                // @ igual primeiro, depois @ que começa com o termo, depois o resto.
                ->orderByRaw(
                    "CASE WHEN LOWER(identificador_publico) = ? THEN 0 WHEN LOWER(identificador_publico) LIKE ? ESCAPE '\\' THEN 1 ELSE 2 END",
                    [$termo, "{$literal}%"]
                )
                ->orderBy('identificador_publico')
                ->paginate(20);

            // Cada resultado já diz qual botão de amizade mostrar (mesmos valores do perfil).
            $this->comRelacao($usuarios->getCollection(), $request->user()->id);

            return response()->json($usuarios);
        }

        // Preenche amizade e amizade_id de uma lista de usuários com uma consulta só.
        private function comRelacao($usuarios, int $visitanteId): void
        {
            $amizades = Amizade::where('solicitante_id', $visitanteId)
                ->orWhere('destinatario_id', $visitanteId)
                ->get()
                ->keyBy(function ($amizade) use ($visitanteId) {
                    return $amizade->solicitante_id === $visitanteId
                        ? $amizade->destinatario_id
                        : $amizade->solicitante_id;
                });

            foreach ($usuarios as $usuario) {
                $amizade = $amizades->get($usuario->id);
                $usuario->setAttribute('amizade', $this->relacao($visitanteId, $usuario->id, $amizade));
                $usuario->setAttribute('amizade_id', $amizade?->id);
            }
        }

        #[OA\Get(
            path: '/usuarios/sugestoes',
            summary: 'Sugestões de pessoas para adicionar',
            description: 'Até 3 pessoas sem nenhuma amizade ou solicitação com quem está logado, as que entraram mais recentemente primeiro.',
            tags: ['Usuários'],
            security: [['tokenAutenticacao' => []]],
            responses: [
                new OA\Response(
                    response: 200,
                    description: 'Sugestões listadas com sucesso'
                ),
                new OA\Response(
                    response: 401,
                    description: 'Usuário não autenticado'
                )
            ]
        )]

        public function sugestoes(Request $request): JsonResponse
        {
            $usuarioId = $request->user()->id;

            // Quem já tem amizade ou solicitação (em qualquer direção) fica de fora.
            $comRelacao = Amizade::where('solicitante_id', $usuarioId)
                ->orWhere('destinatario_id', $usuarioId)
                ->get()
                ->flatMap(fn ($amizade) => [$amizade->solicitante_id, $amizade->destinatario_id])
                ->push($usuarioId)
                ->unique()
                ->values()
                ->all();

            $sugestoes = User::select(['id', 'name', 'identificador_publico', 'curso', 'avatar'])
                ->whereNotIn('id', $comRelacao)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(3)
                ->get();

            $this->comRelacao($sugestoes, $usuarioId);

            return response()->json([
                'usuarios' => $sugestoes,
            ], 200);
        }

        // Documenta a consulta do perfil público de um usuário
        #[OA\Get(
            path: '/usuarios/{identificador}',
            summary: 'Consultar o perfil de um usuário',
            description: 'Inclui a relação de amizade com quem está vendo: nenhuma, pendente_enviada, pendente_recebida, aceita ou eu_mesmo.',
            tags: ['Usuários'],
            security: [['tokenAutenticacao' => []]],
            parameters: [
                new OA\Parameter(
                    name: 'identificador',
                    in: 'path',
                    required: true,
                    schema: new OA\Schema(type: 'string'),
                    example: 'pedro123'
                )
            ],
            responses: [
                new OA\Response(
                    response: 200,
                    description: 'Perfil encontrado'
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

        public function mostrar(Request $request, string $identificador): JsonResponse
        {
            $usuario = User::where('identificador_publico', $identificador)->first();

            if (!$usuario) {
                return response()->json([
                    'mensagem' => 'Usuário não encontrado.',
                ], 404);
            }

            $visitanteId = $request->user()->id;
            $amizade = Amizade::entre($visitanteId, $usuario->id);

            return response()->json([
                'usuario' => [
                    'id' => $usuario->id,
                    'nome' => $usuario->name,
                    'identificador_publico' => $usuario->identificador_publico,
                    'curso' => $usuario->curso,
                    'ano' => $usuario->ano,
                    'bio' => $usuario->bio,
                    'avatar_url' => $usuario->avatar_url,
                    'total_publicacoes' => $usuario->publicacoes()->count(),
                    'total_amigos' => count(Amizade::idsDosAmigos($usuario->id)),
                    'amizade' => $this->relacao($visitanteId, $usuario->id, $amizade),
                    // Permite aceitar a solicitação direto pelo perfil.
                    'amizade_id' => $amizade?->id,
                ],
            ], 200);
        }

        // Decide qual botão o app mostra no perfil, sem outra chamada.
        private function relacao(int $visitanteId, int $usuarioId, ?Amizade $amizade): string
        {
            if ($visitanteId === $usuarioId) {
                return 'eu_mesmo';
            }

            if (!$amizade) {
                return 'nenhuma';
            }

            if ($amizade->status === 'aceita') {
                return 'aceita';
            }

            return $amizade->solicitante_id === $visitanteId
                ? 'pendente_enviada'
                : 'pendente_recebida';
        }

        #[OA\Get(
            path: '/usuarios/{identificador}/publicacoes',
            summary: 'Listar as publicações de um usuário',
            description: 'Mesma regra do feed: só o próprio usuário e os amigos aceitos veem as publicações.',
            tags: ['Usuários'],
            security: [['tokenAutenticacao' => []]],
            parameters: [
                new OA\Parameter(
                    name: 'identificador',
                    in: 'path',
                    required: true,
                    schema: new OA\Schema(type: 'string'),
                    example: 'pedro123'
                )
            ],
            responses: [
                new OA\Response(
                    response: 200,
                    description: 'Publicações listadas com sucesso'
                ),
                new OA\Response(
                    response: 401,
                    description: 'Usuário não autenticado'
                ),
                new OA\Response(
                    response: 403,
                    description: 'Usuário não é amigo'
                ),
                new OA\Response(
                    response: 404,
                    description: 'Usuário não encontrado'
                )
            ]
        )]

        public function publicacoes(Request $request, string $identificador): JsonResponse
        {
            $usuario = User::where('identificador_publico', $identificador)->first();

            if (!$usuario) {
                return response()->json([
                    'mensagem' => 'Usuário não encontrado.',
                ], 404);
            }

            $visitanteId = $request->user()->id;

            if (!Amizade::podeVer($visitanteId, $usuario->id)) {
                return response()->json([
                    'mensagem' => 'Apenas amigos podem ver as publicações deste usuário.',
                ], 403);
            }

            $publicacoes = FeedController::comDetalhes(Publicacao::query(), $visitanteId)
                ->where('usuario_id', $usuario->id)
                ->orderByDesc('created_at')
                ->paginate(20);

            return response()->json($publicacoes);
        }
    }
?>

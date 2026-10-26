<?php
namespace App\Http\Controllers\Api;

    use App\Http\Controllers\Controller;
    use App\Models\Notificacao;
    use Illuminate\Http\JsonResponse;
    use Illuminate\Http\Request;
    use OpenApi\Attributes as OA;

    class NotificacaoController extends Controller
    {
        // Documenta a listagem das notificações do usuário autenticado
        #[OA\Get(
            path: '/notificacoes',
            summary: 'Listar minhas notificações',
            description: 'As 50 mais recentes, com o total de não lidas (contador do sino).',
            tags: ['Notificações'],
            security: [['tokenAutenticacao' => []]],
            responses: [
                new OA\Response(
                    response: 200,
                    description: 'Notificações listadas com sucesso'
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

            $notificacoes = Notificacao::with('autor:id,name,identificador_publico,curso,avatar')
                ->where('usuario_id', $usuarioId)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(50)
                ->get();

            return response()->json([
                'notificacoes' => $notificacoes,
                'nao_lidas' => Notificacao::where('usuario_id', $usuarioId)
                    ->whereNull('lida_em')
                    ->count(),
            ], 200);
        }

        #[OA\Post(
            path: '/notificacoes/{id}/lida',
            summary: 'Marcar uma notificação como lida',
            tags: ['Notificações'],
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
                    description: 'Notificação marcada como lida'
                ),
                new OA\Response(
                    response: 401,
                    description: 'Usuário não autenticado'
                ),
                new OA\Response(
                    response: 404,
                    description: 'Notificação não encontrada'
                )
            ]
        )]

        // Só o destinatário marca a própria notificação.
        public function marcarLida(Request $request, int $id): JsonResponse
        {
            $notificacao = Notificacao::where('id', $id)
                ->where('usuario_id', $request->user()->id)
                ->first();

            if (!$notificacao) {
                return response()->json([
                    'mensagem' => 'Notificação não encontrada.',
                ], 404);
            }

            // Mantém a data da primeira leitura.
            if (!$notificacao->lida_em) {
                $notificacao->update(['lida_em' => now()]);
            }

            return response()->json([
                'mensagem' => 'Notificação marcada como lida.',
                'notificacao' => $notificacao,
            ], 200);
        }

        #[OA\Post(
            path: '/notificacoes/lidas',
            summary: 'Marcar todas as notificações como lidas',
            tags: ['Notificações'],
            security: [['tokenAutenticacao' => []]],
            responses: [
                new OA\Response(
                    response: 200,
                    description: 'Notificações marcadas como lidas'
                ),
                new OA\Response(
                    response: 401,
                    description: 'Usuário não autenticado'
                )
            ]
        )]

        public function marcarTodas(Request $request): JsonResponse
        {
            $atualizadas = Notificacao::where('usuario_id', $request->user()->id)
                ->whereNull('lida_em')
                ->update(['lida_em' => now()]);

            return response()->json([
                'mensagem' => 'Notificações marcadas como lidas.',
                'atualizadas' => $atualizadas,
            ], 200);
        }
    }
?>

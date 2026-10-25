<?php
namespace App\Http\Controllers\Api;

    use App\Http\Controllers\Controller;
    use App\Models\Amizade;
    use App\Models\Notificacao;
    use App\Models\User;
    use Illuminate\Http\JsonResponse;
    use Illuminate\Http\Request;
    use OpenApi\Attributes as OA;

    class AmizadeController extends Controller
    {
        // Envia uma solicitação de amizade para outro usuário
        public function enviar(Request $request): JsonResponse
        {
            $dados = $request->validate([
                'destinatario_id' => 'required|integer|exists:users,id',
            ]);

            $usuario = $request->user();
            $destinatarioId = (int) $dados['destinatario_id'];

            // Impede que o usuário envie uma solicitação para si mesmo
            if ($usuario->id === $destinatarioId) {
                return response()->json([
                    'mensagem' => 'Você não pode enviar uma solicitação para si mesmo.',
                ], 422);
            }

            // Impede solicitações duplicadas ou amizades já existentes
            $amizadeExistente = Amizade::where(function ($query) use ($usuario, $destinatarioId) {
                $query->where('solicitante_id', $usuario->id)
                    ->where('destinatario_id', $destinatarioId);
            })->orWhere(function ($query) use ($usuario, $destinatarioId) {
                $query->where('solicitante_id', $destinatarioId)
                    ->where('destinatario_id', $usuario->id);
            })->first();

            if ($amizadeExistente) {
                return response()->json([
                    'mensagem' => 'Já existe uma solicitação ou amizade entre esses usuários.',
                ], 409);
            }

            // Cria a solicitação com status pendente
            $amizade = Amizade::create([
                'solicitante_id' => $usuario->id,
                'destinatario_id' => $destinatarioId,
                'status' => 'pendente',
            ]);

            Notificacao::registrar($destinatarioId, $usuario->id, 'amizade_solicitada');

            return response()->json([
                'mensagem' => 'Solicitação de amizade enviada.',
                'amizade' => $amizade,
            ], 201);
        }

        // Aceita uma solicitação recebida pelo usuário autenticado
        public function aceitar(Request $request, int $id): JsonResponse
        {
            $usuario = $request->user();

            $amizade = Amizade::where('id', $id)
                ->where('destinatario_id', $usuario->id)
                ->where('status', 'pendente')
                ->first();

            if (!$amizade) {
                return response()->json([
                    'mensagem' => 'Solicitação não encontrada ou não pode ser aceita.',
                ], 404);
            }

            // Marca a solicitação como aceita
            $amizade->update([
                'status' => 'aceita',
            ]);

            // Avisa quem enviou a solicitação.
            Notificacao::registrar($amizade->solicitante_id, $usuario->id, 'amizade_aceita');

            return response()->json([
                'mensagem' => 'Solicitação de amizade aceita.',
                'amizade' => $amizade,
            ], 200);
        }

        // Recusa uma solicitação recebida: ela é apagada e pode ser enviada de novo no futuro
        public function recusar(Request $request, int $id): JsonResponse
        {
            $amizade = Amizade::where('id', $id)
                ->where('destinatario_id', $request->user()->id)
                ->where('status', 'pendente')
                ->first();

            if (!$amizade) {
                return response()->json([
                    'mensagem' => 'Solicitação não encontrada ou não pode ser recusada.',
                ], 404);
            }

            $this->apagarSolicitacao($amizade);

            return response()->json([
                'mensagem' => 'Solicitação de amizade recusada.',
            ], 200);
        }

        // Quem enviou cancela uma solicitação pendente; qualquer um dos dois desfaz uma amizade aceita
        public function remover(Request $request, int $id): JsonResponse
        {
            $usuarioId = $request->user()->id;

            $amizade = Amizade::where('id', $id)
                ->where(function ($query) use ($usuarioId) {
                    $query->where('solicitante_id', $usuarioId)
                        ->orWhere('destinatario_id', $usuarioId);
                })
                ->first();

            if (!$amizade) {
                return response()->json([
                    'mensagem' => 'Amizade ou solicitação não encontrada.',
                ], 404);
            }

            if ($amizade->status === 'aceita') {
                $amizade->delete();

                return response()->json([
                    'mensagem' => 'Amizade desfeita.',
                ], 200);
            }

            // Solicitação recebida se recusa (POST /amizades/{id}/recusar), não se cancela.
            if ($amizade->solicitante_id !== $usuarioId) {
                return response()->json([
                    'mensagem' => 'Só quem enviou a solicitação pode cancelá-la. Para não aceitar, recuse.',
                ], 403);
            }

            $this->apagarSolicitacao($amizade);

            return response()->json([
                'mensagem' => 'Solicitação de amizade cancelada.',
            ], 200);
        }

        // Apaga a solicitação pendente e o aviso que ela gerou para o destinatário.
        private function apagarSolicitacao(Amizade $amizade): void
        {
            Notificacao::where('usuario_id', $amizade->destinatario_id)
                ->where('autor_id', $amizade->solicitante_id)
                ->where('tipo', 'amizade_solicitada')
                ->delete();

            $amizade->delete();
        }

        // Lista as solicitações pendentes enviadas pelo usuário autenticado
        public function enviadas(Request $request): JsonResponse
        {
            $solicitacoes = Amizade::with('destinatario:id,name,identificador_publico,curso,avatar')
                ->where('solicitante_id', $request->user()->id)
                ->where('status', 'pendente')
                ->orderByDesc('created_at')
                ->get();

            return response()->json([
                'solicitacoes' => $solicitacoes,
            ], 200);
        }

        // Lista as solicitações recebidas pelo usuário autenticado
        public function recebidas(Request $request): JsonResponse
        {
            $solicitacoes = Amizade::with('solicitante:id,name,identificador_publico,curso,avatar')
                ->where('destinatario_id', $request->user()->id)
                ->where('status', 'pendente')
                ->orderByDesc('created_at')
                ->get();

            return response()->json([
                'solicitacoes' => $solicitacoes,
            ], 200);
        }

        // Lista as amizades aceitas do usuário autenticado
        public function listar(Request $request): JsonResponse
        {
            $usuarioId = $request->user()->id;

            $amizades = Amizade::with([
                'solicitante:id,name,identificador_publico,curso,avatar',
                'destinatario:id,name,identificador_publico,curso,avatar',
            ])
                ->where('status', 'aceita')
                ->where(function ($query) use ($usuarioId) {
                    $query->where('solicitante_id', $usuarioId)
                        ->orWhere('destinatario_id', $usuarioId);
                })
                ->orderByDesc('updated_at')
                ->get();

            return response()->json([
                'amizades' => $amizades,
            ], 200);
        }
    }
?>
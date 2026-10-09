<?php
    namespace App\Http\Controllers\Api;

    use App\Http\Controllers\Controller;
    use App\Models\Amizade;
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

            return response()->json([
                'mensagem' => 'Solicitação de amizade aceita.',
                'amizade' => $amizade,
            ], 200);
        }

        // Lista as solicitações recebidas pelo usuário autenticado
        public function recebidas(Request $request): JsonResponse
        {
            $solicitacoes = Amizade::with('solicitante:id,name,identificador_publico')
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
                'solicitante:id,name,identificador_publico',
                'destinatario:id,name,identificador_publico',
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
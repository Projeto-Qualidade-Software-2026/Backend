<?php
    namespace App\Http\Controllers\Api;

    use App\Http\Controllers\Controller;
    use Illuminate\Http\JsonResponse;
    use Illuminate\Http\Request;
    use Illuminate\Validation\Rule;
    use OpenApi\Attributes as OA;

    class PerfilController extends Controller
    {
        // Documenta a consulta do perfil do usuário autenticado
        #[OA\Get(
            path: '/perfil',
            summary: 'Consultar meu perfil',
            tags: ['Perfil'],
            security: [['tokenAutenticacao' => []]],
            responses: [
                new OA\Response(
                    response: 200,
                    description: 'Perfil consultado com sucesso'
                ),
                new OA\Response(
                    response: 401,
                    description: 'Usuário não autenticado'
                )
            ]
        )]

        public function mostrar(Request $request): JsonResponse
        {

            $usuario = $request->user();

            return response()->json([
                'usuario' => [
                    'id' => $usuario->id,
                    'nome' => $usuario->name,
                    'identificador_publico' => $usuario->identificador_publico,
                    'email' => $usuario->email,
                ],
            ], 200);
        }

        // Documenta a atualização do perfil
        #[OA\Put(
            path: '/perfil',
            summary: 'Atualizar meu perfil',
            tags: ['Perfil'],
            security: [['tokenAutenticacao' => []]],
            requestBody: new OA\RequestBody(
                required: true,
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: 'nome',
                            type: 'string',
                            example: 'Pedro Silva'
                        ),
                        new OA\Property(
                            property: 'identificador_publico',
                            type: 'string',
                            example: 'pedro123'
                        )
                    ]
                )
            ),
            responses: [
                new OA\Response(
                    response: 200,
                    description: 'Perfil atualizado com sucesso'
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

        public function atualizar(Request $request): JsonResponse
        {
            $usuario = $request->user();

            $dados = $request->validate(
                [
                    'nome' => 'sometimes|required|string|max:255',
                    'identificador_publico' => [
                        'sometimes',
                        'required',
                        'string',
                        'max:255',
                        Rule::unique('users', 'identificador_publico')
                            ->ignore($usuario->id),
                    ],
                ],
                [
                    'nome.required' => 'O campo nome é obrigatório.',
                    'nome.string' => 'O nome deve ser um texto.',
                    'nome.max' => 'O nome não pode ultrapassar 255 caracteres.',
                    'identificador_publico.required' => 'O identificador público é obrigatório.',
                    'identificador_publico.string' => 'O identificador público deve ser um texto.',
                    'identificador_publico.max' => 'O identificador público não pode ultrapassar 255 caracteres.',
                    'identificador_publico.unique' => 'Este identificador público já está em uso.',
                ]
            );

            // Atualiza apenas os campos permitidos e validados.
            $usuario->fill([
                'name' => $dados['nome'] ?? $usuario->name,
                'identificador_publico' => $dados['identificador_publico']
                    ?? $usuario->identificador_publico,
            ]);

            $usuario->save();

            // Retorna o perfil atualizado.
            return response()->json([
                'mensagem' => 'Perfil atualizado com sucesso.',
                'usuario' => [
                    'id' => $usuario->id,
                    'nome' => $usuario->name,
                    'identificador_publico' => $usuario->identificador_publico,
                    'email' => $usuario->email,
                ],
            ], 200);
        }
    }
?>
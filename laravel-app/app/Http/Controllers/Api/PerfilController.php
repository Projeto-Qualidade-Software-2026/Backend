<?php
namespace App\Http\Controllers\Api;

    use App\Http\Controllers\Controller;
    use App\Models\User;
    use Illuminate\Http\JsonResponse;
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\Storage;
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
                'usuario' => $this->dadosDoPerfil($usuario),
            ], 200);
        }

        // Dados do próprio perfil devolvidos pelas rotas de perfil.
        private function dadosDoPerfil(User $usuario): array
        {
            return [
                'id' => $usuario->id,
                'nome' => $usuario->name,
                'identificador_publico' => $usuario->identificador_publico,
                'email' => $usuario->email,
                'curso' => $usuario->curso,
                'ano' => $usuario->ano,
                'bio' => $usuario->bio,
                'avatar_url' => $usuario->avatar_url,
            ];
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
                        ),
                        new OA\Property(
                            property: 'curso',
                            type: 'string',
                            maxLength: 100,
                            example: 'Direito'
                        ),
                        new OA\Property(
                            property: 'ano',
                            type: 'string',
                            maxLength: 50,
                            example: '4º Ano'
                        ),
                        new OA\Property(
                            property: 'bio',
                            type: 'string',
                            maxLength: 160,
                            example: 'Monitor de cálculo.'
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
                    'curso' => 'sometimes|nullable|string|max:100',
                    'ano' => 'sometimes|nullable|string|max:50',
                    'bio' => 'sometimes|nullable|string|max:160',
                ],
                [
                    'nome.required' => 'O campo nome é obrigatório.',
                    'nome.string' => 'O nome deve ser um texto.',
                    'nome.max' => 'O nome não pode ultrapassar 255 caracteres.',
                    'identificador_publico.required' => 'O identificador público é obrigatório.',
                    'identificador_publico.string' => 'O identificador público deve ser um texto.',
                    'identificador_publico.max' => 'O identificador público não pode ultrapassar 255 caracteres.',
                    'identificador_publico.unique' => 'Este identificador público já está em uso.',
                    'curso.max' => 'O curso não pode ultrapassar 100 caracteres.',
                    'ano.max' => 'O ano não pode ultrapassar 50 caracteres.',
                    'bio.max' => 'A bio não pode ultrapassar 160 caracteres.',
                ]
            );

            // Atualiza apenas os campos permitidos e validados.
            $usuario->fill([
                'name' => $dados['nome'] ?? $usuario->name,
                'identificador_publico' => $dados['identificador_publico']
                    ?? $usuario->identificador_publico,
            ]);

            // Curso, ano e bio podem ser apagados: só mudam quando enviados.
            foreach (['curso', 'ano', 'bio'] as $campo) {
                if (array_key_exists($campo, $dados)) {
                    $usuario->{$campo} = $dados[$campo];
                }
            }

            $usuario->save();

            // Retorna o perfil atualizado.
            return response()->json([
                'mensagem' => 'Perfil atualizado com sucesso.',
                'usuario' => $this->dadosDoPerfil($usuario),
            ], 200);
        }

        // Documenta a troca da foto de perfil
        #[OA\Post(
            path: '/perfil/foto',
            summary: 'Trocar a foto de perfil',
            tags: ['Perfil'],
            security: [['tokenAutenticacao' => []]],
            requestBody: new OA\RequestBody(
                required: true,
                content: [
                    new OA\MediaType(
                        mediaType: 'multipart/form-data',
                        schema: new OA\Schema(
                            required: ['foto'],
                            properties: [
                                new OA\Property(
                                    property: 'foto',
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
                    response: 200,
                    description: 'Foto atualizada com sucesso'
                ),
                new OA\Response(
                    response: 401,
                    description: 'Usuário não autenticado'
                ),
                new OA\Response(
                    response: 422,
                    description: 'Arquivo inválido'
                )
            ]
        )]

        // Salva a nova foto no armazenamento público e apaga a anterior.
        public function foto(Request $request): JsonResponse
        {
            $request->validate(
                [
                    'foto' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048',
                ],
                [
                    'foto.required' => 'Envie uma foto.',
                    'foto.image' => 'O arquivo precisa ser uma imagem.',
                    'foto.mimes' => 'A foto deve ser JPG, PNG ou WEBP.',
                    'foto.max' => 'A foto não pode ultrapassar 2 MB.',
                ]
            );

            $usuario = $request->user();
            $fotoAnterior = $usuario->avatar;

            $usuario->avatar = $request->file('foto')->store('avatares', 'public');
            $usuario->save();

            if ($fotoAnterior) {
                Storage::disk('public')->delete($fotoAnterior);
            }

            return response()->json([
                'mensagem' => 'Foto atualizada com sucesso.',
                'usuario' => $this->dadosDoPerfil($usuario),
            ], 200);
        }
    }
?>
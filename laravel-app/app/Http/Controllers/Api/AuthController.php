<?php
    namespace App\Http\Controllers\Api;

    use App\Http\Controllers\Controller;
    use App\Models\User;
    use Illuminate\Http\JsonResponse;
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\Hash;
    use OpenApi\Attributes as OA;

    class AuthController extends Controller
    {
        // Documenta o endpoint de cadastro na interface do Swagger.
        #[OA\Post(
            path: '/register',
            summary: 'Cadastrar usuário',
            tags: ['Autenticação'],
            requestBody: new OA\RequestBody(
                required: true,
                content: new OA\JsonContent(
                    required: [
                        'nome',
                        'identificador_publico',
                        'email',
                        'senha',
                        'confirmacao_senha'
                    ],
                    properties: [
                        new OA\Property(
                            property: 'nome',
                            type: 'string',
                            example: 'Pedro'
                        ),
                        new OA\Property(
                            property: 'identificador_publico',
                            type: 'string',
                            example: 'pedro123'
                        ),
                        new OA\Property(
                            property: 'email',
                            type: 'string',
                            format: 'email',
                            example: 'pedro@tpost.com'
                        ),
                        new OA\Property(
                            property: 'senha',
                            type: 'string',
                            format: 'password',
                            example: 'SenhaTeste123!'
                        ),
                        new OA\Property(
                            property: 'confirmacao_senha',
                            type: 'string',
                            format: 'password',
                            example: 'SenhaTeste123!'
                        )
                    ]
                )
            ),
            responses: [
                new OA\Response(
                    response: 201,
                    description: 'Usuário cadastrado com sucesso'
                ),
                new OA\Response(
                    response: 422,
                    description: 'Dados inválidos'
                )
            ]
        )]

        public function register(Request $request): JsonResponse
        {
            // Valida os dados recebidos na requisição.
            $dados = $request->validate(
                [
                    'nome' => 'required|string|max:255',
                    'identificador_publico' => 'required|string|max:255|unique:users,identificador_publico',
                    'email' => 'required|email|max:255|unique:users,email',
                    'senha' => 'required|string|min:8|confirmed:confirmacao_senha',
                ],
                [
                    'nome.required' => 'O campo nome é obrigatório.',
                    'nome.string' => 'O nome deve ser um texto.',
                    'nome.max' => 'O nome não pode ultrapassar 255 caracteres.',

                    'identificador_publico.required' => 'O identificador público é obrigatório.',
                    'identificador_publico.string' => 'O identificador público deve ser um texto.',
                    'identificador_publico.max' => 'O identificador público não pode ultrapassar 255 caracteres.',
                    'identificador_publico.unique' => 'Este identificador público já está em uso.',

                    'email.required' => 'O campo e-mail é obrigatório.',
                    'email.email' => 'Informe um e-mail válido.',
                    'email.max' => 'O e-mail não pode ultrapassar 255 caracteres.',
                    'email.unique' => 'Este e-mail já está cadastrado.',

                    'senha.required' => 'O campo senha é obrigatório.',
                    'senha.min' => 'A senha deve ter pelo menos 8 caracteres.',
                    'senha.confirmed' => 'A confirmação da senha não corresponde.',
                ]
            );

            // Cria o usuário usando os nomes de colunas existentes no banco.
            $usuario = User::create([
                'name' => $dados['nome'],
                'identificador_publico' => $dados['identificador_publico'],
                'email' => $dados['email'],
                'password' => Hash::make($dados['senha']),
            ]);

            // Gera um token para autenticar as próximas requisições.
            $token = $usuario->createToken('tpost-api')->plainTextToken;

            // Retorna a confirmação, os dados públicos e o token.
            return response()->json([
                'mensagem' => 'Usuário cadastrado com sucesso.',
                'usuario' => [
                    'id' => $usuario->id,
                    'nome' => $usuario->name,
                    'identificador_publico' => $usuario->identificador_publico,
                    'email' => $usuario->email,
                ],
                'token' => $token,
            ], 201);
        }

        // Documenta o endpoint de login na interface do Swagger.
        #[OA\Post(
            path: '/login',
            summary: 'Autenticar usuário',
            tags: ['Autenticação'],
            requestBody: new OA\RequestBody(
                required: true,
                content: new OA\JsonContent(
                    required: ['login', 'senha'],
                    properties: [
                        new OA\Property(
                            property: 'login',
                            type: 'string',
                            example: 'pedro123 ou pedro@tpost.com'
                        ),
                        new OA\Property(
                            property: 'senha',
                            type: 'string',
                            format: 'password',
                            example: 'SenhaTeste123!'
                        )
                    ]
                )
            ),
            responses: [
                new OA\Response(
                    response: 200,
                    description: 'Login realizado com sucesso'
                ),
                new OA\Response(
                    response: 401,
                    description: 'Identificador, e-mail ou senha inválidos'
                ),
                new OA\Response(
                    response: 422,
                    description: 'Dados inválidos'
                )
            ]
        )]

        public function login(Request $request): JsonResponse
        {
            // Valida os campos recebidos.
            $dados = $request->validate(
                [
                    'login' => 'required|string',
                    'senha' => 'required|string',
                ],
                [
                    'login.required' => 'Informe seu e-mail ou identificador público.',
                    'senha.required' => 'O campo senha é obrigatório.',
                ]
            );

            // Busca o usuário pelo e-mail ou identificador público informado.
            $usuario = User::where('email', $dados['login'])
                ->orWhere('identificador_publico', $dados['login'])
                ->first();

            // Verifica se o usuário existe e se a senha está correta.
            if (!$usuario || !Hash::check($dados['senha'], $usuario->password)) {
                return response()->json([
                    'mensagem' => 'E-mail, identificador ou senha inválidos.',
                ], 401);
            }

            // Cria um token de autenticação para o usuário.
            $token = $usuario->createToken('tpost-api')->plainTextToken;

            // Retorna a confirmação, os dados públicos e o token.
            return response()->json([
                'mensagem' => 'Login realizado com sucesso.',
                'usuario' => [
                    'id' => $usuario->id,
                    'nome' => $usuario->name,
                    'identificador_publico' => $usuario->identificador_publico,
                    'email' => $usuario->email,
                ],
                'token' => $token,
            ], 200);
        }

        // Documenta o endpoint de logout no Swagger
        #[OA\Post(
            path: '/logout',
            summary: 'Encerrar sessão',
            description: 'Revoga o token utilizado na requisição.',
            tags: ['Autenticação'],
            security: [['tokenAutenticacao' => []]],
            responses: [
                new OA\Response(
                    response: 200,
                    description: 'Logout realizado com sucesso'
                ),
                new OA\Response(
                    response: 401,
                    description: 'Usuário não autenticado'
                )
            ]
        )]

        public function logout(Request $request): JsonResponse
        {
            $request->user()->currentAccessToken()->delete();
            return response()->json([
                'mensagem' => 'Logout realizado com sucesso.',
            ], 200);
        }
    }
?>
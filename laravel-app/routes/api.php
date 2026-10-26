<?php

    use Illuminate\Support\Facades\Route;
    use App\Http\Controllers\Api\AuthController;
    use App\Http\Controllers\Api\PerfilController;
    use App\Http\Controllers\Api\AmizadeController;
    use App\Http\Controllers\Api\FeedController;
    use App\Http\Controllers\Api\InteracaoController;
    use App\Http\Controllers\Api\UsuarioController;
    use App\Http\Controllers\Api\NotificacaoController;
    use App\Http\Controllers\Api\ConversaController;
    use App\Http\Controllers\Api\NoticiaController;

    Route::get('/health', function () {

        // Retorna uma resposta no formato JSON.
        return response()->json([
            'status' => 'success',
            'message' => 'API do TPost funcionando!',
        ]);
    });

    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
    
    
    
    //Rotas protegidas
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/perfil', [PerfilController::class, 'mostrar']);
        Route::put('/perfil', [PerfilController::class, 'atualizar']);
        Route::post('/perfil/foto', [PerfilController::class, 'foto']);
        Route::get('/usuarios', [UsuarioController::class, 'buscar']);
        // Antes de /usuarios/{identificador}, para "sugestoes" não ser lido como um @.
        Route::get('/usuarios/sugestoes', [UsuarioController::class, 'sugestoes']);
        Route::get('/usuarios/{identificador}', [UsuarioController::class, 'mostrar']);
        Route::get('/usuarios/{identificador}/publicacoes', [UsuarioController::class, 'publicacoes']);
        Route::post('/amizades', [AmizadeController::class, 'enviar']);
        Route::post('/amizades/{id}/aceitar', [AmizadeController::class, 'aceitar']);
        Route::post('/amizades/{id}/recusar', [AmizadeController::class, 'recusar']);
        Route::delete('/amizades/{id}', [AmizadeController::class, 'remover']);
        Route::get('/amizades/solicitacoes', [AmizadeController::class, 'recebidas']);
        Route::get('/amizades/enviadas', [AmizadeController::class, 'enviadas']);
        Route::get('/amizades', [AmizadeController::class, 'listar']);
        Route::get('/feed', [FeedController::class, 'index']);
        Route::post('/publicacoes', [FeedController::class, 'criar']);
        Route::get('/publicacoes/{id}', [FeedController::class, 'mostrar']);
        Route::delete('/publicacoes/{id}', [FeedController::class, 'apagar']);
        Route::get('/publicacoes/{id}/comentarios', [FeedController::class, 'comentarios']);
        Route::post('/publicacoes/{id}/curtir', [InteracaoController::class, 'curtir']);
        Route::put('/publicacoes/{id}/curtida', [InteracaoController::class, 'marcarCurtida']);
        Route::delete('/publicacoes/{id}/curtida', [InteracaoController::class, 'desmarcarCurtida']);
        Route::post('/publicacoes/{id}/comentarios', [InteracaoController::class, 'comentar']);
        Route::post('/publicacoes/{id}/repostar', [InteracaoController::class, 'repostar']);
        Route::get('/notificacoes', [NotificacaoController::class, 'listar']);
        Route::post('/notificacoes/lidas', [NotificacaoController::class, 'marcarTodas']);
        Route::post('/notificacoes/{id}/lida', [NotificacaoController::class, 'marcarLida']);
        Route::get('/conversas', [ConversaController::class, 'listar']);
        Route::get('/conversas/{id}', [ConversaController::class, 'mensagens']);
        Route::post('/conversas/{id}/mensagens', [ConversaController::class, 'enviar']);
        Route::get('/noticias', [NoticiaController::class, 'listar']);
    });
<?php

    use Illuminate\Support\Facades\Route;
    use App\Http\Controllers\Api\AuthController;
    use App\Http\Controllers\Api\PerfilController;
    use App\Http\Controllers\Api\AmizadeController;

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
        Route::post('/amizades', [AmizadeController::class, 'enviar']);
        Route::post('/amizades/{id}/aceitar', [AmizadeController::class, 'aceitar']);
        Route::get('/amizades/solicitacoes', [AmizadeController::class, 'recebidas']);
        Route::get('/amizades', [AmizadeController::class, 'listar']);
    });
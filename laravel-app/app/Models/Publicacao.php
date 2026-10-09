<?php
    namespace App\Models;

    use Illuminate\Database\Eloquent\Model;
    use Illuminate\Database\Eloquent\Relations\BelongsTo;

    class Publicacao extends Model
    {
        // Define os campos que podem ser preenchidos
        protected $fillable = [
            'usuario_id',
            'conteudo',
        ];

        // Retorna o usuário autor da publicação
        public function usuario(): BelongsTo
        {
            return $this->belongsTo(User::class, 'usuario_id');
        }
    }
?>
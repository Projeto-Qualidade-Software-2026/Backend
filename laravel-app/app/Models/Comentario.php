<?php
namespace App\Models;

    use Illuminate\Database\Eloquent\Model;
    use Illuminate\Database\Eloquent\Relations\BelongsTo;

    class Comentario extends Model
    {
        protected $fillable = [
            'usuario_id',
            'publicacao_id',
            'conteudo',
        ];

        public function usuario(): BelongsTo
        {
            return $this->belongsTo(User::class, 'usuario_id');
        }

        public function publicacao(): BelongsTo
        {
            return $this->belongsTo(Publicacao::class, 'publicacao_id');
        }
    }
?>
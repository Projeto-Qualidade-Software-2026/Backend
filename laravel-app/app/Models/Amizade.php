<?php
    namespace App\Models;

    use Illuminate\Database\Eloquent\Model;
    use Illuminate\Database\Eloquent\Relations\BelongsTo;

    class Amizade extends Model
    {
        // Define os campos que podem ser preenchidos.
        protected $fillable = [
            'solicitante_id',
            'destinatario_id',
            'status',
        ];

        // Retorna o usuário que enviou a solicitação.
        public function solicitante()
            {
                return $this->belongsTo(User::class, 'solicitante_id');
            }

            // Retorna o usuário que recebeu a solicitação.
            public function destinatario()
            {
                return $this->belongsTo(User::class, 'destinatario_id');
            }
        }

?>
<?php
    namespace App\Models;

    use Illuminate\Database\Eloquent\Model;
    use OwenIt\Auditing\Auditable as AuditableTrait;
    use OwenIt\Auditing\Contracts\Auditable;
    use Illuminate\Database\Eloquent\Relations\BelongsTo;

    class Amizade extends Model implements Auditable
    {
        // Auditoria: cada create/update/delete gera um registro na tabela audits.
        use AuditableTrait;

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
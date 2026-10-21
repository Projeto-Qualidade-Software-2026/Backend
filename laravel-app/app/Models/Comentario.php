<?php
namespace App\Models;

    use Illuminate\Database\Eloquent\Model;
    use OwenIt\Auditing\Auditable as AuditableTrait;
    use OwenIt\Auditing\Contracts\Auditable;
    use Illuminate\Database\Eloquent\Relations\BelongsTo;

    class Comentario extends Model implements Auditable
    {
        // Auditoria: cada create/update/delete gera um registro na tabela audits.
        use AuditableTrait;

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
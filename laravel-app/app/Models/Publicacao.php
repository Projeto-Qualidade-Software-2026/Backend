<?php
namespace App\Models;

    use Illuminate\Database\Eloquent\Model;
    use OwenIt\Auditing\Auditable as AuditableTrait;
    use OwenIt\Auditing\Contracts\Auditable;
    use Illuminate\Database\Eloquent\Relations\BelongsTo;
    use Illuminate\Database\Eloquent\Relations\HasMany;

    class Publicacao extends Model implements Auditable
    {
        // Auditoria: cada create/update/delete gera um registro na tabela audits.
        use AuditableTrait;

        // Define o nome correto da tabela no PostgreSQL.
        protected $table = 'publicacoes';
            
        // Campos que podem ser preenchidos ao criar uma publicação.
        protected $fillable = [
            'usuario_id',
            'conteudo',
            'imagem',
        ];

        // Usuário que criou a publicação
        public function usuario(): BelongsTo
        {
            return $this->belongsTo(User::class, 'usuario_id');
        }

        // Curtidas das publicações
        public function curtidas(): HasMany
        {
            return $this->hasMany(Curtida::class, 'publicacao_id');
        }

        // Comentários das publicações
        public function comentarios(): HasMany
        {
            return $this->hasMany(Comentario::class, 'publicacao_id');
        }

        // Repostagens das publicações
        public function repostagens(): HasMany
        {
            return $this->hasMany(Repostagem::class, 'publicacao_id');
        }
    }
?>
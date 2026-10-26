<?php
namespace App\Models;

    use Illuminate\Database\Eloquent\Model;
    use OwenIt\Auditing\Auditable as AuditableTrait;
    use OwenIt\Auditing\Contracts\Auditable;
    use Illuminate\Database\Eloquent\Relations\BelongsTo;
    use Illuminate\Database\Eloquent\Relations\HasMany;
    use Illuminate\Support\Facades\Storage;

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
            'video',
        ];

        // Endereços públicos da imagem e do vídeo, enviados junto com a publicação.
        protected $appends = ['imagem_url', 'video_url'];

        // Converte o caminho salvo da imagem em um endereço que o app consegue abrir.
        public function getImagemUrlAttribute(): ?string
        {
            $imagem = $this->attributes['imagem'] ?? null;

            return $imagem ? Storage::disk('public')->url($imagem) : null;
        }

        public function getVideoUrlAttribute(): ?string
        {
            $video = $this->attributes['video'] ?? null;

            return $video ? Storage::disk('public')->url($video) : null;
        }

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
<?php
namespace App\Models;

    use Illuminate\Database\Eloquent\Model;
    use Illuminate\Database\Eloquent\Relations\BelongsTo;
    use Illuminate\Support\Facades\Storage;
    use OwenIt\Auditing\Auditable as AuditableTrait;
    use OwenIt\Auditing\Contracts\Auditable;

    class Mensagem extends Model implements Auditable
    {
        // Auditoria: cada create/update/delete gera um registro na tabela audits.
        use AuditableTrait;

        // Define o nome correto da tabela no PostgreSQL.
        protected $table = 'mensagens';

        protected $fillable = [
            'remetente_id',
            'destinatario_id',
            'conteudo',
            'imagem',
            'lida_em',
        ];

        // Endereço público da imagem, enviado junto com a mensagem.
        protected $appends = ['imagem_url'];

        protected function casts(): array
        {
            return [
                'lida_em' => 'datetime',
            ];
        }

        public function getImagemUrlAttribute(): ?string
        {
            $imagem = $this->attributes['imagem'] ?? null;

            return $imagem ? Storage::disk('public')->url($imagem) : null;
        }

        // Mensagens trocadas entre dois usuários, nas duas direções.
        public static function entre(int $usuarioId, int $outroId)
        {
            return self::where(function ($query) use ($usuarioId, $outroId) {
                $query->where('remetente_id', $usuarioId)
                    ->where('destinatario_id', $outroId);
            })->orWhere(function ($query) use ($usuarioId, $outroId) {
                $query->where('remetente_id', $outroId)
                    ->where('destinatario_id', $usuarioId);
            });
        }

        public function remetente(): BelongsTo
        {
            return $this->belongsTo(User::class, 'remetente_id');
        }

        public function destinatario(): BelongsTo
        {
            return $this->belongsTo(User::class, 'destinatario_id');
        }
    }
?>

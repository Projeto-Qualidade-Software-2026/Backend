<?php
namespace App\Models;

    use Illuminate\Database\Eloquent\Model;
    use Illuminate\Database\Eloquent\Relations\BelongsTo;

    class Notificacao extends Model
    {
        // Define o nome correto da tabela no PostgreSQL.
        protected $table = 'notificacoes';

        protected $fillable = [
            'usuario_id',
            'autor_id',
            'tipo',
            'publicacao_id',
            'lida_em',
        ];

        // Frase pronta para a tela, enviada junto com a notificação.
        protected $appends = ['texto'];

        protected function casts(): array
        {
            return [
                'lida_em' => 'datetime',
            ];
        }

        // Textos exibidos depois do nome de quem gerou a notificação.
        private const TEXTOS = [
            'curtida' => 'curtiu sua publicação.',
            'comentario' => 'comentou sua publicação.',
            'amizade_solicitada' => 'enviou uma solicitação de amizade.',
            'amizade_aceita' => 'aceitou sua solicitação de amizade.',
        ];

        // Registra uma notificação, sem avisar o usuário das próprias ações.
        public static function registrar(int $usuarioId, int $autorId, string $tipo, ?int $publicacaoId = null): ?self
        {
            if ($usuarioId === $autorId) {
                return null;
            }

            return self::create([
                'usuario_id' => $usuarioId,
                'autor_id' => $autorId,
                'tipo' => $tipo,
                'publicacao_id' => $publicacaoId,
            ]);
        }

        public function getTextoAttribute(): string
        {
            return self::TEXTOS[$this->attributes['tipo'] ?? ''] ?? 'interagiu com você.';
        }

        // Usuário que recebe a notificação
        public function usuario(): BelongsTo
        {
            return $this->belongsTo(User::class, 'usuario_id');
        }

        // Usuário que gerou a notificação
        public function autor(): BelongsTo
        {
            return $this->belongsTo(User::class, 'autor_id');
        }

        public function publicacao(): BelongsTo
        {
            return $this->belongsTo(Publicacao::class, 'publicacao_id');
        }
    }
?>

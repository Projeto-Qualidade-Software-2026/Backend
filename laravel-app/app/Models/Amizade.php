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

            // IDs dos amigos com amizade aceita (em qualquer direção) do usuário.
            public static function idsDosAmigos(int $usuarioId): array
            {
                return self::where('status', 'aceita')
                    ->where(function ($query) use ($usuarioId) {
                        $query->where('solicitante_id', $usuarioId)
                            ->orWhere('destinatario_id', $usuarioId);
                    })
                    ->get()
                    ->map(function ($amizade) use ($usuarioId) {
                        return $amizade->solicitante_id == $usuarioId
                            ? $amizade->destinatario_id
                            : $amizade->solicitante_id;
                    })
                    ->values()
                    ->all();
            }

            // Solicitação ou amizade entre dois usuários, em qualquer direção.
            public static function entre(int $usuarioId, int $outroId): ?self
            {
                return self::where(function ($query) use ($usuarioId, $outroId) {
                    $query->where('solicitante_id', $usuarioId)
                        ->where('destinatario_id', $outroId);
                })->orWhere(function ($query) use ($usuarioId, $outroId) {
                    $query->where('solicitante_id', $outroId)
                        ->where('destinatario_id', $usuarioId);
                })->first();
            }

            // O usuário pode ver o conteúdo do outro: é ele mesmo ou são amigos aceitos.
            public static function podeVer(int $usuarioId, int $autorId): bool
            {
                if ($usuarioId === $autorId) {
                    return true;
                }

                return self::entre($usuarioId, $autorId)?->status === 'aceita';
            }
        }

?>
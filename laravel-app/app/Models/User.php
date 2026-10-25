<?php
namespace App\Models;

    use Illuminate\Database\Eloquent\Factories\HasFactory;
    use Illuminate\Database\Eloquent\Relations\HasMany;
    use Illuminate\Support\Facades\Storage;
    use Illuminate\Foundation\Auth\User as Authenticatable;
    use Illuminate\Notifications\Notifiable;
    use Laravel\Sanctum\HasApiTokens;
    use OwenIt\Auditing\Auditable as AuditableTrait;
    use OwenIt\Auditing\Contracts\Auditable;

    class User extends Authenticatable implements Auditable
    {
        use HasApiTokens, HasFactory, Notifiable, AuditableTrait;

        // Auditoria: nunca gravar senha nem token de sessão na tabela audits.
        protected $auditExclude = [
            'password',
            'remember_token',
        ];

        // Define os campos que podem ser preenchidos em operações.
        protected $fillable = [
            'name',
            'identificador_publico',
            'email',
            'password',
            'curso',
            'ano',
            'bio',
            'avatar',
        ];

        // Endereço público da foto, enviado junto com o usuário.
        protected $appends = ['avatar_url'];

        // Define os campos que não devem aparecer na serialização do modelo.
        protected $hidden = [
            'password',
            'remember_token',
            // O caminho interno da foto fica oculto: o app recebe avatar_url.
            'avatar',
        ];

        // Define conversões automáticas de tipos para determinados atributos.
        protected function casts(): array
        {
            return [
                'email_verified_at' => 'datetime',
                'password' => 'hashed',
            ];
        }

        // Converte o caminho salvo da foto em um endereço que o app consegue abrir.
        public function getAvatarUrlAttribute(): ?string
        {
            $avatar = $this->attributes['avatar'] ?? null;

            return $avatar ? Storage::disk('public')->url($avatar) : null;
        }

        // Publicações criadas pelo usuário
        public function publicacoes(): HasMany
        {
            return $this->hasMany(Publicacao::class, 'usuario_id');
        }
    }
?>
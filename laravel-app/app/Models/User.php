<?php
namespace App\Models;

    use Illuminate\Database\Eloquent\Factories\HasFactory;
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
        ];

        // Define os campos que não devem aparecer na serialização do modelo.
        protected $hidden = [
            'password',      
            'remember_token',
        ];

        // Define conversões automáticas de tipos para determinados atributos.
        protected function casts(): array
        {
            return [
                'email_verified_at' => 'datetime',
                'password' => 'hashed',
            ];
        }
    }
?>
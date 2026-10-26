<?php
namespace App\Models;

    use Illuminate\Database\Eloquent\Model;
    use OwenIt\Auditing\Auditable as AuditableTrait;
    use OwenIt\Auditing\Contracts\Auditable;

    class Noticia extends Model implements Auditable
    {
        // Auditoria: cada create/update/delete gera um registro na tabela audits.
        use AuditableTrait;

        // Define o nome correto da tabela no PostgreSQL.
        protected $table = 'noticias';

        protected $fillable = [
            'titulo',
            'resumo',
            'imagem_url',
            'categoria',
            'publicado_em',
        ];

        protected function casts(): array
        {
            return [
                'publicado_em' => 'datetime',
            ];
        }
    }
?>

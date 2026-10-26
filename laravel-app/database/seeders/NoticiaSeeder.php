<?php

namespace Database\Seeders;

use App\Models\Noticia;
use Illuminate\Database\Seeder;

// Notícias iniciais da universidade, as mesmas do protótipo do Figma.
// Pode rodar de novo: atualiza pelo título em vez de duplicar.
class NoticiaSeeder extends Seeder
{
    private const NOTICIAS = [
        [
            'titulo' => 'Toledo Prudente abre inscrições para Iniciação Científica 2026',
            'resumo' => 'As inscrições para o PIBIC 2026 estão abertas até 30 de setembro. São 150 vagas com bolsas de R$ 600/mês para alunos de todos os cursos.',
            'imagem_url' => 'https://images.unsplash.com/photo-1541339907198-e08756dedf3f?w=700&h=380&fit=crop&auto=format',
            'categoria' => 'Pesquisa',
            'publicado_em' => '2026-09-02 12:00:00',
        ],
        [
            'titulo' => 'Semana Acadêmica 2026 terá mais de 80 palestras e workshops',
            'resumo' => 'O evento ocorre de 15 a 20 de setembro e contará com especialistas nacionais e internacionais em diversas áreas.',
            'imagem_url' => 'https://images.unsplash.com/photo-1540575467063-178a50c2df87?w=700&h=380&fit=crop&auto=format',
            'categoria' => 'Eventos',
            'publicado_em' => '2026-09-01 12:00:00',
        ],
        [
            'titulo' => 'Biblioteca amplia acervo digital com 50 mil novos títulos',
            'resumo' => 'A biblioteca virtual da Toledo Prudente agora conta com mais de 200 mil títulos disponíveis gratuitamente.',
            'imagem_url' => null,
            'categoria' => 'Biblioteca',
            'publicado_em' => '2026-08-29 12:00:00',
        ],
        [
            'titulo' => 'Alunos de Medicina conquistam 1º lugar no Congresso Paulista de Saúde',
            'resumo' => 'Equipe venceu a categoria de pesquisa clínica com trabalho inovador sobre diabetes tipo 2 em populações jovens.',
            'imagem_url' => 'https://images.unsplash.com/photo-1576091160550-2173dba999ef?w=700&h=380&fit=crop&auto=format',
            'categoria' => 'Conquistas',
            'publicado_em' => '2026-08-27 12:00:00',
        ],
        [
            'titulo' => 'Nova parceria amplia estágios remunerados para Direito',
            'resumo' => 'Mais de 30 vagas de estágio disponíveis para estudantes do 4º ao 5º ano a partir de outubro.',
            'imagem_url' => null,
            'categoria' => 'Estágios',
            'publicado_em' => '2026-08-25 12:00:00',
        ],
    ];

    public function run(): void
    {
        foreach (self::NOTICIAS as $noticia) {
            Noticia::updateOrCreate(['titulo' => $noticia['titulo']], $noticia);
        }
    }
}

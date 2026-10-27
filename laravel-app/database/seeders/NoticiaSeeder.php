<?php

namespace Database\Seeders;

use App\Models\Noticia;
use Illuminate\Database\Seeder;

// Notícias da universidade, tiradas de https://noticias.toledoprudente.edu.br/ (junho de 2024).
// Título e data são os do site; o resumo é um trecho curto da matéria e a capa é a da listagem.
// Pode rodar de novo: atualiza pelo título em vez de duplicar.
class NoticiaSeeder extends Seeder
{
    private const IMAGENS = 'https://web.toledoprudente.edu.br/sistemas/imagens/noticias/';

    private const NOTICIAS = [
        [
            'titulo' => 'Curso de Fisioterapia e Terapia Ocupacional da Toledo Prudente são homenageados pelo CREFITO-3',
            'resumo' => 'Em cerimônia na Câmara Municipal de Presidente Prudente, os cursos foram reconhecidos pelo esforço em manter o ensino de qualidade durante a pandemia de COVID-19.',
            'imagem_url' => self::IMAGENS.'2024-06-26_10-00_Design%20sem%20nome%20(26).png',
            'categoria' => 'Conquistas',
            'publicado_em' => '2024-06-26 13:20:00',
        ],
        [
            'titulo' => 'Alunos da Toledo Prudente já podem se inscrever na 7ª Edição do HackLab',
            'resumo' => 'A competição da Semesp reúne estudantes para resolver desafios reais do Ensino Superior, com premiação de até R$ 10 mil. A final será em São Paulo, de 17 a 19 de setembro.',
            'imagem_url' => self::IMAGENS.'2024-06-20_19-11_1200X675-CapadeNoticias%20c%C3%B3pia.jpg',
            'categoria' => 'Eventos',
            'publicado_em' => '2024-06-20 19:11:00',
        ],
        [
            'titulo' => 'Toledo Prudente Recebe 8° Selo OAB em Brasília',
            'resumo' => 'O Centro Universitário recebeu o 8° Selo OAB Recomenda, que reconhece a qualidade do curso de Direito, em cerimônia realizada em Brasília.',
            'imagem_url' => self::IMAGENS.'2024-06-20_08-02_capa%20de%20not%C3%ADcia%20(1).png',
            'categoria' => 'Conquistas',
            'publicado_em' => '2024-06-20 08:02:00',
        ],
        [
            'titulo' => 'Pós-graduação da Toledo Prudente anuncia novos cursos de Direito',
            'resumo' => 'São cinco especializações com vagas neste semestre, duas delas novas: Direito Notarial e Registral e Planejamento familiar e sucessório. As aulas começam em agosto.',
            'imagem_url' => self::IMAGENS.'2024-06-14_16-45_capa%20de%20not%C3%ADcia.png',
            'categoria' => 'Pós-graduação',
            'publicado_em' => '2024-06-14 16:45:00',
        ],
    ];

    // As cinco notícias do protótipo do Figma, que este seeder semeava antes. São removidas
    // (só estes títulos) para não aparecerem junto das reais em bancos já semeados.
    private const ANTIGAS = [
        'Toledo Prudente abre inscrições para Iniciação Científica 2026',
        'Semana Acadêmica 2026 terá mais de 80 palestras e workshops',
        'Biblioteca amplia acervo digital com 50 mil novos títulos',
        'Alunos de Medicina conquistam 1º lugar no Congresso Paulista de Saúde',
        'Nova parceria amplia estágios remunerados para Direito',
    ];

    public function run(): void
    {
        Noticia::whereIn('titulo', self::ANTIGAS)->delete();

        foreach (self::NOTICIAS as $noticia) {
            Noticia::updateOrCreate(['titulo' => $noticia['titulo']], $noticia);
        }
    }
}

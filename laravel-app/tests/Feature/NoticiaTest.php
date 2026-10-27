<?php

namespace Tests\Feature;

use App\Models\Noticia;
use App\Models\User;
use Database\Seeders\NoticiaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// GET /api/noticias (NoticiaController) e o seeder das notícias da Toledo Prudente.
class NoticiaTest extends TestCase
{
    use RefreshDatabase;

    public function test_lista_as_noticias_mais_recentes_primeiro(): void
    {
        $this->seed(NoticiaSeeder::class);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/noticias')
            ->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('data.0.titulo', 'Curso de Fisioterapia e Terapia Ocupacional da Toledo Prudente são homenageados pelo CREFITO-3')
            ->assertJsonPath('data.0.categoria', 'Conquistas')
            ->assertJsonPath('data.1.categoria', 'Eventos')
            ->assertJsonPath('data.2.titulo', 'Toledo Prudente Recebe 8° Selo OAB em Brasília')
            ->assertJsonPath('data.3.categoria', 'Pós-graduação')
            ->assertJsonPath('per_page', 10)
            ->assertJsonMissingPath('data.4');

        $this->getJson('/api/noticias')
            ->assertJsonPath('data.0.imagem_url', 'https://web.toledoprudente.edu.br/sistemas/imagens/noticias/2024-06-26_10-00_Design%20sem%20nome%20(26).png');
    }

    public function test_pagina_de_10_em_10(): void
    {
        foreach (range(1, 12) as $dia) {
            Noticia::create([
                'titulo' => "Notícia {$dia}",
                'resumo' => 'Resumo',
                'categoria' => 'Eventos',
                'publicado_em' => sprintf('2026-08-%02d 12:00:00', $dia),
            ]);
        }
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/noticias')->assertJsonCount(10, 'data')->assertJsonPath('data.0.titulo', 'Notícia 12');
        $this->getJson('/api/noticias?page=2')->assertJsonCount(2, 'data')->assertJsonPath('data.1.titulo', 'Notícia 1');
    }

    public function test_seeder_pode_rodar_de_novo_sem_duplicar(): void
    {
        $this->seed(NoticiaSeeder::class);
        $this->seed(NoticiaSeeder::class);

        $this->assertDatabaseCount('noticias', 4);
    }

    public function test_seeder_remove_as_noticias_antigas_do_prototipo_e_mantem_as_outras(): void
    {
        foreach (['Semana Acadêmica 2026 terá mais de 80 palestras e workshops', 'Nova parceria amplia estágios remunerados para Direito'] as $titulo) {
            Noticia::create(['titulo' => $titulo, 'resumo' => 'Resumo', 'categoria' => 'Eventos', 'publicado_em' => '2026-09-01 12:00:00']);
        }
        Noticia::create(['titulo' => 'Notícia criada à mão', 'resumo' => 'Resumo', 'categoria' => 'Eventos', 'publicado_em' => '2026-09-01 12:00:00']);

        $this->seed(NoticiaSeeder::class);

        $this->assertDatabaseCount('noticias', 5);
        $this->assertDatabaseHas('noticias', ['titulo' => 'Notícia criada à mão']);
        $this->assertDatabaseMissing('noticias', ['titulo' => 'Semana Acadêmica 2026 terá mais de 80 palestras e workshops']);
        $this->assertDatabaseMissing('noticias', ['titulo' => 'Nova parceria amplia estágios remunerados para Direito']);
    }

    public function test_noticias_exigem_autenticacao(): void
    {
        $this->getJson('/api/noticias')->assertUnauthorized();
    }
}

<?php

namespace Tests\Feature;

use App\Models\Noticia;
use App\Models\User;
use Database\Seeders\NoticiaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// GET /api/noticias (NoticiaController) e o seeder das notícias do protótipo.
class NoticiaTest extends TestCase
{
    use RefreshDatabase;

    public function test_lista_as_noticias_mais_recentes_primeiro(): void
    {
        $this->seed(NoticiaSeeder::class);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/noticias')
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('data.0.titulo', 'Toledo Prudente abre inscrições para Iniciação Científica 2026')
            ->assertJsonPath('data.0.categoria', 'Pesquisa')
            ->assertJsonPath('data.2.imagem_url', null)
            ->assertJsonPath('data.4.categoria', 'Estágios')
            ->assertJsonPath('per_page', 10);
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

        $this->assertDatabaseCount('noticias', 5);
    }

    public function test_noticias_exigem_autenticacao(): void
    {
        $this->getJson('/api/noticias')->assertUnauthorized();
    }
}

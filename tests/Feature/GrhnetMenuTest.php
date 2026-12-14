<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** GRHNET (15/12/2026): link externo de ponto e salário no menu lateral, logo abaixo da Biblioteca, em nova aba. */
class GrhnetMenuTest extends TestCase
{
    use RefreshDatabase;

    public function test_link_do_grhnet_no_menu_abaixo_da_biblioteca(): void
    {
        $u = Usuario::create(['entra_oid' => 'oid-x', 'nome' => 'Ana', 'email' => 'ana@alumbra.com.br', 'ativo' => true]);
        $u->definirPerfis(['operador']);
        $html = $this->actingAs($u->fresh())->get('/oee/integra')->assertOk()->getContent();
        $menu = substr($html, strpos($html, '<nav>'), strpos($html, '</nav>') - strpos($html, '<nav>'));

        $this->assertStringContainsString('href="https://alumbra.dtm.com.br/grhnet/" target="_blank" rel="noopener noreferrer"', $menu);
        $this->assertGreaterThan(strpos($menu, route('biblioteca.index')), strpos($menu, 'grhnet'));
    }
}

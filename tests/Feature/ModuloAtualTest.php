<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Topo das páginas com o módulo da página (pedido do usuário em 11/12/2026). */
class ModuloAtualTest extends TestCase
{
    use RefreshDatabase;

    public function test_topo_mostra_o_modulo_da_pagina(): void
    {
        $u = Usuario::create(['entra_oid' => 'oid-adm', 'nome' => 'Adm', 'email' => 'adm@empresa.com']);
        $u->definirPerfis(['admin_tecnologia', 'admin_producao']);
        $this->actingAs($u->fresh());

        $this->get(route('os.solicitacoes.index'))->assertOk()->assertSee('Módulo Ordens de Serviço')
            ->assertSee('<strong>INTRANET</strong>', false)->assertDontSee('Eficiência Global dos Equipamentos')
            ->assertDontSee('img/alumbra-logo.svg');
        $this->get(route('os.ordens.index'))->assertOk()->assertSee('Módulo Ordens de Serviço');
        $this->get(route('integra.index'))->assertOk()->assertSee('Módulo Integra');
        $this->get(route('cadastros.usuarios.index'))->assertOk()->assertSee('Módulo Segurança');
        $this->get(route('perfil'))->assertOk()->assertSee('Meu perfil')->assertDontSee('Módulo Segurança');
    }
}

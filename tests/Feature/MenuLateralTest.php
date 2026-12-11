<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Menu lateral (pedido do usuário em 30/11/2026): na página inicial todas as seções fechadas; nas outras telas só a
 * seção do módulo da tela aberta (marcada no HTML com data-modulo-atual; o script fecha as demais).
 */
class MenuLateralTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): Usuario
    {
        $u = Usuario::create(['entra_oid' => 'oid-menu', 'nome' => 'Menu', 'email' => 'menu@empresa.com']);
        $u->definirPerfis(['admin_producao', 'admin_tecnologia']);

        return $u->fresh();
    }

    public function test_so_o_modulo_da_tela_fica_aberto_e_na_inicial_nenhum(): void
    {
        $this->actingAs($this->admin());

        $abertas = function (string $url): array {
            preg_match_all('/data-bloco="([^"]+)"\s+data-modulo-atual/', $this->get($url)->assertOk()->getContent(), $m);

            return $m[1];
        };
        // Página inicial (Integra): nenhuma seção marcada (todas fecham).
        $this->get('/oee/integra')->assertOk()->assertSee('class="menu-bloco"', false);
        $this->assertSame([], $abertas('/oee/integra'));
        // Cada tela abre só o seu módulo — inclusive telas internas sem link próprio no menu.
        $this->assertSame(['ordens-servico'], $abertas('/oee/ordens-de-servico/ordens'));
        $this->assertSame(['ordens-servico'], $abertas('/oee/ordens-de-servico/cadastros/ativos/novo'));
        $this->assertSame(['dashboards'], $abertas('/oee/dashboards/timeline'));
        $this->assertSame(['ordens-servico'], $abertas('/oee/admin/maquinas')); // Máquinas também está em Produção; abre Ordens de serviço
        $this->assertSame(['seguranca'], $abertas('/oee/admin/dispositivos-iot'));
        $this->assertSame(['seguranca'], $abertas('/oee/cadastros/logins/usuarios'));

        // A escolha antiga de seções fechadas não é mais lida nem gravada.
        $html = $this->get('/oee/integra')->getContent();
        $this->assertStringNotContainsString("localStorage.setItem('oee-menu-secoes'", $html);
        $this->assertStringContainsString("localStorage.removeItem('oee-menu-secoes')", $html);
    }
}

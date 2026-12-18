<?php

namespace Tests\Feature;

use App\Models\Grupo;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Menus Portaria, Faturamento e Tecnologia só com o PERFIL do módulo (pedido do usuário em 03/12/2026): nem o "*" dos
 * administradores nem grupo/liberação direta abrem sem ele (config oee.permissoes_exigem_perfil).
 */
class PerfisModulosTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(array $perfis, string $email): Usuario
    {
        $u = Usuario::create(['entra_oid' => "oid-{$email}", 'nome' => $email, 'email' => $email, 'ativo' => true]);
        $u->definirPerfis($perfis);

        return $u->fresh();
    }

    public function test_portaria_so_com_o_perfil_portaria(): void
    {
        foreach (['admin_tecnologia', 'admin_producao'] as $perfil) {
            $sem = $this->usuario([$perfil], "{$perfil}@empresa.com");
            $this->assertFalse($sem->pode('portaria_visitas'));
            $this->actingAs($sem)->get(route('portaria.visitas'))->assertForbidden();
            $this->get('/oee/perfil')->assertOk()->assertDontSee('data-bloco="portaria"', false);
        }

        $porteiro = $this->usuario(['portaria'], 'porteiro@empresa.com');
        $this->actingAs($porteiro)->get(route('portaria.visitas'))->assertOk();
        $this->get('/oee/perfil')->assertSee('data-bloco="portaria"', false);
        // Relatório por grupo continua valendo, mas só para quem tem o perfil.
        $this->assertFalse($porteiro->pode('portaria_visitas_relatorio'));
        $grupo = Grupo::create(['nome' => 'Relatórios da portaria', 'ativo' => true]);
        $grupo->definirPermissoes(['portaria_visitas_relatorio']);
        $grupo->usuarios()->attach($porteiro->id);
        $this->assertTrue($porteiro->fresh()->pode('portaria_visitas_relatorio'));
        $semPerfil = $this->usuario(['operador'], 'gerente@empresa.com');
        $grupo->usuarios()->attach($semPerfil->id);
        $this->assertFalse($semPerfil->fresh()->pode('portaria_visitas_relatorio'));
    }

    public function test_faturamento_so_com_o_perfil_faturamento(): void
    {
        $adminTi = $this->usuario(['admin_tecnologia'], 'ti@empresa.com');
        $this->actingAs($adminTi)->get(route('faturamento.pedidos.index'))->assertForbidden();
        $this->get('/oee/perfil')->assertDontSee('data-bloco="faturamento"', false);

        // Permissão por grupo sem o perfil: não abre.
        $vendas = $this->usuario(['operador'], 'vendas@empresa.com');
        $grupo = Grupo::create(['nome' => 'Vendas', 'ativo' => true]);
        $grupo->definirPermissoes(['faturamento_pedidos', 'faturamento_etapas']);
        $grupo->usuarios()->attach($vendas->id);
        $this->actingAs($vendas->fresh())->get(route('faturamento.pedidos.index'))->assertForbidden();

        $faturamento = $this->usuario(['faturamento'], 'fat@empresa.com');
        $this->assertTrue($faturamento->pode('faturamento_pedidos') && $faturamento->pode('faturamento_etapas'));
        $this->assertFalse($faturamento->pode('ordens_producao'));
        $this->actingAs($faturamento)->get('/oee/perfil')->assertOk()->assertSee('data-bloco="faturamento"', false);
    }

    public function test_aba_tecnologia_so_do_administrador_de_tecnologia(): void
    {
        foreach (['mantenedor_tecnologia', 'admin_producao', 'admin_ferramentaria'] as $perfil) {
            $u = $this->usuario([$perfil], "{$perfil}@empresa.com");
            $this->assertFalse($u->pode('inventario_ti'), $perfil);
            // Bloco Tecnologia para todos desde 18/12/2026 ("Meus equipamentos"), mas sem o inventário.
            $this->actingAs($u)->get('/oee/perfil')->assertOk()->assertDontSee('href="'.route('inventario-ti.index').'"', false);
        }
        $adminTi = $this->usuario(['admin_tecnologia'], 'ti@empresa.com');
        $this->assertTrue($adminTi->pode('inventario_ti'));
        $this->actingAs($adminTi)->get('/oee/perfil')->assertSee('data-bloco="tecnologia"', false)->assertSee('href="'.route('inventario-ti.index').'"', false);
    }

    public function test_perfil_faturamento_no_cadastro_do_usuario(): void
    {
        $adminTi = $this->usuario(['admin_tecnologia'], 'ti@empresa.com');
        $outro = $this->usuario(['operador'], 'outro@empresa.com');
        $this->actingAs($adminTi)->get(route('cadastros.usuarios.edit', $outro))->assertOk()
            ->assertSee('unidade-faturamento', false)->assertSee('value="faturamento"', false);
        $this->put(route('cadastros.usuarios.update', $outro), ['perfis' => ['faturamento'], 'ativo' => '1'])->assertRedirect();
        $this->assertSame(['faturamento'], $outro->fresh()->perfisProprios());
    }
}

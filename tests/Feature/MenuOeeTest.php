<?php

namespace Tests\Feature;

use App\Models\Usuario;
use App\Support\MenuOee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Módulo OEE do menu (21/12/2026): Dashboards + Produção num bloco, com submódulos; os acessos não mudam. */
class MenuOeeTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(array $perfis, string $email): Usuario
    {
        $u = Usuario::create(['entra_oid' => "oid-{$email}", 'nome' => 'Fulano', 'email' => $email]);
        $u->definirPerfis($perfis);

        return $u->fresh();
    }

    /** @return array<string, list<string>> submódulo => rotas */
    private function menu(Usuario $u): array
    {
        return collect(MenuOee::submodulos($u))->mapWithKeys(fn ($s) => [$s['titulo'] => array_column($s['itens'], 'rota')])->all();
    }

    public function test_administrador_ve_os_quatro_submodulos_com_todas_as_paginas(): void
    {
        $m = $this->menu($this->usuario(['admin_producao'], 'adm@empresa.com'));
        $this->assertSame(['Dashboards', 'Produção', 'Relatórios', 'Cadastros'], array_keys($m));
        $this->assertSame(['estruturas.index', 'roteiros.index', 'ferramentas.index'], array_slice($m['Produção'], -3));
        $this->assertSame(['falta-produtos.relatorio', 'calculadora'], $m['Relatórios']);
        $this->assertSame(['admin.maquinas.index', 'admin.estrutura', 'admin.calendarios.index', 'admin.legendas.index', 'operadores.index', 'mao-de-obra.index'], $m['Cadastros']);
    }

    public function test_cada_link_segue_a_permissao_de_antes_e_submodulo_vazio_some(): void
    {
        $op = $this->usuario(['operador'], 'op@empresa.com');
        $m = $this->menu($op);
        foreach ($m as $rotas) {
            foreach ($rotas as $rota) {
                // todo link do menu abre para ele (o mesmo middleware da rota)
                $this->actingAs($op)->get(route($rota))->assertOk();
            }
        }
        $this->assertArrayNotHasKey('Cadastros', $m); // operador não é administrador: sem os cadastros
        $this->actingAs($op)->get('/oee/integra')->assertSee('OEE')->assertDontSee('Plantas e linhas');

        // Sem perfil: nenhum submódulo (o bloco OEE nem aparece).
        $this->assertSame([], $this->menu($this->usuario([], 'nada@empresa.com')));
    }
}

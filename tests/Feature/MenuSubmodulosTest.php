<?php

namespace Tests\Feature;

use App\Models\Usuario;
use App\Support\MenuOrdensServico;
use App\Support\MenuSubmodulos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Submódulos nos demais blocos do menu (21/12/2026, como no módulo OEE): páginas separadas por tipo; acessos iguais. */
class MenuSubmodulosTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(array $perfis, string $email): Usuario
    {
        $u = Usuario::create(['entra_oid' => "oid-{$email}", 'nome' => 'Fulano', 'email' => $email]);
        $u->definirPerfis($perfis);

        return $u->fresh();
    }

    /** @return array<string, list<string>> submódulo => rótulos */
    private function mapa(array $submodulos): array
    {
        return collect($submodulos)->mapWithKeys(fn ($s) => [$s['titulo'] => array_column($s['itens'], 'rotulo')])->all();
    }

    public function test_seguranca_separada_por_tipo_e_todo_link_abre(): void
    {
        $ti = $this->usuario(['admin_tecnologia'], 'ti@empresa.com');
        $m = $this->mapa(MenuSubmodulos::submodulos($ti, 'seguranca'));
        $this->assertSame(['Usuários e grupos', 'Controle de acessos', 'APIs', 'Cadastros', 'Sistema e integrações', 'Importações'], array_keys($m));
        $this->assertSame(['Dispositivos IoT', 'Centros de custo'], $m['Cadastros']);

        foreach (MenuSubmodulos::BLOCOS as $bloco => $titulo) {
            foreach (MenuSubmodulos::submodulos($ti, $bloco) as $sub) {
                foreach ($sub['itens'] as $item) {
                    if (isset($item['rota'])) {
                        $this->actingAs($ti)->get(route($item['rota']))->assertSuccessful();
                    }
                }
            }
        }
        $this->actingAs($ti)->get('/oee/integra')->assertOk()->assertSee('Controle de acessos')->assertSee('Sistema e integrações');
    }

    public function test_blocos_de_chamados_com_submodulos_e_mesmos_itens(): void
    {
        $adm = $this->usuario(['admin_producao'], 'adm@empresa.com');
        $subs = MenuOrdensServico::submodulos($adm, 'manutencao');
        $this->assertSame(['Dashboards', 'Chamados', 'Materiais e estoque', 'Relatórios', 'Cadastros'], array_column($subs, 'titulo'));
        // Os mesmos itens de antes, só agrupados.
        $this->assertEqualsCanonicalizing(array_column(MenuOrdensServico::itens($adm, 'manutencao'), 'rota'),
            collect($subs)->flatMap(fn ($s) => array_column($s['itens'], 'rota'))->all());
        $this->assertSame(['Solicitações (SS)', 'Ordens de serviço', 'Apontar horas', 'Preventivas (PAMP)'], $this->mapa($subs)['Chamados']);
    }

    public function test_quem_nao_tem_acesso_nao_ve_o_bloco_e_rh_continua_para_todos(): void
    {
        $op = $this->usuario(['operador'], 'op@empresa.com');
        $this->assertSame([], MenuSubmodulos::submodulos($op, 'seguranca'));
        $this->assertSame([], MenuSubmodulos::submodulos($op, 'compras'));
        // Administrador de Tecnologia tem "Fornecedores das notas", mas sem o perfil Portaria o bloco não aparece (como antes).
        $this->assertSame([], MenuSubmodulos::submodulos($this->usuario(['admin_tecnologia'], 'ti2@empresa.com'), 'portaria'));

        $rh = $this->mapa(MenuSubmodulos::submodulos($op, 'recursos-humanos'));
        $this->assertSame(['Para o colaborador', 'Documentos e portais'], array_keys($rh));
        $this->assertContains('GRHNET', $rh['Documentos e portais']);
        $this->actingAs($op)->get('/oee/integra')->assertOk()->assertSee('Para o colaborador')->assertSee('GRHNET');
    }
}

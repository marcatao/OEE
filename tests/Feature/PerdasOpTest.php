<?php

namespace Tests\Feature;

use App\Models\Grupo;
use App\Models\Linha;
use App\Models\Maquina;
use App\Models\OrdemProducao;
use App\Models\PerdaOp;
use App\Models\Planta;
use App\Models\ProdutoProtheus;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Aba "Apontamento de perdas" da tela da OP (pedido do usuário em 24/11/2026). */
class PerdasOpTest extends TestCase
{
    use RefreshDatabase;

    private OrdemProducao $op;

    private Maquina $maquina;

    protected function setUp(): void
    {
        parent::setUp();
        ProdutoProtheus::create(['b1_filial' => '', 'b1_cod' => 'PA1', 'b1_desc' => 'TAMPA 28MM', 'b1_um' => 'UN', 'b1_peso' => 0.0125, 'd_e_l_e_t_' => ' ']);
        $linha = Linha::create(['planta_id' => Planta::create(['codigo' => 'P', 'nome' => 'Planta'])->id, 'codigo' => 'L', 'nome' => 'Linha']);
        $this->maquina = Maquina::create(['codigo' => 'INJ-01', 'nome' => 'Injetora 01', 'linha_id' => $linha->id, 'ativo' => false]);
        $this->op = OrdemProducao::create(['numero' => '00010001001', 'c2_num' => '000100', 'c2_item' => '01', 'c2_sequen' => '001',
            'c2_produto' => 'PA1', 'c2_datrf' => '', 'status' => 'aberta', 'd_e_l_e_t_' => ' ', 'r_e_c_n_o_' => 1, 'c2_quant' => 1000, 'c2_perda' => 3]);
    }

    private function usuario(array $perfis, string $nome = 'Ana'): Usuario
    {
        $u = Usuario::create(['entra_oid' => 'oid-'.$nome, 'nome' => $nome, 'email' => mb_strtolower($nome).'@empresa.com']);
        $u->definirPerfis($perfis);

        return $u->fresh();
    }

    public function test_apontar_e_excluir_perdas_na_aba_da_op(): void
    {
        $this->actingAs($this->usuario(['operador']));
        $url = route('ordens-producao.show', $this->op);
        $this->get($url)->assertOk()->assertSee('Apontamento de perdas')->assertSee('data-calculadora-pu="0.0125"', false)
            ->assertSee('Apontar perda');

        // Peso com vírgula (brasileiro): quantidade = 1,25 kg ÷ 0,0125 = 100 peças.
        $this->post(route('perdas-op.store', $this->op), ['defeito' => 'rebarba', 'peso' => '1,25', 'maquina_id' => $this->maquina->id, 'turno' => '2', 'dia' => now(config('oee.fuso_exibicao'))->format('Y-m-d'), 'observacao' => 'Rebarba'])
            ->assertRedirect($url.'#aba-perdas')->assertSessionHas('ok', fn ($m) => str_contains($m, '100 pç'));
        $this->post(route('perdas-op.store', $this->op), ['defeito' => 'rebarba', 'quantidade' => '20', 'maquina_id' => $this->maquina->id, 'turno' => '1'])->assertRedirect();
        $this->post(route('perdas-op.store', $this->op), ['defeito' => 'rebarba', 'quantidade' => '9', 'maquina_id' => $this->maquina->id])->assertSessionHasErrors('turno'); // turno obrigatório no portal
        $this->assertSame(2, PerdaOp::where('quantidade', 100)->sole()->turno);
        $this->post(route('perdas-op.store', $this->op), ['defeito' => 'rebarba', 'quantidade' => '9', 'turno' => '1'])->assertSessionHasErrors('maquina_id'); // máquina obrigatória
        $perda = PerdaOp::where('quantidade', 20)->sole();
        $this->assertEqualsWithDelta(0.25, $perda->peso, 0.0001);
        $this->assertEquals(120, $this->op->fresh()->quantidade_perda);
        $this->assertEquals(3, $this->op->fresh()->c2_perda); // o C2_PERDA do Protheus não muda

        // Outro usuário exclui: sai do total, fica na lista como "Excluído por".
        $this->actingAs($this->usuario(['operador'], 'Bruno'));
        $this->delete(route('perdas-op.destroy', $perda))->assertRedirect($url.'#aba-perdas');
        $this->assertEquals(100, $this->op->fresh()->quantidade_perda);
        $this->assertNotNull($perda->fresh()->excluido_em);
        $this->get($url)->assertSee('Excluído por Bruno')->assertSee('perda-excluida', false)
            ->assertSee('Perda da OP')->assertSee('href="#aba-perdas"', false)->assertSee('1,25 kg · 10,0% da OP'); // cartão na aba OP

        // Dia no futuro e nada informado: recusa, com a mensagem na aba.
        $this->post(route('perdas-op.store', $this->op), ['defeito' => 'rebarba', 'quantidade' => '5', 'maquina_id' => $this->maquina->id, 'turno' => '1', 'dia' => now()->addDays(2)->format('Y-m-d')])->assertSessionHasErrors('dia');
        $this->post(route('perdas-op.store', $this->op), ['defeito' => 'rebarba', 'quantidade' => '', 'peso' => '', 'maquina_id' => $this->maquina->id, 'turno' => '1'])->assertSessionHasErrors('quantidade');
    }

    /** Defeito da lista fixa no lugar da observação (08/12/2026); as perdas antigas ficam em branco. */
    public function test_defeito_da_lista_obrigatorio_e_perdas_antigas_em_branco(): void
    {
        $operador = $this->usuario(['operador']);
        // Perda antiga (antes da lista): sem defeito, só a observação digitada — continua como está.
        $antiga = PerdaOp::create(['ordem_producao_id' => $this->op->id, 'maquina_id' => $this->maquina->id, 'dia' => '2026-11-20',
            'quantidade' => 7, 'origem' => 'portal', 'observacao' => 'bolha no canto', 'turno' => 1]);
        $this->assertNull($antiga->fresh()->defeito);

        $this->actingAs($operador);
        $url = route('ordens-producao.show', $this->op);
        $this->get($url)->assertOk()->assertSee('name="defeito"', false)->assertSee('Marca d&#039;água', false)->assertSee('Dispersão do material')
            ->assertDontSee('name="observacao"', false)->assertSee('bolha no canto'); // a observação antiga aparece na lista
        $this->assertCount(16, PerdaOp::DEFEITOS);

        $dados = ['quantidade' => '3', 'maquina_id' => $this->maquina->id, 'turno' => '1'];
        $this->post(route('perdas-op.store', $this->op), $dados)->assertSessionHasErrors('defeito');
        $this->post(route('perdas-op.store', $this->op), $dados + ['defeito' => 'inventado'])->assertSessionHasErrors('defeito');
        $this->post(route('perdas-op.store', $this->op), $dados + ['defeito' => 'marca_extrator'])->assertRedirect($url.'#aba-perdas')
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'Marca de extrator'));
        $nova = PerdaOp::where('quantidade', 3)->sole();
        $this->assertSame(['marca_extrator', 'Marca de extrator'], [$nova->defeito, $nova->rotuloDefeito()]);
        $this->assertNull($antiga->fresh()->defeito); // nada mexeu no histórico
        $this->get($url)->assertSee('Marca de extrator');
    }

    public function test_sem_permissao_ve_a_lista_mas_nao_aponta(): void
    {
        $u = $this->usuario(['solicitante_manutencao'], 'Carla');
        $grupo = Grupo::create(['nome' => 'Consulta OP', 'ativo' => true]);
        $grupo->definirPermissoes(['ordens_producao']);
        $grupo->usuarios()->attach($u->id);
        $this->actingAs($u->fresh());
        $this->assertFalse(auth()->user()->pode('perdas_op'));
        $this->get(route('ordens-producao.show', $this->op))->assertOk()->assertSee('Apontamento de perdas')->assertDontSee('Apontar perda');
        $this->post(route('perdas-op.store', $this->op), ['quantidade' => '5'])->assertForbidden();
    }
}

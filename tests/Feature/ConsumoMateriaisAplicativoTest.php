<?php

namespace Tests\Feature;

use App\Models\ConsumoMaterial;
use App\Models\Linha;
use App\Models\Maquina;
use App\Models\OrdemProducao;
use App\Models\Planta;
use App\Models\ProdutoProtheus;
use App\Models\Usuario;
use App\Services\Aplicativo\LoginAplicativo;
use App\Support\JornadaSemanal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CalendarioDeTeste;
use Tests\Concerns\IotDeTeste;
use Tests\TestCase;

/** Aplicativo › Máquinas › "Apontar consumo" (antes o papel "Requisição de Material"; pedido do usuário em 07/12/2026). */
class ConsumoMateriaisAplicativoTest extends TestCase
{
    use CalendarioDeTeste;
    use IotDeTeste;
    use RefreshDatabase;

    private const VERIFICADOR = 'segredo-do-app-com-pelo-menos-quarenta-e-tres-caracteres-123';

    private Maquina $maquina;

    private OrdemProducao $op;

    protected function setUp(): void
    {
        parent::setUp();
        $linha = Linha::create(['planta_id' => Planta::create(['codigo' => 'P', 'nome' => 'Planta'])->id, 'codigo' => 'L', 'nome' => 'Linha 1']);
        // Dois turnos de segunda a sexta: T1 06:00–14:00 e T2 14:00–22:00.
        $turnos = array_fill_keys([1, 2, 3, 4, 5], [1 => ['06:00', '14:00'], 2 => ['14:00', '22:00']]);
        $this->maquina = Maquina::create(['codigo' => 'INJ-01', 'nome' => 'Injetora 01', 'linha_id' => $linha->id, 'ativo' => true]
            + $this->jornadaGravada() + JornadaSemanal::colunasDosTurnos($turnos) + $this->iotGravado());
        $this->op = OrdemProducao::create(['numero' => '00010001001', 'c2_num' => '000100', 'c2_item' => '01', 'c2_sequen' => '001',
            'c2_produto' => 'PA1', 'c2_datrf' => '', 'status' => 'aberta', 'd_e_l_e_t_' => ' ', 'r_e_c_n_o_' => 1, 'c2_quant' => 1000]);
        foreach ([['MP1', 'POLIPROPILENO', 'MP', 'KG'], ['MB1', 'MASTER AZUL', 'MP', 'KG'], ['MOD1', 'MAO DE OBRA', 'MO', 'H']] as [$cod, $desc, $tipo, $um]) {
            ProdutoProtheus::create(['b1_filial' => '', 'b1_cod' => $cod, 'b1_desc' => $desc, 'b1_tipo' => $tipo, 'b1_um' => $um, 'd_e_l_e_t_' => ' ']);
        }
        $rec = 0;
        foreach ([['MP1', '001', 60, 40], ['MP1', '002', 40, 40], ['MB1', '', 3, 3], ['MOD1', '', 5, 5]] as [$cod, $trt, $ori, $saldo]) {
            DB::table('empenhos_op')->insert(['d4_filial' => '', 'op_numero' => $this->op->numero, 'd4_op' => $this->op->numero, 'd4_cod' => $cod,
                'd4_trt' => $trt, 'd4_local' => '01', 'd4_data' => '20261101', 'd4_qtdeori' => $ori, 'd4_quant' => $saldo, 'd_e_l_e_t_' => ' ', 'r_e_c_n_o_' => ++$rec]);
        }
        $this->maquina->update(['ordem_producao_id' => $this->op->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function token(Usuario $usuario): string
    {
        $login = app(LoginAplicativo::class);

        return $login->trocarCodigo($login->criarCodigo($usuario, LoginAplicativo::desafioDe(self::VERIFICADOR)), self::VERIFICADOR, null, null)['token'];
    }

    private function api(string $token, string $metodo, string $url, array $dados = [])
    {
        return $this->json($metodo, '/api/app/'.$url, $dados, ['Authorization' => 'Bearer '.$token]);
    }

    /** Relógio em 17/11/2026 (terça), no horário local informado. */
    private function travar(string $hora): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-17 '.$hora, config('oee.fuso_exibicao'))->utc());
    }

    public function test_apontar_consumo_por_turno_resumo_e_excluir_sem_apagar(): void
    {
        $operador = Usuario::create(['entra_oid' => 'op', 'nome' => 'Operador Um', 'email' => 'op@alumbra.com.br', 'perfil' => 'operador']);
        $token = $this->token($operador);

        // Produtos = empenho da OP atual, um por código, sem a mão de obra (B1_TIPO MO).
        $this->travar('10:00');
        $r = $this->api($token, 'GET', "maquinas/{$this->maquina->id}/consumos")->assertOk();
        $this->assertSame(['MB1', 'MP1'], array_column($r->json('produtos'), 'produto'));
        $this->assertEquals([100, 80], [$r->json('produtos.1.empenhado'), $r->json('produtos.1.saldo')]);
        $this->assertSame([1, 'Operador Um', '00010001001', false], [$r->json('turno_agora'), $r->json('responsavel'), $r->json('op.numero'), $r->json('protheus.disponivel')]);

        // Turno 1 (10:00): material + master + aditivo + moído.
        $this->api($token, 'POST', "maquinas/{$this->maquina->id}/consumos", ['itens' => [
            ['produto' => 'MP1', 'consumo_material' => 25.5, 'consumo_master' => 1, 'consumo_aditivo' => 0.5, 'consumo_moido' => 3],
            ['produto' => 'MB1'], // nada informado: ignorado
        ], 'observacao' => 'Início da OP'])->assertCreated();
        // Turno 2 (15:00) com as saídas.
        $this->travar('15:00');
        $r = $this->api($token, 'POST', "maquinas/{$this->maquina->id}/consumos", ['itens' => [
            ['produto' => 'MP1', 'consumo_material' => 20, 'descarte' => 2, 'moido_gerado' => 1.5, 'sobra_final' => 4],
            ['produto' => 'MB1', 'consumo_master' => 0.8],
        ]])->assertCreated();
        $mp1 = collect($r->json('resumo'))->firstWhere('produto', 'MP1');
        $this->assertEquals([30, 20, 0, 50, 2, 1.5, 4, 42.5], [$mp1['turno_1'], $mp1['turno_2'], $mp1['outros'], $mp1['consumo'],
            $mp1['descarte'], $mp1['moido_gerado'], $mp1['sobra_final'], $mp1['liquido']]);
        $this->assertEquals(0.8, collect($r->json('resumo'))->firstWhere('produto', 'MB1')['liquido']);

        $c = ConsumoMaterial::orderBy('id')->first();
        $this->assertSame([1, 'manutencao', $operador->id, '2026-11-17'], [$c->turno, $c->unidade, (int) $c->criado_por_id, $c->dia->format('Y-m-d')]);
        $this->assertSame(2, ConsumoMaterial::orderByDesc('id')->first()->turno);

        // Fora de turno (23:00) entra em "outros".
        $this->travar('23:00');
        $r = $this->api($token, 'POST', "maquinas/{$this->maquina->id}/consumos", ['itens' => [['produto' => 'MP1', 'consumo_moido' => 5]]])->assertCreated();
        $this->assertEquals([5, 47.5], [collect($r->json('resumo'))->firstWhere('produto', 'MP1')['outros'], collect($r->json('resumo'))->firstWhere('produto', 'MP1')['liquido']]);

        // Excluir não apaga: sai do resumo e a lista mostra quem excluiu.
        $id = $r->json('apontamentos.0.id');
        $r = $this->api($token, 'DELETE', "consumos/{$id}")->assertOk();
        $this->assertEquals(42.5, collect($r->json('resumo'))->firstWhere('produto', 'MP1')['liquido']);
        $this->assertSame([true, 'Operador Um'], [$r->json('apontamentos.0.excluido'), $r->json('apontamentos.0.excluido_por')]);
        $this->assertSame(3, ConsumoMaterial::count());
        $this->api($token, 'DELETE', "consumos/{$id}")->assertStatus(422);

        // Recusas: produto fora do empenho (a mão de obra também), nada informado, negativo.
        $this->api($token, 'POST', "maquinas/{$this->maquina->id}/consumos", ['itens' => [['produto' => 'MOD1', 'consumo_material' => 1]]])
            ->assertStatus(422)->assertJsonValidationErrors('itens');
        $this->api($token, 'POST', "maquinas/{$this->maquina->id}/consumos", ['itens' => [['produto' => 'XYZ', 'consumo_material' => 1]]])->assertStatus(422);
        $this->api($token, 'POST', "maquinas/{$this->maquina->id}/consumos", ['itens' => [['produto' => 'MP1']]])->assertStatus(422);
        $this->api($token, 'POST', "maquinas/{$this->maquina->id}/consumos", ['itens' => [['produto' => 'MP1', 'descarte' => -1]]])->assertStatus(422);

        // Máquina sem OP: lista vazia e recusa gravar.
        $this->maquina->update(['ordem_producao_id' => null]);
        $this->api($token, 'GET', "maquinas/{$this->maquina->id}/consumos")->assertOk()->assertJsonPath('op', null)->assertJsonCount(0, 'produtos');
        $this->api($token, 'POST', "maquinas/{$this->maquina->id}/consumos", ['itens' => [['produto' => 'MP1', 'consumo_material' => 1]]])
            ->assertStatus(422)->assertJsonValidationErrors('itens');
    }

    public function test_so_operador_e_so_maquina_da_unidade_dele(): void
    {
        $mantenedor = Usuario::create(['entra_oid' => 'mt', 'nome' => 'Mantenedor', 'email' => 'mt@alumbra.com.br']);
        $mantenedor->definirPerfis(['mantenedor_producao']);
        $this->api($this->token($mantenedor->fresh()), 'GET', "maquinas/{$this->maquina->id}/consumos")->assertForbidden();

        // O operador é da Manutenção: máquina de outra unidade não existe para ele (nem para gravar).
        $operador = Usuario::create(['entra_oid' => 'op', 'nome' => 'Operador', 'email' => 'op@alumbra.com.br', 'perfil' => 'operador']);
        $token = $this->token($operador);
        $this->maquina->update(['unidade' => 'tecnologia']);
        $this->api($token, 'GET', "maquinas/{$this->maquina->id}/consumos")->assertNotFound();
        $this->api($token, 'POST', "maquinas/{$this->maquina->id}/consumos", ['itens' => [['produto' => 'MP1', 'consumo_material' => 1]]])->assertNotFound();
        $this->assertSame(0, ConsumoMaterial::withoutGlobalScopes()->count());
    }
}

<?php

namespace Tests\Feature;

use App\Models\FiltroUsuario;
use App\Models\Grupo;
use App\Models\PedidoVenda;
use App\Models\Usuario;
use App\Services\Assistente\FerramentasAssistente;
use App\Services\Faturamento\EtapasPedidoVenda;
use App\Services\Protheus\SincronizadorProtheus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Faturamento › Pedidos de venda com o WMS: o cálculo (etapas por parte de item, movimento do dia, produtividade e
 * tempos) é SÓ da procedure dbo.sp_calcular_etapas_pedidos_venda (SQL Server). Aqui as tabelas compiladas são gravadas
 * direto, como a procedure gravaria, e os testes conferem o que as telas e o assistente leem, as permissões, a
 * página do pedido (SC9 → D12 → DCU → notas) e que as regras do usuário estão na procedure.
 */
class PedidosVendaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-16 15:00', 'UTC'));
        config(['oee.fuso_exibicao' => 'America/Sao_Paulo']);
        // O portal nunca lê o Protheus: uma conexão quebrada não pode atrapalhar nada desta tela.
        config(['database.connections.protheus' => ['driver' => 'sqlsrv', 'host' => 'nao-existe.invalid', 'database' => 'x']]);

        // Pedido 094734 (como o exemplo do usuário): item 01 todo separado e em conferência; item 18 parte em separação
        // (D12 a executar) e parte em carteira; item 02 aguardando faltas. Pedido 094800: faturado em dezembro.
        foreach ([
            ['094734', '01', '85734', 15, 0, 4.22], ['094734', '18', '81271', 4, 0, 190.62], ['094734', '02', '85526', 20, 0, 3.37],
            ['094800', '01', '85400', 10, 10, 6.80],
        ] as $i => [$num, $item, $prod, $qtd, $ent, $preco]) {
            PedidoVenda::create(['c5_filial' => '010101', 'c5_num' => $num, 'c5_tipo' => 'N', 'c5_cliente' => '32097', 'c5_lojacli' => '01',
                'cliente_nome' => $num === '094734' ? 'METALURGICA ABC' : 'DISTRIBUIDORA SUL', 'c5_emissao' => '20261214', 'c6_item' => $item,
                'c6_produto' => $prod, 'c6_descri' => 'Produto '.$prod, 'c6_um' => 'PC', 'c6_qtdven' => $qtd, 'c6_qtdent' => $ent,
                'c6_prcven' => $preco, 'c6_valor' => $qtd * $preco, 'c6_entreg' => '20261220', 'c6_oper' => '01',
                'situacao' => $ent >= $qtd ? 'faturado' : 'aberto', 'r_e_c_n_o_' => 100 + $i]);
        }
        DB::table('pedidos_venda_liberacoes')->insert([
            ['c9_filial' => '010101', 'c9_pedido' => '094734', 'c9_item' => '01', 'c9_sequen' => '01', 'c9_produto' => '85734', 'c9_qtdlib' => 15,
                'c9_prcven' => 4.22, 'c9_datalib' => '20261215', 'c9_blwms' => '05', 'c9_iddcf' => '9DRLUJ', 'c9_carga' => '', 'c9_nfiscal' => '',
                'c5_emissao' => '20261214', 'r_e_c_n_o_' => 697948],
            ['c9_filial' => '010101', 'c9_pedido' => '094734', 'c9_item' => '18', 'c9_sequen' => '01', 'c9_produto' => '81271', 'c9_qtdlib' => 2,
                'c9_prcven' => 190.62, 'c9_datalib' => '20261216', 'c9_blwms' => '01', 'c9_iddcf' => '9DRQP3', 'c9_carga' => '', 'c9_nfiscal' => '',
                'c5_emissao' => '20261214', 'r_e_c_n_o_' => 698537],
        ]);
        DB::table('pedidos_venda_wms')->insert([
            ['d12_filial' => '010101', 'd12_doc' => '094734', 'd12_serie' => '01', 'd12_produt' => '85734', 'd12_iddcf' => '9DRLUJ', 'd12_idmov' => '0002897967',
                'd12_status' => '1', 'd12_servic' => '001', 'd12_tarefa' => '002', 'd12_ativid' => '011', 'd12_ordati' => '01', 'd12_qtdori' => 15,
                'd12_qtdmov' => 15, 'd12_dtgera' => '20261215', 'd12_hrgera' => '10:25:01', 'd12_datini' => '20261216', 'd12_horini' => '07:06:11',
                'd12_datfim' => '20261216', 'd12_horfim' => '07:06:32', 'd12_rechum' => '000067', 'recurso_nome' => 'JOAO SEPARADOR',
                'd12_endori' => '1A07P101', 'd12_enddes' => 'DOCA01', 'c5_emissao' => '20261214', 'r_e_c_n_o_' => 1243038],
            ['d12_filial' => '010101', 'd12_doc' => '094734', 'd12_serie' => '18', 'd12_produt' => '81271', 'd12_iddcf' => '9DRQP3', 'd12_idmov' => '0002900919',
                'd12_status' => '4', 'd12_servic' => '001', 'd12_tarefa' => '002', 'd12_ativid' => '011', 'd12_ordati' => '01', 'd12_qtdori' => 2,
                'd12_qtdmov' => 0, 'd12_dtgera' => '20261216', 'd12_hrgera' => '07:59:05', 'd12_datini' => '', 'd12_horini' => '', 'd12_datfim' => '',
                'd12_horfim' => '', 'd12_rechum' => '', 'recurso_nome' => '', 'd12_endori' => '1E21P304', 'd12_enddes' => 'DOCA01',
                'c5_emissao' => '20261214', 'r_e_c_n_o_' => 1244294],
        ]);
        DB::table('pedidos_venda_volumes')->insert(['dcu_filial' => '010101', 'dcu_pedido' => '094734', 'dcu_codmnt' => '000010', 'dcu_codvol' => 'VOL0001',
            'dcu_datini' => '20261216', 'dcu_horini' => '08:00:00', 'dcu_datfim' => '', 'dcu_horfim' => '', 'dcu_operad' => '000090',
            'dcu_nomope' => 'MARIA EMBALADORA', 'dcu_stconf' => '1', 'dcu_origem' => '1', 'c5_emissao' => '20261214', 'r_e_c_n_o_' => 5001]);
        // Faturado: a nota vem da própria liberação (C9_NFISCAL); a SD2 não é lida.
        DB::table('pedidos_venda_liberacoes')->insert(['c9_filial' => '010101', 'c9_pedido' => '094800', 'c9_item' => '01', 'c9_sequen' => '01',
            'c9_produto' => '85400', 'c9_qtdlib' => 10, 'c9_prcven' => 6.8, 'c9_datalib' => '20261214', 'c9_blwms' => '05', 'c9_iddcf' => '9DRZZ1',
            'c9_carga' => '', 'c9_nfiscal' => '000123456', 'c9_serienf' => '1', 'c5_emissao' => '20261214', 'r_e_c_n_o_' => 698999]);

        // O que a procedure de etapas gravaria.
        foreach ([
            ['094734', '01', 'conferencia', 15, 63.30, '2026-12-16 11:00:00', ''],
            ['094734', '18', 'separacao', 2, 381.24, '2026-12-16 10:59:05', ''],
            ['094734', '18', 'carteira', 2, 381.24, '2026-12-14 03:00:00', ''],
            ['094734', '02', 'aguardando_faltas', 20, 67.40, '2026-12-14 12:00:00', ''],
            ['094800', '01', 'faturado', 10, 68.00, '2026-12-15 03:00:00', '20261215'],
            ['094900', '01', 'faturado', 5, 50.00, '2026-11-10 03:00:00', '20261110'], // faturado em novembro: fora do mês
        ] as [$num, $item, $etapa, $qtd, $valor, $desde, $dia]) {
            DB::table('pedidos_venda_partes')->insert(['c5_filial' => '010101', 'c5_num' => $num, 'c6_item' => $item, 'etapa' => $etapa,
                'quantidade' => $qtd, 'valor' => $valor, 'desde' => $desde, 'dia_referencia' => $dia]);
        }
        foreach ([['094734', 'METALURGICA ABC', 'carteira'], ['094800', 'DISTRIBUIDORA SUL', 'faturado']] as [$num, $cliente, $etapa]) {
            DB::table('pedidos_venda_etapas')->insert(['c5_filial' => '010101', 'c5_num' => $num, 'c5_cliente' => '32097', 'c5_lojacli' => '01',
                'cliente_nome' => $cliente, 'c5_emissao' => '20261214', 'etapa' => $etapa, 'valor_total' => 500, 'entrega_prevista' => '20261220']);
        }
        DB::table('pedidos_venda_movimento_dia')->insert([
            ['dia' => '20261215', 'indicador' => 'liberado', 'quantidade' => 15, 'valor' => 63.30, 'pedidos' => 1, 'itens' => 1],
            ['dia' => '20261216', 'indicador' => 'separado', 'quantidade' => 15, 'valor' => 63.30, 'pedidos' => 1, 'itens' => 1],
            ['dia' => '20261216', 'indicador' => 'conferido', 'quantidade' => 15, 'valor' => 63.30, 'pedidos' => 1, 'itens' => 1],
            ['dia' => '20261215', 'indicador' => 'faturado', 'quantidade' => 10, 'valor' => 68.00, 'pedidos' => 1, 'itens' => 1],
        ]);
        DB::table('pedidos_venda_produtividade')->insert([
            ['dia' => '20261216', 'atividade' => 'separacao', 'funcionario' => '000067', 'funcionario_nome' => 'JOAO SEPARADOR', 'quantidade' => 15,
                'valor' => 63.30, 'movimentos' => 1, 'pedidos' => 1, 'itens' => 1, 'minutos' => 1],
            ['dia' => '20261216', 'atividade' => 'embalagem', 'funcionario' => '000090', 'funcionario_nome' => 'MARIA EMBALADORA', 'quantidade' => 0,
                'valor' => 63.30, 'movimentos' => 1, 'pedidos' => 1, 'itens' => 0, 'minutos' => 0],
        ]);
        DB::table('pedidos_venda_tempos')->insert([
            ['c5_filial' => '010101', 'c5_num' => '094734', 'c6_item' => '', 'etapa' => 'carteira', 'inicio' => '2026-12-14 03:00:00', 'fim' => null, 'minutos' => 3600, 'origem' => 'protheus'],
            ['c5_filial' => '010101', 'c5_num' => '094734', 'c6_item' => '', 'etapa' => 'separacao', 'inicio' => '2026-12-15 13:25:01', 'fim' => null, 'minutos' => 1535, 'origem' => 'protheus'],
            ['c5_filial' => '010101', 'c5_num' => '094734', 'c6_item' => '01', 'etapa' => 'separacao', 'inicio' => '2026-12-15 13:25:01', 'fim' => '2026-12-16 10:06:32', 'minutos' => 1241, 'origem' => 'protheus'],
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function usuario(array $permissoes, string $email = 'vendas@empresa.com'): Usuario
    {
        $u = Usuario::create(['entra_oid' => "oid-{$email}", 'nome' => 'Fulano', 'email' => $email]);
        // Faturamento só abre com o PERFIL Faturamento (oee.permissoes_exigem_perfil); o resto vem do grupo.
        $u->definirPerfis(array_intersect($permissoes, ['faturamento_pedidos', 'faturamento_etapas']) ? ['faturamento'] : ['operador']);
        $grupo = Grupo::create(['nome' => 'Grupo '.$email, 'ativo' => true]);
        $grupo->definirPermissoes($permissoes);
        $grupo->usuarios()->attach($u->id);

        return $u->fresh();
    }

    public function test_cartoes_por_parte_de_item_e_lista_com_cliente(): void
    {
        $this->actingAs($this->usuario(['faturamento_pedidos']));
        $r = $this->get('/oee/faturamento/pedidos-de-venda')->assertOk()->assertSee('dezembro de 2026')
            ->assertSee('METALURGICA ABC')->assertSee('DISTRIBUIDORA SUL')->assertDontSee('094900');
        $cartoes = $r->viewData('cartoes');
        // O mesmo pedido 094734 está em 4 etapas (parte de cada item): conta em cada uma.
        $this->assertSame(1, $cartoes['separacao']['pedidos']);
        $this->assertSame(1, $cartoes['carteira']['pedidos']);
        $this->assertSame(1, $cartoes['conferencia']['pedidos']);
        $this->assertSame(1, $cartoes['aguardando_faltas']['pedidos']);
        $this->assertEqualsWithDelta(381.24, $cartoes['separacao']['valor'], 0.001);
        $this->assertSame(1, $cartoes['faturado']['pedidos']); // novembro fica de fora
        $this->assertEqualsWithDelta(68.0, $cartoes['faturado']['valor'], 0.001);

        // Cartão clicado (?etapas[]=separacao, parcial): só os pedidos com parte em separação, com o valor da etapa.
        $this->get('/oee/faturamento/pedidos-de-venda?f=1&etapas[]=separacao&parcial=1')->assertOk()
            ->assertSee('094734')->assertSee('METALURGICA ABC')->assertDontSee('094800')->assertDontSee('<html', false);
        // Busca por cliente e produto; novembro mostra o faturado de novembro.
        $this->get('/oee/faturamento/pedidos-de-venda?f=1&busca=SUL')->assertSee('094800')->assertDontSee('METALURGICA ABC');
        $this->get('/oee/faturamento/pedidos-de-venda?f=1&busca=81271')->assertSee('094734')->assertDontSee('DISTRIBUIDORA SUL');
        $this->get('/oee/faturamento/pedidos-de-venda?f=1&mes=2026-11')->assertSee('novembro de 2026')->assertSee('094900');
    }

    public function test_movimento_do_dia_e_funcionarios(): void
    {
        $this->actingAs($this->usuario(['faturamento_pedidos']));
        $r = $this->get('/oee/faturamento/pedidos-de-venda')->assertOk()
            ->assertSee('Movimento do dia')->assertSee('JOAO SEPARADOR')->assertSee('MARIA EMBALADORA');
        $mov = $r->viewData('movimento');
        $this->assertEqualsWithDelta(63.30, $mov['totais']['separado']['valor'], 0.001);
        $this->assertEqualsWithDelta(68.00, $mov['totais']['faturado']['valor'], 0.001);
        $this->assertCount(31, $mov['dias']);
        $prod = $r->viewData('produtividade');
        $joao = $prod->firstWhere('codigo', '000067');
        $this->assertEqualsWithDelta(15.0, $joao->separado_quantidade, 0.001);
        $this->assertSame(1, $prod->firstWhere('codigo', '000090')->embalado_volumes);
    }

    public function test_pagina_do_pedido_com_sc9_wms_volumes_e_tempos(): void
    {
        $this->actingAs($this->usuario(['faturamento_pedidos']));
        $this->get('/oee/faturamento/pedidos-de-venda/pedido/094734?filial=010101')->assertOk()
            ->assertSee('METALURGICA ABC')
            ->assertSee('9DRLUJ')->assertSee('9DRQP3')               // liberação → serviço do WMS (C9_IDDCF = D12_IDDCF)
            ->assertSee('JOAO SEPARADOR')->assertSee('Executada')->assertSee('A executar')
            ->assertSee('MARIA EMBALADORA')->assertSee('Não conferido')  // volume da DCU
            ->assertSee('Aguardando faltas')->assertSee('Em separação')->assertSee('Em conferência')
            ->assertSee('Tempo em cada etapa')->assertSee('em andamento');
        $this->get('/oee/faturamento/pedidos-de-venda/pedido/094800')->assertOk()->assertSee('000123456'); // nota (C9_NFISCAL)
        $this->get('/oee/faturamento/pedidos-de-venda/pedido/999999')->assertNotFound();
    }

    public function test_filtro_salvo_nao_guarda_o_mes(): void
    {
        $u = $this->usuario(['faturamento_pedidos']);
        $this->actingAs($u)->post('/oee/faturamento/pedidos-de-venda/filtros', ['nome' => 'Separação', 'padrao' => 1, 'f' => 1,
            'mes' => '2026-10', 'etapas' => ['separacao']])->assertRedirect();
        $salvo = FiltroUsuario::where('tela', 'faturamento_pedidos')->firstOrFail();
        $this->assertSame(['etapas' => ['separacao'], 'busca' => ''], $salvo->filtros);
        $this->get('/oee/faturamento/pedidos-de-venda')->assertSee('dezembro de 2026');
        $this->delete("/oee/faturamento/pedidos-de-venda/filtros/{$salvo->id}")->assertRedirect();
        $this->assertSame(0, FiltroUsuario::count());
    }

    public function test_tela_de_etapas_mostra_as_regras_e_recalcula_so_pela_procedure(): void
    {
        $this->actingAs($this->usuario(['faturamento_etapas']));
        $this->get('/oee/faturamento/etapas')->assertOk()->assertSee('C9_BLWMS = 05')->assertSee('DCU_DATINI')
            ->assertSee('Aguardando faltas')->assertSee('Tipos de operação sincronizados');
        // Fora do SQL Server não há procedure: nada muda.
        $this->post('/oee/faturamento/etapas/recalcular')->assertRedirect(route('faturamento.etapas.index'))->assertSessionHas('ok');
        $this->assertSame(0, app(EtapasPedidoVenda::class)->recalcular());
    }

    public function test_sem_permissao_nao_ve(): void
    {
        $this->actingAs($this->usuario(['timeline']));
        $this->get('/oee/faturamento/pedidos-de-venda')->assertForbidden();
        $this->get('/oee/faturamento/pedidos-de-venda/pedido/094734')->assertForbidden();
        $this->get('/oee/faturamento/etapas')->assertForbidden();
    }

    public function test_regras_e_leituras_estao_nas_procedures(): void
    {
        $calc = file_get_contents(database_path('procedures/sp_calcular_etapas_pedidos_venda.sql'));
        foreach (["WHEN l.faturada = 1 THEN 'faturado'", "WHEN l.wms_ok = 1 AND l.transp = 1 THEN 'aguardando_faturamento'",
            "WHEN l.sep_inicio IS NOT NULL AND l.em_conf = 1 THEN 'conferencia'", "WHEN l.wms_ok = 1 THEN 'logistica'",
            "WHEN l.sep_inicio IS NOT NULL THEN 'separacao'", "ELSE 'expedicao'", "'aguardando_faltas' ELSE 'carteira'",
            "LTRIM(RTRIM(l.c9_blwms)) = '05'", 'pedidos_venda_movimento_dia', 'pedidos_venda_produtividade', 'pedidos_venda_tempos'] as $trecho) {
            $this->assertStringContainsString($trecho, $calc);
        }
        $sync = file_get_contents(database_path('procedures/sp_sincronizar_pedidos_venda.sql'));
        foreach (['D12010', 'DCU010', 'DCD010', 'C9.C9_BLWMS', 'C9.C9_IDDCF', 'C9.C9_NFISCAL', 'DATEADD(MONTH, -3',
            'EXEC dbo.sp_calcular_etapas_pedidos_venda @devolver = 0'] as $trecho) {
            $this->assertStringContainsString($trecho, $sync);
        }
        // A SD2 não é lida (a nota é o C9_NFISCAL) e o DCU_NOMOPE (virtual) não é pedido ao Protheus.
        $this->assertStringNotContainsString('SD2010', $sync);
        $this->assertStringNotContainsString('DCU.DCU_NOMOPE', $sync);
        // A sincronização pelo portal só chama a procedure: fora do SQL Server não lê nada (nem tenta o Protheus).
        $s = app(SincronizadorProtheus::class)->sincronizar('pedidos_venda', 'comando');
        $this->assertSame('sucesso', $s->situacao);
        $this->assertSame(0, $s->lidos);
    }

    public function test_nenhum_codigo_do_faturamento_acessa_o_protheus(): void
    {
        $arquivos = array_merge(glob(app_path('Services/Faturamento/*.php')), glob(app_path('Models/Faturamento/*.php')),
            glob(app_path('Http/Controllers/Faturamento/*.php')));
        $this->assertNotEmpty($arquivos);
        foreach ($arquivos as $arquivo) {
            $this->assertDoesNotMatchRegularExpression("/connection\\(\\s*['\"]protheus/", file_get_contents($arquivo), $arquivo);
        }
        $this->assertEmpty(config('protheus.sincronizacoes.pedidos_venda.importador'));
    }

    public function test_assistente_consulta_etapas_movimento_e_funcionarios(): void
    {
        $u = $this->usuario(['faturamento_pedidos', 'assistente']);
        $this->actingAs($u);
        $ferramentas = app(FerramentasAssistente::class);
        $this->assertContains('pedidos_venda', $ferramentas->disponiveis($u));
        $r = $ferramentas->executar($u, 'pedidos_venda', ['etapas' => ['aguardando_faltas']]);
        $this->assertSame('dezembro de 2026', $r['mes']);
        $this->assertSame(['094734'], array_column($r['pedidos'], 'pedido'));
        $this->assertSame(1, collect($r['etapas'])->firstWhere('etapa', 'Em separação')['pedidos']);
        $this->assertEqualsWithDelta(68.0, $r['movimento_do_mes']['faturado']['valor'], 0.001);
        $this->assertEqualsCanonicalizing(['JOAO SEPARADOR', 'MARIA EMBALADORA'], array_column($r['funcionarios'], 'funcionario'));

        $outro = $this->usuario(['assistente'], 'outro@empresa.com');
        $this->actingAs($outro);
        $this->assertNotContains('pedidos_venda', $ferramentas->disponiveis($outro));
    }
}

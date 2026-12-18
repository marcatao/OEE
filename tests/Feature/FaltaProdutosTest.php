<?php

namespace Tests\Feature;

use App\Models\ApontamentoEstado;
use App\Models\FaltaProduto;
use App\Models\FiltroUsuario;
use App\Models\Legenda;
use App\Models\Linha;
use App\Models\Maquina;
use App\Models\OrdemProducao;
use App\Models\Planta;
use App\Models\ProdutoProtheus;
use App\Models\Usuario;
use App\Services\CustoOrdemProducao;
use App\Services\FaltaProdutos\FaltaProdutos;
use App\Services\FaltaProdutos\FiltroFaltaProdutos;
use App\Services\FaltaProdutos\RelatorioFaltasMes;
use App\Services\Protheus\ImportadorFaltasProduto;
use App\Services\Protheus\SincronizadorProtheus;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\IotDeTeste;
use Tests\TestCase;

/**
 * Produção › Falta de produtos: sincronização da ZB5 (pelo PHP no SQLite; no SQL Server, pela procedure), situação da
 * produção de cada produto (em produção, direcionada, com OP, sem OP), filtros, painéis e filtros salvos.
 */
class FaltaProdutosTest extends TestCase
{
    use IotDeTeste;
    use RefreshDatabase;

    private array $ops = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-19 15:00', 'UTC')); // 12:00 em São Paulo
        config(['oee.fuso_exibicao' => 'America/Sao_Paulo']);
        config(['database.connections.protheus' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('protheus');
        Schema::connection('protheus')->create('ZB5', function (Blueprint $t) {
            foreach (ImportadorFaltasProduto::CAMPOS as $c) {
                in_array($c, ['ZB5_QTDSOL', 'ZB5_QTDATE', 'ZB5_VLPED', 'R_E_C_N_O_'], true) ? $t->float($c)->default(0) : $t->string($c)->default('');
            }
        });
        // [recno, doc, produto, status, qtd sol, qtd atendida, data sol, hora sol, data atend, hora atend, excluída]
        foreach ([
            [1, '0000000001', 'PA001', 'P', 100, 0, '20261118', '08:00:00', '', '', ' '],
            [2, '0000000002', 'PA002', 'A', 50, 20, '20261110', '10:00:00', '20261112', '10:00:00', ' '], // 48 h
            [3, '0000000003', 'PA003', 'P', 30, 0, '20261001', '07:30', '', '', ' '],
            [4, '0000000004', 'PA004', 'P', 10, 0, '20261119', '11:00:00', '', '', ' '],
            [5, '0000000005', 'PA005', 'C', 5, 5, '20261020', '08:00:00', '20261021', '10:00:00', ' '],     // 26 h
            [6, '0000000006', 'PA001', 'D', 7, 0, '20261119', '09:00:00', '', '', ' '],
            [7, '0000000007', 'PA009', 'P', 1, 0, '20261119', '09:00:00', '', '', '*'],                      // excluída, nunca veio
        ] as [$r, $doc, $prod, $st, $sol, $ate, $dts, $hs, $dta, $ha, $del]) {
            DB::connection('protheus')->table('ZB5')->insert(['ZB5_FILIAL' => '01', 'ZB5_DOC' => $doc, 'ZB5_PRODUT' => $prod.'           ',
                'ZB5_STATUS' => $st, 'ZB5_QTDSOL' => $sol, 'ZB5_QTDATE' => $ate, 'ZB5_DTSOLI' => $dts, 'ZB5_HORINI' => $hs,
                'ZB5_DTATEN' => $dta, 'ZB5_HORFIM' => $ha, 'ZB5_SOLICI' => 'VENDAS', 'ZB5_PEDIDO' => '1234'.$r, 'ZB5_VLPED' => 1000 * $r,
                'D_E_L_E_T_' => $del, 'R_E_C_N_O_' => $r]);
        }
        $this->assertSame('sucesso', app(SincronizadorProtheus::class)->sincronizar('faltas_produto', 'comando')->situacao);

        // Produção: PA001 com OP sendo produzida na INJ-01; PA002 com OP na INJ-02 (sem produzir); PA003 com OP sem
        // máquina; PA004 só com OP fechada (= sem OP).
        foreach ([['PA001', 'andamento', '100001'], ['PA002', 'aberta', '100002'], ['PA003', 'aberta', '100003'], ['PA004', 'fechada', '100004']] as [$prod, $status, $num]) {
            $this->ops[$prod] = OrdemProducao::create(['c2_num' => $num, 'c2_item' => '01', 'c2_sequen' => '001', 'numero' => $num.'01001',
                'c2_produto' => $prod, 'status' => $status, 'c2_quant' => 500, 'c2_quje' => 100, 'c2_datrf' => $status === 'fechada' ? '20261101' : '']);
        }
        $linha = Linha::create(['planta_id' => Planta::create(['codigo' => 'MATRIZ', 'nome' => 'Matriz'])->id, 'codigo' => 'L1', 'nome' => 'Linha 1']);
        $inj1 = Maquina::create(['linha_id' => $linha->id, 'codigo' => 'INJ-01', 'nome' => 'Injetora 01'] + $this->iotGravado());
        Maquina::create(['linha_id' => $linha->id, 'codigo' => 'INJ-02', 'nome' => 'Injetora 02', 'ordem_producao_id' => $this->ops['PA002']->id] + $this->iotGravado());
        ApontamentoEstado::create(['maquina_id' => $inj1->id, 'legenda_id' => Legenda::where('tipo', 'produzindo')->firstOrFail()->id,
            'ordem_producao_id' => $this->ops['PA001']->id, 'inicio' => now()->subHour()]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(): Usuario
    {
        return Usuario::create(['entra_oid' => 'adm', 'nome' => 'Admin', 'email' => 'adm@empresa.com', 'perfil' => 'admin']);
    }

    private function montar(array $parametros = []): array
    {
        return app(FaltaProdutos::class)->montar(FiltroFaltaProdutos::daRequisicao(Request::create('/', 'GET', $parametros)), 1, '/');
    }

    public function test_sincroniza_a_zb5_com_datas_em_utc(): void
    {
        $this->assertSame(6, FaltaProduto::count()); // a excluída que nunca veio não entra
        $f = FaltaProduto::where('r_e_c_n_o_', 1)->sole();
        $this->assertSame(['PA001', 'P', '2026-11-18 11:00:00'], [$f->zb5_produt, $f->zb5_status, $f->solicitado_em->format('Y-m-d H:i:s')]);
        $this->assertNull($f->atendido_em);
        $this->assertSame('2026-10-01 10:30:00', FaltaProduto::where('r_e_c_n_o_', 3)->sole()->solicitado_em->format('Y-m-d H:i:s')); // "07:30" ganha ":00"
        $this->assertSame(1560.0, FaltaProduto::where('r_e_c_n_o_', 5)->sole()->minutosAtendimento());       // 26 h

        // Atendida no Protheus: a próxima sincronização atualiza; nada novo.
        DB::connection('protheus')->table('ZB5')->where('R_E_C_N_O_', 1)
            ->update(['ZB5_STATUS' => 'C', 'ZB5_QTDATE' => 100, 'ZB5_DTATEN' => '20261119', 'ZB5_HORFIM' => '10:00:00']);
        $r = app(SincronizadorProtheus::class)->sincronizar('faltas_produto', 'comando');
        $this->assertSame([0, 1], [$r->novos, $r->atualizados]);
        $this->assertSame('C', FaltaProduto::where('r_e_c_n_o_', 1)->value('zb5_status'));
    }

    public function test_situacao_da_producao_de_cada_produto_em_falta(): void
    {
        $dados = $this->montar();
        // Padrão: só pendentes e atendidas parcialmente.
        $faltas = collect($dados['faltas']->items());
        $this->assertSame(['PA004', 'PA001', 'PA002', 'PA003'], $faltas->map->produto()->all()); // mais recentes primeiro
        $this->assertSame(['PA004' => 'sem_op', 'PA001' => 'em_producao', 'PA002' => 'direcionada', 'PA003' => 'com_op'],
            $faltas->mapWithKeys(fn ($f) => [$f->produto() => $f->situacao_producao])->all());
        $this->assertSame('INJ-01', $dados['producao']['PA001']['produzindo'][0]['maquina']->codigo);
        $this->assertSame('INJ-02', $dados['producao']['PA002']['direcionadas'][0]['maquina']->codigo);

        // Painéis do filtro: tempo médio só das atendidas do filtro (a parcial: 48 h); saldo e idades das em aberto.
        $p = $dados['painel'];
        $this->assertSame([4, 4, 2880.0, 1], [$p['faltas'], $p['em_aberto'], $p['atendimento_medio'], $p['atendidas']]);
        $this->assertSame(100 + 30 + 30 + 10, (int) $p['saldo']);
        $this->assertSame(['em_producao' => 1, 'direcionada' => 1, 'com_op' => 1, 'sem_op' => 1], $p['por_situacao']);
        $this->assertSame(['Até 1 dia' => 1, '1 a 3 dias' => 1, '3 a 7 dias' => 0, 'Mais de 7 dias' => 2], $p['idades']);

        // Todas as legendas: entram a concluída (26 h) e a cancelada; tempo médio (48 + 26) / 2 = 37 h.
        $todas = $this->montar(['f' => 1]);
        $this->assertSame(6, $todas['faltas']->total());
        $this->assertSame(2220.0, $todas['painel']['atendimento_medio']);
        $this->assertSame('encerrada', collect($todas['faltas']->items())->firstWhere('zb5_status', 'C')->situacao_producao);

        // Filtro pela produção e pelo período.
        $this->assertSame(['PA004'], collect($this->montar(['f' => 1, 'status' => ['P', 'A'], 'producao' => ['sem_op']])['faltas']->items())->map->produto()->all());
        $this->assertSame(['PA004', 'PA001'], collect($this->montar(['f' => 1, 'status' => ['P'], 'de' => '2026-11-15'])['faltas']->items())->map->produto()->all());

        // Mês a mês (sem período: últimos 12 meses): faltantes sem as canceladas; atendidas = concluídas no mês.
        $meses = collect($todas['meses'])->keyBy('chave');
        $this->assertCount(12, $meses);
        $this->assertSame([3, 0], [$meses['2026-11']['faltantes'], $meses['2026-11']['atendidas']]);
        $this->assertSame([2, 1], [$meses['2026-10']['faltantes'], $meses['2026-10']['atendidas']]);
    }

    public function test_valor_dos_pedidos_esperando_soma_cada_pedido_uma_vez(): void
    {
        // Em aberto: pedidos 12341..12344 (1000, 2000, 3000 e 4000), um por falta.
        $p = $this->montar()['painel'];
        $this->assertSame([10000.0, 4], [(float) $p['valor_pedidos'], $p['pedidos']]);

        // ZB5_VLPED já é o TOTAL do pedido: as faltas 3 e 4 passam a ser do mesmo pedido da 1 (valor repetido em cada
        // linha) e uma falta sem pedido entra sozinha. Pedido 12341 (1000) + 12342 (2000) + sem pedido (500).
        FaltaProduto::whereIn('r_e_c_n_o_', [3, 4])->update(['zb5_pedido' => '12341', 'zb5_vlped' => 1000]);
        FaltaProduto::where('r_e_c_n_o_', 2)->update(['zb5_pedido' => '12342']);
        FaltaProduto::where('r_e_c_n_o_', 6)->update(['zb5_status' => 'P', 'zb5_pedido' => '', 'zb5_vlped' => 500]);
        $p = $this->montar()['painel'];
        $this->assertSame([3500.0, 2], [(float) $p['valor_pedidos'], $p['pedidos']]);

        // Mesmo número em outra filial é outro pedido.
        FaltaProduto::where('r_e_c_n_o_', 4)->update(['zb5_filial' => '02']);
        $this->assertSame(4500.0, (float) $this->montar()['painel']['valor_pedidos']);

        $this->actingAs($this->admin())->get('/oee/producao/falta-de-produtos')->assertOk()->assertSee('3 pedidos com falta em aberto');
    }

    public function test_tela_permissao_e_filtro_salvo(): void
    {
        $operador = Usuario::create(['entra_oid' => 'op', 'nome' => 'Operador', 'email' => 'op@empresa.com', 'perfil' => 'operador']);
        $this->actingAs($operador)->get('/oee/producao/falta-de-produtos')->assertForbidden();

        $admin = $this->admin();
        $this->actingAs($admin)->get('/oee/integra')->assertSee('Falta de produtos');
        $this->get('/oee/producao/falta-de-produtos')->assertOk()
            ->assertSee('Solicitação pendente')->assertSee('Atendida parcialmente')->assertSee('Solicitação concluída')->assertSee('Solicitação cancelada')
            ->assertSee('0000000001')->assertSee('0000000004')->assertDontSee('0000000005')->assertDontSee('0000000006')
            ->assertSee('Produzindo na')->assertSee('Tempo médio de atendimento')->assertSee('Faltantes × atendidas mês a mês')
            ->assertSee('Produtos que mais faltam');
        // Só o resultado (troca sem recarregar a página).
        $this->get('/oee/producao/falta-de-produtos?f=1&producao[]=sem_op&parcial=1')->assertOk()
            ->assertSee('0000000004')->assertDontSee('0000000001')->assertDontSee('<html', false);

        // Filtro salvo como padrão: abre com ele.
        $this->post('/oee/producao/falta-de-produtos/filtros', ['nome' => 'Só concluídas', 'padrao' => '1', 'f' => '1', 'status' => ['C']])
            ->assertRedirect();
        $this->assertSame(['C'], FiltroUsuario::sole()->filtros['status']);
        $this->get('/oee/producao/falta-de-produtos')->assertOk()->assertSee('0000000005')->assertDontSee('0000000001');
        $this->delete('/oee/producao/falta-de-produtos/filtros/'.FiltroUsuario::sole()->id)->assertRedirect();
        $this->assertSame(0, FiltroUsuario::count());
    }

    public function test_produto_com_codigo_so_de_numeros_mostra_a_descricao(): void
    {
        // Códigos só com números viram chave inteira no PHP: a busca pelo código tem de achar todos, em qualquer lote.
        foreach (['2733' => 'PLUGUE 2P+T 20A', '85016' => 'INTER. BIPOLAR 25A', 'PA001' => 'TAMPA'] as $cod => $desc) {
            ProdutoProtheus::create(['b1_filial' => '0101', 'b1_cod' => $cod, 'b1_desc' => $desc]);
        }
        $produtos = app(CustoOrdemProducao::class)->produtos(['2733', '85016   ', 'PA001', '9999']);
        $this->assertSame('PLUGUE 2P+T 20A', $produtos['2733']->descricao());
        $this->assertSame('INTER. BIPOLAR 25A', $produtos['85016']->descricao());
        $this->assertSame('TAMPA', $produtos['PA001']->descricao());
        $this->assertCount(3, $produtos);

        DB::connection('protheus')->table('ZB5')->where('R_E_C_N_O_', 4)->update(['ZB5_PRODUT' => '85016          ']);
        app(SincronizadorProtheus::class)->sincronizar('faltas_produto', 'comando');
        $this->actingAs($this->admin())->get('/oee/producao/falta-de-produtos')->assertOk()
            ->assertSee('INTER. BIPOLAR 25A')->assertSee('TAMPA');
    }

    public function test_falta_de_produtos_vai_pela_procedure_no_sql_server(): void
    {
        $this->assertSame('procedure', config('protheus.sincronizacoes.faltas_produto.via'));
        $this->assertSame('php', app(SincronizadorProtheus::class)->via('faltas_produto')); // SQLite
        $sql = file_get_contents(database_path('procedures/sp_sincronizar_faltas_produto.sql'));
        $this->assertMatchesRegularExpression('/ALTER PROCEDURE dbo\.sp_sincronizar_faltas_produto\s+AS\s+BEGIN/', $sql);
        $this->assertStringContainsString('OPENQUERY(ALUMBRAPRD', $sql);
        $this->assertStringContainsString('FROM CMT8F4_145045_PR_PD.dbo.ZB5010', $sql);
        $this->assertStringNotContainsString('Compras.dbo.ZB5', $sql);
        $this->assertSame('[ALUMBRAPRD].[CMT8F4_145045_PR_PD].[dbo].[ZB5010]', config('protheus.sincronizacoes.faltas_produto.origem_procedure'));
        $this->assertStringContainsString('MERGE dbo.faltas_produto', $sql);
        $this->assertStringContainsString('ON t.r_e_c_n_o_ = s.r_e_c_n_o_', $sql);
    }

    /** Relatório mensal (gráfico mês a mês → relatório): meses com faltas, agrupamento por produto, valores e Excel. */
    private function prepararRelatorio(): void
    {
        ProdutoProtheus::create(['b1_filial' => '', 'b1_cod' => 'PA001', 'b1_desc' => 'Luminária LED', 'b1_tipo' => 'PA',
            'b1_grupo' => 'LUM', 'b1_um' => 'UN', 'b1_msblql' => '2', 'b1_import' => 'S', 'd_e_l_e_t_' => ' ']);
        ProdutoProtheus::create(['b1_filial' => '', 'b1_cod' => 'PA002', 'b1_desc' => 'Reator', 'b1_tipo' => 'PA',
            'b1_grupo' => 'REA', 'b1_um' => 'UN', 'b1_msblql' => '2', 'b1_import' => 'N', 'b1_origem' => '0', 'd_e_l_e_t_' => ' ']);
        // PA002 também falta no pedido 12341 (o mesmo da PA001): o valor do pedido conta uma vez no total.
        FaltaProduto::create(['zb5_filial' => '01', 'zb5_doc' => '0000000099', 'zb5_produt' => 'PA002', 'zb5_status' => 'P',
            'zb5_qtdsol' => 3, 'zb5_qtdate' => 0, 'zb5_pedido' => '12341', 'zb5_vlped' => 1000, 'zb5_solici' => 'VENDAS',
            'solicitado_em' => Carbon::parse('2026-11-05 12:00', 'UTC'), 'd_e_l_e_t_' => ' ', 'r_e_c_n_o_' => 99]);
        DB::table('pedidos_venda')->insert(['c5_filial' => '01', 'c5_num' => '12341', 'c5_cliente' => 'C001', 'c5_lojacli' => '01',
            'cliente_nome' => 'CLIENTE EXEMPLO', 'c6_item' => '01', 'c6_produto' => 'PA001', 'c6_valor' => 250, 'r_e_c_n_o_' => 1]);
    }

    public function test_relatorio_do_mes_agrupa_por_produto_e_soma_cada_pedido_uma_vez(): void
    {
        $this->prepararRelatorio();
        $dados = app(RelatorioFaltasMes::class)->montar('2026-11');
        $linhas = collect($dados['linhas'])->keyBy('codigo');

        $this->assertSame(['PA001', 'PA002', 'PA004'], $linhas->keys()->sort()->values()->all());
        $this->assertSame(2, $linhas['PA001']['faltas']);           // a pendente e a cancelada
        $this->assertSame(2, $linhas['PA001']['pedidos']);
        $this->assertEqualsWithDelta(7000, $linhas['PA001']['valor_pedidos'], 0.01);
        $this->assertEqualsWithDelta(250, $linhas['PA001']['valor_itens'], 0.01);
        $this->assertSame('CLIENTE EXEMPLO', $linhas['PA001']['clientes']);
        $this->assertSame('importado', $linhas['PA001']['importado']);
        $this->assertSame('nacional', $linhas['PA002']['importado']);
        $this->assertSame('sem', $linhas['PA004']['importado']);
        $this->assertEqualsWithDelta(48 * 60, $linhas['PA002']['tempo_medio'], 0.01);
        $this->assertEqualsWithDelta(3000, $linhas['PA002']['valor_pedidos'], 0.01);

        // Total: 12341 (1000, uma vez) + 12342 + 12344 + 12346 = 13000 — não a soma das linhas (14000).
        $this->assertEqualsWithDelta(13000, $dados['resumo']['valor_pedidos'], 0.01);
        $this->assertSame(4, $dados['resumo']['pedidos']);
        $this->assertSame(5, $dados['resumo']['faltas']);
        $this->assertSame('CLIENTE EXEMPLO', $dados['clientes'][0]['nome']);
        // Tipo PA = pedidos 12341 + 12342 + 12346 (o 12341 uma vez só); PA004 não está na SB1 = "—".
        $porTipo = collect($dados['por_tipo'])->keyBy('nome');
        $this->assertEqualsWithDelta(9000, $porTipo['PA']['valor'], 0.01);
        $this->assertEqualsWithDelta(4000, $porTipo['—']['valor'], 0.01);

        // Filtros por coluna (os mesmos do navegador).
        $filtrado = app(RelatorioFaltasMes::class)->montar('2026-11', ['importado' => 'importado']);
        $this->assertSame(['PA001'], collect($filtrado['linhas'])->pluck('codigo')->all());
        $filtrado = app(RelatorioFaltasMes::class)->montar('2026-11', ['valor_pedidos' => '>3500']);
        $this->assertSame(['PA001', 'PA004'], collect($filtrado['linhas'])->pluck('codigo')->sort()->values()->all());
        $filtrado = app(RelatorioFaltasMes::class)->montar('2026-11', ['tempo_medio' => '40-50', 'descricao' => 'reator']);
        $this->assertSame(['PA002'], collect($filtrado['linhas'])->pluck('codigo')->all());
    }

    public function test_relatorio_tipo_bn_nome_do_grupo_e_cliente_pelo_cadastro(): void
    {
        $this->prepararRelatorio();
        ProdutoProtheus::create(['b1_filial' => '', 'b1_cod' => 'BN001', 'b1_desc' => 'Beneficiado', 'b1_tipo' => 'BN',
            'b1_tipobn' => 'MOLD', 'b1_grupo' => 'LUM', 'b1_um' => 'UN', 'b1_msblql' => '2', 'd_e_l_e_t_' => ' ']);
        DB::table('grupos_produto')->insert(['bm_filial' => '', 'bm_grupo' => 'LUM', 'bm_desc' => 'LUMINARIAS', 'r_e_c_n_o_' => 1]);
        DB::table('clientes')->insert(['a1_filial' => '', 'a1_cod' => '45552', 'a1_loja' => '01', 'a1_nome' => 'LOJAS EXEMPLO LTDA',
            'r_e_c_n_o_' => 1]);
        // Falta com o cliente gravado pela procedure (C5_CLIENTE do pedido), sem o pedido de venda copiado.
        FaltaProduto::create(['zb5_filial' => '01', 'zb5_doc' => '0000000100', 'zb5_produt' => 'BN001', 'zb5_status' => 'P',
            'zb5_qtdsol' => 1, 'zb5_qtdate' => 0, 'zb5_pedido' => '77777', 'zb5_vlped' => 500, 'zb5_solici' => 'VENDAS',
            'c5_cliente' => '45552', 'c5_lojacli' => '01',
            'solicitado_em' => Carbon::parse('2026-11-06 12:00', 'UTC'), 'd_e_l_e_t_' => ' ', 'r_e_c_n_o_' => 100]);

        $dados = app(RelatorioFaltasMes::class)->montar('2026-11');
        $linhas = collect($dados['linhas'])->keyBy('codigo');
        $this->assertSame('MOLD', $linhas['BN001']['tipo']);
        $this->assertSame('PA', $linhas['PA002']['tipo']);
        $this->assertSame('LUM – LUMINARIAS', $linhas['BN001']['grupo']);
        $this->assertSame('REA', $linhas['PA002']['grupo']);           // sem cadastro na SBM: só o código
        $this->assertSame('LOJAS EXEMPLO LTDA', $linhas['BN001']['clientes']);
        $this->assertContains('LOJAS EXEMPLO LTDA', collect($dados['clientes'])->pluck('nome')->all());
        $this->assertContains('MOLD', $dados['opcoes']['tipo']);

        $this->actingAs($this->admin())->get('/oee/producao/falta-de-produtos/relatorio?mes=2026-11')
            ->assertOk()->assertSee('LUMINARIAS')->assertSee('LOJAS EXEMPLO LTDA')->assertSee('MOLD');
    }

    public function test_tela_do_relatorio_meses_link_do_grafico_excel_e_permissao(): void
    {
        $this->prepararRelatorio();
        $admin = $this->admin();

        // O gráfico mês a mês da tela abre o relatório do mês.
        $this->actingAs($admin)->get('/oee/producao/falta-de-produtos')->assertOk()
            ->assertSee(route('falta-produtos.relatorio', ['mes' => '2026-11']), false);

        $this->actingAs($admin)->get('/oee/producao/falta-de-produtos/relatorio?mes=2026-11')->assertOk()
            ->assertSee('novembro de 2026')->assertSee('Outubro de 2026')->assertSee('Luminária LED')
            ->assertSee('R$ 13.000,00')->assertSee('CLIENTE EXEMPLO')->assertSee('Exportar para Excel');
        // Mês sem faltas = o mais recente com faltas.
        $this->actingAs($admin)->get('/oee/producao/falta-de-produtos/relatorio?mes=2020-01')->assertOk()->assertSee('novembro de 2026');

        $resposta = $this->actingAs($admin)->get('/oee/producao/falta-de-produtos/relatorio?mes=2026-11&formato=xlsx&c[codigo]=PA00&c[importado]=importado');
        $resposta->assertOk()->assertDownload('falta-de-produtos-2026-11.xlsx');
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($resposta->baseResponse->getFile()->getPathname()));
        $folha = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('PA001', $folha);
        $this->assertStringNotContainsString('PA004', $folha);
        $this->assertNotFalse($zip->getFromName('xl/worksheets/sheet2.xml'));
        $zip->close();

        // Sem a permissão da falta de produtos, não abre.
        $operador = Usuario::create(['entra_oid' => 'op2', 'nome' => 'Operador', 'email' => 'op2@empresa.com', 'perfil' => 'operador']);
        $this->actingAs($operador)->get('/oee/producao/falta-de-produtos/relatorio')->assertForbidden();
    }
}

<?php

namespace Tests\Feature;

use App\Models\Faturamento\PedidoVendaEtapa;
use App\Models\FiltroUsuario;
use App\Models\Grupo;
use App\Models\PedidoVenda;
use App\Models\Usuario;
use App\Services\Assistente\FerramentasAssistente;
use App\Services\Faturamento\EtapasPedidoVenda;
use App\Services\Faturamento\PainelPedidosVenda;
use App\Services\Protheus\SincronizadorProtheus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Faturamento › Pedidos de venda pelo status do Protheus (C5_XSTEX do SC5, com a data de cada status; pedido do usuário em
 * 16/12/2026). O resumo é SÓ da procedure dbo.sp_calcular_etapas_pedidos_venda (SQL Server): aqui pedidos_venda_etapas é
 * gravada direto, como a procedure gravaria, e os testes conferem o que as telas e o assistente leem, as permissões, a
 * página do pedido (linha do tempo dos status) e que o mapeamento do usuário está nas procedures.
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

        // [pedido, cliente, status, datas dos status, desde (UTC), total, a faturar, faturado]
        $pedidos = [
            ['094734', 'METALURGICA ABC', 'EX', ['ax' => '20261214', 'al' => '20261215', 'ex' => '20261215'], '2026-12-15 03:00:00', 500, 500, 0],
            ['094735', 'COMERCIAL NORTE', 'AX', ['ax' => '20261216'], '2026-12-16 03:00:00', 100, 100, 0],
            ['094800', 'DISTRIBUIDORA SUL', 'FT', ['ax' => '20261201', 'ft' => '20261215'], '2026-12-15 03:00:00', 68, 0, 68],
            ['094900', 'LOJA NOVEMBRO', 'FT', ['ax' => '20261101', 'ft' => '20261110'], '2026-11-10 03:00:00', 50, 0, 50],
            ['095000', 'CLIENTE DESISTIU', '996', ['ax' => '20261205', '996' => '20261210'], '2026-12-10 03:00:00', 30, 0, 0],
        ];
        foreach ($pedidos as $i => [$num, $cliente, $status, $datas, $desde, $total, $saldo, $faturado]) {
            $xdt = [];
            foreach ($datas as $k => $v) {
                $xdt['c5_xdt'.$k] = $v;
            }
            PedidoVenda::create(['c5_filial' => '010101', 'c5_num' => $num, 'c5_tipo' => 'N', 'c5_cliente' => '32097', 'c5_lojacli' => '01',
                'cliente_nome' => $cliente, 'c5_emissao' => $datas['ax'], 'c6_item' => '01', 'c6_produto' => '8'.$i.'000',
                'c6_descri' => 'Produto '.$i, 'c6_um' => 'PC', 'c6_qtdven' => 10, 'c6_qtdent' => $faturado > 0 ? 10 : 0,
                'c6_prcven' => $total / 10, 'c6_valor' => $total, 'c6_entreg' => '20261220', 'c6_oper' => '01',
                'c6_nota' => $faturado > 0 ? '000123456' : '', 'c6_serie' => $faturado > 0 ? '1' : '', 'c6_datfat' => $datas['ft'] ?? '',
                'situacao' => $faturado > 0 ? 'faturado' : 'aberto', 'c5_xstex' => $status, 'r_e_c_n_o_' => 100 + $i] + $xdt);
            $dt = [];
            foreach ($datas as $k => $v) {
                $dt['dt_'.$k] = $v;
            }
            DB::table('pedidos_venda_etapas')->insert(['c5_filial' => '010101', 'c5_num' => $num, 'c5_cliente' => '32097', 'c5_lojacli' => '01',
                'cliente_nome' => $cliente, 'c5_emissao' => $datas['ax'], 'etapa' => EtapasPedidoVenda::doCodigo($status), 'etapa_desde' => $desde,
                'status_protheus' => $status, 'valor_total' => $total, 'valor_saldo' => $saldo, 'valor_faturado' => $faturado,
                'entrega_prevista' => '20261220', 'faturado_em' => $datas['ft'] ?? ''] + $dt);
        }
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

    public function test_cartoes_por_status_e_lista_com_cliente(): void
    {
        $this->actingAs($this->usuario(['faturamento_pedidos']));
        $r = $this->get('/oee/faturamento/pedidos-de-venda')->assertOk()->assertSee('dezembro de 2026')
            ->assertSee('METALURGICA ABC')->assertSee('DISTRIBUIDORA SUL')->assertSee('CLIENTE DESISTIU')->assertDontSee('LOJA NOVEMBRO');
        $cartoes = $r->viewData('cartoes');
        $this->assertSame(1, $cartoes['separacao']['pedidos']);
        $this->assertEqualsWithDelta(500.0, $cartoes['separacao']['valor'], 0.001);
        $this->assertSame(1, $cartoes['carteira']['pedidos']);
        $this->assertSame(1, $cartoes['faturado']['pedidos']); // novembro fica de fora
        $this->assertEqualsWithDelta(68.0, $cartoes['faturado']['valor'], 0.001);
        $this->assertSame(1, $cartoes['cancelado']['pedidos']);
        $this->assertEqualsWithDelta(30.0, $cartoes['cancelado']['valor'], 0.001);
        $this->assertSame(0, $cartoes['expedicao']['pedidos']);

        // Cartão clicado (?etapas[]=separacao, parcial): só os pedidos em separação, com os dias na etapa.
        $r = $this->get('/oee/faturamento/pedidos-de-venda?f=1&etapas[]=separacao&parcial=1')->assertOk()
            ->assertSee('094734')->assertSee('METALURGICA ABC')->assertDontSee('094800')->assertDontSee('<html', false);
        $this->assertSame(1, $r->viewData('pedidos')->first()->diasNaEtapa());
        // Busca por cliente e produto; novembro mostra o faturado de novembro.
        $this->get('/oee/faturamento/pedidos-de-venda?f=1&busca=SUL')->assertSee('094800')->assertDontSee('METALURGICA ABC');
        $this->get('/oee/faturamento/pedidos-de-venda?f=1&busca=81000')->assertSee('094735')->assertDontSee('DISTRIBUIDORA SUL');
        $this->get('/oee/faturamento/pedidos-de-venda?f=1&mes=2026-11')->assertSee('novembro de 2026')->assertSee('LOJA NOVEMBRO')
            ->assertDontSee('DISTRIBUIDORA SUL');
    }

    public function test_movimento_do_dia_pelas_datas_dos_status(): void
    {
        $this->actingAs($this->usuario(['faturamento_pedidos']));
        $r = $this->get('/oee/faturamento/pedidos-de-venda')->assertOk()->assertSee('Movimento do dia')->assertDontSee('Funcionários');
        $mov = $r->viewData('movimento');
        $this->assertCount(31, $mov['dias']);
        // Em carteira em dezembro: 094734 (14/12), 094735 (16/12), 094800 (01/12) e 095000 (05/12).
        $this->assertSame(4, $mov['totais']['carteira']['pedidos']);
        $this->assertSame(1, $mov['totais']['separacao']['pedidos']);
        $this->assertEqualsWithDelta(500.0, $mov['totais']['separacao']['valor'], 0.001);
        $this->assertEqualsWithDelta(68.0, $mov['totais']['faturado']['valor'], 0.001);
        $this->assertSame(1, $mov['dias']['20261215']['etapas']['expedicao']->pedidos);
        $this->assertSame(1, $mov['totais']['cancelado']['pedidos']);
    }

    public function test_pagina_do_pedido_com_linha_do_tempo_e_itens(): void
    {
        $this->actingAs($this->usuario(['faturamento_pedidos']));
        $this->get('/oee/faturamento/pedidos-de-venda/pedido/094734?filial=010101')->assertOk()
            ->assertSee('METALURGICA ABC')->assertSee('Tempo em cada etapa')
            ->assertSee('Em carteira')->assertSee('Em expedição')->assertSee('Em separação')->assertSee('C5_XDTEX')
            ->assertSee('etapa atual, até hoje')->assertSee('Produto 0');
        $this->get('/oee/faturamento/pedidos-de-venda/pedido/094800')->assertOk()->assertSee('000123456/1'); // nota do item
        $this->get('/oee/faturamento/pedidos-de-venda/pedido/999999')->assertNotFound();
    }

    public function test_linha_do_tempo_conta_os_dias_entre_os_status(): void
    {
        $linha = PainelPedidosVenda::linhaDoTempo(PedidoVendaEtapa::where('c5_num', '094734')->first());
        $this->assertSame(['carteira', 'expedicao', 'separacao'], array_column($linha, 'etapa'));
        $this->assertSame([1, 0, 1], array_column($linha, 'dias')); // 14→15, 15→15, 15→hoje (16/12)
        $this->assertSame([false, false, true], array_column($linha, 'atual'));
        // Faturado: o último status não conta dias.
        $fat = PainelPedidosVenda::linhaDoTempo(PedidoVendaEtapa::where('c5_num', '094800')->first());
        $this->assertSame([14, null], array_column($fat, 'dias'));
    }

    public function test_codigos_do_c5_xstex(): void
    {
        $esperado = ['AX' => 'carteira', 'AL' => 'expedicao', 'EX' => 'separacao', 'EC' => 'conferencia', 'AT' => 'logistica',
            'AF' => 'aguardando_faturamento', 'FT' => 'faturado', '996' => 'cancelado'];
        foreach ($esperado as $codigo => $etapa) {
            $this->assertSame($etapa, EtapasPedidoVenda::doCodigo($codigo));
            $this->assertSame('C5_XDT'.$codigo, EtapasPedidoVenda::ETAPAS[$etapa]['campo']);
        }
        $this->assertSame('separacao', EtapasPedidoVenda::doCodigo(' ex '));
        $this->assertNull(EtapasPedidoVenda::doCodigo(''));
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

    public function test_tela_de_etapas_mostra_o_mapeamento_e_recalcula_so_pela_procedure(): void
    {
        $this->actingAs($this->usuario(['faturamento_etapas']));
        $this->get('/oee/faturamento/etapas')->assertOk()->assertSee('C5_XSTEX')->assertSee('C5_XDT996')->assertSee('Cancelados')
            ->assertSee('Tipos de operação sincronizados')->assertDontSee('C9_BLWMS');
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

    public function test_status_e_leituras_estao_nas_procedures(): void
    {
        $calc = file_get_contents(database_path('procedures/sp_calcular_etapas_pedidos_venda.sql'));
        foreach (["WHEN 'AL' THEN 'expedicao'", "WHEN 'EX' THEN 'separacao'", "WHEN 'EC' THEN 'conferencia'", "WHEN 'AT' THEN 'logistica'",
            "WHEN 'AF' THEN 'aguardando_faturamento'", "WHEN 'FT' THEN 'faturado'", "WHEN '996' THEN 'cancelado'", "WHEN 'AX' THEN 'carteira'",
            'WHEN \'996\' THEN p.dt_996', 'MERGE dbo.pedidos_venda_etapas'] as $trecho) {
            $this->assertStringContainsString($trecho, $calc);
        }
        $sync = file_get_contents(database_path('procedures/sp_sincronizar_pedidos_venda.sql'));
        foreach (['C5.C5_XSTEX', 'C5.C5_XDTAX', 'C5.C5_XDTFT', 'C5.C5_XDT996', 'DATEADD(MONTH, -3',
            'EXEC dbo.sp_calcular_etapas_pedidos_venda @devolver = 0'] as $trecho) {
            $this->assertStringContainsString($trecho, $sync);
        }
        // Só SC5 + SC6 (+ SA1): a SC9, a D12, a DCU e a SD2 não são mais lidas.
        foreach (['SC9010', 'D12010', 'DCU010', 'DCD010', 'SD2010'] as $tabela) {
            $this->assertStringNotContainsString($tabela, $sync);
            $this->assertStringNotContainsString($tabela, $calc);
        }
        $this->assertTrue(Schema::hasColumns('pedidos_venda', ['c5_xstex', 'c5_xdtax', 'c5_xdt996']));
        $this->assertTrue(Schema::hasColumns('pedidos_venda_etapas', ['status_protheus', 'dt_ax', 'dt_ft', 'dt_996']));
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

    public function test_comando_remove_as_tabelas_antigas_do_wms_so_com_confirmacao(): void
    {
        $this->assertTrue(Schema::hasTable('pedidos_venda_liberacoes'));
        $this->artisan('faturamento:remover-tabelas-wms')->expectsOutputToContain('Nada foi apagado')->assertSuccessful();
        $this->assertTrue(Schema::hasTable('pedidos_venda_wms'));

        $this->artisan('faturamento:remover-tabelas-wms', ['--confirmar' => true])
            ->expectsConfirmation('Apagar DEFINITIVAMENTE as tabelas listadas? Não dá para desfazer.', 'yes')->assertSuccessful();
        foreach (['pedidos_venda_liberacoes', 'pedidos_venda_wms', 'pedidos_venda_volumes', 'pedidos_venda_partes', 'regras_etapa_pedido'] as $t) {
            $this->assertFalse(Schema::hasTable($t), $t);
        }
        // O que a tela usa continua.
        $this->assertTrue(Schema::hasTable('pedidos_venda'));
        $this->assertTrue(Schema::hasTable('pedidos_venda_etapas'));
        $this->actingAs($this->usuario(['faturamento_pedidos']));
        $this->get('/oee/faturamento/pedidos-de-venda')->assertOk();
    }

    public function test_assistente_consulta_etapas_e_movimento(): void
    {
        $u = $this->usuario(['faturamento_pedidos', 'assistente']);
        $this->actingAs($u);
        $ferramentas = app(FerramentasAssistente::class);
        $this->assertContains('pedidos_venda', $ferramentas->disponiveis($u));
        $r = $ferramentas->executar($u, 'pedidos_venda', ['etapas' => ['separacao']]);
        $this->assertSame('dezembro de 2026', $r['mes']);
        $this->assertSame(['094734'], array_column($r['pedidos'], 'pedido'));
        $this->assertSame('EX', $r['pedidos'][0]['status_protheus']);
        $this->assertSame(1, $r['pedidos'][0]['dias_na_etapa']);
        $this->assertSame(1, collect($r['etapas'])->firstWhere('etapa', 'Cancelados')['pedidos']);
        $this->assertEqualsWithDelta(68.0, collect($r['movimento_do_mes'])->firstWhere('etapa', 'Faturados')['valor'], 0.001);

        $outro = $this->usuario(['assistente'], 'outro@empresa.com');
        $this->actingAs($outro);
        $this->assertNotContains('pedidos_venda', $ferramentas->disponiveis($outro));
    }
}

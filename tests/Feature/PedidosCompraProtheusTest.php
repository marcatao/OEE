<?php

namespace Tests\Feature;

use App\Models\Compras\AprovadorCompra;
use App\Models\Fornecedor;
use App\Models\Grupo;
use App\Models\Usuario;
use App\Services\Compras\FiltroPedidosCompra;
use App\Services\Compras\PainelPedidosCompra;
use App\Services\Compras\UsuariosProtheus;
use App\Services\Compras\VisaoCentroCusto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Compras › Pedidos de compra (pedido do usuário em 18/12/2026): SC7 + alçada (SCR) + fornecedores (SA2) gravados SÓ
 * pelas procedures (SQL Server, só o que mudou pelos campos S_T_A_M_P_ / I_N_S_D_T_). Aqui as cópias são gravadas
 * direto, como as procedures gravariam, e os testes conferem a situação dos pedidos, os cartões, "quem pode aprovar",
 * a página do pedido, o acesso (só o Administrador de Tecnologia) e o texto das procedures.
 */
class PedidosCompraProtheusTest extends TestCase
{
    use RefreshDatabase;

    private int $recno = 1;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2026, 12, 18, 12, 0, 0, 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function usuario(array $perfis, string $email = 'ti@empresa.com'): Usuario
    {
        $u = Usuario::create(['entra_oid' => "oid-{$email}", 'nome' => 'Fulano '.$email, 'email' => $email]);
        $u->definirPerfis($perfis);

        return $u->fresh();
    }

    private function item(string $num, array $campos = []): void
    {
        DB::table('pedidos_compra_protheus')->insert(array_merge([
            'c7_filial' => '01', 'c7_tipo' => '1', 'c7_num' => $num, 'c7_item' => '0001', 'c7_produto' => 'MP001',
            'c7_descri' => 'PARAFUSO', 'c7_um' => 'UN', 'c7_quant' => 10, 'c7_preco' => 5, 'c7_total' => 50, 'c7_quje' => 0,
            'c7_emissao' => '20261201', 'c7_datprf' => '20261230', 'c7_fornece' => 'F00001', 'c7_loja' => '01',
            'c7_conapro' => 'L', 'r_e_c_n_o_' => $this->recno++,
        ], $campos));
    }

    private function cenario(): void
    {
        $f = Fornecedor::create(['a2_filial' => '', 'a2_cod' => 'F00001', 'a2_loja' => '01', 'a2_nome' => 'ACO FORTE LTDA',
            'a2_nreduz' => 'ACO FORTE', 'a2_cgc' => '12345678000190', 'r_e_c_n_o_' => 1]);
        $this->item('000001', ['c7_conapro' => 'B', 'fornecedor_id' => $f->id]);                         // falta aprovação
        $this->item('000002', ['fornecedor_id' => $f->id]);                                                // aprovado, no prazo
        $this->item('000003', ['c7_datprf' => '20261210', 'c7_quje' => 4]);                              // atrasado (saldo 6 × 5)
        $this->item('000004', ['c7_quje' => 10]);                                                         // encerrado (entregue)
        $this->item('000005', ['c7_residuo' => 'S', 'c7_emissao' => '20250101']);                        // encerrado fora do período
        $this->item('000006', ['c7_conapro' => 'R']);                                                     // rejeitado
        // Pedido com dois itens: um entregue e outro aguardando aprovação = falta aprovação.
        $this->item('000007', ['c7_quje' => 10]);
        $this->item('000007', ['c7_item' => '0002', 'c7_conapro' => 'B', 'c7_total' => 100, 'c7_quant' => 20]);

        $aprovador = $this->usuario(['operador'], 'aprovador@empresa.com');
        $aprovador->forceFill(['id_protheus' => '000777'])->save();
        DB::table('pedidos_compra_aprovacoes')->insert([
            ['cr_filial' => '01', 'cr_num' => '000001', 'cr_tipo' => 'PC', 'cr_nivel' => '01', 'cr_user' => '000777', 'cr_aprov' => 'A01',
                'cr_status' => '02', 'cr_emissao' => '20261201', 'cr_total' => 50, 'aprovador_nome' => 'MARIA COMPRAS', 'r_e_c_n_o_' => 1],
            ['cr_filial' => '01', 'cr_num' => '000007', 'cr_tipo' => 'PC', 'cr_nivel' => '01', 'cr_user' => '000777', 'cr_aprov' => 'A01',
                'cr_status' => '02', 'cr_emissao' => '20261115', 'cr_total' => 150, 'aprovador_nome' => 'MARIA COMPRAS', 'r_e_c_n_o_' => 2],
            ['cr_filial' => '01', 'cr_num' => '000002', 'cr_tipo' => 'PC', 'cr_nivel' => '01', 'cr_user' => '000888', 'cr_aprov' => 'A02',
                'cr_status' => '03', 'cr_emissao' => '20261201', 'cr_total' => 50, 'aprovador_nome' => 'JOAO DIRETOR', 'r_e_c_n_o_' => 3],
        ]);
        // Cópia da SYS_USR (procedure): código, login, nome.
        DB::table('usuarios_protheus')->insert([
            ['codigo' => '000777', 'login' => 'MCOMPRAS', 'nome' => 'MARIA COMPRAS', 'bloqueado' => false],
            ['codigo' => '000888', 'login' => 'JDIRETOR', 'nome' => 'JOAO DIRETOR', 'bloqueado' => false],
            ['codigo' => '000999', 'login' => 'PCOMPRAS', 'nome' => 'PAULO COMPRADOR', 'bloqueado' => true],
        ]);
    }

    public function test_compradores_e_sincronizacao_gravam_id_e_login_do_protheus_no_usuario(): void
    {
        $this->cenario();
        DB::table('pedidos_compra_protheus')->where('c7_num', '000001')->update(['c7_user' => '000999', 'comprador_nome' => 'PAULO COMPRADOR']);
        $ti = $this->usuario(['admin_tecnologia']);
        $paulo = $this->usuario(['operador'], 'paulo@empresa.com');
        $this->actingAs($ti);

        // Compradores na mesma tela, com o login e o bloqueio do Protheus.
        $this->get('/oee/compras/aprovadores')->assertOk()->assertSee('Compradores')->assertSee('PAULO COMPRADOR')
            ->assertSee('login PCOMPRAS')->assertSee('bloqueado no Protheus');

        // Vincular o comprador grava o ID e o login no cadastro do usuário; em branco tira.
        $this->from('/oee/compras/aprovadores')->post('/oee/compras/aprovadores/comprador', ['codigo' => '000999', 'usuario_id' => $paulo->id])
            ->assertSessionHas('ok', fn ($t) => str_contains($t, 'Vínculo do comprador salvo.'));
        $this->assertSame(['000999', 'PCOMPRAS'], [$paulo->fresh()->id_protheus, $paulo->fresh()->usuario_protheus]);
        $this->get('/oee/compras/aprovadores')->assertSee('login PCOMPRAS no cadastro');
        $this->post('/oee/compras/aprovadores/comprador', ['codigo' => '000999', 'usuario_id' => '']);
        $this->assertNull($paulo->fresh()->id_protheus);
        $this->from('/oee/compras/aprovadores')->post('/oee/compras/aprovadores/comprador', ['codigo' => 'NAOEXISTE', 'usuario_id' => $paulo->id])
            ->assertSessionHas('erro');

        // Depois da sincronização: o vínculo manual feito antes de o ID existir na alçada é gravado; conflito não muda nada;
        // o login que mudou no Protheus é atualizado em quem já tem o ID.
        $joao = $this->usuario(['operador'], 'joao@empresa.com');
        AprovadorCompra::create(['aprovador_cod' => 'A02', 'usuario_id' => $joao->id]);
        AprovadorCompra::create(['aprovador_cod' => 'A01', 'usuario_id' => $paulo->id]); // 000777 é de outro
        DB::table('usuarios_protheus')->where('codigo', '000777')->update(['login' => 'MARIA.C']);
        $r = app(UsuariosProtheus::class)->aplicarVinculos();
        $this->assertSame('000888', $joao->fresh()->id_protheus);
        $this->assertNull($paulo->fresh()->id_protheus);
        $this->assertSame('MARIA.C', Usuario::where('email', 'aprovador@empresa.com')->value('usuario_protheus'));
        $this->assertSame(1, $r['conflitos']);
        $this->get('/oee/compras/aprovadores')->assertSee('está no cadastro de Fulano aprovador@empresa.com');
    }

    public function test_situacao_dos_pedidos_e_cartoes(): void
    {
        $this->cenario();
        $painel = new PainelPedidosCompra;
        $filtro = FiltroPedidosCompra::padrao();
        $pedidos = $painel->pedidos($filtro)->keyBy('c7_num');

        $this->assertSame('aprovacao', $pedidos['000001']->situacao);
        $this->assertSame('aprovado', $pedidos['000002']->situacao);
        $this->assertSame('atrasado', $pedidos['000003']->situacao);
        $this->assertSame('encerrado', $pedidos['000004']->situacao);
        $this->assertFalse($pedidos->has('000005'), 'encerrado fora do período não entra');
        $this->assertSame('rejeitado', $pedidos['000006']->situacao);
        $this->assertSame('aprovacao', $pedidos['000007']->situacao);
        $this->assertEqualsWithDelta(30.0, $pedidos['000003']->saldo, 0.001);

        $cartoes = $painel->cartoes($pedidos->values(), $filtro);
        $this->assertSame(4, $cartoes['pendentes']['pedidos']);
        $this->assertSame(2, $cartoes['aprovacao']['pedidos']);
        $this->assertSame(2, $cartoes['aprovados']['pedidos']);
        $this->assertSame(1, $cartoes['atrasados']['pedidos']);
        $this->assertSame(1, $cartoes['encerrados']['pedidos']);
        $this->assertSame(1, $cartoes['rejeitados']['pedidos']);

        // Período maior: o encerrado de 2025 entra.
        $amplo = FiltroPedidosCompra::daRequisicao(Request::create('/', 'GET', ['de' => '2025-01-01', 'ate' => '2026-12-18']));
        $this->assertSame(2, $painel->cartoes($painel->pedidos($amplo), $amplo)['encerrados']['pedidos']);
    }

    public function test_quem_pode_aprovar_so_dos_que_faltam_aprovacao(): void
    {
        $this->cenario();
        $painel = new PainelPedidosCompra;
        $aprovadores = $painel->quemPodeAprovar($painel->pedidos(FiltroPedidosCompra::padrao()));

        $this->assertCount(1, $aprovadores);
        $this->assertSame('MARIA COMPRAS', $aprovadores[0]['aprovador']);
        $this->assertSame(2, $aprovadores[0]['pedidos']);
        $this->assertEqualsWithDelta(200.0, $aprovadores[0]['valor'], 0.001);
        $this->assertSame(['000001', '000007'], $aprovadores[0]['numeros']);
        $this->assertSame('aprovador@empresa.com', $aprovadores[0]['usuario']->email);
    }

    public function test_tela_painel_lista_busca_e_pedido(): void
    {
        $this->cenario();
        $this->actingAs($this->usuario(['admin_tecnologia']));

        $this->get('/oee/compras/pedidos-de-compra')->assertOk()
            ->assertSee('Faltam aprovação')->assertSee('Quem pode aprovar')->assertSee('MARIA COMPRAS')
            ->assertSee('000001')->assertSee('ACO FORTE')->assertSee('Pedidos de compra');
        $this->get('/oee/compras/pedidos-de-compra?cartao=atrasados&parcial=1')->assertOk()
            ->assertSee('000003')->assertDontSee('<code>000002</code>', false);
        $this->get('/oee/compras/pedidos-de-compra?busca=forte&parcial=1')->assertOk()
            ->assertSee('000002')->assertDontSee('<code>000003</code>', false);

        $this->get('/oee/compras/pedidos-de-compra/pedido/000002?filial=01')->assertOk()
            ->assertSee('JOAO DIRETOR')->assertSee('Aprovado')->assertSee('PARAFUSO')->assertSee('12345678000190');
        $this->get('/oee/compras/pedidos-de-compra/pedido/999999')->assertNotFound();
    }

    public function test_fornecedor_pelo_cadastro_e_centros_de_custo_de_origem_e_destino(): void
    {
        DB::table('centros_custo')->insert([
            ['ctt_filial' => '', 'ctt_custo' => '1001', 'ctt_desc01' => 'MANUTENCAO', 'd_e_l_e_t_' => ' ', 'unidade' => 'manutencao'],
            ['ctt_filial' => '', 'ctt_custo' => '2002', 'ctt_desc01' => 'INJETORAS', 'd_e_l_e_t_' => ' ', 'unidade' => 'manutencao'],
        ]);
        // Fornecedor exclusivo da filial "pai" (01) e pedido da filial 0101, sem o vínculo gravado: acha pelo código + loja.
        Fornecedor::create(['a2_filial' => '01', 'a2_cod' => 'F00009', 'a2_loja' => '02', 'a2_nome' => 'METALURGICA SAO JOSE LTDA',
            'a2_nreduz' => 'SAO JOSE', 'r_e_c_n_o_' => 9]);
        // C7_CC = origem, C7_CC_DES = destino; comprador pelo nome sincronizado.
        $this->item('000010', ['c7_filial' => '0101', 'c7_fornece' => 'F00009', 'c7_loja' => '02', 'c7_cc' => '1001', 'c7_cc_des' => '2002',
            'c7_user' => '000123', 'comprador_nome' => 'JOANA COMPRADORA']);
        $this->actingAs($this->usuario(['admin_tecnologia']));

        $this->get('/oee/compras/pedidos-de-compra?busca=000010&parcial=1')->assertOk()
            ->assertSee('METALURGICA SAO JOSE LTDA')->assertSee('MANUTENCAO')->assertSee('INJETORAS')->assertDontSee('sem cadastro')
            ->assertSee('comprador JOANA COMPRADORA');
        $this->get('/oee/compras/pedidos-de-compra?busca=joana&parcial=1')->assertOk()->assertSee('000010');
        $this->get('/oee/compras/pedidos-de-compra/pedido/000010?filial=0101')->assertOk()
            ->assertSee('METALURGICA SAO JOSE LTDA')->assertSee('CC origem')->assertSee('origem (C7_CC)')->assertSee('JOANA COMPRADORA');
        $pedido = (new PainelPedidosCompra)->lista((new PainelPedidosCompra)->pedidos(FiltroPedidosCompra::padrao()->com(['busca' => '000010'])),
            FiltroPedidosCompra::padrao(), 1, '/')->first();
        $this->assertSame('1001', $pedido->cc_origem);
        $this->assertSame('2002', $pedido->cc_destino);
        $this->assertSame('MANUTENCAO', $pedido->cc_origem_nome);
    }

    public function test_visao_por_centro_de_custo_abre_no_mes_atual_e_na_tecnologia(): void
    {
        DB::table('centros_custo')->insert([
            ['ctt_filial' => '', 'ctt_custo' => '1001', 'ctt_desc01' => 'MANUTENCAO', 'd_e_l_e_t_' => ' ', 'unidade' => 'manutencao'],
            ['ctt_filial' => '', 'ctt_custo' => '3003', 'ctt_desc01' => 'TECNOLOGIA DA INFORMAÇÃO', 'd_e_l_e_t_' => ' ', 'unidade' => 'manutencao'],
        ]);
        $this->item('000020', ['c7_cc' => '3003', 'c7_emissao' => '20261205', 'c7_total' => 1000, 'c7_quant' => 10, 'c7_preco' => 100, 'c7_quje' => 4]);
        $this->item('000021', ['c7_cc' => '3003', 'c7_emissao' => '20261210', 'c7_total' => 500, 'c7_conapro' => 'B']);
        $this->item('000022', ['c7_cc' => '3003', 'c7_emissao' => '20261211', 'c7_total' => 900, 'c7_conapro' => 'R']);         // rejeitado: não conta
        $this->item('000023', ['c7_cc' => '3003', 'c7_emissao' => '20261111', 'c7_total' => 800, 'c7_quant' => 10, 'c7_preco' => 80,
            'c7_quje' => 5, 'c7_residuo' => 'S']);                                                                                   // resíduo: só o entregue
        $this->item('000024', ['c7_cc' => '3003', 'c7_emissao' => '20251201', 'c7_total' => 300]);                              // 12 meses antes
        $this->item('000025', ['c7_cc' => '3003', 'c7_emissao' => '20251130', 'c7_total' => 999]);                              // fora da janela
        $this->item('000026', ['c7_cc' => '1001', 'c7_cc_des' => '3003', 'c7_emissao' => '20261201', 'c7_total' => 70]);      // destino TI
        $this->actingAs($this->usuario(['admin_tecnologia']));

        $this->get('/oee/compras/centro-de-custo')->assertOk()
            ->assertSee('Visão por centro de custo')->assertSee('TECNOLOGIA DA INFORMAÇÃO')->assertSee('dezembro de 2026')
            ->assertSee('000020')->assertSee('000021')->assertDontSee('<code>000022</code>', false);

        $dados = app(VisaoCentroCusto::class)->dados('3003', Carbon::create(2026, 12, 1)->toImmutable());
        $this->assertCount(13, $dados['meses']);
        $this->assertEqualsWithDelta(1500.0, $dados['resumo']['comprado'], 0.001);
        $this->assertSame(2, $dados['resumo']['pedidos']);
        $this->assertEqualsWithDelta(400.0, $dados['resumo']['recebido'], 0.001);
        $this->assertEqualsWithDelta(500.0, $dados['resumo']['aprovacao'], 0.001);
        $this->assertEqualsWithDelta(400.0, $dados['meses'][11]['valor'], 0.001);   // novembro: resíduo = 5 × 80
        $this->assertEqualsWithDelta(300.0, $dados['meses'][0]['valor'], 0.001);    // dezembro/2025
        $this->assertEqualsWithDelta(2200.0, $dados['resumo']['total_periodo'], 0.001);

        $destino = app(VisaoCentroCusto::class)->dados('3003', Carbon::create(2026, 12, 1)->toImmutable(), 'destino');
        $this->assertEqualsWithDelta(70.0, $destino['resumo']['comprado'], 0.001);
        $this->get('/oee/compras/centro-de-custo?cc=1001&mes=2026-12&lado=origem')->assertOk()->assertSee('000026');
    }

    public function test_visao_por_centro_de_custo_mostra_nf_pago_titulos_observacao_e_aprovador(): void
    {
        DB::table('centros_custo')->insert([
            ['ctt_filial' => '', 'ctt_custo' => '3003', 'ctt_desc01' => 'TECNOLOGIA', 'd_e_l_e_t_' => ' ', 'unidade' => 'manutencao'],
            ['ctt_filial' => '', 'ctt_custo' => '4004', 'ctt_desc01' => 'ALMOXARIFADO GERAL', 'd_e_l_e_t_' => ' ', 'unidade' => 'manutencao'],
        ]);
        $this->item('000030', ['c7_cc' => '3003', 'c7_cc_des' => '4004', 'c7_emissao' => '20261205', 'c7_total' => 600, 'c7_quant' => 6,
            'c7_preco' => 100, 'c7_quje' => 6, 'c7_obs' => 'ENTREGAR NA PORTARIA 2', 'c7_descri' => 'NOTEBOOK', 'comprador_nome' => 'ANA COMPRADORA']);
        $this->item('000031', ['c7_cc' => '3003', 'c7_emissao' => '20261206', 'c7_total' => 400]);
        DB::table('pedidos_compra_aprovacoes')->insert(['cr_filial' => '01', 'cr_num' => '000030', 'cr_tipo' => 'PC', 'cr_nivel' => '01',
            'cr_user' => '000888', 'cr_aprov' => 'A02', 'cr_status' => '03', 'cr_emissao' => '20261205', 'cr_datalib' => '20261206',
            'cr_total' => 600, 'aprovador_nome' => 'JOAO DIRETOR', 'r_e_c_n_o_' => 90]);
        // Uma nota com os dois pedidos (600 + 400); dois títulos: um pago (500) e outro em aberto (500).
        $nota = ['d1_filial' => '01', 'd1_doc' => '000123456', 'd1_serie' => '1', 'd1_fornece' => 'F00001', 'd1_loja' => '01',
            'd1_emissao' => '20261210', 'd1_dtdigit' => '20261211', 'f1_prefixo' => '1', 'f1_dupl' => '000123456'];
        DB::table('notas_entrada_compra')->insert([
            $nota + ['d1_item' => '0001', 'd1_pedido' => '000030', 'd1_itempc' => '0001', 'd1_total' => 600, 'r_e_c_n_o_' => 1],
            $nota + ['d1_item' => '0002', 'd1_pedido' => '000031', 'd1_itempc' => '0001', 'd1_total' => 400, 'r_e_c_n_o_' => 2],
        ]);
        $titulo = ['e2_filial' => '01', 'e2_prefixo' => '1', 'e2_num' => '000123456', 'e2_tipo' => 'NF', 'e2_fornece' => 'F00001',
            'e2_loja' => '01', 'e2_emissao' => '20261211', 'e2_valor' => 500, 'e2_origem' => 'MATA100'];
        foreach ([
            ['e2_parcela' => 'A', 'e2_vencrea' => '20261220', 'e2_baixa' => '20261220', 'e2_saldo' => 0, 'r_e_c_n_o_' => 1],
            ['e2_parcela' => 'B', 'e2_vencrea' => '20270120', 'e2_saldo' => 500, 'r_e_c_n_o_' => 2],
            ['e2_parcela' => 'A', 'e2_fornece' => 'OUTRO1', 'e2_saldo' => 0, 'r_e_c_n_o_' => 3],   // outro fornecedor: fora
        ] as $t) {
            DB::table('titulos_pagar_compra')->insert(array_merge($titulo, $t));
        }

        $dados = app(VisaoCentroCusto::class)->dados('3003', Carbon::create(2026, 12, 1)->toImmutable());
        $p = collect($dados['pedidos'])->firstWhere('c7_num', '000030');
        $this->assertEqualsWithDelta(600.0, $p->notas['valor_nf'], 0.001);
        $this->assertEqualsWithDelta(300.0, $p->notas['pago'], 0.001);      // 500 pago × 60% da nota
        $this->assertEqualsWithDelta(300.0, $p->notas['a_pagar'], 0.001);
        $this->assertCount(2, $p->notas['titulos']);
        $this->assertSame(['4004'], $p->cc_destino);
        $this->assertSame('JOAO DIRETOR', $p->aprovado_por[0]['nome']);
        $this->assertEqualsWithDelta(1000.0, $dados['resumo']['nf'], 0.001);
        $this->assertEqualsWithDelta(500.0, $dados['resumo']['pago'], 0.001);

        $this->actingAs($this->usuario(['admin_tecnologia']));
        $html = $this->get('/oee/compras/centro-de-custo?cc=3003&mes=2026-12')->assertOk()
            ->assertSee('ANA COMPRADORA')->assertSee('NOTEBOOK')->assertSee('ALMOXARIFADO GERAL')->assertSee('JOAO DIRETOR')
            ->assertSee('ENTREGAR NA PORTARIA 2')->assertSee('Notas e títulos (2)')->assertSee('000123456')->getContent();
        // Pedidos do mês vêm antes do resumo e do gráfico.
        $this->assertLessThan(strpos($html, 'Resumo do mês'), strpos($html, 'Pedidos do mês'));
        $this->assertLessThan(strpos($html, 'Mês a mês'), strpos($html, 'Resumo do mês'));
    }

    public function test_apelido_por_fornecedor_e_produto_em_todas_as_telas(): void
    {
        Fornecedor::create(['a2_filial' => '', 'a2_cod' => 'CLARO1', 'a2_loja' => '01', 'a2_nome' => 'CLARO S.A.', 'r_e_c_n_o_' => 50]);
        DB::table('centros_custo')->insert(['ctt_filial' => '', 'ctt_custo' => '3003', 'ctt_desc01' => 'TECNOLOGIA', 'd_e_l_e_t_' => ' ', 'unidade' => 'manutencao']);
        // Conta mensal: dois pedidos do mesmo fornecedor + produto, e outro produto do mesmo fornecedor.
        $this->item('043669', ['c7_fornece' => 'CLARO1', 'c7_loja' => '01', 'c7_produto' => 'SRV0001', 'c7_descri' => 'SERVICO TELEFONIA',
            'c7_cc' => '3003', 'c7_emissao' => '20261210', 'c7_quje' => 10]);
        $this->item('043700', ['c7_fornece' => 'CLARO1', 'c7_loja' => '01', 'c7_produto' => 'SRV0001', 'c7_descri' => 'SERVICO TELEFONIA',
            'c7_cc' => '3003', 'c7_emissao' => '20261211']);
        $this->item('043701', ['c7_fornece' => 'CLARO1', 'c7_loja' => '01', 'c7_produto' => 'APAR001', 'c7_descri' => 'APARELHO']);
        $ti = $this->usuario(['admin_tecnologia']);

        $this->actingAs($ti)->from('/oee/compras/pedidos-de-compra?busca=0436')
            ->post('/oee/compras/apelidos', ['itens' => [['fornecedor' => 'CLARO1', 'loja' => '01', 'produto' => 'SRV0001', 'apelido' => '  Linhas   de celular ']]])
            ->assertRedirect('/oee/compras/pedidos-de-compra?busca=0436')->assertSessionHas('ok', 'Apelido salvo.');
        $this->assertDatabaseHas('compras_apelidos', ['fornecedor_cod' => 'CLARO1', 'produto' => 'SRV0001', 'apelido' => 'Linhas de celular',
            'ativo' => true, 'criado_por_id' => $ti->id]);

        // Vale para todos os pedidos com o mesmo fornecedor + produto, e a busca acha pelo apelido.
        $this->get('/oee/compras/pedidos-de-compra?busca=linhas+de+celular&parcial=1')->assertOk()
            ->assertSee('<code>043700</code>', false)->assertDontSee('<code>043701</code>', false)->assertSee('Linhas de celular');
        $this->get('/oee/compras/pedidos-de-compra?busca=linhas+de+celular&cartao=encerrados&parcial=1')->assertOk()
            ->assertSee('<code>043669</code>', false)->assertSee('Linhas de celular');
        $this->get('/oee/compras/pedidos-de-compra/pedido/043700')->assertOk()->assertSee('Linhas de celular')->assertSee('Salvar apelido');
        $this->get('/oee/compras/centro-de-custo?cc=3003&mes=2026-12')->assertOk()->assertSee('Por apelido dos itens')->assertSee('Linhas de celular');
        $this->get('/oee/compras/pedidos-de-compra/pedido/043701')->assertOk()->assertSee('✎ apelido');

        // Alterar e, em branco, desativar (nunca apaga).
        $this->post('/oee/compras/apelidos', ['itens' => [['fornecedor' => 'CLARO1', 'loja' => '01', 'produto' => 'SRV0001', 'apelido' => 'Telefonia móvel']]]);
        $this->assertDatabaseHas('compras_apelidos', ['produto' => 'SRV0001', 'apelido' => 'Telefonia móvel', 'atualizado_por_id' => $ti->id]);
        $this->post('/oee/compras/apelidos', ['itens' => [['fornecedor' => 'CLARO1', 'loja' => '01', 'produto' => 'SRV0001', 'apelido' => '']]]);
        $this->assertDatabaseHas('compras_apelidos', ['produto' => 'SRV0001', 'ativo' => false]);
        $this->assertDatabaseCount('compras_apelidos', 1);
        $this->get('/oee/compras/pedidos-de-compra/pedido/043700')->assertOk()->assertDontSee('Telefonia móvel');

        // Sem o perfil não grava.
        $this->actingAs($this->usuario(['admin_producao'], 'p@empresa.com'))
            ->post('/oee/compras/apelidos', ['itens' => [['fornecedor' => 'CLARO1', 'loja' => '01', 'produto' => 'SRV0001', 'apelido' => 'X']]])
            ->assertForbidden();
    }

    public function test_tags_nos_pedidos_uma_a_uma_e_apelido_no_item(): void
    {
        DB::table('centros_custo')->insert(['ctt_filial' => '', 'ctt_custo' => '3003', 'ctt_desc01' => 'TECNOLOGIA', 'd_e_l_e_t_' => ' ', 'unidade' => 'manutencao']);
        $this->item('050001', ['c7_cc' => '3003', 'c7_emissao' => '20261210', 'c7_total' => 300, 'c7_descri' => 'CHIP 5G']);
        $this->item('050002', ['c7_cc' => '3003', 'c7_emissao' => '20261211', 'c7_total' => 200]);
        $ti = $this->usuario(['admin_tecnologia']);
        $this->actingAs($ti);

        // Uma por vez; a mesma tag (maiúsculas/acentos) não repete no pedido; a grafia já usada é reaproveitada.
        $this->postJson('/oee/compras/tags', ['filial' => '01', 'numero' => '050001', 'tag' => ' Telefonia  '])
            ->assertOk()->assertJsonPath('ok', 'Tag incluída.')->assertJsonPath('tags.0.tag', 'Telefonia');
        $this->postJson('/oee/compras/tags', ['filial' => '01', 'numero' => '050001', 'tag' => 'Contrato anual'])->assertJsonCount(2, 'tags');
        $this->postJson('/oee/compras/tags', ['filial' => '01', 'numero' => '050001', 'tag' => 'TELEFONIA'])
            ->assertJsonPath('ok', 'O pedido já tem essa tag.')->assertJsonCount(2, 'tags');
        $this->postJson('/oee/compras/tags', ['filial' => '01', 'numero' => '050002', 'tag' => 'telefonia'])->assertJsonPath('tags.0.tag', 'Telefonia');
        $this->postJson('/oee/compras/tags', ['filial' => '01', 'numero' => '999999', 'tag' => 'X'])->assertStatus(422);
        $this->assertDatabaseHas('compras_pedido_tags', ['c7_num' => '050001', 'tag' => 'Telefonia', 'criado_por_id' => $ti->id]);

        // Aparece nas três telas; a busca da lista acha pela tag; "Por tag" na Visão por CC.
        $this->get('/oee/compras/pedidos-de-compra?busca=contrato&parcial=1')->assertOk()
            ->assertSee('<code>050001</code>', false)->assertDontSee('<code>050002</code>', false)->assertSee('Contrato anual');
        $this->get('/oee/compras/pedidos-de-compra/pedido/050001')->assertOk()->assertSee('Tags do pedido')->assertSee('Contrato anual');
        $this->get('/oee/compras/centro-de-custo?cc=3003&mes=2026-12')->assertOk()->assertSee('Por tag')->assertSee('Contrato anual')
            ->assertSee('Apelido do item');

        // Remover = fica guardada como removida.
        $id = (int) DB::table('compras_pedido_tags')->where('c7_num', '050001')->where('tag', 'Contrato anual')->value('id');
        $this->postJson("/oee/compras/tags/{$id}/remover")->assertOk()->assertJsonCount(1, 'tags');
        $this->assertDatabaseHas('compras_pedido_tags', ['id' => $id, 'removido_por_id' => $ti->id]);
        $this->get('/oee/compras/pedidos-de-compra/pedido/050001')->assertDontSee('Contrato anual');

        // Sem JavaScript: volta para a tela de onde veio.
        $this->from('/oee/compras/pedidos-de-compra/pedido/050002')->post('/oee/compras/tags', ['filial' => '01', 'numero' => '050002', 'tag' => 'Urgente'])
            ->assertRedirect('/oee/compras/pedidos-de-compra/pedido/050002');

        $this->actingAs($this->usuario(['admin_producao'], 'p@empresa.com'))
            ->post('/oee/compras/tags', ['filial' => '01', 'numero' => '050001', 'tag' => 'X'])->assertForbidden();
    }

    public function test_cadastro_de_aprovadores_vincula_usuario_do_portal(): void
    {
        $this->cenario(); // MARIA COMPRAS (A01, usuário 000777 = id_protheus de alguém) e JOAO DIRETOR (A02, sem usuário)
        $ti = $this->usuario(['admin_tecnologia']);
        $joao = $this->usuario(['operador'], 'joao@empresa.com');
        $this->actingAs($ti);

        // Lista: os dois aprovadores; MARIA pelo ID Protheus (automático), JOAO sem usuário.
        $this->get('/oee/compras/aprovadores')->assertOk()->assertSee('MARIA COMPRAS')->assertSee('JOAO DIRETOR')
            ->assertSee('Automático')->assertSee('Sem usuário');
        $this->get('/oee/compras/aprovadores?vinculo=sem')->assertOk()->assertSee('JOAO DIRETOR')->assertDontSee('MARIA COMPRAS');

        // Vincular JOAO ao usuário do portal.
        $this->from('/oee/compras/aprovadores')->post('/oee/compras/aprovadores/vincular', ['codigo' => 'A02', 'usuario_id' => $joao->id])
            ->assertRedirect()->assertSessionHas('ok', 'Vínculo do aprovador salvo. ID e login do Protheus gravados no cadastro do usuário.');
        $this->assertDatabaseHas('compras_aprovadores', ['aprovador_cod' => 'A02', 'usuario_id' => $joao->id, 'criado_por_id' => $ti->id]);
        $this->get('/oee/compras/pedidos-de-compra/pedido/000002')->assertOk()->assertSee('no portal: '.$joao->nome);

        // O vínculo grava o ID e o login do Protheus no cadastro do usuário do portal.
        $this->assertSame('000888', $joao->fresh()->id_protheus);
        $this->assertSame('JDIRETOR', $joao->fresh()->usuario_protheus);

        // O vínculo manual vale mais que o ID Protheus (MARIA → JOAO) e aparece em "Quem pode aprovar"; o ID 000777 passa
        // para o cadastro de JOAO e sai do de quem o tinha.
        $this->from('/oee/compras/aprovadores')->post('/oee/compras/aprovadores/vincular', ['codigo' => 'A01', 'usuario_id' => $joao->id])
            ->assertSessionHas('ok', fn ($t) => str_contains($t, 'O ID saiu do cadastro de Fulano aprovador@empresa.com.'));
        $this->assertSame('000777', $joao->fresh()->id_protheus);
        $this->assertSame('MCOMPRAS', $joao->fresh()->usuario_protheus);
        $this->assertNull(Usuario::where('email', 'aprovador@empresa.com')->value('id_protheus'));
        $this->get('/oee/compras/pedidos-de-compra')->assertOk()->assertSee('no portal: '.$joao->nome);

        // Em branco = volta ao automático (a linha fica, nada apagado): o automático acha JOAO pelo ID 000777.
        $this->post('/oee/compras/aprovadores/vincular', ['codigo' => 'A01', 'usuario_id' => '']);
        $this->assertDatabaseHas('compras_aprovadores', ['aprovador_cod' => 'A01', 'usuario_id' => null, 'atualizado_por_id' => $ti->id]);
        $this->get('/oee/compras/pedidos-de-compra/pedido/000001')->assertOk()->assertSee('no portal: '.$joao->nome);

        // Código que não está nas alçadas é recusado; sem o perfil, nada.
        $this->from('/oee/compras/aprovadores')->post('/oee/compras/aprovadores/vincular', ['codigo' => 'ZZZ', 'usuario_id' => $joao->id])
            ->assertSessionHas('erro');
        $this->actingAs($this->usuario(['admin_producao'], 'p@empresa.com'))->get('/oee/compras/aprovadores')->assertForbidden();
    }

    public function test_so_o_administrador_de_tecnologia_abre(): void
    {
        $outro = $this->usuario(['admin_producao'], 'producao@empresa.com');
        $this->actingAs($outro)->get('/oee/compras/pedidos-de-compra')->assertForbidden();

        // Nem por grupo, sem o perfil.
        $grupo = Grupo::create(['nome' => 'Compras', 'ativo' => true]);
        $grupo->definirPermissoes(['compras_pedidos']);
        $grupo->usuarios()->attach($outro->id);
        $this->actingAs($outro->fresh())->get('/oee/compras/pedidos-de-compra')->assertForbidden();

        $ti = $this->usuario(['admin_tecnologia']);
        $this->actingAs($ti)->get('/oee/integra')->assertOk()->assertSee('Pedidos de compra');
        $this->actingAs($ti)->get('/oee/compras/pedidos-de-compra')->assertOk()->assertSee('Módulo Compras');
    }

    public function test_procedures_leem_so_o_que_mudou_e_o_portal_nao_acessa_o_protheus(): void
    {
        $filtro = file_get_contents(database_path('procedures/sp_protheus_filtro_alterados.sql'));
        $this->assertStringContainsString('S_T_A_M_P_ >', $filtro);
        $this->assertStringContainsString('I_N_S_D_T_ >', $filtro);
        $this->assertStringContainsString('INFORMATION_SCHEMA.COLUMNS', $filtro);

        foreach (['sp_sincronizar_pedidos_compra' => ['SC7010', 'SCR010', 'SAK010', 'C7_CC_DES', 'WHERE c7_cc_des IS NULL', 'SYS_USR', 'SY1010', 'comprador_nome', 'USR_CODIGO', 'MERGE dbo.usuarios_protheus', 'MERGE dbo.pedidos_compra_protheus', 'MERGE dbo.pedidos_compra_aprovacoes'],
            'sp_sincronizar_fornecedores' => ['SA2010', 'MERGE dbo.fornecedores'],
            'sp_sincronizar_notas_pedidos_compra' => ['SD1010', 'SF1010', 'SE2010', "E2_ORIGEM IN (''MATA100'', ''MATA103'')", 'MERGE dbo.notas_entrada_compra', 'MERGE dbo.titulos_pagar_compra']] as $nome => $trechos) {
            $sql = file_get_contents(database_path("procedures/{$nome}.sql"));
            $this->assertMatchesRegularExpression("/ALTER PROCEDURE dbo\\.{$nome}\\s+@completa bit = 0\\s+AS/", $sql);
            $this->assertStringContainsString('EXEC dbo.sp_protheus_filtro_alterados', $sql);
            $this->assertStringContainsString('OPENQUERY(ALUMBRAPRD', $sql);
            $this->assertStringContainsString('t.r_e_c_n_o_ = s.r_e_c_n_o_', $sql);
            if ($nome !== 'sp_sincronizar_notas_pedidos_compra') {
                $this->assertStringContainsString("WHEN p.c7_filial LIKE f.a2_filial + '%'", $sql, $nome);
            }
            foreach ($trechos as $t) {
                $this->assertStringContainsString($t, $sql, "{$nome}: {$t}");
            }
        }

        foreach (['fornecedores' => 'dbo.sp_sincronizar_fornecedores', 'pedidos_compra_protheus' => 'dbo.sp_sincronizar_pedidos_compra',
            'notas_pedidos_compra' => 'dbo.sp_sincronizar_notas_pedidos_compra'] as $chave => $proc) {
            $this->assertSame('procedure', config("protheus.sincronizacoes.{$chave}.via"));
            $this->assertSame($proc, config("protheus.sincronizacoes.{$chave}.procedure"));
            $this->assertNull(config("protheus.sincronizacoes.{$chave}.importador"));
        }
        // Fornecedores antes dos pedidos (o pedido novo já nasce ligado).
        $ordem = array_keys(config('protheus.sincronizacoes'));
        $this->assertLessThan(array_search('pedidos_compra_protheus', $ordem, true), array_search('fornecedores', $ordem, true));

        foreach (glob(app_path('{Services/Compras/PainelPedidosCompra.php,Services/Compras/NotasTitulosPedidos.php,Services/Compras/VisaoCentroCusto.php,Services/Compras/FiltroPedidosCompra.php,Http/Controllers/Compras/*.php}'), GLOB_BRACE) as $arquivo) {
            $this->assertStringNotContainsString("'protheus'", file_get_contents($arquivo), basename($arquivo));
        }
    }
}

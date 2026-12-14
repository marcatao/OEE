<?php

namespace Tests\Feature;

use App\Models\CentroCusto;
use App\Models\Estoque\ItemEstoqueOs;
use App\Models\Estoque\MovimentoEstoque;
use App\Models\Estoque\ProdutoEstoque;
use App\Models\Manutencao\AreaExecutante;
use App\Models\Manutencao\OrdemServico;
use App\Models\Usuario;
use App\Services\Estoque\MovimentacaoEstoque;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Tecnologia › Estoque: cadastro de consumíveis, quantidade nunca negativa e histórico de cada movimentação. */
class EstoqueTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $adminTi;

    protected function setUp(): void
    {
        parent::setUp();
        CentroCusto::create(['ctt_custo' => '3003', 'ctt_desc01' => 'TECNOLOGIA']);
        $this->adminTi = $this->usuario(['admin_tecnologia'], 'ti@empresa.com');
    }

    private function usuario(array $perfis, string $email): Usuario
    {
        $u = Usuario::create(['entra_oid' => "oid-{$email}", 'nome' => ucfirst(strtok($email, '@')), 'email' => $email]);
        $u->definirPerfis($perfis);

        return $u->fresh();
    }

    private function campos(array $mais = []): array
    {
        return $mais + ['unidade' => 'tecnologia', 'descricao' => 'Toner impressora Brother modelo X', 'quantidade' => 5,
            'marca' => 'Brother', 'valor_unitario' => '189.90', 'centro_custo' => '3003', 'ativo' => '1'];
    }

    public function test_cadastro_lista_e_historico_do_produto(): void
    {
        $this->actingAs($this->adminTi)->get('/oee/integra')->assertSee('Estoque');
        $this->get('/oee/tecnologia/estoque')->assertOk()->assertSee('Novo produto');
        $this->get('/oee/tecnologia/estoque/novo')->assertOk()->assertSee('<option value="tecnologia" selected', false);

        // Obrigatórios e quantidade nunca negativa.
        $this->post('/oee/tecnologia/estoque', $this->campos(['descricao' => '', 'centro_custo' => '', 'quantidade' => -1]))
            ->assertSessionHasErrors(['descricao', 'centro_custo', 'quantidade']);
        $this->post('/oee/tecnologia/estoque', $this->campos(['quantidade' => 2.5]))->assertSessionHasErrors('quantidade');

        $this->post('/oee/tecnologia/estoque', $this->campos())->assertSessionHasNoErrors();
        $p = ProdutoEstoque::firstOrFail();
        $this->assertSame(['TONER IMPRESSORA BROTHER MODELO X', 5, '189.90'], [$p->descricao, $p->quantidade, $p->valor_unitario]);
        $this->assertSame([['entrada', 5, 5]], $p->movimentacoes()->get()->map(fn ($m) => [$m->tipo, $m->quantidade, $m->saldo])->all());

        // Editar a quantidade = ajuste manual no histórico; editar sem mudar a quantidade não grava movimento.
        $this->put("/oee/tecnologia/estoque/{$p->id}", $this->campos(['quantidade' => 3, 'quantidade_lida' => 5]))->assertSessionHasNoErrors();
        $this->put("/oee/tecnologia/estoque/{$p->id}", $this->campos(['quantidade' => 3, 'quantidade_lida' => 3, 'marca' => 'Brother Original']))->assertSessionHasNoErrors();
        $this->assertSame(3, $p->fresh()->quantidade);
        $this->assertSame([['entrada', 5, 5], ['ajuste', -2, 3]], $p->movimentacoes()->orderBy('id')->get()->map(fn ($m) => [$m->tipo, $m->quantidade, $m->saldo])->all());
        // Quantidade mudou enquanto editava (ex.: uma OS usou): recusa em vez de sobrescrever.
        app(MovimentacaoEstoque::class)->entrada($p->fresh(), 1, $this->adminTi);
        $this->put("/oee/tecnologia/estoque/{$p->id}", $this->campos(['quantidade' => 10, 'quantidade_lida' => 3]))->assertSessionHasErrors('quantidade');
        $this->assertSame(4, $p->fresh()->quantidade);

        // Entrada e ajuste pela tela do produto.
        $this->post("/oee/tecnologia/estoque/{$p->id}/movimentar", ['tipo' => 'entrada', 'quantidade' => 6, 'observacao' => 'NF 1234'])->assertSessionHasNoErrors();
        $this->post("/oee/tecnologia/estoque/{$p->id}/movimentar", ['tipo' => 'ajuste', 'quantidade' => 0, 'observacao' => 'Inventário'])->assertSessionHasNoErrors();
        $this->post("/oee/tecnologia/estoque/{$p->id}/movimentar", ['tipo' => 'entrada', 'quantidade' => -3])->assertSessionHasErrors('quantidade');
        $this->assertSame(0, $p->fresh()->quantidade);

        // Lista destaca o produto zerado; a aba "Sem estoque" filtra; o histórico aparece ao abrir o produto.
        $this->get('/oee/tecnologia/estoque')->assertSee('estoque-zerado', false)->assertSee('estoque-qtd-zero', false);
        $this->assertCount(1, $this->get('/oee/tecnologia/estoque?zerados=1')->viewData('produtos'));
        $this->get("/oee/tecnologia/estoque/{$p->id}")->assertOk()->assertSee('Histórico de movimentações')->assertSee('NF 1234')
            ->assertSee('Ajuste manual')->assertSee('Inventário');
        // Desativar (na edição): sai de "Ativos"; em "Todos" (padrão) fica, sempre abaixo dos ativos.
        $this->put("/oee/tecnologia/estoque/{$p->id}", $this->campos(['quantidade' => 0, 'quantidade_lida' => 0, 'ativo' => '0']))->assertSessionHasNoErrors();
        $this->assertCount(0, $this->get('/oee/tecnologia/estoque?situacao=ativos')->viewData('produtos'));
        $this->assertCount(1, $this->get('/oee/tecnologia/estoque?situacao=inativos')->viewData('produtos'));
        $this->post('/oee/tecnologia/estoque', $this->campos(['descricao' => 'ZZ CABO']))->assertSessionHasNoErrors();
        $this->assertSame(['ZZ CABO', 'TONER IMPRESSORA BROTHER MODELO X'],
            collect($this->get('/oee/tecnologia/estoque')->assertSee('>Editar</a>', false)->assertSee('name="situacao"', false)->viewData('produtos')->items())->pluck('descricao')->all());
    }

    public function test_relatorio_de_consumo_por_centro_de_custo(): void
    {
        CentroCusto::create(['ctt_custo' => '1001', 'ctt_desc01' => 'INJECAO']);
        $mov = app(MovimentacaoEstoque::class);
        $toner = $mov->cadastrar(new ProdutoEstoque(['descricao' => 'TONER', 'centro_custo' => '3003', 'valor_unitario' => 100]), 10, $this->adminTi);
        $cabo = $mov->cadastrar(new ProdutoEstoque(['descricao' => 'CABO', 'centro_custo' => '3003', 'valor_unitario' => 10]), 10, $this->adminTi);
        $area = AreaExecutante::create(['codigo' => 'TI', 'nome' => 'TI', 'unidade' => 'tecnologia']);
        $os = fn (string $cc) => OrdemServico::withoutGlobalScopes()->create(['unidade' => 'tecnologia', 'tipo' => 'corretiva', 'area_executante_id' => $area->id,
            'prioridade' => 'baixa', 'descricao' => 'x', 'status' => 'aberta', 'centro_custo' => $cc]);
        $injecao = $os('1001');
        $ti = $os('3003');
        $mov->saidaOs($toner, 2, $injecao, $this->adminTi);
        $mov->saidaOs($cabo->fresh(), 3, $injecao, $this->adminTi);
        $mov->devolucaoOs($cabo->fresh(), 1, $injecao, $this->adminTi, 'Sobrou');
        $mov->saidaOs($cabo->fresh(), 1, $ti, $this->adminTi);

        $r = $this->actingAs($this->adminTi)->get('/oee/tecnologia/estoque/relatorio')->assertOk()
            ->assertSee('Consumo do estoque por centro de custo')->assertSee('Imprimir / salvar em PDF');
        $d = $r->viewData('dados');
        // Do maior para o menor gasto: Injeção (2 toner = 200 + 2 cabos = 20) e depois TI (1 cabo = 10).
        $this->assertSame(['1001', '3003'], array_column($d['centros'], 'codigo'));
        $this->assertSame([220.0, 10.0], array_column($d['centros'], 'valor'));
        $this->assertSame([['TONER', 2], ['CABO', 2]], array_map(fn ($p) => [$p['produto'], $p['quantidade']], $d['centros'][0]['produtos']));
        $this->assertSame([5, 230.0], [$d['quantidade'], $d['valor']]);
        $r->assertSee('INJECAO');
        // Período sem consumo.
        $this->get('/oee/tecnologia/estoque/relatorio?de=2020-01-01&ate=2020-01-31')->assertSee('Nenhum consumo do estoque');
        $this->get('/oee/tecnologia/estoque')->assertSee(route('estoque.relatorio'), false);
    }

    public function test_saida_por_os_nunca_passa_do_disponivel_e_devolucao_volta(): void
    {
        $p = app(MovimentacaoEstoque::class)->cadastrar(new ProdutoEstoque(['descricao' => 'CABO HDMI', 'centro_custo' => '3003', 'valor_unitario' => 20]), 2, $this->adminTi);
        $area = AreaExecutante::create(['codigo' => 'TI', 'nome' => 'TI', 'unidade' => 'tecnologia']);
        $os = OrdemServico::withoutGlobalScopes()->create(['unidade' => 'tecnologia', 'tipo' => 'corretiva', 'area_executante_id' => $area->id,
            'prioridade' => 'baixa', 'descricao' => 'x', 'status' => 'aberta']);
        $mov = app(MovimentacaoEstoque::class);
        $mov->saidaOs($p, 2, $os, $this->adminTi);
        $this->assertSame(0, $p->fresh()->quantidade);
        try {
            $mov->saidaOs($p, 1, $os, $this->adminTi);
            $this->fail('Deveria recusar usar mais do que há em estoque.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Só há 0', $e->getMessage());
        }
        $mov->devolucaoOs($p, 1, $os, $this->adminTi, 'Item removido da OS');
        $this->assertSame(1, $p->fresh()->quantidade);
        $this->assertSame([['entrada', 2, 2, null], ['saida_os', -2, 0, $os->id], ['devolucao', 1, 1, $os->id]],
            MovimentoEstoque::orderBy('id')->get()->map(fn ($m) => [$m->tipo, $m->quantidade, $m->saldo, $m->ordem_servico_id ? (int) $m->ordem_servico_id : null])->all());
        $this->assertSame('20.00', MovimentoEstoque::where('tipo', 'saida_os')->value('valor_unitario'));
    }

    public function test_quadro_estoque_da_os_baixa_devolve_e_soma_no_custo(): void
    {
        $mantenedor = $this->usuario(['mantenedor_tecnologia'], 'carla@empresa.com');
        $area = AreaExecutante::create(['codigo' => 'TI', 'nome' => 'TI', 'unidade' => 'tecnologia']);
        $mov = app(MovimentacaoEstoque::class);
        $toner = $mov->cadastrar(new ProdutoEstoque(['descricao' => 'TONER BROTHER', 'centro_custo' => '3003', 'valor_unitario' => 189.9]), 2, $this->adminTi);
        $cabo = $mov->cadastrar(new ProdutoEstoque(['descricao' => 'CABO SEM VALOR', 'centro_custo' => '3003']), 5, $this->adminTi);
        $daManutencao = $mov->cadastrar(new ProdutoEstoque(['unidade' => 'manutencao', 'descricao' => 'GRAXA', 'centro_custo' => '3003']), 5, null);
        $os = OrdemServico::create(['unidade' => 'tecnologia', 'tipo' => 'corretiva', 'area_executante_id' => $area->id,
            'prioridade' => 'baixa', 'descricao' => 'Impressora sem toner', 'status' => 'aberta']);
        $url = "/oee/ordens-de-servico/ordens/{$os->id}";

        // Novo layout: ações em duas linhas, área que atendeu no card da direita, quadros na ordem pedida e recolhidos.
        $pagina = $this->actingAs($mantenedor)->get($url)->assertOk();
        $pagina->assertSee('class="os-quadros"', false)->assertSee('id="os-acoes"', false)->assertSee('form="os-acoes"', false)
            ->assertSeeInOrder(['Apontamento de horas', 'id="estoque"', 'id="materiais"', 'Interações e histórico'], false)
            ->assertSee('TONER BROTHER — 2 disponível(is)')->assertDontSee('GRAXA');

        // Incluir: baixa na hora; mais do que o disponível é recusado; produto de outra unidade também.
        $this->post("{$url}/estoque", ['produto_id' => $toner->id, 'quantidade' => 3])->assertSessionHasErrors('quantidade');
        $this->post("{$url}/estoque", ['produto_id' => $daManutencao->id, 'quantidade' => 1])->assertSessionHasErrors('produto_id');
        $this->post("{$url}/estoque", ['produto_id' => $toner->id, 'quantidade' => 1])->assertRedirect($url.'#estoque');
        $this->post("{$url}/estoque", ['produto_id' => $cabo->id, 'quantidade' => 2])->assertSessionHasNoErrors();
        $this->assertSame([1, 3], [$toner->fresh()->quantidade, $cabo->fresh()->quantidade]);
        $this->assertSame($os->id, (int) MovimentoEstoque::where('produto_id', $toner->id)->where('tipo', 'saida_os')->value('ordem_servico_id'));
        // Custo da OS: linha "Estoque" (o cabo sem valor não soma).
        $this->get($url)->assertSee('R$ 189,90')->assertSee('1 sem valor')->assertSeeInOrder(['TONER BROTHER', 'Carla'])
            ->assertSee('<details class="cartao os-quadro" id="estoque"  open', false);

        // Remover devolve e fica no histórico (nada é apagado).
        $item = ItemEstoqueOs::where('produto_id', $cabo->id)->firstOrFail();
        $this->delete("/oee/ordens-de-servico/estoque-os/{$item->id}")->assertRedirect($url.'#estoque');
        $this->delete("/oee/ordens-de-servico/estoque-os/{$item->id}")->assertNotFound(); // já removido
        $this->assertSame(5, $cabo->fresh()->quantidade);
        $this->assertNotNull($item->fresh()->removido_em);

        // Cancelar a OS devolve o resto; OS fechada = só consulta.
        $admin = $this->usuario(['admin_tecnologia'], 'adm2@empresa.com');
        $this->actingAs($admin)->post("{$url}/acao", ['acao' => 'cancelar', 'observacao' => 'Duplicada'])->assertRedirect();
        $this->assertSame(2, $toner->fresh()->quantidade);
        $this->assertSame(['entrada', 'saida_os', 'devolucao'], MovimentoEstoque::where('produto_id', $toner->id)->orderBy('id')->pluck('tipo')->all());
        $this->actingAs($mantenedor)->post("{$url}/estoque", ['produto_id' => $toner->id, 'quantidade' => 1])->assertSessionHasErrors('os');
        $this->get($url)->assertDontSee('name="produto_id"', false);
    }

    public function test_so_o_administrador_de_tecnologia_abre_e_cada_unidade_so_pelo_seu_administrador(): void
    {
        // Aba Tecnologia: sem o perfil, nem o "*" do administrador de outra área abre.
        $adminProd = $this->usuario(['admin_producao'], 'prod@empresa.com');
        $this->actingAs($adminProd)->get('/oee/tecnologia/estoque')->assertForbidden();
        // Produto da Manutenção: quem só tem Tecnologia nem enxerga (escopo de unidade); quem administra as duas movimenta.
        $p = app(MovimentacaoEstoque::class)->cadastrar(new ProdutoEstoque(['unidade' => 'manutencao', 'descricao' => 'GRAXA', 'centro_custo' => '3003']), 1, null);
        $this->actingAs($this->adminTi)->get("/oee/tecnologia/estoque/{$p->id}")->assertNotFound();
        $this->post("/oee/tecnologia/estoque/{$p->id}/movimentar", ['tipo' => 'entrada', 'quantidade' => 1])->assertNotFound();
        $ambas = $this->usuario(['admin_tecnologia', 'admin_producao'], 'ambos@empresa.com');
        $this->actingAs($ambas)->get("/oee/tecnologia/estoque/{$p->id}")->assertOk()->assertSee('Movimentar');
        $this->post("/oee/tecnologia/estoque/{$p->id}/movimentar", ['tipo' => 'entrada', 'quantidade' => 1])->assertRedirect();
        // Produto de "Todas": vê; edita quem administra alguma área.
        $todas = app(MovimentacaoEstoque::class)->cadastrar(new ProdutoEstoque(['unidade' => 'ambos', 'descricao' => 'PILHA AA', 'centro_custo' => '3003']), 4, null);
        $this->actingAs($this->adminTi)->get("/oee/tecnologia/estoque/{$todas->id}")->assertOk()->assertSee('Movimentar');
        $this->assertSame(2, $p->fresh()->quantidade);
    }
}

<?php

namespace Tests\Feature;

use App\Models\CentroCusto;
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
        $this->actingAs($this->adminTi)->get('/integra')->assertSee('Estoque');
        $this->get('/tecnologia/estoque')->assertOk()->assertSee('Novo produto');
        $this->get('/tecnologia/estoque/novo')->assertOk()->assertSee('<option value="tecnologia" selected', false);

        // Obrigatórios e quantidade nunca negativa.
        $this->post('/tecnologia/estoque', $this->campos(['descricao' => '', 'centro_custo' => '', 'quantidade' => -1]))
            ->assertSessionHasErrors(['descricao', 'centro_custo', 'quantidade']);
        $this->post('/tecnologia/estoque', $this->campos(['quantidade' => 2.5]))->assertSessionHasErrors('quantidade');

        $this->post('/tecnologia/estoque', $this->campos())->assertSessionHasNoErrors();
        $p = ProdutoEstoque::firstOrFail();
        $this->assertSame(['TONER IMPRESSORA BROTHER MODELO X', 5, '189.90'], [$p->descricao, $p->quantidade, $p->valor_unitario]);
        $this->assertSame([['entrada', 5, 5]], $p->movimentacoes()->get()->map(fn ($m) => [$m->tipo, $m->quantidade, $m->saldo])->all());

        // Editar a quantidade = ajuste manual no histórico; editar sem mudar a quantidade não grava movimento.
        $this->put("/tecnologia/estoque/{$p->id}", $this->campos(['quantidade' => 3, 'quantidade_lida' => 5]))->assertSessionHasNoErrors();
        $this->put("/tecnologia/estoque/{$p->id}", $this->campos(['quantidade' => 3, 'quantidade_lida' => 3, 'marca' => 'Brother Original']))->assertSessionHasNoErrors();
        $this->assertSame(3, $p->fresh()->quantidade);
        $this->assertSame([['entrada', 5, 5], ['ajuste', -2, 3]], $p->movimentacoes()->orderBy('id')->get()->map(fn ($m) => [$m->tipo, $m->quantidade, $m->saldo])->all());
        // Quantidade mudou enquanto editava (ex.: uma OS usou): recusa em vez de sobrescrever.
        app(MovimentacaoEstoque::class)->entrada($p->fresh(), 1, $this->adminTi);
        $this->put("/tecnologia/estoque/{$p->id}", $this->campos(['quantidade' => 10, 'quantidade_lida' => 3]))->assertSessionHasErrors('quantidade');
        $this->assertSame(4, $p->fresh()->quantidade);

        // Entrada e ajuste pela tela do produto.
        $this->post("/tecnologia/estoque/{$p->id}/movimentar", ['tipo' => 'entrada', 'quantidade' => 6, 'observacao' => 'NF 1234'])->assertSessionHasNoErrors();
        $this->post("/tecnologia/estoque/{$p->id}/movimentar", ['tipo' => 'ajuste', 'quantidade' => 0, 'observacao' => 'Inventário'])->assertSessionHasNoErrors();
        $this->post("/tecnologia/estoque/{$p->id}/movimentar", ['tipo' => 'entrada', 'quantidade' => -3])->assertSessionHasErrors('quantidade');
        $this->assertSame(0, $p->fresh()->quantidade);

        // Lista destaca o produto zerado; a aba "Sem estoque" filtra; o histórico aparece ao abrir o produto.
        $this->get('/tecnologia/estoque')->assertSee('estoque-zerado', false)->assertSee('estoque-qtd-zero', false);
        $this->assertCount(1, $this->get('/tecnologia/estoque?zerados=1')->viewData('produtos'));
        $this->get("/tecnologia/estoque/{$p->id}")->assertOk()->assertSee('Histórico de movimentações')->assertSee('NF 1234')
            ->assertSee('Ajuste manual')->assertSee('Inventário');
        // Desativar: sai da aba Ativos.
        $this->put("/tecnologia/estoque/{$p->id}", $this->campos(['quantidade' => 0, 'quantidade_lida' => 0, 'ativo' => '0']))->assertSessionHasNoErrors();
        $this->assertCount(0, $this->get('/tecnologia/estoque')->viewData('produtos'));
        $this->assertCount(1, $this->get('/tecnologia/estoque?situacao=inativos')->viewData('produtos'));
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

    public function test_so_o_administrador_de_tecnologia_abre_e_cada_unidade_so_pelo_seu_administrador(): void
    {
        // Aba Tecnologia: sem o perfil, nem o "*" do administrador de outra área abre.
        $adminProd = $this->usuario(['admin_producao'], 'prod@empresa.com');
        $this->actingAs($adminProd)->get('/tecnologia/estoque')->assertForbidden();
        // Produto da Manutenção: quem só tem Tecnologia nem enxerga (escopo de unidade); quem administra as duas movimenta.
        $p = app(MovimentacaoEstoque::class)->cadastrar(new ProdutoEstoque(['unidade' => 'manutencao', 'descricao' => 'GRAXA', 'centro_custo' => '3003']), 1, null);
        $this->actingAs($this->adminTi)->get("/tecnologia/estoque/{$p->id}")->assertNotFound();
        $this->post("/tecnologia/estoque/{$p->id}/movimentar", ['tipo' => 'entrada', 'quantidade' => 1])->assertNotFound();
        $ambas = $this->usuario(['admin_tecnologia', 'admin_producao'], 'ambos@empresa.com');
        $this->actingAs($ambas)->get("/tecnologia/estoque/{$p->id}")->assertOk()->assertSee('Movimentar');
        $this->post("/tecnologia/estoque/{$p->id}/movimentar", ['tipo' => 'entrada', 'quantidade' => 1])->assertRedirect();
        // Produto de "Todas": vê; edita quem administra alguma área.
        $todas = app(MovimentacaoEstoque::class)->cadastrar(new ProdutoEstoque(['unidade' => 'ambos', 'descricao' => 'PILHA AA', 'centro_custo' => '3003']), 4, null);
        $this->actingAs($this->adminTi)->get("/tecnologia/estoque/{$todas->id}")->assertOk()->assertSee('Movimentar');
        $this->assertSame(2, $p->fresh()->quantidade);
    }
}

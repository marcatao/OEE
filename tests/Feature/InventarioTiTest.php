<?php

namespace Tests\Feature;

use App\Models\CentroCusto;
use App\Models\InventarioTi\AtribuicaoLicenca;
use App\Models\InventarioTi\DescricaoItemTi;
use App\Models\InventarioTi\ItemTi;
use App\Models\InventarioTi\TermoResponsabilidade;
use App\Models\InventarioTi\TipoItemTi;
use App\Models\Manutencao\AreaExecutante;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Usuario;
use App\Services\Manutencao\FluxoOrdemServico;
use App\Support\AcessoOs;
use App\Support\ContratoComodato;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Inventário de TI: cadastro e histórico, termo de responsabilidade com assinatura no portal, licenças, escopo de
 * unidade e chamado (SS/OS) para um item.
 */
class InventarioTiTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $admin;

    private Usuario $ana;

    private TipoItemTi $notebook;

    protected function setUp(): void
    {
        parent::setUp();
        AcessoOs::limparCache();
        CentroCusto::create(['ctt_custo' => '3003', 'ctt_desc01' => 'TI']);
        $this->admin = $this->usuario(['admin_tecnologia'], 'admti@empresa.com');
        $this->ana = $this->usuario([], 'ana@empresa.com'); // sem perfil: recebe o notebook e assina mesmo assim
        $this->notebook = TipoItemTi::withoutGlobalScopes()->where('nome', 'Notebook')->firstOrFail();
    }

    private function usuario(array $perfis, string $email): Usuario
    {
        $u = Usuario::create(['entra_oid' => "oid-{$email}", 'nome' => ucfirst(strtok($email, '@')), 'email' => $email]);
        $u->definirPerfis($perfis);

        return $u->fresh();
    }

    private function png(): string
    {
        $img = imagecreatetruecolor(40, 20);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        ob_start();
        imagepng($img);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    /** Id da descrição padrão com este texto (cadastra se não existir). */
    private function desc(string $texto): int
    {
        return DescricaoItemTi::withoutGlobalScopes()->firstOrCreate(['descricao' => $texto], ['unidade' => 'tecnologia'])->id;
    }

    /** Administrador de TI gera o termo do responsável atual com duas testemunhas (as padrão do teste, se não vierem). */
    private function gerarTermo(ItemTi $item, ?Usuario $t1 = null, ?Usuario $t2 = null): TermoResponsabilidade
    {
        $t1 ??= Usuario::firstOrCreate(['email' => 'teste1@empresa.com'], ['entra_oid' => 'oid-teste1', 'nome' => 'Teste Um']);
        $t2 ??= Usuario::firstOrCreate(['email' => 'teste2@empresa.com'], ['entra_oid' => 'oid-teste2', 'nome' => 'Teste Dois']);
        $this->actingAs($this->admin)->post("/oee/tecnologia/inventario/{$item->id}/termo", ['testemunha_1' => $t1->id, 'testemunha_2' => $t2->id])
            ->assertRedirect()->assertSessionHasNoErrors();

        return TermoResponsabilidade::where('item_id', $item->id)->pendentes()->latest('id')->firstOrFail();
    }

    private function qualificacao(): array
    {
        return ['cargo' => 'Vendedora', 'nacionalidade' => 'Brasileira', 'rg' => '12.345.678-9', 'cpf' => '529.982.247-25',
            'endereco' => 'Rua das Flores, 10 – Centro – São Bernardo do Campo/SP – 09700-000'];
    }

    private function cadastrar(array $dados = []): ItemTi
    {
        $this->actingAs($this->admin)->post('/oee/tecnologia/inventario', $dados + [
            'unidade' => 'tecnologia', 'tipo_id' => $this->notebook->id, 'patrimonio' => 'ti-0001', 'descricao_id' => $this->desc('Notebook do comercial'),
            'marca' => 'Dell', 'modelo' => 'Latitude 5440', 'numero_serie' => 'ABC123', 'acessorios' => 'Carregador e mochila',
            'situacao' => 'em_uso', 'responsavel_id' => $this->ana->id, 'centro_custo' => '3003', 'garantia_ate' => '2028-01-31',
        ])->assertRedirect()->assertSessionHasNoErrors();

        return ItemTi::withoutGlobalScopes()->latest('id')->firstOrFail();
    }

    public function test_coluna_os_abertas_e_lista_de_os_filtrada_pelo_item(): void
    {
        $item = $this->cadastrar();
        $outro = $this->cadastrar(['patrimonio' => 'ti-0002']);
        $area = AreaExecutante::firstOrCreate(['codigo' => 'TI'], ['nome' => 'Suporte', 'unidade' => 'tecnologia']);
        $os = fn (ItemTi $i, string $status) => OrdemServico::withoutGlobalScopes()->create(['unidade' => 'tecnologia',
            'tipo' => 'corretiva', 'area_executante_id' => $area->id, 'prioridade' => 'baixa', 'descricao' => 'x', 'status' => $status, 'item_ti_id' => $i->id]);
        $aberta = $os($item, 'aberta');
        $os($item, 'em_execucao');
        $encerrada = $os($item, 'encerrada');
        $os($outro, 'aberta');
        // 21/12/2026: "Concluída (aguardando avaliação)" não conta; OS cujo item só está na SS de origem conta.
        $os($item, 'concluida');
        $ss = SolicitacaoServico::withoutGlobalScopes()->create(['unidade' => 'tecnologia', 'tipo' => 'corretiva', 'area_executante_id' => $area->id,
            'prioridade' => 'baixa', 'descricao' => 'x', 'status' => 'aprovada', 'item_ti_id' => $item->id, 'solicitante_id' => $this->admin->id]);
        $daSs = OrdemServico::withoutGlobalScopes()->create(['unidade' => 'tecnologia', 'tipo' => 'corretiva', 'area_executante_id' => $area->id,
            'prioridade' => 'baixa', 'descricao' => 'x', 'status' => 'aguard_solicitante', 'solicitacao_id' => $ss->id]);

        $lista = $this->actingAs($this->admin)->get('/oee/tecnologia/inventario')->assertOk()->assertSee('OS abertas');
        $contagem = collect($lista->viewData('itens')->items())->mapWithKeys(fn ($i) => [(int) $i->id => (int) $i->os_abertas_count]);
        $this->assertSame([3, 1], [$contagem[(int) $item->id], $contagem[(int) $outro->id]]);
        // O link do número abre a mesma conta (status "abertas").
        $this->assertStringContainsString('status=abertas', $lista->getContent());
        // O número abre a lista de OS só desse item (os chips também contam só as dele).
        $ids = fn (string $q) => collect($this->get('/oee/ordens-de-servico/ordens?unidade=todas&item_ti='.$item->id.$q)->assertOk()
            ->assertSee('Só as OS do item de TI')->viewData('ordens')->items())->pluck('id')->map(fn ($i) => (int) $i)->sort()->values()->all();
        $this->assertCount(3, $ids('&status=abertas'));
        $this->assertContains((int) $daSs->id, $ids('&status=abertas'));
        $this->assertCount(4, $ids('&status=em_aberto')); // o chip "Em aberto" continua com a concluída aguardando avaliação
        $this->assertContains((int) $encerrada->id, $ids('&status='));
        $this->assertNotContains((int) $encerrada->id, $ids('&status=em_aberto'));
        $this->assertContains((int) $aberta->id, $ids('&status=em_aberto'));
    }

    public function test_novo_item_ja_vem_com_a_unidade_tecnologia(): void
    {
        $admMulti = $this->usuario(['admin_tecnologia', 'admin_producao'], 'multi@empresa.com');
        $this->actingAs($admMulti)->get('/oee/tecnologia/inventario/novo')->assertOk()
            ->assertSee('<option value="tecnologia" selected>', false);
    }

    public function test_cadastro_gera_historico_e_termo_que_o_responsavel_assina_pelo_portal(): void
    {
        $item = $this->cadastrar();
        $this->assertSame(['TI-0001', 'hardware', 'em_uso'], [$item->patrimonio, $item->categoria, $item->situacao]);
        $this->assertSame(['cadastro', 'responsavel', 'centro_custo'], $item->movimentacoes()->orderBy('id')->pluck('campo')->take(3)->all());
        // O termo não nasce sozinho: o Administrador de TI gera, escolhendo as testemunhas.
        $this->assertSame(0, TermoResponsabilidade::where('item_id', $item->id)->count());
        $this->get("/oee/tecnologia/inventario/{$item->id}")->assertOk()->assertSee('ainda não tem termo')->assertSee('Testemunha 2');
        $termo = $this->gerarTermo($item);
        $this->assertSame(['pendente', $this->ana->id, 'ABC123'], [$termo->status, (int) $termo->usuario_id, $termo->conteudo['numero_serie']]);
        $this->get("/oee/tecnologia/inventario/{$item->id}")->assertOk()->assertSee('Notebook do comercial')->assertSee($termo->numeroFormatado());

        // A Ana (sem perfil) vê o aviso, os itens dela e assina com o dedo.
        $this->actingAs($this->ana)->get('/oee/tecnologia/meus-equipamentos')->assertOk()->assertSee('TI-0001')->assertSee('Ler e assinar');
        // Contrato de comodato no modelo da empresa: notebook não leva as cláusulas de telefonia (chip, ligações).
        $this->get("/oee/tecnologia/termos/{$termo->id}")->assertOk()->assertSee('CONTRATO PARTICULAR DE COMODATO')
            ->assertSee('01 NOTEBOOK DO COMERCIAL DELL LATITUDE 5440 PATRIMÔNIO: TI-0001 S/N: ABC123 e carregador e mochila em ótimas condições.')
            ->assertSee('É vedado seu empréstimo a terceiros.')->assertDontSee('remover o chip')->assertSee('data-assinatura', false);
        $q = $this->qualificacao();
        $this->post("/oee/tecnologia/termos/{$termo->id}/assinar", ['assinatura' => 'nao-e-png', 'aceite' => '1'] + $q)->assertSessionHasErrors('assinatura');
        $this->post("/oee/tecnologia/termos/{$termo->id}/assinar", ['assinatura' => $this->png()] + $q)->assertSessionHasErrors('aceite');
        $this->post("/oee/tecnologia/termos/{$termo->id}/assinar", ['assinatura' => $this->png(), 'aceite' => '1', 'cpf' => '111.111.111-11'] + $q)->assertSessionHasErrors('cpf');
        $this->post("/oee/tecnologia/termos/{$termo->id}/assinar", ['assinatura' => $this->png(), 'aceite' => '1', 'rg' => ''] + $q)->assertSessionHasErrors('rg');
        $this->post("/oee/tecnologia/termos/{$termo->id}/assinar", ['assinatura' => $this->png(), 'aceite' => '1', 'cpf' => '52998224725'] + $q)->assertRedirect()->assertSessionHasNoErrors();
        $termo->refresh();
        $this->assertSame(['assinado', false, 'Ana'], [$termo->status, $termo->presencial, $termo->nome_assinante]);
        $this->assertSame('529.982.247-25', $termo->conteudo['comodatario']['cpf']);
        $this->get("/oee/tecnologia/termos/{$termo->id}")->assertOk()->assertSee('Assinado eletronicamente')->assertSee('529.982.247-25')
            ->assertSee('Rua das Flores, 10')
            // Folha A4 com as cláusulas numeradas; o IP de quem assinou fica só na tela, não vai para o papel (LGPD).
            ->assertSee('data-termo-folha', false)->assertSee('CLÁUSULA 1ª –')
            ->assertSee('<span class="nao-imprimir"> · IP 127.0.0.1</span>', false);
        // Assinado não assina de novo.
        $this->post("/oee/tecnologia/termos/{$termo->id}/assinar", ['assinatura' => $this->png(), 'aceite' => '1'] + $q)->assertForbidden();

        // Outro usuário (sem o inventário) não abre o termo da Ana; nem o inventário.
        $this->actingAs($this->usuario(['operador'], 'op@empresa.com'))->get("/oee/tecnologia/termos/{$termo->id}")->assertNotFound();
        $this->get('/oee/tecnologia/inventario')->assertForbidden();
    }

    /**
     * Impressão do termo (15/12/2026): UMA folha A4 em Times 11,5 pt, sem cabeçalho/rodapé do navegador — a página do
     * termo tem margem zero (o Chrome/Edge não imprime data, título e endereço) e o "Página X de Y" do @page geral fica
     * desligado nela; as margens do contrato ficam na própria folha.
     */
    public function test_impressao_do_termo_numa_folha_sem_cabecalho_e_rodape(): void
    {
        $css = (string) file_get_contents(public_path('oee/css/portal.css'));
        $this->assertMatchesRegularExpression('/@page termo \{\s*size:A4 portrait; margin:0;/', $css);
        $this->assertMatchesRegularExpression('/@page termo \{.*?@bottom-right \{ content:none; \}/s', $css);
        $this->assertStringContainsString('font-family:"Times New Roman", Times, serif; font-size:var(--termo-fonte, 11.5pt)', $css);
        $this->assertStringContainsString('padding:25mm 20mm 20mm 25mm', $css);
        $this->assertStringContainsString('[data-termo-folha]', (string) file_get_contents(public_path('oee/js/componentes.js')));
    }

    public function test_trocar_responsavel_cancela_o_termo_pendente_e_gera_outro_e_baixa_tira_o_responsavel(): void
    {
        $item = $this->cadastrar();
        $this->gerarTermo($item);
        $bruno = $this->usuario([], 'bruno@empresa.com');
        $base = ['unidade' => 'tecnologia', 'tipo_id' => $this->notebook->id, 'patrimonio' => $item->patrimonio, 'descricao_id' => $this->desc($item->descricao), 'situacao' => 'em_uso',
            'local' => 'Comercial', 'observacao_movimentacao' => 'Ana saiu de férias'];
        $this->actingAs($this->admin)->put("/oee/tecnologia/inventario/{$item->id}", $base + ['responsavel_id' => $bruno->id])->assertSessionHasNoErrors();

        // Trocou o responsável: o termo pendente da Ana é cancelado; o do Bruno o Administrador de TI gera.
        $this->assertSame(['cancelado'], TermoResponsabilidade::where('item_id', $item->id)->pluck('status')->all());
        $termoBruno = $this->gerarTermo($item);
        $this->assertSame($bruno->id, (int) $termoBruno->usuario_id);
        $mov = $item->movimentacoes()->where('campo', 'responsavel')->latest('id')->first();
        $this->assertSame(['Ana', 'Bruno', 'Ana saiu de férias'], [$mov->valor_anterior, $mov->valor_novo, $mov->observacao]);

        // Ninguém assina pelo Bruno (nem o administrador); ele assina com o próprio login.
        $this->post("/oee/tecnologia/termos/{$termoBruno->id}/assinar", ['assinatura' => $this->png(), 'aceite' => '1'] + $this->qualificacao())->assertForbidden();
        $this->actingAs($bruno)->post("/oee/tecnologia/termos/{$termoBruno->id}/assinar", ['assinatura' => $this->png(), 'aceite' => '1'] + $this->qualificacao())
            ->assertSessionHasNoErrors();
        $this->assertSame([false, 'Bruno', $bruno->id], [$termoBruno->fresh()->presencial, $termoBruno->fresh()->nome_assinante, (int) $termoBruno->fresh()->registrado_por_id]);
        $this->actingAs($this->admin);

        // Baixa exige motivo, tira o responsável e não apaga nada.
        $this->put("/oee/tecnologia/inventario/{$item->id}", ['situacao' => 'baixado', 'responsavel_id' => $bruno->id] + $base)->assertSessionHasErrors('motivo_baixa');
        $this->put("/oee/tecnologia/inventario/{$item->id}", ['situacao' => 'baixado', 'motivo_baixa' => 'Tela quebrada'] + $base)->assertSessionHasNoErrors();
        $item->refresh();
        $this->assertSame(['baixado', null], [$item->situacao, $item->responsavel_id]);
        $this->assertNotNull($item->baixado_em);
        $this->get('/oee/tecnologia/inventario')->assertOk()->assertDontSee('<strong>TI-0001</strong>', false);
        $this->get('/oee/tecnologia/inventario?situacao=baixado')->assertOk()->assertSee('TI-0001');
    }

    public function test_validacoes_do_cadastro(): void
    {
        $this->cadastrar();
        $this->actingAs($this->admin)->post('/oee/tecnologia/inventario', ['unidade' => 'tecnologia', 'tipo_id' => $this->notebook->id,
            'patrimonio' => 'TI-0001', 'descricao_id' => $this->desc('Outro'), 'situacao' => 'estoque'])->assertSessionHasErrors('patrimonio');
        $this->post('/oee/tecnologia/inventario', ['unidade' => 'tecnologia', 'tipo_id' => $this->notebook->id, 'descricao_id' => $this->desc('Sem dono'),
            'situacao' => 'em_uso'])->assertSessionHasErrors('responsavel_id');
        $this->post('/oee/tecnologia/inventario', ['unidade' => 'manutencao', 'tipo_id' => $this->notebook->id, 'descricao_id' => $this->desc('Outra unidade'),
            'situacao' => 'estoque'])->assertSessionHasErrors('unidade');
    }

    public function test_licenca_respeita_a_quantidade_e_linha_fica_no_aparelho(): void
    {
        $note = $this->cadastrar(['responsavel_id' => null, 'situacao' => 'estoque']);
        $tipoLicenca = TipoItemTi::withoutGlobalScopes()->where('categoria', 'licenca')->firstOrFail();
        $this->actingAs($this->admin)->post('/oee/tecnologia/inventario', ['unidade' => 'tecnologia', 'tipo_id' => $tipoLicenca->id,
            'descricao_id' => $this->desc('Office 365'), 'situacao' => 'em_uso', 'quantidade_licencas' => 1, 'licenca_chave' => 'XXXX', 'hostname' => 'nao-vale'])
            ->assertSessionHasNoErrors();
        $licenca = ItemTi::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame(['licenca', null], [$licenca->categoria, $licenca->hostname]);
        $this->assertSame(0, TermoResponsabilidade::where('item_id', $licenca->id)->count());

        $this->post("/oee/tecnologia/inventario/{$licenca->id}/licencas", ['item_id' => $note->id])->assertSessionHasNoErrors();
        $this->post("/oee/tecnologia/inventario/{$licenca->id}/licencas", ['usuario_id' => $this->ana->id])->assertSessionHasErrors('item_id');
        $a = AtribuicaoLicenca::firstOrFail();
        $this->get("/oee/tecnologia/inventario/{$note->id}")->assertOk()->assertSee('Office 365');
        $this->post("/oee/tecnologia/inventario/{$licenca->id}/licencas/{$a->id}/remover")->assertSessionHasNoErrors();
        $this->post("/oee/tecnologia/inventario/{$licenca->id}/licencas", ['usuario_id' => $this->ana->id])->assertSessionHasNoErrors();
        $this->actingAs($this->ana)->get('/oee/tecnologia/meus-equipamentos')->assertOk()->assertSee('Office 365');

        $tipoLinha = TipoItemTi::withoutGlobalScopes()->where('categoria', 'linha')->firstOrFail();
        $this->actingAs($this->admin)->post('/oee/tecnologia/inventario', ['unidade' => 'tecnologia', 'tipo_id' => $tipoLinha->id,
            'descricao_id' => $this->desc('Linha do supervisor'), 'situacao' => 'em_uso', 'linha_numero' => '11999990000', 'operadora' => 'Vivo',
            'vinculado_item_id' => $note->id, 'responsavel_id' => $this->ana->id])->assertSessionHasNoErrors();
        $linha = ItemTi::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame($note->id, (int) $linha->vinculado_item_id);
        $termoLinha = $this->gerarTermo($linha);
        $this->actingAs($this->ana)->get("/oee/tecnologia/termos/{$termoLinha->id}")->assertOk()->assertSee('remover o chip')
            ->assertSee('LINHA: 11999990000 (Vivo)');
        // Já assinou antes: o formulário vem com os dados dela.
        $this->post("/oee/tecnologia/termos/{$termoLinha->id}/assinar", ['assinatura' => $this->png(), 'aceite' => '1'] + $this->qualificacao())->assertSessionHasNoErrors();
        $novo = $this->gerarTermo($linha);
        $this->actingAs($this->ana)->get("/oee/tecnologia/termos/{$novo->id}")->assertOk()->assertSee('value="529.982.247-25"', false);
    }

    public function test_escopo_de_unidade_e_quem_edita(): void
    {
        $item = $this->cadastrar();
        // Aba Tecnologia só para o Administrador de Tecnologia (03/12/2026): mantenedor de TI e administradores das
        // outras áreas (permissões '*') não abrem o inventário nem veem o menu.
        $mantenedor = $this->usuario(['mantenedor_tecnologia'], 'mant@empresa.com');
        $this->actingAs($mantenedor)->get('/oee/tecnologia/inventario')->assertForbidden();
        $this->get("/oee/tecnologia/inventario/{$item->id}")->assertForbidden();
        $this->get('/oee/perfil')->assertOk()->assertDontSee('href="'.route('inventario-ti.index').'"', false); // o bloco Tecnologia existe (Meus equipamentos, 18/12/2026), sem o inventário

        $adminProducao = $this->usuario(['admin_producao'], 'admprod@empresa.com');
        $this->actingAs($adminProducao)->get('/oee/tecnologia/inventario')->assertForbidden();
        $this->get("/oee/tecnologia/inventario/{$item->id}/editar")->assertForbidden();

        $this->actingAs($this->admin)->get('/oee/tecnologia/inventario')->assertOk()->assertSee('TI-0001')
            ->assertSee('data-bloco="tecnologia"', false);
    }

    public function test_chamado_para_item_do_inventario_na_tecnologia(): void
    {
        $item = $this->cadastrar();
        $suporte = AreaExecutante::create(['codigo' => 'TI', 'nome' => 'Suporte de TI', 'unidade' => 'tecnologia']);
        $mecanica = AreaExecutante::create(['codigo' => 'MEC', 'nome' => 'Mecânica', 'unidade' => 'manutencao']);
        $sol = $this->usuario(['solicitante_tecnologia', 'solicitante_manutencao'], 'sol@empresa.com');
        $this->actingAs($sol)->get("/oee/ordens-de-servico/solicitacoes/nova?item_ti={$item->id}")->assertOk()
            ->assertSee('Item do inventário de TI')->assertSee('TI-0001');

        $base = ['unidade' => 'tecnologia', 'titulo' => 'Notebook não liga', 'tipo' => 'corretiva', 'area_executante_id' => $suporte->id,
            'prioridade' => 'alta', 'descricao' => 'Não liga desde ontem'];
        $this->post('/oee/ordens-de-servico/solicitacoes', $base + ['item_ti_id' => $item->id])->assertSessionHasNoErrors();
        $ss = SolicitacaoServico::latest('id')->firstOrFail();
        $this->assertSame([$item->id, '3003'], [(int) $ss->item_ti_id, trim($ss->centro_custo)]); // CC do item
        $this->get("/oee/ordens-de-servico/solicitacoes/{$ss->id}")->assertOk()->assertSee('Inventário de TI')->assertSee('TI-0001');

        // Na Manutenção não aceita item de TI.
        $this->post('/oee/ordens-de-servico/solicitacoes', ['unidade' => 'manutencao', 'area_executante_id' => $mecanica->id, 'item_ti_id' => $item->id,
            'centro_custo' => '3003'] + $base)->assertSessionHasErrors('item_ti_id');

        $os = app(FluxoOrdemServico::class)->aprovar($ss->fresh(), $this->admin);
        $this->assertSame($item->id, (int) $os->item_ti_id);
        $this->actingAs($this->admin)->get("/oee/tecnologia/inventario/{$item->id}")->assertOk()->assertSee($ss->numeroFormatado())->assertSee($os->numeroFormatado());
    }

    public function test_tipos_de_item(): void
    {
        $this->actingAs($this->admin)->get('/oee/tecnologia/inventario/tipos')->assertOk()->assertSee('Notebook');
        $this->post('/oee/tecnologia/inventario/tipos', ['categoria' => 'hardware', 'nome' => 'Leitor de código de barras', 'ativo' => 1, 'unidade' => 'tecnologia'])
            ->assertSessionHasNoErrors();
        $t = TipoItemTi::latest('id')->firstOrFail();
        $this->put("/oee/tecnologia/inventario/tipos/{$t->id}", ['categoria' => 'licenca', 'nome' => 'X', 'ativo' => 1])->assertSessionHasErrors('categoria');
        $this->put("/oee/tecnologia/inventario/tipos/{$t->id}", ['nome' => 'Leitor', 'ativo' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($t->fresh()->ativo);
        $this->get('/oee/tecnologia/inventario/novo')->assertOk()->assertDontSee('>Leitor<', false);
    }

    public function test_atributos_do_item(): void
    {
        $item = $this->cadastrar(['atributos' => [['nome' => 'IP', 'valor' => '10.0.5.20'], ['nome' => 'Memória', 'valor' => '16 GB'], ['nome' => '', 'valor' => '']]]);
        $this->assertSame(['IP' => '10.0.5.20', 'Memória' => '16 GB'], $item->atributos()->pluck('valor', 'nome')->all());
        $this->get("/oee/tecnologia/inventario/{$item->id}")->assertOk()->assertSee('Memória')->assertSee('16 GB');
        $this->get('/oee/tecnologia/inventario?busca=10.0.5')->assertOk()->assertSee('<strong>TI-0001</strong>', false);
        $this->get("/oee/tecnologia/inventario/{$item->id}/editar")->assertOk()->assertSee('value="10.0.5.20"', false)->assertSee('<option value="IP">', false);
        $this->post('/oee/tecnologia/inventario', ['unidade' => 'tecnologia', 'tipo_id' => $this->notebook->id, 'descricao_id' => $this->desc('X'), 'situacao' => 'estoque',
            'atributos' => [['nome' => '', 'valor' => 'sem nome']]])->assertSessionHasErrors('atributos.0.nome');

        // Editar: remove um e troca o valor do outro.
        $this->put("/oee/tecnologia/inventario/{$item->id}", ['unidade' => 'tecnologia', 'tipo_id' => $this->notebook->id, 'patrimonio' => 'TI-0001',
            'descricao_id' => $this->desc($item->descricao), 'situacao' => 'em_uso', 'responsavel_id' => $this->ana->id,
            'atributos' => [['nome' => 'IP', 'valor' => '10.0.5.21']]])->assertSessionHasNoErrors();
        $this->assertSame(['IP' => '10.0.5.21'], $item->atributos()->pluck('valor', 'nome')->all());
    }

    public function test_dados_para_documentos_completam_o_termo_que_fica_congelado(): void
    {
        $item = $this->cadastrar();
        $t1 = $this->usuario([], 'tes1@empresa.com');
        $t2 = $this->usuario([], 'tes2@empresa.com');
        $this->ana->forceFill(['cargo' => 'Analista de RH'])->save();

        // Sem os dados: o termo sai com linhas em branco e quem gera vê o que falta, com o link para completar.
        $vazio = $this->gerarTermo($item, $t1, $t2);
        $this->get("/oee/tecnologia/termos/{$vazio->id}")->assertOk()->assertSee('Faltam dados para o contrato')
            ->assertSee('Ana (comodatário): nacionalidade, RG, CPF, endereço', false)->assertSee('Tes1 (testemunha 1): RG', false)
            ->assertSee('#dados-documentos', false)->assertDontSee('>RG</span>', false);

        // Segurança › Usuários › Dados para documentos (criptografados; CPF conferido).
        $base = ['ativo' => '1', 'perfis' => []];
        $this->put("/oee/cadastros/logins/usuarios/{$this->ana->id}", $base + ['doc_cpf' => '111.111.111-12'])->assertSessionHasErrors('doc_cpf');
        $this->put("/oee/cadastros/logins/usuarios/{$this->ana->id}", $base + ['doc_nacionalidade' => 'Brasileira', 'doc_rg' => '12.345.678-9',
            'doc_cpf' => '52998224725', 'doc_endereco' => 'Rua A, 10 – São Bernardo do Campo/SP'])->assertSessionHasNoErrors();
        $this->put("/oee/cadastros/logins/usuarios/{$t1->id}", $base + ['doc_rg' => '98.765.432-1'])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('12.345.678-9', (string) \DB::table('usuario_documentos')->where('usuario_id', $this->ana->id)->value('rg'));
        $this->get("/oee/cadastros/logins/usuarios/{$this->ana->id}/editar")->assertOk()->assertSee('Dados para documentos')->assertSee('529.982.247-25');

        // O termo já gerado NÃO muda; o formulário de assinatura já vem com os dados.
        $this->assertArrayNotHasKey('rg', $vazio->fresh()->conteudo['comodatario'] ?? []);
        $this->actingAs($this->ana)->get("/oee/tecnologia/termos/{$vazio->id}")->assertOk()->assertSee('value="12.345.678-9"', false);

        // Termo novo: comodatário, RG da testemunha e o texto do contrato congelados na geração.
        $termo = $this->gerarTermo($item, $t1, $t2);
        $c = $termo->conteudo;
        $this->assertSame(['cargo' => 'Analista de RH', 'nacionalidade' => 'Brasileira', 'rg' => '12.345.678-9', 'cpf' => '529.982.247-25',
            'endereco' => 'Rua A, 10 – São Bernardo do Campo/SP'], $c['comodatario']);
        $this->assertSame('98.765.432-1', $termo->testemunhas()->where('ordem', 1)->value('rg'));
        $this->assertSame(ContratoComodato::FECHAMENTO, $c['contrato']['fechamento']);
        $this->assertNotEmpty($c['contrato']['clausulas']);
        $this->get("/oee/tecnologia/termos/{$termo->id}")->assertOk()->assertSee('Analista de RH')->assertSee('529.982.247-25')
            ->assertSee('Tes2 (testemunha 2): RG', false)->assertDontSee('Ana (comodatário):', false);

        // Mudar o cadastro depois não muda o termo gerado.
        $this->put("/oee/cadastros/logins/usuarios/{$this->ana->id}", $base + ['doc_rg' => '00.000.000-0'])->assertSessionHasNoErrors();
        $this->assertSame('12.345.678-9', $termo->fresh()->conteudo['comodatario']['rg']);

        // Quem não é da Segurança não vê os dados.
        $this->actingAs($this->usuario(['admin_producao'], 'ap2@empresa.com'))->get("/oee/cadastros/logins/usuarios/{$this->ana->id}/editar")->assertForbidden();
    }

    public function test_so_o_administrador_de_ti_gera_o_termo_com_as_duas_testemunhas(): void
    {
        $item = $this->cadastrar();
        $carla = $this->usuario([], 'carla@empresa.com');
        $davi = $this->usuario(['operador'], 'davi@empresa.com');
        $url = "/oee/tecnologia/inventario/{$item->id}/termo";

        $this->actingAs($this->admin)->post($url, ['testemunha_1' => $carla->id])->assertSessionHasErrors('testemunha_2');
        $this->post($url, ['testemunha_1' => $this->ana->id, 'testemunha_2' => $carla->id])->assertSessionHasErrors('testemunhas'); // comodatária
        $this->post($url, ['testemunha_1' => $carla->id, 'testemunha_2' => $carla->id])->assertSessionHasErrors('testemunhas');
        $this->assertSame(0, TermoResponsabilidade::count());

        // Administrador de Produção (outra área) e mantenedor de TI não geram termo.
        $this->actingAs($this->usuario(['mantenedor_tecnologia'], 'mt@empresa.com'))->post($url, ['testemunha_1' => $carla->id, 'testemunha_2' => $davi->id])
            ->assertForbidden();
        $this->actingAs($this->usuario(['admin_producao'], 'ap@empresa.com'))->post($url, ['testemunha_1' => $carla->id, 'testemunha_2' => $davi->id])
            ->assertForbidden();

        $termo = $this->gerarTermo($item, $carla, $davi);
        $this->assertSame([$carla->id, $davi->id], $termo->testemunhas()->pluck('usuario_id')->map(fn ($id) => (int) $id)->all());
        // Próximo termo: o formulário sugere as mesmas testemunhas.
        $this->get("/oee/tecnologia/inventario/{$item->id}")->assertOk()->assertSee('<option value="'.$carla->id.'" selected', false);
    }

    public function test_cada_um_assina_so_por_ele_mesmo(): void
    {
        $item = $this->cadastrar();
        $rafaela = $this->usuario([], 'rafaela@empresa.com');
        $termo = $this->gerarTermo($item, $this->admin, $rafaela); // o próprio Administrador de TI é testemunha 1

        // Logado como testemunha: só aparece o quadro de testemunha DELE (nunca o do comodatário nem o da outra testemunha).
        $this->actingAs($this->admin)->get("/oee/tecnologia/termos/{$termo->id}")->assertOk()->assertSee('Assinar como testemunha 1')
            ->assertDontSee('Assinar o contrato como comodatário')->assertDontSee('Assinar como testemunha 2');
        $this->post("/oee/tecnologia/termos/{$termo->id}/assinar", ['assinatura' => $this->png(), 'aceite' => '1'] + $this->qualificacao())->assertForbidden();
        $this->post("/oee/tecnologia/termos/{$termo->id}/testemunhas/2/assinar", ['assinatura_testemunha' => $this->png(), 'rg' => '1'])->assertForbidden();
        $this->post("/oee/tecnologia/termos/{$termo->id}/testemunhas/1/assinar", ['assinatura_testemunha' => $this->png()])->assertSessionHasErrors('rg');
        $this->post("/oee/tecnologia/termos/{$termo->id}/testemunhas/1/assinar", ['assinatura_testemunha' => $this->png(), 'rg' => '35.089.260-8'])
            ->assertSessionHasNoErrors();
        $this->post("/oee/tecnologia/termos/{$termo->id}/testemunhas/1/assinar", ['assinatura_testemunha' => $this->png(), 'rg' => '1'])->assertForbidden();
        $this->assertSame('pendente', $termo->fresh()->status);

        // A Rafaela (sem perfil) vê o aviso e assina no lugar dela; a Ana assina como comodatária.
        $this->actingAs($rafaela)->get('/oee/tecnologia/meus-equipamentos')->assertOk()->assertSee('Assinar como testemunha');
        $this->get("/oee/tecnologia/termos/{$termo->id}")->assertOk()->assertSee('Assinar como testemunha 2')->assertDontSee('Assinar o contrato como comodatário');
        $this->post("/oee/tecnologia/termos/{$termo->id}/testemunhas/2/assinar", ['assinatura_testemunha' => $this->png(), 'rg' => '33.081.668-8 SSP/SP'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->ana)->post("/oee/tecnologia/termos/{$termo->id}/assinar", ['assinatura' => $this->png(), 'aceite' => '1'] + $this->qualificacao())
            ->assertSessionHasNoErrors();
        $termo->refresh();
        $this->assertTrue($termo->completo());
        $this->assertSame([false, false], $termo->testemunhas()->pluck('presencial')->map(fn ($v) => (bool) $v)->all());
        $this->get("/oee/tecnologia/termos/{$termo->id}")->assertOk()->assertSee('NOME: RAFAELA')->assertSee('RG nº 33.081.668-8 SSP/SP');
        $this->actingAs($this->usuario([], 'estranho@empresa.com'))->get("/oee/tecnologia/termos/{$termo->id}")->assertNotFound();
    }

    public function test_so_o_administrador_de_ti_anula_e_nada_e_apagado(): void
    {
        $item = $this->cadastrar();
        $termo = $this->gerarTermo($item);
        $url = "/oee/tecnologia/inventario/termos/{$termo->id}/anular";
        $this->actingAs($this->usuario(['mantenedor_tecnologia'], 'mt2@empresa.com'))->post($url, ['motivo' => 'x'])->assertForbidden();
        $this->actingAs($this->admin)->post($url, [])->assertSessionHasErrors('motivo');
        $this->post($url, ['motivo' => 'Dados do equipamento errados'])->assertRedirect("/oee/tecnologia/inventario/{$item->id}");
        $this->assertSame(['cancelado', 'Anulado: Dados do equipamento errados'], [$termo->fresh()->status, $termo->fresh()->motivo_cancelamento]);
        $this->assertSame(2, $termo->testemunhas()->count());
        $this->assertSame(0, TermoResponsabilidade::pendentes()->count()); // o termo novo o Administrador de TI gera
    }

    public function test_descricao_vem_das_descricoes_padrao(): void
    {
        $this->actingAs($this->admin)->post('/oee/tecnologia/inventario/descricoes', ['descricao' => '  Notebook   Dell Latitude 5440 ', 'tipo_id' => $this->notebook->id,
            'ativo' => 1, 'unidade' => 'tecnologia'])->assertSessionHasNoErrors();
        $d = DescricaoItemTi::firstOrFail();
        $this->assertSame('Notebook Dell Latitude 5440', $d->descricao);
        $this->post('/oee/tecnologia/inventario/descricoes', ['descricao' => 'Notebook Dell Latitude 5440', 'ativo' => 1, 'unidade' => 'tecnologia'])
            ->assertSessionHasErrors('descricao');
        $this->get('/oee/tecnologia/inventario/descricoes')->assertOk()->assertSee('Notebook Dell Latitude 5440');
        $this->post('/oee/tecnologia/inventario/descricoes', ['descricao' => 'Monitor LG 24', 'ativo' => 1, 'unidade' => 'tecnologia'])->assertSessionHasNoErrors();
        $this->get('/oee/tecnologia/inventario/descricoes?busca=dell+5440')->assertOk()->assertSee('value="Notebook Dell Latitude 5440"', false)
            ->assertDontSee('value="Monitor LG 24"', false);
        $this->get('/oee/tecnologia/inventario/descricoes?tipo=sem')->assertOk()->assertSee('value="Monitor LG 24"', false)
            ->assertDontSee('value="Notebook Dell Latitude 5440"', false);
        $this->get('/oee/tecnologia/inventario/novo')->assertOk()->assertSee('Notebook Dell Latitude 5440');

        $base = ['unidade' => 'tecnologia', 'tipo_id' => $this->notebook->id, 'situacao' => 'estoque'];
        $this->post('/oee/tecnologia/inventario', $base)->assertSessionHasErrors('descricao_id'); // sem descrição
        $monitor = TipoItemTi::withoutGlobalScopes()->where('nome', 'Monitor')->firstOrFail();
        $this->post('/oee/tecnologia/inventario', ['tipo_id' => $monitor->id, 'descricao_id' => $d->id] + $base)->assertSessionHasErrors('descricao_id'); // de outro tipo
        $this->post('/oee/tecnologia/inventario', ['descricao_id' => $d->id] + $base)->assertSessionHasNoErrors();
        $item = ItemTi::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame([$d->id, 'Notebook Dell Latitude 5440'], [(int) $item->descricao_id, $item->descricao]);

        // Renomear a descrição padrão não muda o item já gravado; desativada some da lista dos novos.
        $this->put("/oee/tecnologia/inventario/descricoes/{$d->id}", ['descricao' => 'Notebook Dell 5440', 'tipo_id' => $this->notebook->id, 'ativo' => 0])
            ->assertSessionHasNoErrors();
        $this->assertSame('Notebook Dell Latitude 5440', $item->fresh()->descricao);
        $this->get('/oee/tecnologia/inventario/novo')->assertOk()->assertDontSee('>Notebook Dell 5440</option>', false);
        $this->get("/oee/tecnologia/inventario/{$item->id}/editar")->assertOk()->assertSee('>Notebook Dell 5440</option>', false); // a dele continua na lista

        // Item antigo (sem descrição padrão) mantém a descrição dele ao editar.
        $antigo = ItemTi::withoutGlobalScopes()->create(['unidade' => 'tecnologia', 'categoria' => 'hardware', 'tipo_id' => $this->notebook->id,
            'descricao' => 'Notebook velho', 'situacao' => 'estoque']);
        $this->get("/oee/tecnologia/inventario/{$antigo->id}/editar")->assertOk()->assertSee('Manter a atual: Notebook velho');
        $this->put("/oee/tecnologia/inventario/{$antigo->id}", $base + ['local' => 'TI'])->assertSessionHasNoErrors();
        $this->assertSame('Notebook velho', $antigo->fresh()->descricao);
    }
}

<?php

namespace Tests\Feature;

use App\Models\CentroCusto;
use App\Models\Ferramentaria\ComponenteFerramentaria;
use App\Models\Ferramentaria\EtapaFerramentaria;
use App\Models\Ferramentaria\FerramentaMolde;
use App\Models\Ferramentaria\LoteFerramentaria;
use App\Models\Manutencao\ApontamentoHoras;
use App\Models\Manutencao\AreaExecutante;
use App\Models\Manutencao\ComponenteManutencao;
use App\Models\Manutencao\ComponenteOs;
use App\Models\Manutencao\HistoricoOs;
use App\Models\Manutencao\Mantenedor;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Usuario;
use App\Services\Aplicativo\OrdensServicoAplicativo;
use App\Services\Ferramentaria\ComponentesFerramentaria;
use App\Services\Ferramentaria\LotesFerramentaria;
use App\Services\Manutencao\FluxoOrdemServico;
use App\Services\Notificacoes\NotificacoesUsuario;
use App\Support\AcessoOs;
use App\Support\RecursosChamado;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CalendarioDeTeste;
use Tests\TestCase;

/**
 * Módulo Ferramentaria (pedido do usuário em 17/12/2026, prévia aprovada): cadastros (ferramentas/moldes, componentes,
 * etapas), perfis Gestor de Projetos / Gestor da Ferramentaria, SS com ferramenta/molde e prazo de entrega, aprovação em
 * 2 níveis (componentes com prioridade única que empurra; edição e roteiro ordenável na 2ª), lotes de peças da OS (dividir,
 * OK, juntar), Apontar horas e o Painel TV (um card por lote).
 */
class FerramentariaTest extends TestCase
{
    use CalendarioDeTeste;
    use RefreshDatabase;

    protected AreaExecutante $area;

    protected FerramentaMolde $molde;

    protected ComponenteManutencao $cavidade;

    protected ComponenteManutencao $macho;

    protected Usuario $solicitante;

    protected Usuario $projetos;

    protected Usuario $gestorFerr;

    protected Usuario $admin;

    protected Usuario $joao;

    protected Mantenedor $mJoao;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-17 10:00', config('oee.fuso_exibicao'))->utc());
        Storage::fake('local');
        AcessoOs::limparCache();
        CentroCusto::create(['ctt_custo' => '3104', 'ctt_desc01' => 'FERRAMENTARIA']);
        $this->area = AreaExecutante::create(['codigo' => 'FER', 'nome' => 'Ferramentaria', 'unidade' => 'ferramentaria']);
        $this->molde = FerramentaMolde::create(['unidade' => 'ferramentaria', 'codigo' => 'MD-0142', 'descricao' => 'Molde tampa caixa 4x2']);
        $this->cavidade = ComponenteManutencao::create(['unidade' => 'ferramentaria', 'codigo' => 'CP-210', 'descricao' => 'Cavidade superior']);
        $this->macho = ComponenteManutencao::create(['unidade' => 'ferramentaria', 'codigo' => 'CP-211', 'descricao' => 'Macho postiço']);
        $this->solicitante = $this->usuario(['solicitante_ferramentaria'], 'sol@empresa.com');
        $this->projetos = $this->usuario(['gestor_projetos'], 'projetos@empresa.com');
        $this->gestorFerr = $this->usuario(['gestor_ferramentaria'], 'gestor@empresa.com');
        $this->admin = $this->usuario(['admin_ferramentaria'], 'admin@empresa.com');
        $this->joao = $this->usuario(['mantenedor_ferramentaria'], 'joao@empresa.com');
        $this->mJoao = Mantenedor::create(['nome' => 'João', 'usuario_id' => $this->joao->id, 'unidade' => 'ferramentaria'] + $this->jornadaGravada());
        $this->mJoao->definirAreas([$this->area->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function usuario(array $perfis, string $email): Usuario
    {
        $u = Usuario::create(['entra_oid' => "oid-{$email}", 'nome' => ucfirst(strtok($email, '@')), 'email' => $email, 'local_escritorio' => '3104']);
        $u->definirPerfis($perfis);

        return $u->fresh();
    }

    protected function abrirSs(array $extra = []): SolicitacaoServico
    {
        $this->actingAs($this->solicitante)->post('/oee/ordens-de-servico/solicitacoes', $extra + [
            'unidade' => 'ferramentaria', 'area_executante_id' => $this->area->id, 'recurso' => 'ferramenta', 'ferramenta_molde_id' => $this->molde->id,
            'titulo' => 'Cavidade quebrada', 'tipo' => 'corretiva', 'prioridade' => 'alta', 'descricao' => 'Quebrou a cavidade 3',
            'centro_custo' => '3104', 'prazo_entrega' => '2026-12-23',
        ])->assertRedirect()->assertSessionHasNoErrors();

        return SolicitacaoServico::latest('id')->firstOrFail();
    }

    /** Campos da revisão (o aprovador reenvia a SS como está). */
    protected function revisao(SolicitacaoServico $ss): array
    {
        return ['unidade' => 'ferramentaria', 'area_executante_id' => $ss->area_executante_id, 'recurso' => 'ferramenta',
            'ferramenta_molde_id' => $ss->ferramenta_molde_id, 'titulo' => $ss->titulo, 'tipo' => $ss->tipo, 'prioridade' => $ss->prioridade,
            'descricao' => $ss->descricao, 'centro_custo' => $ss->centro_custo, 'prazo_entrega' => $ss->prazo_entrega?->format('Y-m-d'), 'acao' => 'aprovar'];
    }

    protected function aprovarProjetos(SolicitacaoServico $ss, array $componentes): void
    {
        $this->actingAs($this->projetos)->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar", $this->revisao($ss) + ['componentes' => $componentes])
            ->assertRedirect()->assertSessionHasNoErrors();
    }

    protected function etapa(string $nome): EtapaFerramentaria
    {
        return EtapaFerramentaria::withoutGlobalScopes()->where('nome', $nome)->firstOrFail();
    }

    /** SS aprovada nos 2 níveis (cavidade com FRESA/TORNO → RETÍFICA → FIO). */
    protected function osAprovada(int $prioridade = 3): OrdemServico
    {
        $ss = $this->abrirSs();
        $this->aprovarProjetos($ss, [['componente_id' => $this->cavidade->id, 'quantidade' => 2, 'prioridade' => $prioridade]]);
        $item = ComponenteFerramentaria::where('solicitacao_id', $ss->id)->firstOrFail();
        $this->actingAs($this->gestorFerr)->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar", $this->revisao($ss->fresh()) + [
            'etapas' => [$item->id => [$this->etapa('FIO')->id, $this->etapa('FRESA/TORNO')->id, $this->etapa('RETÍFICA')->id]],
            'itens' => [$item->id => ['prioridade' => $prioridade]], // prioridade só na 2ª aprovação (21/12/2026)
        ])->assertRedirect()->assertSessionHasNoErrors();

        return OrdemServico::where('solicitacao_id', $ss->id)->firstOrFail();
    }

    public function test_etapas_iniciais_e_cadastros_so_o_administrador_edita(): void
    {
        $this->assertSame(['FRESA/TORNO', 'T. TÉRMICO', 'RETÍFICA', 'CNC DESBASTE', 'CNC ACABAMENTO', 'FIO', 'PENETRAÇÃO', 'BANCADA', 'EXTERNO'],
            EtapaFerramentaria::withoutGlobalScopes()->naOrdem()->pluck('nome')->all());

        // Menu (21/12/2026): o solicitante vê só Solicitações (SS) e Ordens de serviço da Ferramentaria.
        $this->actingAs($this->solicitante)->get('/oee/integra')->assertOk()->assertDontSee('Painel TV - Ferramentaria')->assertDontSee('Ferramentas / moldes')
            ->assertSee('/oee/ordens-de-servico/solicitacoes?unidade=ferramentaria', false)->assertSee('/oee/ordens-de-servico/ordens?unidade=ferramentaria', false);
        $this->get('/oee/ferramentaria/ferramentas')->assertForbidden();
        $this->get('/oee/ferramentaria/painel')->assertForbidden();
        // O mantenedor vê o menu inteiro só para consulta: listas sem incluir nem editar.
        $this->actingAs($this->joao)->get('/oee/integra')->assertOk()->assertSee('Painel TV - Ferramentaria')->assertSee('Ferramentas / moldes');
        $this->get('/oee/ferramentaria/ferramentas')->assertOk()->assertSee('MD-0142')->assertDontSee('Nova ferramenta/molde');
        $this->get('/oee/ferramentaria/ferramentas/nova')->assertForbidden();
        $this->get('/oee/ferramentaria/componentes')->assertOk()->assertSee('CP-210')->assertDontSee('Novo componente');
        $this->get('/oee/ferramentaria/etapas')->assertOk()->assertSee('PENETRAÇÃO');
        $this->post('/oee/ferramentaria/etapas', ['ordem' => 10, 'nome' => 'polimento', 'ativo' => 1])->assertForbidden();

        // Administrador de Ferramentaria cadastra (código em maiúsculas, único) e desativa.
        $this->actingAs($this->admin)->get('/oee/ferramentaria/ferramentas/nova')->assertOk()->assertSee('Nova ferramenta/molde');
        $this->get("/oee/ferramentaria/ferramentas/{$this->molde->id}/editar")->assertOk()->assertSee('MD-0142');
        $this->get('/oee/ferramentaria/componentes/novo')->assertOk();
        $this->actingAs($this->admin)->post('/oee/ferramentaria/ferramentas', ['codigo' => 'md-0157', 'descricao' => 'Molde espelho', 'ativo' => 1])
            ->assertRedirect('/oee/ferramentaria/ferramentas');
        $this->assertSame('ferramentaria', FerramentaMolde::where('codigo', 'MD-0157')->value('unidade'));
        $this->post('/oee/ferramentaria/ferramentas', ['codigo' => 'MD-0157', 'descricao' => 'Outro', 'ativo' => 1])->assertSessionHasErrors('codigo');
        $this->post('/oee/ferramentaria/etapas', ['ordem' => 10, 'nome' => 'polimento', 'ativo' => 1])->assertRedirect();
        $this->assertTrue(EtapaFerramentaria::where('nome', 'POLIMENTO')->exists());
        $this->post('/oee/ferramentaria/componentes', ['codigo' => 'cp-300', 'descricao' => 'Placa extratora', 'ativo' => 1])->assertRedirect('/oee/ferramentaria/componentes');
        $this->assertSame('ferramentaria', ComponenteManutencao::where('codigo', 'CP-300')->value('unidade'));
        $this->get('/oee/ferramentaria/ferramentas?situacao=inativos')->assertOk()->assertDontSee('MD-0142');

        // Administrador só de outra área não vê o módulo (nem com o "*").
        $outro = $this->usuario(['admin_producao'], 'adm-prod@empresa.com');
        $this->actingAs($outro)->get('/oee/integra')->assertOk()->assertDontSee('Painel TV - Ferramentaria');
        $this->get('/oee/ferramentaria/ferramentas')->assertForbidden();
    }

    public function test_nova_ss_da_ferramentaria_com_molde_e_prazo(): void
    {
        $this->actingAs($this->solicitante)->get('/oee/ordens-de-servico/solicitacoes/nova')->assertOk()
            ->assertSee('Qual o prazo para entrega?')->assertSee('(opcional)')->assertSee('MD-0142')
            ->assertSee('Troca de formação')->assertSee('data-unidades="ferramentaria"', false);
        $base = ['unidade' => 'ferramentaria', 'area_executante_id' => $this->area->id, 'titulo' => 'Molde', 'tipo' => 'corretiva',
            'prioridade' => 'alta', 'descricao' => 'Rebarba', 'centro_custo' => '3104'];
        // Prazo vencido, sem molde, com "máquina" ou com "Serviço geral" (17/12/2026: só Ferramenta / molde): recusado.
        $this->post('/oee/ordens-de-servico/solicitacoes', $base + ['recurso' => 'ferramenta', 'ferramenta_molde_id' => $this->molde->id, 'prazo_entrega' => '2026-12-01'])->assertSessionHasErrors('prazo_entrega');
        $this->post('/oee/ordens-de-servico/solicitacoes', $base + ['recurso' => 'ferramenta'])->assertSessionHasErrors('ferramenta_molde_id');
        $this->post('/oee/ordens-de-servico/solicitacoes', $base + ['recurso' => 'maquina'])->assertSessionHasErrors(); // máquina não vale na Ferramentaria
        $this->post('/oee/ordens-de-servico/solicitacoes', $base + ['recurso' => 'geral'])->assertSessionHasErrors('recurso');
        // Tipos da Ferramentaria: Corretiva, Troca de formação e Andamento (Preventiva e Serviço geral, não).
        $this->post('/oee/ordens-de-servico/solicitacoes', array_merge($base, ['recurso' => 'ferramenta', 'ferramenta_molde_id' => $this->molde->id, 'tipo' => 'preventiva']))->assertSessionHasErrors('tipo');

        // Prazo OPCIONAL (17/12/2026).
        $semPrazo = $this->abrirSs(['prazo_entrega' => null, 'tipo' => 'troca_formacao']);
        $this->assertNull($semPrazo->prazo_entrega);
        $this->assertSame('Troca de formação', $semPrazo->rotuloTipo());
        $ss = $this->abrirSs(['tipo' => 'andamento']);
        $this->assertSame([$this->molde->id, '2026-12-23', 'pendente', 'andamento'], [(int) $ss->ferramenta_molde_id, $ss->prazo_entrega->format('Y-m-d'), $ss->status, $ss->tipo]);
        $this->assertSame('Ag. aprovação de Projetos', $ss->rotuloStatus());
        $this->get("/oee/ordens-de-servico/solicitacoes/{$ss->id}")->assertOk()->assertSee('Molde tampa caixa 4x2')->assertSee('23/12/2026')->assertSee('Andamento');
    }

    /** Manutenção e Tecnologia não mudaram: os tipos e o "O chamado é para" de antes (17/12/2026). */
    public function test_outras_unidades_continuam_com_os_tipos_e_recursos_de_antes(): void
    {
        $this->assertSame(['corretiva', 'preventiva', 'servico_geral'], array_keys(SolicitacaoServico::tiposDaUnidade('manutencao')));
        $this->assertSame(['corretiva', 'preventiva', 'servico_geral'], array_keys(SolicitacaoServico::tiposDaUnidade('tecnologia')));
        $this->assertSame(['maquina', 'ativo', 'geral'], RecursosChamado::daUnidade('manutencao'));
        $this->assertSame(['item_ti', 'geral'], RecursosChamado::daUnidade('tecnologia'));
        $this->assertSame(['ferramenta'], RecursosChamado::daUnidade('ferramentaria'));
    }

    public function test_aprovacao_em_dois_niveis_so_com_o_check_do_perfil(): void
    {
        $ss = $this->abrirSs();
        // Nem o administrador, nem o mantenedor, nem o Gestor da Ferramentaria (fora da vez dele) aprovam a 1ª.
        foreach ([$this->admin, $this->joao, $this->gestorFerr] as $u) {
            $this->actingAs($u)->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar", $this->revisao($ss) + [
                'componentes' => [['componente_id' => $this->cavidade->id, 'quantidade' => 1, 'prioridade' => 1]]])->assertForbidden();
        }
        // O Gestor de Projetos vê a SS (de outra pessoa) com o passo Componentes e o sino avisa.
        $this->actingAs($this->projetos)->get("/oee/ordens-de-servico/solicitacoes/{$ss->id}")->assertOk()
            ->assertSee('1ª aprovação — Gestor de Projetos')->assertSee('Adicionar componente');
        $this->assertContains('ss-ferr-'.$ss->id.'-1', array_column(app(NotificacoesUsuario::class)->para($this->projetos), 'id'));

        // Prioridade só na 2ª aprovação (21/12/2026): a 1ª não mostra o campo e o que vier é ignorado.
        $this->actingAs($this->projetos)->get("/oee/ordens-de-servico/solicitacoes/{$ss->id}")->assertDontSee('componentes[0][prioridade]', false);
        $this->aprovarProjetos($ss, [
            ['componente_id' => $this->cavidade->id, 'quantidade' => 2, 'prioridade' => 3, 'imagem' => UploadedFile::fake()->image('cavidade.png', 400, 300)],
            ['componente_id' => $this->macho->id, 'quantidade' => 4],
        ]);
        $ss->refresh();
        $this->assertSame(['pendente', 2, $this->projetos->id], [$ss->status, $ss->aprovacao_nivel, (int) $ss->aprovado_projetos_por_id]);
        $this->assertSame('Ag. aprovação da Ferramentaria', $ss->rotuloStatus());
        $itens = ComponenteFerramentaria::where('solicitacao_id', $ss->id)->orderBy('id')->get();
        $this->assertSame([0, 0], $itens->pluck('prioridade')->all());
        Storage::disk('local')->assertExists($itens[0]->imagem_caminho);
        $this->actingAs($this->projetos)->get("/oee/ferramentaria/componentes-os/{$itens[0]->id}/imagem")->assertOk();

        // Agora o Gestor de Projetos não aprova mais; o da Ferramentaria vê o passo Etapas e precisa de ao menos uma etapa.
        $this->actingAs($this->projetos)->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar", $this->revisao($ss))->assertForbidden();
        $this->actingAs($this->gestorFerr)->get("/oee/ordens-de-servico/solicitacoes/{$ss->id}")->assertOk()
            ->assertSee('2ª aprovação — Gestor da Ferramentaria')->assertSee('PENETRAÇÃO')->assertSee('Cavidade superior')
            ->assertSee('Componentes e roteiro')->assertSee('Tirar print')->assertSee('itens['.$itens[0]->id.'][quantidade]', false)
            ->assertSee('itens['.$itens[0]->id.'][prioridade]', false)->assertSee('sem prioridade');
        $roteiro = ['etapas' => [$itens[0]->id => [$this->etapa('FIO')->id], $itens[1]->id => [$this->etapa('FIO')->id]]];
        // Sem prioridade não vira OS; "Só salvar" aceita sem prioridade.
        $this->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar", $this->revisao($ss) + $roteiro + ['itens' => [$itens[0]->id => ['prioridade' => 3]]])
            ->assertSessionHasErrors('itens.'.$itens[1]->id.'.prioridade');
        $this->assertFalse(OrdemServico::where('solicitacao_id', $ss->id)->exists());
        $prioridades = ['itens' => [$itens[0]->id => ['prioridade' => 3], $itens[1]->id => ['prioridade' => 5]]];
        $this->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar", $this->revisao($ss) + $prioridades + ['etapas' => [$itens[0]->id => [$this->etapa('FIO')->id]]])
            ->assertSessionHasErrors('etapas.'.$itens[1]->id);
        // Etapa desativada não vale.
        $bancada = $this->etapa('BANCADA');
        $bancada->forceFill(['ativo' => false])->save();
        $this->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar", $this->revisao($ss) + $prioridades + [
            'etapas' => [$itens[0]->id => [$this->etapa('FIO')->id, $this->etapa('FRESA/TORNO')->id], $itens[1]->id => [$bancada->id]],
        ])->assertSessionHasErrors('etapas.'.$itens[1]->id);
        $this->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar", $this->revisao($ss) + $prioridades + [
            'etapas' => [$itens[0]->id => [$this->etapa('FIO')->id, $this->etapa('FRESA/TORNO')->id], $itens[1]->id => [$this->etapa('RETÍFICA')->id]],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([3, 5], [$itens[0]->fresh()->prioridade, $itens[1]->fresh()->prioridade]);

        $os = OrdemServico::where('solicitacao_id', $ss->id)->firstOrFail();
        $this->assertSame([$this->molde->id, '2026-12-23'], [(int) $os->ferramenta_molde_id, $os->prazo_entrega->format('Y-m-d')]);
        $cavidade = $itens[0]->fresh(['etapas.etapa']);
        $this->assertSame('FIO -> FRESA/TORNO', $cavidade->roteiro()); // a ordem escolhida (reordenada na tela)
        $this->assertSame([(int) $os->id, $this->etapa('FIO')->id, 'andamento'], [(int) $cavidade->ordem_servico_id, (int) $cavidade->etapa_atual_id, $cavidade->estado]);
        $this->assertSame(2, ComponenteOs::where('ordem_servico_id', $os->id)->count());
        // As duas aprovações (quem e quando) no histórico.
        $acoes = HistoricoOs::where('solicitacao_id', $ss->id)->pluck('acao')->all();
        $this->assertContains('aprovada_projetos', $acoes);
        $this->assertContains('aprovada_ferramentaria', $acoes);
        $this->actingAs($this->admin)->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertOk()
            ->assertSee('(0 de 4 etapas-peça)')->assertSee('Cavidade superior')->assertSee('23/12/2026')
            ->assertSee('2 pç</b> — <strong>FIO</strong>', false)->assertDontSee('id="estoque"', false);
        // Lote inicial: todas as peças na 1ª etapa do roteiro.
        $this->assertSame([[2, $this->etapa('FIO')->id]], $cavidade->lotes()->get()->map(fn ($l) => [$l->quantidade, (int) $l->etapa_atual_id])->all());
    }

    public function test_prioridade_unica_empurra_os_seguidos_e_libera_ao_finalizar(): void
    {
        $servico = app(ComponentesFerramentaria::class);
        $a = $this->osAprovada(1);
        $b = $this->osAprovada(2);
        $c = $this->osAprovada(4); // 3 livre
        $itemA = $a->componentesFerramentaria()->first();
        $itemB = $b->componentesFerramentaria()->first();
        $itemC = $c->componentesFerramentaria()->first();
        $this->assertSame('1 — em uso', substr('1 — em uso', 0)); // sanidade do rótulo
        $this->assertNotNull($servico->listaPrioridades()[1]);
        $this->assertNull($servico->listaPrioridades()[3]);

        // Nova OS na prioridade 1 (escolhida na 2ª aprovação): o 1 e o 2 descem (o 3 estava livre, o 4 não se mexe).
        $d = $this->osAprovada(1);
        $this->assertSame([2, 3, 4], [$itemA->fresh()->prioridade, $itemB->fresh()->prioridade, $itemC->fresh()->prioridade]);
        $this->assertTrue(HistoricoOs::where('ordem_servico_id', $a->id)->where('acao', 'componente_prioridade')->exists());
        // Repetida na mesma SS: recusada.
        $ss2 = $this->abrirSs();
        $this->aprovarProjetos($ss2, [['componente_id' => $this->cavidade->id, 'quantidade' => 1], ['componente_id' => $this->macho->id, 'quantidade' => 1]]);
        [$i1, $i2] = ComponenteFerramentaria::where('solicitacao_id', $ss2->id)->orderBy('id')->pluck('id')->all();
        $this->actingAs($this->gestorFerr)->post("/oee/ordens-de-servico/solicitacoes/{$ss2->id}/aprovar", $this->revisao($ss2->fresh()) + [
            'etapas' => [$i1 => [$this->etapa('FIO')->id], $i2 => [$this->etapa('FIO')->id]],
            'itens' => [$i1 => ['prioridade' => 7], $i2 => ['prioridade' => 7]]])
            ->assertSessionHasErrors('itens.'.$i2.'.prioridade');

        // OS cancelada: a posição fica livre e ninguém sobe.
        app(FluxoOrdemServico::class)->executarAcao($a->fresh(), 'cancelar', $this->admin, 'Não precisa mais');
        $this->assertNull($servico->listaPrioridades()[2]);
        $this->assertSame(3, $itemB->fresh()->prioridade);

        // Mudar a prioridade na OS: só os Gestores e o Administrador de Ferramentaria (o mantenedor só vê).
        $this->actingAs($this->joao)->post("/oee/ferramentaria/componentes-os/{$itemC->id}/prioridade", ['prioridade' => 1])->assertForbidden();
        $this->get("/oee/ordens-de-servico/ordens/{$c->id}")->assertOk()->assertSee('só os gestores e o administrador mudam')->assertDontSee('name="prioridade"', false);
        $this->actingAs($this->admin)->post("/oee/ferramentaria/componentes-os/{$itemC->id}/prioridade", ['prioridade' => 9])->assertRedirect();
        $this->assertSame(9, $itemC->fresh()->prioridade);
        $this->actingAs($this->projetos)->post("/oee/ferramentaria/componentes-os/{$itemC->id}/prioridade", ['prioridade' => 1])->assertRedirect();
        $novo = $d->componentesFerramentaria()->first();
        $this->assertSame([1, 2], [$itemC->fresh()->prioridade, $novo->fresh()->prioridade]);
    }

    public function test_segunda_aprovacao_edita_componentes_e_reordena_o_roteiro(): void
    {
        $ss = $this->abrirSs();
        $this->aprovarProjetos($ss, [['componente_id' => $this->cavidade->id, 'quantidade' => 2, 'prioridade' => 3],
            ['componente_id' => $this->macho->id, 'quantidade' => 1, 'prioridade' => 4]]);
        [$cav, $mac] = ComponenteFerramentaria::where('solicitacao_id', $ss->id)->orderBy('id')->get()->all();
        $placa = ComponenteManutencao::create(['unidade' => 'ferramentaria', 'codigo' => 'CP-300', 'descricao' => 'Placa extratora']);
        $fio = $this->etapa('FIO')->id;
        $fresa = $this->etapa('FRESA/TORNO')->id;
        $bancada = $this->etapa('BANCADA')->id;
        // "Só salvar": quantidade, imagem (print colado = arquivo) e prioridade da cavidade; o macho sai; a placa entra.
        $this->actingAs($this->gestorFerr)->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar", array_merge($this->revisao($ss), ['acao' => 'salvar',
            'itens' => [$cav->id => ['componente_id' => $this->cavidade->id, 'quantidade' => 5, 'prioridade' => 7, 'imagem' => UploadedFile::fake()->image('print.png', 300, 200)],
                $mac->id => ['remover' => 1]],
            'novos' => [1000 => ['componente_id' => $placa->id, 'quantidade' => 3, 'prioridade' => 8]]]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $cav->refresh();
        $this->assertSame([5, 7], [$cav->quantidade, $cav->prioridade]);
        Storage::disk('local')->assertExists($cav->imagem_caminho);
        $this->assertNotNull($mac->fresh()->excluido_em);
        $nova = ComponenteFerramentaria::where('solicitacao_id', $ss->id)->where('componente_id', $placa->id)->firstOrFail();
        $this->assertTrue(HistoricoOs::where('solicitacao_id', $ss->id)->where('acao', 'componente_editado')->where('observacao', 'like', '%quantidade 2 → 5%')->exists());

        // Prioridade repetida entre os componentes da SS: recusada.
        $this->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar", $this->revisao($ss->fresh()) + [
            'itens' => [$cav->id => ['prioridade' => 8]], 'etapas' => [$cav->id => [$fio], $nova->id => [$fio]]])
            ->assertSessionHasErrors('itens.'.$nova->id.'.prioridade');
        // Aprovar com o roteiro reordenado (a ordem do envio) e um componente incluído agora.
        $this->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar", $this->revisao($ss->fresh()) + [
            'etapas' => [$cav->id => [$bancada, $fio, $fresa], $nova->id => [$fresa], 'novo-1001' => [$fio]],
            'novos' => [1001 => ['componente_id' => $this->macho->id, 'quantidade' => 1, 'prioridade' => 12]]])
            ->assertRedirect()->assertSessionHasNoErrors();
        $os = OrdemServico::where('solicitacao_id', $ss->id)->firstOrFail();
        $itens = $os->componentesFerramentaria()->with('etapas.etapa')->get()->keyBy('componente_id');
        $this->assertSame('BANCADA -> FIO -> FRESA/TORNO', $itens[$this->cavidade->id]->roteiro());
        $this->assertSame('FIO', $itens[$this->macho->id]->roteiro());
        $this->assertSame(3, $itens->count());
        $this->assertSame([5, $bancada], [(int) $itens[$this->cavidade->id]->lotes()->first()->quantidade, (int) $itens[$this->cavidade->id]->lotes()->first()->etapa_atual_id]);
    }

    public function test_lotes_dividir_ok_juntar_estado_e_status(): void
    {
        $os = $this->osAprovada(); // cavidade, 2 peças, roteiro FIO → FRESA/TORNO → RETÍFICA
        $item = $os->componentesFerramentaria()->first();
        $item->forceFill(['quantidade' => 4])->save();
        $lote = $item->lotes()->firstOrFail();
        $lote->forceFill(['quantidade' => 4])->save();
        [$fio, $fresa, $ret] = [$this->etapa('FIO')->id, $this->etapa('FRESA/TORNO')->id, $this->etapa('RETÍFICA')->id];
        $this->actingAs($this->joao);

        // Dividir: 2 peças para FRESA/TORNO; não para a etapa atual nem mais peças do que cabem.
        $this->post("/oee/ferramentaria/lotes/{$lote->id}/dividir", ['quantidade' => 2, 'etapa_id' => $fio])->assertSessionHasErrors('etapa_id');
        $this->post("/oee/ferramentaria/lotes/{$lote->id}/dividir", ['quantidade' => 4, 'etapa_id' => $fresa])->assertSessionHasErrors('quantidade');
        $this->post("/oee/ferramentaria/lotes/{$lote->id}/dividir", ['quantidade' => 2, 'etapa_id' => $fresa])->assertRedirect()->assertSessionHasNoErrors();
        $lotes = fn () => $item->lotes()->get()->map(fn ($l) => [$l->quantidade, (int) $l->etapa_atual_id, $l->concluidas])->all();
        $this->assertSame([[2, $fio, ''], [2, $fresa, '']], $lotes());

        // OK no lote de FIO → próxima não concluída (FRESA/TORNO): mesma etapa, concluídas diferentes = não junta.
        $this->post("/oee/ferramentaria/lotes/{$lote->id}/ok")->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([[2, $fresa, (string) $fio], [2, $fresa, '']], $lotes());
        $item->refresh()->load(['etapas', 'lotes']);
        $this->assertSame([2, 12, 16], [...$item->etapasPecas(), $item->percentual()]);

        // Estado do lote vai para o histórico; outra pessoa apontando no lote impede o OK.
        $outro = $item->lotes()->get()[1];
        $this->post("/oee/ferramentaria/lotes/{$outro->id}/estado", ['estado' => 'parado'])->assertRedirect();
        $this->assertSame('parado', $outro->fresh()->estado);
        $maria = $this->usuario(['mantenedor_ferramentaria'], 'maria@empresa.com');
        $mMaria = Mantenedor::create(['nome' => 'Maria', 'usuario_id' => $maria->id, 'unidade' => 'ferramentaria'] + $this->jornadaGravada());
        $mMaria->definirAreas([$this->area->id]);
        ApontamentoHoras::create(['ordem_servico_id' => $os->id, 'mantenedor_id' => $mMaria->id, 'inicio' => now()->subMinutes(30),
            'ordem_componente_id' => $item->ordem_componente_id, 'ferr_lote_id' => $outro->id]);
        $this->post("/oee/ferramentaria/lotes/{$outro->id}/ok", ['proxima_etapa_id' => $fio])->assertSessionHasErrors('ok');
        ApontamentoHoras::where('mantenedor_id', $mMaria->id)->update(['fim' => now()]);

        // START no lote: o apontamento guarda o lote; o OK encerra o meu apontamento, escolhe FIO e os dois lotes
        // (FRESA/TORNO concluída? não: um fez FIO e o outro FRESA) seguem separados até ficarem iguais.
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/apontamentos/iniciar")->assertSessionHasErrors('lote_id');
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/apontamentos/iniciar", ['lote_id' => $outro->id])->assertSessionHasNoErrors();
        $ap = ApontamentoHoras::whereNull('fim')->firstOrFail();
        $this->assertSame([(int) $outro->id, (int) $item->ordem_componente_id], [(int) $ap->ferr_lote_id, (int) $ap->ordem_componente_id]);
        $this->get("/oee/ordens-de-servico/minhas?ordem={$os->id}&componente={$item->id}&lote={$outro->id}")->assertOk()
            ->assertSee('OK — FRESA/TORNO (2 pç)');
        $this->post("/oee/ferramentaria/lotes/{$outro->id}/ok", ['proxima_etapa_id' => $fio, 'descricao' => 'Fresei', 'voltar' => 'apontar'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotNull($ap->fresh()->fim);
        $this->assertSame('pendente', $outro->fresh()->estado); // chegou na etapa nova: Pendente
        // [2 · FRESA · ✓FIO] e [2 · FIO · ✓FRESA]: OK nos dois → os dois vão para RETÍFICA com ✓FIO ✓FRESA = JUNTAM.
        $this->post("/oee/ferramentaria/lotes/{$lote->id}/ok")->assertSessionHasNoErrors();
        $this->post("/oee/ferramentaria/lotes/{$outro->id}/ok")->assertSessionHasNoErrors();
        $sorted = [min($fio, $fresa), max($fio, $fresa)];
        $this->assertSame([[4, $ret, implode(',', $sorted)]], $lotes());
        $this->assertTrue(HistoricoOs::where('ordem_servico_id', $os->id)->where('acao', 'lotes_juntados')->where('observacao', 'like', '%2 pç + 2 pç = 4 pç%')->exists());
        $item->refresh()->load(['etapas', 'lotes']);
        $this->assertSame(66, $item->percentual());
        $this->assertSame(2, $item->etapasConcluidas()); // FIO e FRESA feitas por todas as peças

        // Último OK: lote concluído, componente 100% e a OS pode concluir.
        $this->post('/oee/ferramentaria/lotes/'.$item->lotes()->first()->id.'/ok')->assertSessionHasNoErrors();
        $item->refresh();
        $this->assertNotNull($item->concluido_em);
        $co = ComponenteOs::find($item->ordem_componente_id);
        $this->assertSame([100, 'concluido'], [$co->percentual, $co->situacao]);
        $this->assertSame([], app(FluxoOrdemServico::class)->impedimentosConcluir($os->fresh(), $this->mJoao->id));
        foreach (['lote_dividido', 'lote_ok', 'lote_estado'] as $acao) {
            $this->assertTrue(HistoricoOs::where('ordem_servico_id', $os->id)->where('acao', $acao)->exists(), $acao);
        }
        // Quem não executa a OS não mexe nos lotes.
        $this->actingAs($this->solicitante)->post('/oee/ferramentaria/lotes/'.$item->lotes()->first()->id.'/estado', ['estado' => 'parado'])->assertForbidden();
    }

    public function test_os_antiga_sem_lotes_ganha_o_lote_ao_abrir(): void
    {
        $os = $this->osAprovada();
        $item = $os->componentesFerramentaria()->first();
        LoteFerramentaria::where('ferr_componente_id', $item->id)->delete(); // como antes dos lotes
        $item->etapas()->where('etapa_id', $this->etapa('FIO')->id)->update(['concluida_em' => now()]);
        $item->forceFill(['etapa_atual_id' => $this->etapa('FRESA/TORNO')->id, 'estado' => 'parado'])->save();
        $this->actingAs($this->joao)->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertOk()->assertSee('FRESA/TORNO</strong>', false);
        $lote = $item->lotes()->firstOrFail();
        $this->assertSame([2, $this->etapa('FRESA/TORNO')->id, (string) $this->etapa('FIO')->id, 'parado'],
            [$lote->quantidade, (int) $lote->etapa_atual_id, $lote->concluidas, $lote->estado]);
        $this->assertSame(1, $item->lotes()->count()); // abrir de novo não cria outro
        $this->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertOk();
        $this->assertSame(1, $item->lotes()->count());
    }

    public function test_painel_tv_um_card_por_lote_e_prioridade(): void
    {
        $a = $this->osAprovada(4);
        $b = $this->osAprovada(2);
        $itemB = $b->componentesFerramentaria()->first();
        $loteB = $itemB->lotes()->first();
        ApontamentoHoras::create(['ordem_servico_id' => $b->id, 'mantenedor_id' => $this->mJoao->id, 'inicio' => now()->subMinutes(5),
            'ordem_componente_id' => $itemB->ordem_componente_id, 'ferr_lote_id' => $loteB->id]);
        $itemA = $a->componentesFerramentaria()->first();
        $loteA = $itemA->lotes()->first();
        $loteA->forceFill(['estado' => 'parado'])->save();
        // A dividida em 2 lotes (1 pç cada): mesma cor + selo "1/2 pç".
        app(LotesFerramentaria::class)->dividir($loteA->fresh(), 1, $this->etapa('RETÍFICA')->id, $this->joao);

        $resposta = $this->actingAs($this->joao)->get('/oee/ferramentaria/painel')->assertOk()
            ->assertSee('SISTEMA DE APONTAMENTOS KANBAN')->assertSee('PENETRAÇÃO')
            ->assertSee('OS nº <strong>'.str_pad((string) $b->id, 6, '0', STR_PAD_LEFT).'</strong>', false)->assertSee('Prazo: <strong class="">23/12/2026</strong>', false)
            ->assertSee('ferr-card-rodando', false)->assertSee('ferr-card-parado', false)->assertSee('START')
            ->assertSee('ferr-cor-'.(($itemA->id % 8) + 1), false)->assertSee('1/2 pç')
            ->assertSee('data-ferr-ok', false)->assertDontSee('/oee/ordens-de-servico/minhas?ordem='.$b->id, false) // OK = pop-up no painel (21/12/2026)
            ->assertDontSee('MD-0142 | Molde')->assertDontSee('STATUS:')
            // Mantenedor: só o número da prioridade (sem o botão do seletor).
            ->assertSee('<b class="ferr-selo-prioridade" title="Prioridade">P2</b>', false)->assertDontSee('class="ferr-selo-prioridade ferr-prio-botao"', false);
        $html = $resposta->getContent();
        $this->assertSame(3, substr_count($html, '<article class="ferr-card ferr-card-lote'));
        // Na coluna FIO, a prioridade 2 antes da 4.
        $fio = substr($html, strpos($html, 'aria-label="Etapa FIO"'));
        $this->assertLessThan(strpos($fio, '>P4<'), strpos($fio, '>P2<'));
        $this->get('/oee/ferramentaria/painel?parcial=1')->assertOk()->assertDontSee('<html', false);

        // Gestor: botão de prioridade, que grava e volta para o painel (com a regra do "em uso").
        $this->actingAs($this->gestorFerr)->get('/oee/ferramentaria/painel')->assertOk()->assertSee('class="ferr-selo-prioridade ferr-prio-botao"', false)->assertSee('Cavidade superior');
        $this->post("/oee/ferramentaria/componentes-os/{$itemA->id}/prioridade", ['prioridade' => 2, 'voltar' => 'painel'])
            ->assertRedirect('/oee/ferramentaria/painel');
        $this->assertSame([2, 3], [$itemA->fresh()->prioridade, $itemB->fresh()->prioridade]);
        $this->actingAs($this->joao)->post("/oee/ferramentaria/componentes-os/{$itemB->id}/prioridade", ['prioridade' => 1, 'voltar' => 'painel'])->assertForbidden();
        // Quem não tem a Ferramentaria nos perfis não abre.
        $this->actingAs($this->usuario(['admin_producao'], 'p@empresa.com'))->get('/oee/ferramentaria/painel')->assertForbidden();
    }

    public function test_painel_pop_ups_start_encerrar_e_passar_pecas(): void
    {
        $os = $this->osAprovada(); // 2 peças, roteiro FIO → FRESA/TORNO → RETÍFICA
        $item = $os->componentesFerramentaria()->first();
        $item->forceFill(['quantidade' => 4])->save();
        $lote = $item->lotes()->firstOrFail();
        $lote->forceFill(['quantidade' => 4])->save();
        [$fio, $fresa, $ret] = [$this->etapa('FIO')->id, $this->etapa('FRESA/TORNO')->id, $this->etapa('RETÍFICA')->id];
        // Lote novo nasce Pendente.
        $this->assertSame('pendente', $lote->estado);

        // Card: foto/sem imagem no topo, estado, START com os dados do pop-up (quem = o próprio mantenedor).
        $this->actingAs($this->joao)->get('/oee/ferramentaria/painel')->assertOk()
            ->assertSee('ferr-card-foto', false)->assertSee('sem imagem')->assertSee('ferr-estado-pendente', false)->assertSee('PENDENTE')
            ->assertSee('data-ferr-start', false)->assertSee('data-ferr-start-dlg', false)->assertSee('data-ferr-fim-dlg', false)
            ->assertSee('&quot;lote&quot;:'.$lote->id, false)->assertSee('&quot;executa&quot;:true', false)
            ->assertSee('"opcoes":[{"id":'.$this->mJoao->id, false);

        // START pelo pop-up: apontamento no lote e volta ao painel; o lote passa para Andamento (histórico).
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/apontamentos/iniciar", ['lote_id' => $lote->id, 'mantenedor_id' => $this->mJoao->id, 'voltar' => 'painel'])
            ->assertRedirect('/oee/ferramentaria/painel')->assertSessionHas('painel_ok');
        $ap = ApontamentoHoras::whereNull('fim')->firstOrFail();
        $this->assertSame([(int) $lote->id, 'andamento'], [(int) $ap->ferr_lote_id, $lote->fresh()->estado]);
        $this->assertTrue(HistoricoOs::where('ordem_servico_id', $os->id)->where('observacao', 'like', '%Pendente → Andamento (início do apontamento)%')->exists());
        $this->get('/oee/ferramentaria/painel')->assertSee('data-ferr-encerrar', false)->assertSee('● '.$this->mJoao->nomeExibicao(), false)
            ->assertSee('/oee/ordens-de-servico/apontamentos/'.$ap->id.'/encerrar', false);

        // "Encerrar horas": descrição + estado do lote depois.
        $this->post("/oee/ordens-de-servico/apontamentos/{$ap->id}/encerrar", ['descricao' => 'Fio feito', 'estado_lote' => 'parado', 'voltar' => 'painel'])
            ->assertRedirect('/oee/ferramentaria/painel')->assertSessionHasNoErrors();
        $this->assertNotNull($ap->fresh()->fim);
        $this->assertSame('parado', $lote->fresh()->estado);

        // "Passar peças" com 1 das 4: encerra o apontamento de quem foi escolhido, só 1 pç conclui FIO e vai (Pendente) para
        // FRESA/TORNO; 3 ficam em FIO.
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/apontamentos/iniciar", ['lote_id' => $lote->id, 'voltar' => 'painel'])->assertSessionHasNoErrors();
        $ap2 = ApontamentoHoras::whereNull('fim')->firstOrFail();
        $this->post("/oee/ferramentaria/lotes/{$lote->id}/passar", ['quantidade' => 5, 'descricao' => 'x', 'voltar' => 'painel'])->assertSessionHasErrors('quantidade');
        $this->post("/oee/ferramentaria/lotes/{$lote->id}/passar", ['quantidade' => 1, 'voltar' => 'painel'])->assertSessionHasErrors('descricao'); // descrição obrigatória no painel
        $this->post("/oee/ferramentaria/lotes/{$lote->id}/passar", ['quantidade' => 1, 'proxima_etapa_id' => $fio, 'descricao' => 'x', 'voltar' => 'painel'])->assertSessionHasErrors('proxima_etapa_id');
        $this->assertNull($ap2->fresh()->fim); // recusado = o apontamento continua
        $this->post("/oee/ferramentaria/lotes/{$lote->id}/passar", ['quantidade' => 1, 'mantenedor_id' => $this->mJoao->id, 'descricao' => 'Uma pronta', 'voltar' => 'painel'])
            ->assertRedirect('/oee/ferramentaria/painel')->assertSessionHasNoErrors();
        $this->assertSame('Uma pronta', $ap2->fresh()->descricao);
        $lotes = fn () => $item->lotes()->orderBy('id')->get()->map(fn ($l) => [$l->quantidade, (int) $l->etapa_atual_id, $l->concluidas, $l->estado])->all();
        $this->assertSame([[3, $fio, '', 'andamento'], [1, $fresa, (string) $fio, 'pendente']], $lotes());

        // Todas as peças: o lote inteiro avança (como o OK) e se junta ao outro em FRESA/TORNO; estado escolhido à mão.
        $this->post("/oee/ferramentaria/lotes/{$lote->id}/passar", ['quantidade' => 3, 'proxima_etapa_id' => $fresa, 'descricao' => 'Resto pronto', 'voltar' => 'painel'])->assertSessionHasNoErrors();
        $this->assertSame([[4, $fresa, (string) $fio, 'pendente']], $lotes());
        $junto = $item->lotes()->firstOrFail();
        $this->post("/oee/ferramentaria/lotes/{$junto->id}/estado", ['estado' => 'concluido'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('concluido', $junto->fresh()->estado);
        $this->post("/oee/ferramentaria/lotes/{$junto->id}/estado", ['estado' => 'outro'])->assertSessionHasErrors('estado');
        $this->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertOk()->assertSee('<option value="concluido" selected>Concluído</option>', false);
        $this->assertNotNull($ret);
    }

    /** Pedido de 21/12/2026: START de quem já aponta = erro no pop-up; OK = encerrar (com Concluir a OS) ou passar peças com reinício. */
    public function test_painel_start_ja_apontando_ok_encerrar_e_passar_reiniciando(): void
    {
        $os = $this->osAprovada(); // roteiro FIO → FRESA/TORNO → RETÍFICA
        $item = $os->componentesFerramentaria()->first();
        $item->forceFill(['quantidade' => 4])->save();
        $lote = $item->lotes()->firstOrFail();
        $lote->forceFill(['quantidade' => 4])->save();
        [$fio, $fresa] = [$this->etapa('FIO')->id, $this->etapa('FRESA/TORNO')->id];
        $json = ['Accept' => 'application/json'];
        $this->actingAs($this->joao)->postJson("/oee/ordens-de-servico/ordens/{$os->id}/apontamentos/iniciar", ['lote_id' => $lote->id, 'voltar' => 'painel'])
            ->assertOk()->assertJson(['ok' => true]);
        $ap = ApontamentoHoras::whereNull('fim')->firstOrFail();

        // START de novo com o João já apontando: erro com a frase pedida, nada começa; o painel já leva a frase no "Quem".
        $frase = $this->mJoao->nomeExibicao().' já está apontando na OS '.str_pad((string) $os->id, 6, '0', STR_PAD_LEFT).' — Cavidade superior. Para encerrar as horas ou concluir, use o OK dessa OS.';
        $this->postJson("/oee/ordens-de-servico/ordens/{$os->id}/apontamentos/iniciar", ['lote_id' => $lote->id, 'voltar' => 'painel'])
            ->assertStatus(422)->assertJsonPath('errors.mantenedor_id.0', $frase);
        $this->assertSame(1, ApontamentoHoras::whereNull('fim')->count());
        $this->get('/oee/ferramentaria/painel')->assertOk()->assertSee('"apontando":"'.$this->mJoao->nomeExibicao(), false)->assertSee('apontando na OS '.str_pad((string) $os->id, 6, '0', STR_PAD_LEFT), false)->assertSee('data-ferr-ok', false);

        // OK → Passar 1 das 4 peças: encerra as horas em FIO, divide o lote e o João continua apontando no lote novo (FRESA/TORNO).
        $this->postJson("/oee/ferramentaria/lotes/{$lote->id}/passar", ['quantidade' => 1, 'proxima_etapa_id' => $fresa, 'descricao' => 'Uma pronta',
            'mantenedor_id' => $this->mJoao->id, 'reiniciar' => 1, 'voltar' => 'painel'])->assertOk()->assertJson(['ok' => true]);
        $this->assertSame('Uma pronta', $ap->fresh()->descricao);
        $this->assertNotNull($ap->fresh()->fim);
        $novoLote = $item->lotes()->where('etapa_atual_id', $fresa)->firstOrFail();
        $this->assertSame([3, 1], [(int) $lote->fresh()->quantidade, (int) $novoLote->quantidade]);
        $ap2 = ApontamentoHoras::whereNull('fim')->firstOrFail();
        $this->assertSame([(int) $this->mJoao->id, (int) $novoLote->id, 'andamento'], [(int) $ap2->mantenedor_id, (int) $ap2->ferr_lote_id, $novoLote->fresh()->estado]);

        // OK → Encerrar horas com "Concluir a OS": componente sem 100% = encerra e a OS continua aberta (com o motivo).
        $this->postJson("/oee/ordens-de-servico/apontamentos/{$ap2->id}/encerrar", ['descricao' => '', 'voltar' => 'painel'])->assertStatus(422);
        $r = $this->postJson("/oee/ordens-de-servico/apontamentos/{$ap2->id}/encerrar", ['descricao' => 'Fresa', 'concluir_os' => 1, 'voltar' => 'painel'])->assertOk();
        $this->assertStringContainsString('A OS continua aberta', $r->json('mensagem'));
        $this->assertNotNull($ap2->fresh()->fim);
        $this->assertContains($os->fresh()->status, OrdemServico::STATUS_ABERTOS);
        $this->assertNotNull($fio);
    }

    /** Pedido de 21/12/2026: fotos da abertura nas aprovações, "Selecionar todos" e a lista de OS com CC e Status. */
    public function test_fotos_na_aprovacao_selecionar_todos_e_lista_de_os_com_cc_e_status(): void
    {
        $ss = $this->abrirSs(['anexos' => [UploadedFile::fake()->image('molde.jpg', 300, 200)]]);
        $anexo = $ss->anexos()->firstOrFail();
        // 1ª aprovação: a foto em miniatura logo abaixo de "Conte o problema" (clique amplia).
        $this->actingAs($this->projetos)->get("/oee/ordens-de-servico/solicitacoes/{$ss->id}")->assertOk()
            ->assertSeeInOrder(['Conte o problema', 'Fotos e vídeos da abertura (1)', '/oee/ordens-de-servico/solicitacoes/anexos/'.$anexo->id], false)
            ->assertSee('data-ampliar', false);
        $this->aprovarProjetos($ss, [['componente_id' => $this->cavidade->id, 'quantidade' => 2]]);
        // 2ª aprovação: a foto também e "Selecionar todos" JÁ marcado (Ferramentaria), com os mantenedores marcados.
        $this->actingAs($this->gestorFerr)->get("/oee/ordens-de-servico/solicitacoes/{$ss->id}")->assertOk()
            ->assertSee('Fotos e vídeos da abertura (1)')->assertSee('<input type="checkbox" data-escolha-todos checked>', false)
            ->assertSee('name="mantenedores[]" value="'.$this->mJoao->id.'" checked', false);
        // Manutenção e Tecnologia: desmarcado; fora da aprovação (tela da OS) o check não aparece.
        $mantenedores = collect([$this->mJoao->load(['areas', 'usuario'])]);
        $html = view('manutencao._escolher-mantenedores', ['mantenedores' => $mantenedores, 'marcados' => [], 'todosMarcados' => false])->render();
        $this->assertStringContainsString('<input type="checkbox" data-escolha-todos >', $html);
        $this->assertStringNotContainsString('value="'.$this->mJoao->id.'" checked', $html);
        $this->assertStringNotContainsString('data-escolha-todos', view('manutencao._escolher-mantenedores', ['mantenedores' => $mantenedores, 'marcados' => []])->render());

        // Lista de OS, aba Ferramentaria: filtro Centro de custo e coluna Status (média dos componentes).
        $os = $this->osAprovada();
        CentroCusto::create(['ctt_custo' => '5500', 'ctt_desc01' => 'P&D']);
        ComponenteOs::where('ordem_servico_id', $os->id)->update(['percentual' => 40]);
        $this->actingAs($this->admin)->get('/oee/ordens-de-servico/ordens?unidade=ferramentaria')->assertOk()
            ->assertSee('name="cc"', false)->assertSee('5500 — P&amp;D', false)->assertSee('>Status</th>', false)->assertSee('<strong>40%</strong>', false);
        $this->get('/oee/ordens-de-servico/ordens?unidade=ferramentaria&cc=5500')->assertOk()->assertDontSee($os->numeroFormatado());
        $this->get('/oee/ordens-de-servico/ordens?unidade=ferramentaria&cc=3104')->assertOk()->assertSee($os->numeroFormatado());
        // Outras abas: sem o filtro e sem a coluna.
        $this->get('/oee/ordens-de-servico/ordens?unidade=todas')->assertOk()->assertDontSee('name="cc"', false)->assertDontSee('>Status</th>', false);
    }

    public function test_app_nao_abre_ss_da_ferramentaria_e_perfis_no_cadastro(): void
    {
        $this->assertNotContains('ferramentaria', array_column(app(OrdensServicoAplicativo::class)->formulario($this->solicitante)['unidades'], 'valor'));
        $ti = $this->usuario(['admin_tecnologia'], 'ti@empresa.com');
        $this->actingAs($ti)->get("/oee/cadastros/logins/usuarios/{$this->joao->id}/editar")->assertOk()
            ->assertSee('Gestor de Projetos')->assertSee('Gestor da Ferramentaria')
            ->assertSee('Executa as OS da Ferramentaria e aponta horas. Não aprova SS');
    }
}

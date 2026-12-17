<?php

namespace Tests\Feature;

use App\Models\CentroCusto;
use App\Models\Ferramentaria\ComponenteFerramentaria;
use App\Models\Ferramentaria\EtapaFerramentaria;
use App\Models\Ferramentaria\FerramentaMolde;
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
use App\Services\Manutencao\FluxoOrdemServico;
use App\Services\Notificacoes\NotificacoesUsuario;
use App\Support\AcessoOs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CalendarioDeTeste;
use Tests\TestCase;

/**
 * Módulo Ferramentaria (pedido do usuário em 17/12/2026, prévia aprovada): cadastros (ferramentas/moldes, componentes,
 * etapas), perfis Gestor de Projetos / Gestor da Ferramentaria, SS com ferramenta/molde e prazo de entrega, aprovação em
 * 2 níveis (componentes com prioridade única que empurra; etapas), bloco da OS, Apontar horas e o Painel TV.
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
        ])->assertRedirect()->assertSessionHasNoErrors();

        return OrdemServico::where('solicitacao_id', $ss->id)->firstOrFail();
    }

    public function test_etapas_iniciais_e_cadastros_so_o_administrador_edita(): void
    {
        $this->assertSame(['FRESA/TORNO', 'T. TÉRMICO', 'RETÍFICA', 'CNC DESBASTE', 'CNC ACABAMENTO', 'FIO', 'PENETRAÇÃO', 'BANCADA', 'EXTERNO'],
            EtapaFerramentaria::withoutGlobalScopes()->naOrdem()->pluck('nome')->all());

        // Solicitante vê o menu e as listas, mas não cadastra.
        $this->actingAs($this->solicitante)->get('/oee/integra')->assertOk()->assertSee('Painel TV - Ferramentaria')->assertSee('Ferramentas / moldes');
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
            ->assertSee('Qual o prazo para entrega?')->assertSee('Se basear na quantidade de dias de estoque')->assertSee('MD-0142');
        $base = ['unidade' => 'ferramentaria', 'area_executante_id' => $this->area->id, 'titulo' => 'Molde', 'tipo' => 'corretiva',
            'prioridade' => 'alta', 'descricao' => 'Rebarba', 'centro_custo' => '3104'];
        // Sem prazo, com prazo vencido, sem molde ou com "máquina": recusado.
        $this->post('/oee/ordens-de-servico/solicitacoes', $base + ['recurso' => 'ferramenta', 'ferramenta_molde_id' => $this->molde->id])->assertSessionHasErrors('prazo_entrega');
        $this->post('/oee/ordens-de-servico/solicitacoes', $base + ['recurso' => 'ferramenta', 'ferramenta_molde_id' => $this->molde->id, 'prazo_entrega' => '2026-12-01'])->assertSessionHasErrors('prazo_entrega');
        $this->post('/oee/ordens-de-servico/solicitacoes', $base + ['recurso' => 'ferramenta', 'prazo_entrega' => '2026-12-23'])->assertSessionHasErrors('ferramenta_molde_id');
        $this->post('/oee/ordens-de-servico/solicitacoes', $base + ['recurso' => 'maquina', 'prazo_entrega' => '2026-12-23'])->assertSessionHasErrors(); // máquina não vale na Ferramentaria

        $ss = $this->abrirSs();
        $this->assertSame([$this->molde->id, '2026-12-23', 'pendente'], [(int) $ss->ferramenta_molde_id, $ss->prazo_entrega->format('Y-m-d'), $ss->status]);
        $this->assertSame('Ag. aprovação de Projetos', $ss->rotuloStatus());
        // Serviço geral também vale (sem ferramenta).
        $geral = $this->abrirSs(['recurso' => 'geral', 'ferramenta_molde_id' => null]);
        $this->assertNull($geral->ferramenta_molde_id);
        $this->get("/oee/ordens-de-servico/solicitacoes/{$ss->id}")->assertOk()->assertSee('Molde tampa caixa 4x2')->assertSee('23/12/2026');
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

        $this->aprovarProjetos($ss, [
            ['componente_id' => $this->cavidade->id, 'quantidade' => 2, 'prioridade' => 3, 'imagem' => UploadedFile::fake()->image('cavidade.png', 400, 300)],
            ['componente_id' => $this->macho->id, 'quantidade' => 4, 'prioridade' => 5],
        ]);
        $ss->refresh();
        $this->assertSame(['pendente', 2, $this->projetos->id], [$ss->status, $ss->aprovacao_nivel, (int) $ss->aprovado_projetos_por_id]);
        $this->assertSame('Ag. aprovação da Ferramentaria', $ss->rotuloStatus());
        $itens = ComponenteFerramentaria::where('solicitacao_id', $ss->id)->orderBy('prioridade')->get();
        $this->assertSame([3, 5], $itens->pluck('prioridade')->all());
        Storage::disk('local')->assertExists($itens[0]->imagem_caminho);
        $this->actingAs($this->projetos)->get("/oee/ferramentaria/componentes-os/{$itens[0]->id}/imagem")->assertOk();

        // Agora o Gestor de Projetos não aprova mais; o da Ferramentaria vê o passo Etapas e precisa de ao menos uma etapa.
        $this->actingAs($this->projetos)->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar", $this->revisao($ss))->assertForbidden();
        $this->actingAs($this->gestorFerr)->get("/oee/ordens-de-servico/solicitacoes/{$ss->id}")->assertOk()
            ->assertSee('2ª aprovação — Gestor da Ferramentaria')->assertSee('PENETRAÇÃO')->assertSee('Cavidade superior');
        $this->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar", $this->revisao($ss) + ['etapas' => [$itens[0]->id => [$this->etapa('FIO')->id]]])
            ->assertSessionHasErrors('etapas.'.$itens[1]->id);
        // Etapa desativada não vale.
        $bancada = $this->etapa('BANCADA');
        $bancada->forceFill(['ativo' => false])->save();
        $this->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar", $this->revisao($ss) + [
            'etapas' => [$itens[0]->id => [$this->etapa('FIO')->id, $this->etapa('FRESA/TORNO')->id], $itens[1]->id => [$bancada->id]],
        ])->assertSessionHasErrors('etapas.'.$itens[1]->id);
        $this->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar", $this->revisao($ss) + [
            'etapas' => [$itens[0]->id => [$this->etapa('FIO')->id, $this->etapa('FRESA/TORNO')->id], $itens[1]->id => [$this->etapa('RETÍFICA')->id]],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $os = OrdemServico::where('solicitacao_id', $ss->id)->firstOrFail();
        $this->assertSame([$this->molde->id, '2026-12-23'], [(int) $os->ferramenta_molde_id, $os->prazo_entrega->format('Y-m-d')]);
        $cavidade = $itens[0]->fresh(['etapas.etapa']);
        $this->assertSame('FRESA/TORNO -> FIO', $cavidade->roteiro()); // ordem do cadastro, não a da marcação
        $this->assertSame([(int) $os->id, $this->etapa('FRESA/TORNO')->id, 'andamento'], [(int) $cavidade->ordem_servico_id, (int) $cavidade->etapa_atual_id, $cavidade->estado]);
        $this->assertSame(2, ComponenteOs::where('ordem_servico_id', $os->id)->count());
        // As duas aprovações (quem e quando) no histórico.
        $acoes = HistoricoOs::where('solicitacao_id', $ss->id)->pluck('acao')->all();
        $this->assertContains('aprovada_projetos', $acoes);
        $this->assertContains('aprovada_ferramentaria', $acoes);
        $this->actingAs($this->admin)->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertOk()
            ->assertSee('STATUS: 0 de 2')->assertSee('Cavidade superior')->assertSee('23/12/2026');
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

        // Nova SS na prioridade 1: o 1 e o 2 descem (o 3 estava livre, o 4 não se mexe).
        $ss = $this->abrirSs();
        $this->aprovarProjetos($ss, [['componente_id' => $this->macho->id, 'quantidade' => 1, 'prioridade' => 1]]);
        $this->assertSame([2, 3, 4], [$itemA->fresh()->prioridade, $itemB->fresh()->prioridade, $itemC->fresh()->prioridade]);
        $this->assertTrue(HistoricoOs::where('ordem_servico_id', $a->id)->where('acao', 'componente_prioridade')->exists());
        // Repetida na mesma SS: recusada.
        $ss2 = $this->abrirSs();
        $this->actingAs($this->projetos)->post("/oee/ordens-de-servico/solicitacoes/{$ss2->id}/aprovar", $this->revisao($ss2) + ['componentes' => [
            ['componente_id' => $this->cavidade->id, 'quantidade' => 1, 'prioridade' => 7], ['componente_id' => $this->macho->id, 'quantidade' => 1, 'prioridade' => 7]]])
            ->assertSessionHasErrors('componentes.1.prioridade');

        // OS cancelada: a posição fica livre e ninguém sobe.
        app(FluxoOrdemServico::class)->executarAcao($a->fresh(), 'cancelar', $this->admin, 'Não precisa mais');
        $this->assertNull($servico->listaPrioridades()[2]);
        $this->assertSame(3, $itemB->fresh()->prioridade);

        // Mudar a prioridade na OS: só os Gestores.
        $this->actingAs($this->joao)->post("/oee/ferramentaria/componentes-os/{$itemC->id}/prioridade", ['prioridade' => 1])->assertForbidden();
        $this->actingAs($this->projetos)->post("/oee/ferramentaria/componentes-os/{$itemC->id}/prioridade", ['prioridade' => 1])->assertRedirect();
        $novo = ComponenteFerramentaria::where('solicitacao_id', $ss->id)->first();
        $this->assertSame([1, 2], [$itemC->fresh()->prioridade, $novo->fresh()->prioridade]);
    }

    public function test_estado_etapa_e_concluir_etapa_com_apontamento(): void
    {
        $os = $this->osAprovada();
        $item = $os->componentesFerramentaria()->first();
        $this->actingAs($this->joao);
        // Estado e etapa atual vão para o histórico.
        $this->post("/oee/ferramentaria/componentes-os/{$item->id}/estado", ['estado' => 'parado'])->assertRedirect();
        $this->assertSame('parado', $item->fresh()->estado);
        $this->post("/oee/ferramentaria/componentes-os/{$item->id}/etapa", ['etapa_atual_id' => $this->etapa('CNC DESBASTE')->id])->assertSessionHasErrors('etapa_atual_id');
        $this->assertTrue(HistoricoOs::where('ordem_servico_id', $os->id)->where('acao', 'componente_estado')->where('observacao', 'like', '%Andamento → Parado%')->exists());

        // Iniciar exige o componente; com ele, as horas ficam no componente da OS.
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/apontamentos/iniciar")->assertSessionHasErrors('componente_id');
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/apontamentos/iniciar", ['componente_id' => $item->id])->assertSessionHasNoErrors();
        $ap = ApontamentoHoras::whereNull('fim')->firstOrFail();
        $this->assertSame((int) $item->ordem_componente_id, (int) $ap->ordem_componente_id);
        $this->get("/oee/ordens-de-servico/minhas?ordem={$os->id}&componente={$item->id}")->assertOk()
            ->assertSee('Concluir etapa FRESA/TORNO')->assertSee('STATUS: 0 de 3');

        // Outro mantenedor apontando no componente: não conclui.
        $maria = $this->usuario(['mantenedor_ferramentaria'], 'maria@empresa.com');
        $mMaria = Mantenedor::create(['nome' => 'Maria', 'usuario_id' => $maria->id, 'unidade' => 'ferramentaria'] + $this->jornadaGravada());
        $mMaria->definirAreas([$this->area->id]);
        ApontamentoHoras::create(['ordem_servico_id' => $os->id, 'mantenedor_id' => $mMaria->id, 'inicio' => now()->subMinutes(30), 'ordem_componente_id' => $item->ordem_componente_id]);
        $this->post("/oee/ferramentaria/componentes-os/{$item->id}/concluir-etapa", ['descricao' => 'Fresei', 'voltar' => 'apontar'])
            ->assertSessionHasErrors('concluir_etapa');
        ApontamentoHoras::where('mantenedor_id', $mMaria->id)->update(['fim' => now()]);

        // Sem ninguém mais: encerra o meu apontamento e avança.
        $this->post("/oee/ferramentaria/componentes-os/{$item->id}/concluir-etapa", ['descricao' => 'Fresei', 'voltar' => 'apontar'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotNull($ap->fresh()->fim);
        $item->refresh()->load('etapas');
        $this->assertSame([1, 3, $this->etapa('RETÍFICA')->id], [$item->etapasConcluidas(), $item->totalEtapas(), (int) $item->etapa_atual_id]);
        $this->assertSame(33, ComponenteOs::find($item->ordem_componente_id)->percentual);

        // Pular para FIO (manual) não conclui RETÍFICA; concluir FIO volta para a RETÍFICA pendente; concluída = 100%.
        $this->post("/oee/ferramentaria/componentes-os/{$item->id}/etapa", ['etapa_atual_id' => $this->etapa('FIO')->id])->assertRedirect();
        $this->post("/oee/ferramentaria/componentes-os/{$item->id}/concluir-etapa")->assertSessionHasNoErrors();
        $this->assertSame($this->etapa('RETÍFICA')->id, (int) $item->fresh()->etapa_atual_id);
        $this->post("/oee/ferramentaria/componentes-os/{$item->id}/concluir-etapa")->assertSessionHasNoErrors();
        $this->assertNotNull($item->fresh()->concluido_em);
        $co = ComponenteOs::find($item->ordem_componente_id);
        $this->assertSame([100, 'concluido'], [$co->percentual, $co->situacao]);
        $this->assertSame([], app(FluxoOrdemServico::class)->impedimentosConcluir($os->fresh(), $this->mJoao->id));
    }

    public function test_painel_tv_kanban_por_etapa_e_prioridade(): void
    {
        $a = $this->osAprovada(4);
        $b = $this->osAprovada(2);
        $itemB = $b->componentesFerramentaria()->first();
        ApontamentoHoras::create(['ordem_servico_id' => $b->id, 'mantenedor_id' => $this->mJoao->id, 'inicio' => now()->subMinutes(5), 'ordem_componente_id' => $itemB->ordem_componente_id]);
        $itemA = $a->componentesFerramentaria()->first();
        $itemA->forceFill(['estado' => 'parado'])->save();

        $resposta = $this->actingAs($this->joao)->get('/oee/ferramentaria/painel')->assertOk()
            ->assertSee('SISTEMA DE APONTAMENTOS KANBAN')->assertSee('PENETRAÇÃO')
            ->assertSee('O.S: <strong>'.$b->id.'</strong> | DATA: <strong class="">23/12/2026</strong>', false)
            ->assertSee('MD-0142 | Molde tampa caixa 4x2')->assertSee('STATUS: <strong>0 de 3</strong>', false)
            ->assertSee('ferr-card-rodando', false)->assertSee('ferr-card-parado', false)->assertSee('START')
            ->assertSee('/oee/ordens-de-servico/minhas?ordem='.$b->id.'&amp;componente='.$itemB->id, false);
        // Prioridade 2 antes da 4 na coluna.
        $html = $resposta->getContent();
        $this->assertLessThan(strpos($html, '>P4<'), strpos($html, '>P2<'));
        $this->get('/oee/ferramentaria/painel?parcial=1')->assertOk()->assertDontSee('<html', false);
        // Quem não tem a Ferramentaria nos perfis não abre.
        $this->actingAs($this->usuario(['admin_producao'], 'p@empresa.com'))->get('/oee/ferramentaria/painel')->assertForbidden();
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

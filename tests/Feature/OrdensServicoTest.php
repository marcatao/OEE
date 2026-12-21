<?php

namespace Tests\Feature;

use App\Models\CentroCusto;
use App\Models\Ferramentaria\FerramentaMolde;
use App\Models\InventarioTi\ItemTi;
use App\Models\InventarioTi\TipoItemTi;
use App\Models\Linha;
use App\Models\Manutencao\AnexoInteracaoOs;
use App\Models\Manutencao\ApontamentoHoras;
use App\Models\Manutencao\AreaExecutante;
use App\Models\Manutencao\ChecklistOs;
use App\Models\Manutencao\Ferramenta;
use App\Models\Manutencao\JustificativaSetor;
use App\Models\Manutencao\LocalManutencao;
use App\Models\Manutencao\Mantenedor;
use App\Models\Manutencao\MaterialOs;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\PlanoPreventiva;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Manutencao\SugestaoDescricao;
use App\Models\Maquina;
use App\Models\Planta;
use App\Models\Usuario;
use App\Services\Manutencao\FluxoOrdemServico;
use App\Services\Manutencao\GeradorPreventivas;
use App\Services\Manutencao\HorasManutencao;
use App\Services\Manutencao\PainelManutencao;
use App\Services\Notificacoes\NotificacoesUsuario;
use App\Support\AcessoOs;
use App\Support\JornadaSemanal;
use App\Support\RecursosChamado;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Tests\Concerns\CalendarioDeTeste;
use Tests\TestCase;

/**
 * Fluxo das Ordens de serviço: SS → aprovação → OS → horas → conclusão → aceite; rejeição; unidades; PAMP; relatórios.
 */
class OrdensServicoTest extends TestCase
{
    use CalendarioDeTeste;
    use RefreshDatabase;

    private Maquina $injetora;

    private AreaExecutante $mecanica;

    private AreaExecutante $ti;

    /** Consultas com a mesma coluna repetida no ORDER BY: o SQLite aceita, o SQL Server recusa (erro 169). */
    private array $ordenacaoRepetida = [];

    protected function setUp(): void
    {
        parent::setUp();
        DB::listen(function ($consulta) {
            if (preg_match('/order by (.+?)(?: limit | offset |\)|$)/i', $consulta->sql, $m)) {
                $colunas = array_map(fn ($c) => strtolower(trim(preg_replace('/\s+(asc|desc)$/i', '', trim($c)))), explode(',', $m[1]));
                if (count($colunas) !== count(array_unique($colunas))) {
                    $this->ordenacaoRepetida[] = $consulta->sql;
                }
            }
        });
        AcessoOs::limparCache();
        CentroCusto::create(['ctt_custo' => '1001', 'ctt_desc01' => 'INJECAO']);
        CentroCusto::create(['ctt_custo' => '2002', 'ctt_desc01' => 'ADMINISTRATIVO']);
        $planta = Planta::create(['codigo' => 'P', 'nome' => 'Planta']);
        $linha = Linha::create(['planta_id' => $planta->id, 'codigo' => 'L', 'nome' => 'Linha']);
        $this->injetora = Maquina::create(['linha_id' => $linha->id, 'codigo' => 'INJ-01', 'nome' => 'Injetora 01', 'ativo' => true, 'centro_custo' => '1001']);
        $this->mecanica = AreaExecutante::create(['codigo' => 'MEC', 'nome' => 'Mecânica', 'unidade' => 'manutencao']);
        $this->ti = AreaExecutante::create(['codigo' => 'TI', 'nome' => 'Suporte de TI', 'unidade' => 'tecnologia']);
    }

    protected function tearDown(): void
    {
        $repetidas = $this->ordenacaoRepetida;
        parent::tearDown();
        $this->assertSame([], $repetidas, 'Coluna repetida no ORDER BY (o SQL Server recusa).');
    }

    private function usuario(array $perfis, string $email, ?string $cc = null): Usuario
    {
        $u = Usuario::create(['entra_oid' => "oid-{$email}", 'nome' => ucfirst(strtok($email, '@')), 'email' => $email, 'local_escritorio' => $cc]);
        $u->definirPerfis($perfis);

        return $u->fresh();
    }

    private function abrirSs(Usuario $u, array $dados = []): SolicitacaoServico
    {
        $this->actingAs($u)->post('/oee/ordens-de-servico/solicitacoes', $dados + [
            'titulo' => 'Vazamento de óleo', 'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id, 'maquina_id' => $this->injetora->id,
            'prioridade' => 'alta', 'maquina_parada' => '1', 'descricao' => 'Vazamento de óleo no cilindro',
        ])->assertRedirect()->assertSessionHasNoErrors();

        return SolicitacaoServico::latest('id')->firstOrFail();
    }

    public function test_chamado_para_ferramenta_molde_so_na_ferramentaria(): void
    {
        // 17/12/2026: a ferramenta/molde da SS é a do cadastro do portal (Ferramentaria › Ferramentas / moldes); a SH4 do
        // Protheus só continua nas SS antigas.
        $ferr = AreaExecutante::create(['codigo' => 'MOL', 'nome' => 'Moldes', 'unidade' => 'ferramentaria']);
        $sh4 = \App\Models\Ferramenta::forceCreate(['h4_filial' => '', 'h4_codigo' => 'F900', 'h4_descri' => 'ESTAMPO SH4', 'unidade' => 'ferramentaria']);
        $molde = FerramentaMolde::create(['unidade' => 'ferramentaria', 'codigo' => 'MD-01', 'descricao' => 'ESTAMPO PORTAL']);
        $sol = $this->usuario(['solicitante_manutencao', 'solicitante_ferramentaria'], 'sol-molde@empresa.com');
        $this->actingAs($sol)->get('/oee/ordens-de-servico/solicitacoes/nova')->assertOk()->assertSee('Ferramenta / molde')->assertSee('MD-01')
            ->assertDontSee('F900');

        $base = ['unidade' => 'ferramentaria', 'titulo' => 'Molde vazando', 'tipo' => 'corretiva', 'area_executante_id' => $ferr->id,
            'prioridade' => 'alta', 'descricao' => 'Rebarba na cavidade 3', 'centro_custo' => '1001', 'prazo_entrega' => now(config('oee.fuso_exibicao'))->addDays(5)->format('Y-m-d')];
        $ss = $this->abrirSs($sol, $base + ['recurso' => 'ferramenta', 'maquina_id' => null, 'ferramenta_molde_id' => $molde->id]);
        $this->assertSame([null, $molde->id, null], [$ss->maquina_id, (int) $ss->ferramenta_molde_id, $ss->ferramenta_id]);
        $this->get("/oee/ordens-de-servico/solicitacoes/{$ss->id}")->assertOk()->assertSee('Ferramenta/molde')->assertSee('ESTAMPO PORTAL');

        // Sem escolher, a da SH4 numa SS nova ou na Manutenção: recusado.
        $this->post('/oee/ordens-de-servico/solicitacoes', $base + ['recurso' => 'ferramenta'])->assertSessionHasErrors('ferramenta_molde_id');
        $this->post('/oee/ordens-de-servico/solicitacoes', $base + ['ferramenta_id' => $sh4->id])->assertSessionHasErrors('ferramenta_id');
        $this->post('/oee/ordens-de-servico/solicitacoes', ['unidade' => 'manutencao', 'area_executante_id' => $this->mecanica->id, 'recurso' => 'ferramenta', 'ferramenta_molde_id' => $molde->id] + $base)
            ->assertSessionHasErrors('recurso');

        // SS antiga com a SH4: continua com ela.
        $antiga = SolicitacaoServico::create(['unidade' => 'ferramentaria', 'titulo' => 'Antiga', 'tipo' => 'corretiva', 'area_executante_id' => $ferr->id,
            'solicitante_id' => $sol->id, 'ferramenta_id' => $sh4->id, 'centro_custo' => '1001', 'prioridade' => 'alta', 'descricao' => 'x']);
        $this->assertSame('ferramenta', RecursosChamado::doChamado($antiga));
        $this->get("/oee/ordens-de-servico/solicitacoes/{$antiga->id}")->assertOk()->assertSee('ESTAMPO SH4');
    }

    public function test_o_chamado_e_para_muda_com_a_unidade(): void
    {
        $sol = $this->usuario(['solicitante_manutencao', 'solicitante_tecnologia'], 'sol-para@empresa.com', '2002');
        $resp = $this->usuario(['operador'], 'dono-note@empresa.com');
        $tipo = TipoItemTi::forceCreate(['unidade' => 'tecnologia', 'categoria' => 'hardware', 'nome' => 'Notebook', 'ativo' => true]);
        $item = ItemTi::forceCreate(['unidade' => 'tecnologia', 'categoria' => 'hardware', 'tipo_id' => $tipo->id, 'patrimonio' => 'PAT-4455',
            'descricao' => 'Notebook do RH', 'modelo' => 'Latitude 5440', 'situacao' => 'em_uso', 'responsavel_id' => $resp->id, 'centro_custo' => '2002']);
        $meu = ItemTi::forceCreate(['unidade' => 'tecnologia', 'categoria' => 'hardware', 'tipo_id' => $tipo->id, 'patrimonio' => 'PAT-1',
            'descricao' => 'Meu note', 'modelo' => 'ThinkPad', 'situacao' => 'em_uso', 'responsavel_id' => $sol->id]);

        $this->actingAs($sol)->get('/oee/ordens-de-servico/solicitacoes/nova')->assertOk()
            ->assertSee('O chamado é para:')->assertSee('Máquina / Componentes da máquina')->assertSee('Ativo / Equipamento na fábrica (não produtivo)')
            ->assertSee('Serviço geral')->assertSee('Item do inventário de TI')
            ->assertSee('Notebook Latitude 5440 de Dono-note')->assertSee('Notebook ThinkPad de Sol-para (está com você)')
            ->assertSee('data-busca-extra="PAT-4455', false);

        $base = ['titulo' => 'x', 'tipo' => 'corretiva', 'prioridade' => 'baixa', 'descricao' => 'x'];
        // Serviço geral: só local + centro de custo; máquina enviada junto é descartada.
        $ss = $this->abrirSs($sol, $base + ['unidade' => 'manutencao', 'recurso' => 'geral', 'maquina_id' => $this->injetora->id, 'centro_custo' => '2002']);
        $this->assertNull($ss->maquina_id);
        $this->assertSame('2002', $ss->centro_custo);
        // Máquina / componentes sem máquina nem componente: recusado (é "Serviço geral").
        $this->post('/oee/ordens-de-servico/solicitacoes', $base + ['unidade' => 'manutencao', 'area_executante_id' => $this->mecanica->id, 'recurso' => 'maquina', 'maquina_id' => ''])
            ->assertSessionHasErrors('maquina_id');
        // Tecnologia: sem máquina, item obrigatório, sem risco à integridade.
        $ti = ['unidade' => 'tecnologia', 'area_executante_id' => $this->ti->id, 'maquina_id' => ''];
        $todas = Maquina::forceCreate(['codigo' => 'TOD-01', 'nome' => 'Máquina de todas', 'ativo' => true, 'unidade' => 'ambos', 'centro_custo' => '1001']);
        $this->post('/oee/ordens-de-servico/solicitacoes', ['recurso' => 'maquina', 'maquina_id' => $todas->id] + $base + $ti)->assertSessionHasErrors('recurso');
        $this->post('/oee/ordens-de-servico/solicitacoes', ['maquina_id' => $todas->id] + $base + $ti)->assertSessionHasErrors('maquina_id');
        $this->post('/oee/ordens-de-servico/solicitacoes', $base + $ti + ['recurso' => 'item_ti'])->assertSessionHasErrors('item_ti_id');
        $ss = $this->abrirSs($sol, $base + $ti + ['recurso' => 'item_ti', 'item_ti_id' => $item->id, 'risco_integridade' => '1']);
        $this->assertSame([$item->id, false, '2002'], [(int) $ss->item_ti_id, (bool) $ss->risco_integridade, $ss->centro_custo]);
        $this->assertSame('item_ti', RecursosChamado::doChamado($ss));
        $this->assertSame([], array_diff(['item_ti', 'geral'], RecursosChamado::daUnidade('tecnologia')));
        $this->assertSame('item_ti', RecursosChamado::padrao('tecnologia'));
        $this->assertNotNull($meu);
    }

    public function test_maquina_inativa_do_protheus_liberada_para_ss_aparece_para_abrir_chamado(): void
    {
        $protheus = Maquina::forceCreate(['codigo' => 'SHB-77', 'nome' => 'Prensa Protheus', 'ativo' => false, 'centro_custo' => '1001', 'r_e_c_n_o_' => 77, 'unidade' => 'manutencao']);
        $this->assertTrue($protheus->fresh()->liberado_ss); // nasce Sim
        $doPortal = Maquina::forceCreate(['codigo' => 'POR-01', 'nome' => 'Bancada do portal', 'ativo' => false, 'unidade' => 'manutencao']);
        $sol = $this->usuario(['solicitante_manutencao'], 'sol-lib@empresa.com', '1001');

        $this->actingAs($sol)->get('/oee/ordens-de-servico/solicitacoes/nova')->assertOk()->assertSee('Prensa Protheus (inativa)')->assertDontSee('Bancada do portal');
        $ss = $this->abrirSs($sol, ['maquina_id' => $protheus->id]);
        $this->assertSame($protheus->id, (int) $ss->maquina_id);
        $this->post('/oee/ordens-de-servico/solicitacoes', ['unidade' => 'manutencao', 'titulo' => 'x', 'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id,
            'prioridade' => 'baixa', 'descricao' => 'x', 'maquina_id' => $doPortal->id])->assertSessionHasErrors('maquina_id');

        // Administrador marca "Não": some da abertura de SS e o servidor recusa.
        $protheus->forceFill(['liberado_ss' => false])->save();
        $this->get('/oee/ordens-de-servico/solicitacoes/nova')->assertOk()->assertDontSee('Prensa Protheus');
        $this->post('/oee/ordens-de-servico/solicitacoes', ['unidade' => 'manutencao', 'titulo' => 'x', 'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id,
            'prioridade' => 'baixa', 'descricao' => 'x', 'maquina_id' => $protheus->id])->assertSessionHasErrors('maquina_id');
        // Excluída no Protheus nunca aparece.
        $protheus->forceFill(['liberado_ss' => true, 'd_e_l_e_t_' => '*'])->save();
        $this->get('/oee/ordens-de-servico/solicitacoes/nova')->assertOk()->assertDontSee('Prensa Protheus');
    }

    public function test_fluxo_completo_da_corretiva(): void
    {
        $operador = $this->usuario(['operador', 'solicitante_manutencao', 'solicitante_tecnologia'], 'operador@empresa.com');
        $lider = $this->usuario(['admin_producao'], 'lider@empresa.com');
        $mecanico = $this->usuario(['mantenedor_producao'], 'mecanico@empresa.com');
        $mantenedor = Mantenedor::create(['nome' => 'João Mecânico', 'usuario_id' => $mecanico->id, 'area_executante_id' => $this->mecanica->id]);

        $ss = $this->abrirSs($operador);
        $this->assertSame('pendente', $ss->status);
        $this->assertSame('manutencao', $ss->unidade);
        $this->assertSame('1001', $ss->centro_custo); // veio da máquina
        $this->get('/oee/ordens-de-servico/solicitacoes')->assertOk()->assertSee($ss->numeroFormatado());

        // Operador não aprova.
        $this->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar")->assertForbidden();

        // Líder aprova e distribui: a SS vira OS com os mesmos dados.
        $this->actingAs($lider)->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar", ['mantenedores' => [$mantenedor->id]])->assertRedirect();
        $os = OrdemServico::where('solicitacao_id', $ss->id)->firstOrFail();
        $this->assertSame('aberta', $os->status);
        $this->assertSame($lider->id, $ss->fresh()->analisado_por_id);
        $this->assertSame('Vazamento de óleo no cilindro', $os->descricao);
        $this->assertSame('Vazamento de óleo', $os->titulo);
        $this->assertTrue($os->maquina_parada);
        $this->assertSame([$mantenedor->id], $os->mantenedores()->pluck('os_mantenedores.id')->map(fn ($i) => (int) $i)->all());
        $this->assertSame($mantenedor->id, $os->responsavel_id);

        // Sem botão "Iniciar execução": a OS só entra em atendimento no primeiro apontamento de horas.
        $this->actingAs($mecanico)->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertOk()->assertDontSee('value="iniciar"', false);
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/acao", ['acao' => 'iniciar'])->assertSessionHasErrors('acao');
        $this->assertSame('aberta', $os->fresh()->status);

        // Mecânico inicia o apontamento (a OS entra em atendimento), requisita material e encerra o apontamento.
        $this->actingAs($mecanico)->get('/oee/ordens-de-servico/minhas')->assertOk()->assertSee($os->numeroFormatado());
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/apontamentos/iniciar")->assertRedirect();
        $this->assertSame('em_execucao', $os->fresh()->status);
        $this->assertSame(1, $os->historico()->where('acao', 'iniciar')->count()); // "Em atendimento" na linha do tempo
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/materiais", ['descricao' => 'Retentor 40mm', 'quantidade' => 2, 'um' => 'PC'])->assertRedirect();
        $ap = ApontamentoHoras::firstOrFail();
        $ap->forceFill(['inicio' => now()->startOfMinute()->subMinutes(90)])->save();
        $this->post("/oee/ordens-de-servico/apontamentos/{$ap->id}/encerrar", ['descricao' => 'Trocado o retentor'])->assertRedirect();
        $ap->refresh();
        $this->assertSame(90, (int) $ap->minutos_normais + (int) $ap->minutos_extras);
        $this->assertSame(90, $os->fresh()->total_minutos);

        // Conclui: data do último apontamento.
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/acao", ['acao' => 'concluir', 'observacao' => 'Retentor trocado e testado'])->assertRedirect();
        $os->refresh();
        $this->assertSame('concluida', $os->status);
        $this->assertEquals($ap->fim->getTimestamp(), $os->concluida_em->getTimestamp());

        // Solicitante vê a OS dele e dá o aceite.
        // O solicitante vê o pedido de avaliação; Ruim exige motivo e reabre; Excelente encerra.
        $this->actingAs($operador)->get('/oee/ordens-de-servico/solicitacoes')->assertOk()->assertSee('esperando a sua avaliação');
        $this->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertOk()->assertSee('avalie o atendimento');
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/avaliar", ['avaliacao' => 'ruim'])->assertSessionHasErrors('observacao');
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/avaliar", ['avaliacao' => 'ruim', 'observacao' => 'Ainda vaza óleo'])->assertRedirect();
        $this->assertSame('em_execucao', $os->fresh()->status);
        $this->assertSame('ruim', $os->fresh()->avaliacao);
        $this->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertOk()->assertSee('Ainda vaza óleo');
        $this->actingAs($mecanico)->post("/oee/ordens-de-servico/ordens/{$os->id}/acao", ['acao' => 'concluir'])->assertRedirect();
        $this->actingAs($operador)->post("/oee/ordens-de-servico/ordens/{$os->id}/avaliar", ['avaliacao' => 'excelente'])->assertRedirect();
        $this->assertSame('encerrada', $os->fresh()->status);
        $this->assertSame('excelente', $os->fresh()->avaliacao);
        $this->assertSame($operador->id, $os->fresh()->aceite_por_id);
        // Histórico mostra a abertura da SS e as avaliações; linha do tempo completa.
        $pagina = $this->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertOk()->assertSee('Avaliação: Excelente')->getContent();
        // Agora junto das interações, em balões e em ordem cronológica (do mais antigo para o mais novo).
        $historico = substr($pagina, strpos($pagina, '<h2>Interações e histórico</h2>'));
        $this->assertStringContainsString('chat-evento', $historico);
        $this->assertTrue(strpos($historico, 'SS aberta') < strpos($historico, 'SS aprovada'));
        $this->assertTrue(strpos($historico, 'SS aprovada') < strpos($historico, 'Avaliada como Ruim'));
        $this->assertTrue(strpos($historico, 'Avaliada como Ruim') < strpos($historico, 'Avaliada pelo solicitante'));
        foreach (['SS aberta', 'Aprovada', 'Em atendimento', 'Concluída', 'Avaliada'] as $marco) {
            $this->assertStringContainsString($marco, $pagina);
        }
        $this->get("/oee/ordens-de-servico/ordens/{$os->id}/imprimir")->assertOk()->assertSee('Solicitante');
        $this->assertGreaterThanOrEqual(5, $os->historico()->count());
    }

    public function test_os_aguardando_solicitante_volta_quando_ele_responde(): void
    {
        $operador = $this->usuario(['operador', 'solicitante_manutencao'], 'operador@empresa.com');
        $lider = $this->usuario(['admin_producao'], 'lider@empresa.com');
        $mecanico = $this->usuario(['mantenedor_producao'], 'mecanico@empresa.com');
        $mantenedor = Mantenedor::create(['nome' => 'João Mecânico', 'usuario_id' => $mecanico->id, 'area_executante_id' => $this->mecanica->id]);
        $ss = $this->abrirSs($operador);
        $this->actingAs($lider)->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar", ['mantenedores' => [$mantenedor->id]])->assertRedirect();
        $os = OrdemServico::where('solicitacao_id', $ss->id)->firstOrFail();
        $this->actingAs($mecanico)->post("/oee/ordens-de-servico/ordens/{$os->id}/apontamentos/iniciar")->assertRedirect();
        $this->assertSame('em_execucao', $os->fresh()->status);

        // Botão na OS em execução, ao lado de "Aguardando material"; o texto vai para o histórico.
        $this->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertOk()->assertSee('value="aguardar_solicitante"', false)->assertSee('value="aguardar_material"', false);
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/acao", ['acao' => 'aguardar_solicitante', 'observacao' => 'Teste a impressora e avise'])->assertRedirect();
        $os->refresh();
        $this->assertSame('aguard_solicitante', $os->status);
        $this->assertTrue($os->estaAberta());
        $this->assertSame('Ag. solicitante', $os->rotuloStatusCurto());
        $this->assertSame(1, $os->historico()->where('acao', 'aguardar_solicitante')->where('observacao', 'Teste a impressora e avise')->count());
        // Lista: chip "Ag. solicitante" com contador e a OS em "Em aberto".
        $this->get('/oee/ordens-de-servico/ordens')->assertOk()->assertSee('Ag. solicitante')->assertSee($os->numeroFormatado());
        $this->get('/oee/ordens-de-servico/ordens?status=aguard_solicitante')->assertOk()->assertSee($os->numeroFormatado());
        // Mantenedor pode retomar; ações da OS esperando: retomar, concluir, cancelar.
        $this->assertArrayHasKey('retomar', FluxoOrdemServico::acoesPossiveis($os));

        // O solicitante é avisado no sino e vê o aviso na OS.
        $notif = collect(app(NotificacoesUsuario::class)->para($operador))->firstWhere('tipo', 'retorno');
        $this->assertNotNull($notif);
        $this->assertStringContainsString('Teste a impressora', $notif['texto']);
        $this->actingAs($operador)->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertOk()->assertSee('Aguardando o solicitante')->assertSee('Responda na');

        // Mensagem de outra pessoa não muda a situação; a do solicitante devolve para "Em execução".
        $this->actingAs($mecanico)->post("/oee/ordens-de-servico/ordens/{$os->id}/interacoes", ['texto' => 'Aguardo o teste'])->assertRedirect();
        $this->assertSame('aguard_solicitante', $os->fresh()->status);
        $this->actingAs($operador)->post("/oee/ordens-de-servico/ordens/{$os->id}/interacoes", ['texto' => 'Funcionou!'])->assertRedirect()
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'Em execução'));
        $this->assertSame('em_execucao', $os->fresh()->status);
        $this->assertSame(1, $os->historico()->where('acao', 'retomada_solicitante')->count());
        $this->assertNull(collect(app(NotificacoesUsuario::class)->para($operador))->firstWhere('tipo', 'retorno'));
        // O mantenedor vê no sino que o solicitante respondeu.
        $this->assertSame('O solicitante respondeu', collect(app(NotificacoesUsuario::class)->para($mecanico))->firstWhere('tipo', 'retorno')['titulo'] ?? null);

        // "Retomar" manual também funciona; e concluir sai direto do "Aguardando solicitante".
        $this->actingAs($mecanico)->post("/oee/ordens-de-servico/ordens/{$os->id}/acao", ['acao' => 'aguardar_solicitante'])->assertRedirect();
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/acao", ['acao' => 'retomar'])->assertRedirect();
        $this->assertSame('em_execucao', $os->fresh()->status);
    }

    public function test_mantenedor_abre_e_aprova_e_fica_atribuido_com_outros(): void
    {
        $joao = $this->usuario(['mantenedor_producao', 'solicitante_manutencao'], 'joao@empresa.com');
        $pedro = $this->usuario(['mantenedor_producao'], 'pedro@empresa.com');
        $mJoao = Mantenedor::create(['nome' => 'Joao', 'usuario_id' => $joao->id]);
        $mPedro = Mantenedor::create(['nome' => 'Pedro', 'usuario_id' => $pedro->id]);

        $ss = $this->abrirSs($joao);
        // Na aprovação, o mantenedor logado já vem marcado.
        $this->get("/oee/ordens-de-servico/solicitacoes/{$ss->id}")->assertOk()->assertSee('você — fica atribuído');
        // Mesmo sem se marcar, ele fica atribuído; e pode incluir outros.
        $this->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar", ['mantenedores' => [$mPedro->id]])->assertRedirect();
        $os = OrdemServico::where('solicitacao_id', $ss->id)->firstOrFail();
        $this->assertEqualsCanonicalizing([$mJoao->id, $mPedro->id], $os->mantenedores()->pluck('os_mantenedores.id')->map(fn ($i) => (int) $i)->all());
        $this->assertSame($mJoao->id, $os->responsavel_id);
        // A OS aparece em "Apontar horas" dos dois.
        $this->actingAs($pedro)->get('/oee/ordens-de-servico/minhas')->assertOk()->assertSee($os->numeroFormatado());

        // Aprovador que não é mantenedor pode deixar para definir depois e distribuir depois.
        $lider = $this->usuario(['admin_producao', 'solicitante_manutencao'], 'lider@empresa.com');
        $ss2 = $this->abrirSs($lider);
        $this->post("/oee/ordens-de-servico/solicitacoes/{$ss2->id}/aprovar")->assertRedirect();
        $os2 = OrdemServico::where('solicitacao_id', $ss2->id)->firstOrFail();
        $this->assertSame(0, $os2->mantenedores()->count());
        $this->assertNull($os2->responsavel_id);
        $this->post("/oee/ordens-de-servico/ordens/{$os2->id}/distribuir", ['mantenedores' => [$mPedro->id, $mJoao->id]])->assertRedirect();
        $this->assertSame(2, $os2->mantenedores()->count());
        $this->assertSame($mPedro->id, $os2->fresh()->responsavel_id);
    }

    public function test_mantenedor_aprova_e_atende_so_as_areas_do_cadastro(): void
    {
        $eletrica = AreaExecutante::create(['codigo' => 'ELE', 'nome' => 'Elétrica', 'unidade' => 'manutencao']);
        $operador = $this->usuario(['solicitante_manutencao'], 'operador@empresa.com', '1001');
        // Mecânico de duas áreas e eletricista que é do mesmo centro de custo do operador (vê pela regra do CC).
        $mecanico = $this->usuario(['mantenedor_producao'], 'mecanico@empresa.com');
        $mMec = Mantenedor::create(['nome' => 'Mecânico', 'usuario_id' => $mecanico->id]);
        $mMec->definirAreas([$this->mecanica->id, $eletrica->id]);
        $eletricista = $this->usuario(['mantenedor_producao'], 'eletricista@empresa.com', '1001');
        Mantenedor::create(['nome' => 'Eletricista', 'usuario_id' => $eletricista->id])->definirAreas([$eletrica->id]);

        $ss = $this->abrirSs($operador); // área Mecânica
        // O eletricista vê (mesmo CC), mas não aprova nem rejeita: não é da área.
        $this->actingAs($eletricista)->get("/oee/ordens-de-servico/solicitacoes/{$ss->id}")->assertOk()->assertDontSee('Aprovar e emitir OS');
        $this->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar")->assertForbidden();
        $this->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/rejeitar", ['motivo_rejeicao' => 'x'])->assertForbidden();

        // O mecânico (Mecânica + Elétrica) aprova; a lista de mantenedores mostra só os da área Mecânica.
        $this->actingAs($mecanico)->get("/oee/ordens-de-servico/solicitacoes/{$ss->id}")->assertOk()->assertSee('Aprovar e emitir OS')
            ->assertSee('da área Mecânica')->assertDontSee('Eletricista');
        $this->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar")->assertRedirect();
        $os = OrdemServico::where('solicitacao_id', $ss->id)->firstOrFail();

        // O eletricista não inicia apontamento nem requisita material numa OS da Mecânica.
        $this->actingAs($eletricista)->post("/oee/ordens-de-servico/ordens/{$os->id}/apontamentos/iniciar")->assertForbidden();
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/materiais", ['descricao' => 'Fita', 'quantidade' => 1])->assertForbidden();
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/acao", ['acao' => 'concluir'])->assertForbidden();
        // ...a não ser que seja atribuído à OS.
        $os->incluirMantenedor(Mantenedor::where('usuario_id', $eletricista->id)->value('id'));
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/apontamentos/iniciar")->assertRedirect();
    }

    public function test_ferramentas_avulsas_e_amarradas_ao_mantenedor(): void
    {
        $admin = $this->usuario(['admin_producao'], 'adm@empresa.com');
        $maria = $this->usuario(['mantenedor_producao'], 'maria@empresa.com');
        $this->actingAs($admin);
        $this->post('/oee/ordens-de-servico/cadastros/equipamentos', ['unidade' => 'manutencao', 'codigo' => 'fer-01', 'descricao' => 'Multímetro', 'ativo' => '1'])->assertRedirect();
        $this->post('/oee/ordens-de-servico/cadastros/equipamentos', ['unidade' => 'manutencao', 'codigo' => 'FER-02', 'descricao' => 'Torquímetro', 'ativo' => '1'])->assertRedirect();
        $multimetro = Ferramenta::where('codigo', 'FER-01')->firstOrFail();
        $this->assertTrue($multimetro->avulsa());

        // No cadastro do mantenedor, as avulsas aparecem para amarrar.
        $this->get('/oee/ordens-de-servico/cadastros/mantenedores/novo')->assertOk()->assertSee('FER-01 — Multímetro')->assertSee('Torquímetro');
        $this->post('/oee/ordens-de-servico/cadastros/mantenedores', ['unidade' => 'manutencao', 'usuario_id' => $maria->id, 'jornada_inicio' => '07:00',
            'jornada_fim' => '17:00', 'intervalo_min' => 60, 'dias' => [1, 2, 3, 4, 5], 'areas' => [$this->mecanica->id],
            'ferramentas' => [$multimetro->id], 'ativo' => '1', 'calendario_id' => $this->jornada()['calendario_id']])->assertRedirect();
        $m = Mantenedor::where('usuario_id', $maria->id)->firstOrFail();
        $this->assertSame($m->id, $multimetro->fresh()->mantenedor_id);
        $this->assertNotNull($multimetro->fresh()->atribuida_em);
        $this->get('/oee/ordens-de-servico/cadastros/equipamentos?situacao=avulsas')->assertOk()->assertSee('Torquímetro')->assertDontSee('Multímetro');
        $this->get('/oee/ordens-de-servico/cadastros/equipamentos?situacao=com_mantenedor')->assertOk()->assertSee('Multímetro')->assertSee('Maria');
        $this->get('/oee/ordens-de-servico/cadastros/mantenedores')->assertOk()->assertSee('1 equipamento');

        // Desmarcar no mantenedor devolve (fica avulsa); pelo cadastro da ferramenta também se troca o dono.
        $this->put("/oee/ordens-de-servico/cadastros/mantenedores/{$m->id}", ['unidade' => 'manutencao', 'usuario_id' => $maria->id, 'jornada_inicio' => '07:00',
            'jornada_fim' => '17:00', 'intervalo_min' => 60, 'dias' => [1, 2, 3, 4, 5], 'areas' => [$this->mecanica->id], 'ativo' => '1'])->assertRedirect();
        $this->assertNull($multimetro->fresh()->mantenedor_id);

        // A tela usa a grade de turnos da máquina: o horário antigo aparece como turno 1; até 3 turnos por dia.
        $this->get("/oee/ordens-de-servico/cadastros/mantenedores/{$m->id}/editar")->assertOk()
            ->assertSee('Dias e turnos de trabalho')->assertSee('name="turno[1][1][inicio]" value="07:00"', false)
            ->assertSee('name="turno[1][3][fim]"', false);
        $turnos = ['turno' => [1 => [1 => ['inicio' => '05:00', 'fim' => '13:30'], 2 => ['inicio' => '13:30', 'fim' => '22:00']],
            2 => [2 => ['inicio' => '13:30', 'fim' => '22:00']]]];
        $base = ['unidade' => 'manutencao', 'usuario_id' => $maria->id, 'intervalo_min' => 60, 'areas' => [$this->mecanica->id], 'ativo' => '0'];
        $this->put("/oee/ordens-de-servico/cadastros/mantenedores/{$m->id}", $base + ['dias' => [1, 2]] + $turnos)->assertSessionHasErrors('turno.2');
        $this->put("/oee/ordens-de-servico/cadastros/mantenedores/{$m->id}", $base + ['dias' => [1]] + $turnos)->assertSessionHasNoErrors();
        $m->refresh();
        $this->assertSame([1 => [1 => ['05:00', '13:30'], 2 => ['13:30', '22:00']]], JornadaSemanal::turnos($m));
        $this->assertSame(['05:00', '22:00', '1'], [$m->jornada_inicio, $m->jornada_fim, $m->dias_semana]); // envelope p/ quem lê a jornada antiga
        $this->assertSame(17 * 60 - 60, HorasManutencao::de($m)->minutosPorDia());
        $this->get('/oee/ordens-de-servico/cadastros/mantenedores')->assertOk()->assertSee('T1 05:00–13:30, T2 13:30–22:00');

        $this->put("/oee/ordens-de-servico/cadastros/equipamentos/{$multimetro->id}", ['unidade' => 'manutencao', 'codigo' => 'FER-01', 'descricao' => 'Multímetro',
            'mantenedor_id' => $m->id, 'ativo' => '1'])->assertRedirect();
        $this->assertSame($m->id, $multimetro->fresh()->mantenedor_id);
    }

    public function test_interacoes_com_anexos_so_para_quem_ve_a_os(): void
    {
        Storage::fake('local');
        $operador = $this->usuario(['solicitante_manutencao'], 'operador@empresa.com');
        $lider = $this->usuario(['admin_producao'], 'lider@empresa.com');
        $estranho = $this->usuario(['solicitante_manutencao'], 'estranho@empresa.com', '2002');
        $ss = $this->abrirSs($operador);
        $this->actingAs($lider)->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar")->assertRedirect();
        $os = OrdemServico::where('solicitacao_id', $ss->id)->firstOrFail();

        // Vazio não vale; texto com link e print anexado vale.
        $this->actingAs($operador)->post("/oee/ordens-de-servico/ordens/{$os->id}/interacoes", ['texto' => ' '])->assertSessionHasErrors('texto');
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/interacoes", [
            'texto' => 'Segue o print, veja https://exemplo.com/manual',
            'anexos' => [UploadedFile::fake()->image('print.png', 200, 100), UploadedFile::fake()->create('laudo.pdf', 100, 'application/pdf')],
        ])->assertRedirect();
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/interacoes", ['anexos' => [UploadedFile::fake()->create('virus.exe', 10)]])->assertSessionHasErrors('anexos.0');
        $this->actingAs($lider)->post("/oee/ordens-de-servico/ordens/{$os->id}/interacoes", ['texto' => 'Recebido, vamos verificar.'])->assertRedirect();

        $pagina = $this->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertOk();
        $pagina->assertSee('Recebido, vamos verificar.')->assertSee('laudo.pdf')->assertSee('href="https://exemplo.com/manual"', false);
        $anexo = AnexoInteracaoOs::where('nome', 'print.png')->firstOrFail();
        Storage::disk('local')->assertExists($anexo->caminho);
        $this->get("/oee/ordens-de-servico/anexos/{$anexo->id}")->assertOk();
        // Quem não vê a OS não comenta nem baixa anexo.
        $this->actingAs($estranho)->get("/oee/ordens-de-servico/anexos/{$anexo->id}")->assertNotFound();
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/interacoes", ['texto' => 'oi'])->assertNotFound();
        // Texto com HTML é escapado.
        $this->actingAs($operador)->post("/oee/ordens-de-servico/ordens/{$os->id}/interacoes", ['texto' => '<script>alert(1)</script>'])->assertRedirect();
        $this->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_os_fechada_so_reabre_e_so_o_solicitante_avalia(): void
    {
        $operador = $this->usuario(['solicitante_manutencao'], 'operador@empresa.com');
        $adm = $this->usuario(['admin_producao'], 'adm@empresa.com');
        $mecanico = $this->usuario(['mantenedor_producao'], 'mecanico@empresa.com');
        $m = Mantenedor::create(['nome' => 'Mecânico', 'usuario_id' => $mecanico->id]);
        $m->definirAreas([$this->mecanica->id]);
        $ss = $this->abrirSs($operador);
        $this->actingAs($mecanico)->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar")->assertRedirect();
        $os = OrdemServico::where('solicitacao_id', $ss->id)->firstOrFail();
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/acao", ['acao' => 'concluir'])->assertRedirect();

        // Fechada (concluída): ninguém conversa, aponta, requisita material, edita nem distribui.
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/interacoes", ['texto' => 'oi'])->assertSessionHasErrors('os');
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/apontamentos/iniciar")->assertSessionHasErrors('os');
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/materiais", ['descricao' => 'Fita', 'quantidade' => 1])->assertSessionHasErrors('os');
        // Nem o administrador altera os dados da OS (não existe mais edição da OS).
        $this->actingAs($adm)->put("/oee/ordens-de-servico/ordens/{$os->id}", ['descricao' => 'mudou'])->assertStatus(405);
        $this->get("/oee/ordens-de-servico/ordens/{$os->id}/editar")->assertNotFound();
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/distribuir", ['mantenedores' => [$m->id]])->assertSessionHasErrors('os');
        $this->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertOk()->assertSee('reabra a OS')->assertDontSee('id="chat-form"', false);
        $this->assertSame('concluida', $os->fresh()->status);

        // Só o solicitante avalia: nem o administrador da área.
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/avaliar", ['avaliacao' => 'boa'])->assertForbidden();
        $this->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertDontSee('avalie o atendimento');
        $this->actingAs($operador)->post("/oee/ordens-de-servico/ordens/{$os->id}/avaliar", ['avaliacao' => 'boa'])->assertRedirect();
        $this->assertSame('encerrada', $os->fresh()->status);

        // Avaliada (encerrada): ninguém reabre, nem o administrador; o botão some.
        $this->actingAs($adm)->post("/oee/ordens-de-servico/ordens/{$os->id}/acao", ['acao' => 'reabrir'])->assertSessionHasErrors('acao');
        $this->assertSame('encerrada', $os->fresh()->status);
        $this->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertOk()->assertSee('não pode ser reaberta')->assertDontSee('value="reabrir"', false);
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/interacoes", ['texto' => 'Reaberta para ajuste'])->assertSessionHasErrors('os');
        $this->assertSame(0, $os->interacoes()->count());
    }

    public function test_painel_da_area_com_area_padrao(): void
    {
        $operador = $this->usuario(['solicitante_manutencao', 'solicitante_tecnologia'], 'operador@empresa.com');
        $mecanico = $this->usuario(['mantenedor_producao'], 'mecanico@empresa.com');
        $m = Mantenedor::create(['nome' => 'Mecânico', 'usuario_id' => $mecanico->id]);
        $m->definirAreas([$this->mecanica->id]);
        $adm = $this->usuario(['admin_producao', 'admin_tecnologia'], 'adm-ti@empresa.com');

        $pendente = $this->abrirSs($operador, ['titulo' => 'Pendente na fila']);
        $ss = $this->abrirSs($operador, ['titulo' => 'Atendida pelo mecânico']);
        $this->abrirSs($operador, ['titulo' => 'Chamado de TI', 'area_executante_id' => $this->ti->id, 'maquina_id' => '', 'centro_custo' => '2002']);
        $this->actingAs($mecanico)->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar")->assertRedirect();
        $os = OrdemServico::where('solicitacao_id', $ss->id)->firstOrFail();
        $this->actingAs($operador)->post("/oee/ordens-de-servico/ordens/{$os->id}/interacoes", ['texto' => 'Alguma previsão?'])->assertRedirect();

        // Mantenedor: painel da Manutenção, com a fila, a OS dele e a mensagem sem resposta.
        $this->actingAs($mecanico)->get('/oee/ordens-de-servico/painel')->assertOk()
            ->assertSee('Painel — Manutenção')->assertSee('Pendente na fila')->assertSee('Alguma previsão?')->assertSee('Mecanico')
            ->assertDontSee('Chamado de TI')->assertDontSee('área padrão');
        // Respondida pelo mecânico: sai da lista.
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/interacoes", ['texto' => 'Amanhã cedo.'])->assertRedirect();
        $this->get('/oee/ordens-de-servico/painel')->assertDontSee('Alguma previsão?');

        // Quem tem as duas áreas escolhe e grava a área padrão.
        $this->actingAs($adm)->get('/oee/ordens-de-servico/painel')->assertOk()->assertSee('Painel — Manutenção')->assertSee('Usar Manutenção como área padrão');
        $this->post('/oee/ordens-de-servico/painel/area-padrao', ['unidade' => 'tecnologia'])->assertRedirect();
        $r = $this->get('/oee/ordens-de-servico/painel')->assertOk()->assertSee('Painel — Tecnologia')->assertSee('Chamado de TI');
        // (o sino do topo lista as SS que ele pode atender de todas as áreas; o PAINEL da Tecnologia não mostra a da Manutenção)
        $this->assertStringNotContainsString('Pendente na fila', Str::after($r->getContent(), '<main'));
        $this->get('/oee/ordens-de-servico/painel?unidade=manutencao')->assertOk()->assertSee('Pendente na fila');

        // Solicitante sem perfil de gestão não vê o painel.
        $this->actingAs($operador)->get('/oee/ordens-de-servico/painel')->assertForbidden();
        $this->assertNotNull($pendente->id);
    }

    public function test_aprovador_revisa_a_ss_no_detalhe_e_a_os_nao_muda_mais(): void
    {
        $operador = $this->usuario(['solicitante_manutencao'], 'operador@empresa.com');
        $adm = $this->usuario(['admin_producao'], 'adm@empresa.com');
        $mecanico = $this->usuario(['mantenedor_producao'], 'mecanico@empresa.com');
        $m = Mantenedor::create(['nome' => 'Mecânico', 'usuario_id' => $mecanico->id]);
        $m->definirAreas([$this->mecanica->id]);
        $ss = $this->abrirSs($operador);

        // O aprovador vê os campos editáveis no detalhe; "só salvar" mantém a SS pendente.
        $this->actingAs($adm)->get("/oee/ordens-de-servico/solicitacoes/{$ss->id}")->assertOk()->assertSee('Revise a solicitação')->assertSee('name="titulo"', false);
        $campos = ['titulo' => 'Vazamento no cilindro principal', 'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id,
            'maquina_id' => $this->injetora->id, 'prioridade' => 'alta', 'descricao' => 'Vazamento forte de óleo'];
        $this->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar", $campos + ['acao' => 'salvar'])->assertRedirect();
        $this->assertSame('pendente', $ss->fresh()->status);
        $this->assertSame('alta', $ss->fresh()->prioridade);
        // Aprovar com novas alterações: a OS nasce com os dados revisados.
        $this->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar", ['titulo' => 'Título final'] + $campos + ['acao' => 'aprovar', 'mantenedores' => [$m->id]])->assertRedirect();
        $os = OrdemServico::where('solicitacao_id', $ss->id)->firstOrFail();
        $this->assertSame('Título final', $os->titulo);
        $this->assertSame('alta', $os->prioridade);
        $this->assertTrue($ss->historico()->where('acao', 'alterada')->exists());

        // OS emitida: sem edição; só máquina parada, horas, mantenedores e mensagens enquanto aberta.
        $this->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertOk()->assertDontSee('/editar"', false);
        $this->actingAs($mecanico)->post("/oee/ordens-de-servico/ordens/{$os->id}/maquina-parada", ['maquina_parada' => 0])->assertRedirect();
        $this->assertFalse($os->fresh()->maquina_parada);

        // Encerrar apontamento sem concluir mantém a OS aberta; com "Concluir a OS também", conclui.
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/apontamentos/iniciar")->assertRedirect();
        $ap = ApontamentoHoras::where('ordem_servico_id', $os->id)->whereNull('fim')->firstOrFail();
        $this->post("/oee/ordens-de-servico/apontamentos/{$ap->id}/encerrar", ['descricao' => 'Desmontado o cilindro'])->assertRedirect();
        $this->assertSame('em_execucao', $os->fresh()->status);
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/apontamentos/iniciar")->assertRedirect();
        $ap2 = ApontamentoHoras::where('ordem_servico_id', $os->id)->whereNull('fim')->firstOrFail();
        $this->post("/oee/ordens-de-servico/apontamentos/{$ap2->id}/encerrar", ['descricao' => 'Trocadas as vedações e testado', 'concluir_os' => '1'])->assertRedirect();
        $this->assertSame('concluida', $os->fresh()->status);
        $this->assertSame('Trocadas as vedações e testado', $os->fresh()->solucao);
        // Concluída: nem máquina parada muda mais.
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/maquina-parada", ['maquina_parada' => 1])->assertSessionHasErrors('os');
    }

    public function test_area_ferramentaria_com_os_mesmos_perfis(): void
    {
        $ferr = AreaExecutante::create(['codigo' => 'MOL', 'nome' => 'Moldes', 'unidade' => 'ferramentaria']);
        $solicitante = $this->usuario(['solicitante_ferramentaria'], 'sf@empresa.com');
        $mantenedor = $this->usuario(['mantenedor_ferramentaria'], 'mf@empresa.com');
        $admF = $this->usuario(['admin_ferramentaria'], 'af@empresa.com');
        $mantProd = $this->usuario(['mantenedor_producao'], 'mp@empresa.com');

        // Solicitante de Ferramentaria só abre para as áreas da Ferramentaria.
        $this->actingAs($solicitante)->get('/oee/ordens-de-servico/solicitacoes/nova')->assertOk()->assertSee('Moldes')->assertDontSee('Mecânica');
        // Ferramentaria (17/12/2026): o chamado é só para ferramenta/molde ("Serviço geral" saiu).
        $molde = FerramentaMolde::create(['unidade' => 'ferramentaria', 'codigo' => 'MD-12', 'descricao' => 'Molde 12']);
        $ss = $this->abrirSs($solicitante, ['area_executante_id' => $ferr->id, 'titulo' => 'Molde 12 com rebarba', 'maquina_id' => '', 'centro_custo' => '1001',
            'recurso' => 'ferramenta', 'ferramenta_molde_id' => $molde->id, 'prazo_entrega' => now(config('oee.fuso_exibicao'))->addDays(3)->format('Y-m-d')]);
        $this->assertSame('ferramentaria', $ss->unidade);
        // Mantenedor de Ferramentaria vê; o de Produção não. Aprovação em 2 níveis (17/12/2026): nem o administrador nem o
        // mantenedor aprovam; o detalhe é testado em FerramentariaTest.
        $this->actingAs($mantenedor)->get("/oee/ordens-de-servico/solicitacoes/{$ss->id}")->assertOk();
        $this->actingAs($mantProd)->get("/oee/ordens-de-servico/solicitacoes/{$ss->id}")->assertNotFound();
        $this->actingAs($admF)->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar")->assertForbidden();
        $this->actingAs($mantenedor)->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar")->assertForbidden();
        $this->assertFalse(OrdemServico::where('solicitacao_id', $ss->id)->exists());
        // Admin de Ferramentaria cadastra só na Ferramentaria e vê o painel dela.
        $this->assertSame(['ferramentaria'], $admF->unidadesParaCadastro());
        $this->actingAs($admF)->get('/oee/ordens-de-servico/painel')->assertOk()->assertSee('Painel — Ferramentaria');
        $this->get('/oee/admin/maquinas')->assertOk();
    }

    public function test_na_abertura_so_as_maquinas_da_area_executante(): void
    {
        $servidor = Maquina::create(['linha_id' => $this->injetora->linha_id, 'codigo' => 'SRV-01', 'nome' => 'Servidor ERP', 'ativo' => true,
            'centro_custo' => '1001', 'unidade' => 'tecnologia']);
        $ambos = Maquina::create(['linha_id' => $this->injetora->linha_id, 'codigo' => 'NOB-01', 'nome' => 'Nobreak geral', 'ativo' => true,
            'centro_custo' => '1001', 'unidade' => 'ambos']);
        $ambos2 = $this->usuario(['solicitante_manutencao', 'solicitante_tecnologia'], 'duas@empresa.com');
        $soManutencao = $this->usuario(['solicitante_manutencao'], 'uma@empresa.com');

        // A tela leva a unidade de cada máquina e de cada área (o filtro é feito ao escolher a unidade) e só lista as
        // unidades em que a pessoa é solicitante.
        $this->actingAs($ambos2)->get('/oee/ordens-de-servico/solicitacoes/nova')->assertOk()
            ->assertSee('data-unidade="tecnologia"', false)->assertSee('SRV-01')->assertSee('name="unidade"', false)
            ->assertSee('<option value="manutencao"', false)->assertSee('<option value="tecnologia"', false)->assertDontSee('<option value="ferramentaria"', false);
        // Área de outra unidade é recusada.
        $this->post('/oee/ordens-de-servico/solicitacoes', ['unidade' => 'tecnologia', 'titulo' => 'x', 'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id,
            'prioridade' => 'baixa', 'descricao' => 'x', 'centro_custo' => '1001'])->assertSessionHasErrors('area_executante_id');
        // Unidade que a pessoa não solicita é recusada.
        $this->actingAs($soManutencao)->post('/oee/ordens-de-servico/solicitacoes', ['unidade' => 'tecnologia', 'titulo' => 'x', 'tipo' => 'corretiva',
            'area_executante_id' => $this->ti->id, 'prioridade' => 'baixa', 'descricao' => 'x', 'centro_custo' => '1001'])->assertSessionHasErrors('unidade');
        $this->actingAs($ambos2);
        // Máquina de outra área é recusada; a de "Todas" vale para qualquer área.
        $this->post('/oee/ordens-de-servico/solicitacoes', ['titulo' => 'x', 'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id,
            'maquina_id' => $servidor->id, 'prioridade' => 'baixa', 'descricao' => 'x'])->assertSessionHasErrors('maquina_id');
        $this->abrirSs($ambos2, ['area_executante_id' => $this->mecanica->id, 'maquina_id' => $ambos->id]);
        // Na Tecnologia não existe chamado para máquina (14/12/2026, "O chamado é para"), nem a de "Todas".
        $this->post('/oee/ordens-de-servico/solicitacoes', ['titulo' => 'x', 'tipo' => 'corretiva', 'area_executante_id' => $this->ti->id,
            'maquina_id' => $ambos->id, 'prioridade' => 'baixa', 'descricao' => 'x'])->assertSessionHasErrors('maquina_id');
        // Quem só solicita para a Manutenção nem recebe as máquinas da Tecnologia.
        $this->actingAs($soManutencao)->get('/oee/ordens-de-servico/solicitacoes/nova')->assertOk()->assertSee('INJ-01')->assertDontSee('SRV-01');
    }

    public function test_rejeicao_volta_ao_solicitante_com_motivo(): void
    {
        $operador = $this->usuario(['operador', 'solicitante_manutencao', 'solicitante_tecnologia'], 'operador@empresa.com');
        $lider = $this->usuario(['admin_producao'], 'lider@empresa.com');
        $ss = $this->abrirSs($operador);

        $this->actingAs($lider)->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/rejeitar", [])->assertSessionHasErrors('motivo_rejeicao');
        $this->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/rejeitar", ['motivo_rejeicao' => 'Já existe a SS 12'])->assertRedirect();
        $this->assertSame('rejeitada', $ss->fresh()->status);
        $this->assertSame(0, OrdemServico::count());
        $this->actingAs($operador)->get("/oee/ordens-de-servico/solicitacoes/{$ss->id}")->assertOk()->assertSee('Já existe a SS 12');
    }

    public function test_quem_ve_cada_solicitacao(): void
    {
        $operador = $this->usuario(['operador', 'solicitante_manutencao', 'solicitante_tecnologia'], 'operador@empresa.com', '1001 - Injeção');
        $colega = $this->usuario(['solicitante_manutencao'], 'colega@empresa.com', '1001'); // mesmo centro de custo
        $outro = $this->usuario(['operador', 'solicitante_manutencao'], 'outro@empresa.com', '2002');
        $mecanico = $this->usuario(['mantenedor_producao'], 'mecanico@empresa.com');
        Mantenedor::create(['nome' => 'Mecânico', 'usuario_id' => $mecanico->id])->definirAreas([$this->mecanica->id]);
        $eletrica = AreaExecutante::create(['codigo' => 'ELE', 'nome' => 'Elétrica', 'unidade' => 'manutencao']);
        $eletricista = $this->usuario(['mantenedor_producao'], 'eletricista@empresa.com');
        Mantenedor::create(['nome' => 'Eletricista', 'usuario_id' => $eletricista->id])->definirAreas([$eletrica->id]);
        $mantTi = $this->usuario(['mantenedor_tecnologia'], 'mt@empresa.com');
        $adminProd = $this->usuario(['admin_producao'], 'adm@empresa.com');

        $ssMec = $this->abrirSs($operador, ['maquina_id' => '', 'centro_custo' => '']); // sem máquina: CC do solicitante
        $this->assertSame('1001', $ssMec->centro_custo);
        $ssTi = $this->abrirSs($operador, ['area_executante_id' => $this->ti->id, 'maquina_id' => '', 'titulo' => 'Computador não liga']);
        $this->assertSame('tecnologia', $ssTi->unidade);

        $ver = fn (Usuario $u, SolicitacaoServico $ss) => $this->actingAs($u)->get("/oee/ordens-de-servico/solicitacoes/{$ss->id}")->status();
        // Autor e colega do mesmo centro de custo veem; outro centro de custo não.
        $this->assertSame(200, $ver($operador, $ssMec));
        $this->assertSame(200, $ver($colega, $ssMec));
        $this->assertSame(404, $ver($outro, $ssMec));
        // Mantenedor vê as da área executante dele.
        $this->assertSame(200, $ver($mecanico, $ssMec));
        $this->assertSame(404, $ver($eletricista, $ssMec));
        $this->assertSame(404, $ver($mecanico, $ssTi));
        // Mantenedor de tecnologia sem cadastro de áreas vê as da unidade dele.
        $this->assertSame(200, $ver($mantTi, $ssTi));
        $this->assertSame(404, $ver($mantTi, $ssMec));
        // Administrador da área vê todas da unidade dele.
        $this->assertSame(200, $ver($adminProd, $ssMec));
        $this->assertSame(404, $ver($adminProd, $ssTi));
    }

    public function test_so_solicitante_da_area_abre_e_centro_de_custo_da_maquina_trava(): void
    {
        // Administrador abre SS para a área dele sem precisar do perfil Solicitante (Produção: só Manutenção).
        $adm = $this->usuario(['admin_producao'], 'adm-sem@empresa.com');
        $this->actingAs($adm)->get('/oee/ordens-de-servico/solicitacoes/nova')->assertOk()->assertSee('Mecânica')->assertDontSee('Suporte de TI');
        $this->post('/oee/ordens-de-servico/solicitacoes', ['titulo' => 'PC', 'tipo' => 'corretiva', 'area_executante_id' => $this->ti->id,
            'prioridade' => 'baixa', 'descricao' => 'x', 'centro_custo' => '2002'])->assertSessionHasErrors('area_executante_id');
        $this->assertNotNull($this->abrirSs($adm)->id);

        $soManutencao = $this->usuario(['solicitante_manutencao'], 'sm@empresa.com');
        // Não é solicitante de Tecnologia: não abre para a área de TI.
        $this->actingAs($soManutencao)->post('/oee/ordens-de-servico/solicitacoes', ['titulo' => 'PC', 'tipo' => 'corretiva', 'area_executante_id' => $this->ti->id,
            'prioridade' => 'baixa', 'descricao' => 'x', 'centro_custo' => '2002'])->assertSessionHasErrors('area_executante_id');
        $this->get('/oee/ordens-de-servico/solicitacoes/nova')->assertOk()->assertSee('Mecânica')->assertDontSee('Suporte de TI');

        // Máquina com CC: vale o da máquina, mesmo que venha outro.
        $ss = $this->abrirSs($soManutencao, ['centro_custo' => '2002']);
        $this->assertSame('1001', $ss->centro_custo);

        // Sem máquina e sem CC no cadastro do usuário: obrigatório escolher, e da lista.
        $base = ['titulo' => 'Porta', 'tipo' => 'servico_geral', 'area_executante_id' => $this->mecanica->id, 'prioridade' => 'baixa', 'descricao' => 'Porta emperrada'];
        $this->post('/oee/ordens-de-servico/solicitacoes', $base)->assertSessionHasErrors('centro_custo');
        $this->post('/oee/ordens-de-servico/solicitacoes', $base + ['centro_custo' => '9999'])->assertSessionHasErrors('centro_custo');
        $this->post('/oee/ordens-de-servico/solicitacoes', $base + ['centro_custo' => '2002'])->assertRedirect();
        $this->assertSame('2002', SolicitacaoServico::latest('id')->value('centro_custo'));
    }

    public function test_cancelar_e_reabrir_so_autor_ou_administrador_da_area(): void
    {
        $operador = $this->usuario(['solicitante_manutencao'], 'operador@empresa.com');
        $mecanico = $this->usuario(['mantenedor_producao', 'solicitante_manutencao'], 'mecanico@empresa.com');
        Mantenedor::create(['nome' => 'Mecânico', 'usuario_id' => $mecanico->id])->definirAreas([$this->mecanica->id]);
        $adminProd = $this->usuario(['admin_producao'], 'adm@empresa.com');

        // Mantenedor não cancela a SS de outro.
        $ss = $this->abrirSs($operador);
        $this->actingAs($mecanico)->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/cancelar")->assertForbidden();
        // Mas cancela a que ele mesmo abriu.
        $propria = $this->abrirSs($mecanico);
        $this->post("/oee/ordens-de-servico/solicitacoes/{$propria->id}/cancelar")->assertRedirect();
        $this->assertSame('cancelada', $propria->fresh()->status);

        // OS: mantenedor aprova e executa, mas não cancela nem reabre; o administrador da área sim.
        $this->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar")->assertRedirect();
        $os = OrdemServico::where('solicitacao_id', $ss->id)->firstOrFail();
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/acao", ['acao' => 'cancelar', 'observacao' => 'não precisa'])->assertForbidden();
        $this->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertOk()->assertDontSee('Cancelar OS');
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/acao", ['acao' => 'concluir'])->assertRedirect();
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/acao", ['acao' => 'reabrir'])->assertForbidden();
        $this->actingAs($adminProd)->post("/oee/ordens-de-servico/ordens/{$os->id}/acao", ['acao' => 'reabrir'])->assertRedirect();
        $this->assertSame('em_execucao', $os->fresh()->status);
        // O autor da solicitação também pode cancelar.
        $this->actingAs($operador)->post("/oee/ordens-de-servico/ordens/{$os->id}/acao", ['acao' => 'cancelar', 'observacao' => 'resolvido sozinho'])->assertRedirect();
        $this->assertSame('cancelada', $os->fresh()->status);
    }

    public function test_erros_de_validacao_vao_para_cada_campo_da_tela(): void
    {
        // O layout entrega os erros por campo (o componentes.js mostra cada um embaixo do seu campo).
        $erros = (new ViewErrorBag)->put('default', new MessageBag(['responsavel_id' => ['Escolha o mantenedor responsável pela preventiva.'],
            'turno.2' => ['Turno 1 obrigatório.', 'segunda mensagem não vai']]));
        $html = view('layouts.portal', ['errors' => $erros])->render();
        $this->assertMatchesRegularExpression('#<script type="application/json" id="erros-campos">(.+)</script>#', $html);
        preg_match('#id="erros-campos">(.+)</script>#', $html, $m);
        $this->assertSame(['responsavel_id' => 'Escolha o mantenedor responsável pela preventiva.', 'turno.2' => 'Turno 1 obrigatório.'],
            json_decode($m[1], true));
        // Sem erros, nada.
        $this->assertStringNotContainsString('erros-campos', view('layouts.portal', ['errors' => new ViewErrorBag])->render());
    }

    public function test_preventiva_aceita_maquina_inativa_do_protheus_liberada_para_ss(): void
    {
        $admin = $this->usuario(['admin_producao'], 'adm-prev-lib@empresa.com');
        $responsavel = Mantenedor::create(['nome' => 'Lubrificador']);
        $protheus = Maquina::forceCreate(['codigo' => 'SHB-88', 'nome' => 'Prensa Protheus', 'ativo' => false, 'r_e_c_n_o_' => 88, 'unidade' => 'manutencao']);
        $doPortal = Maquina::forceCreate(['codigo' => 'POR-88', 'nome' => 'Bancada do portal', 'ativo' => false, 'unidade' => 'manutencao']);
        $campos = fn (string $codigo, int $maquina) => ['unidade' => 'manutencao', 'codigo' => $codigo, 'descricao' => 'Lubrificação', 'maquina_id' => $maquina,
            'area_executante_id' => $this->mecanica->id, 'prioridade' => 'baixa', 'periodicidade' => 'meses', 'meses' => [1],
            'dia_mes' => 10, 'antecedencia_dias' => 7, 'ativo' => '1', 'responsaveis' => [$responsavel->id], 'itens' => [['descricao' => 'Verificar']]];

        $this->actingAs($admin)->get('/oee/ordens-de-servico/preventivas/nova')->assertOk()->assertSee('Prensa Protheus (inativa)')->assertDontSee('Bancada do portal');
        $this->post('/oee/ordens-de-servico/preventivas', $campos('PREV-LIB', $protheus->id))->assertSessionHasNoErrors();
        $this->post('/oee/ordens-de-servico/preventivas', $campos('PREV-POR', $doPortal->id))->assertSessionHasErrors('maquina_id');
        $protheus->forceFill(['liberado_ss' => false])->save();
        $this->get('/oee/ordens-de-servico/preventivas/nova')->assertOk()->assertDontSee('Prensa Protheus');
        $this->post('/oee/ordens-de-servico/preventivas', $campos('PREV-NAO', $protheus->id))->assertSessionHasErrors('maquina_id');
    }

    public function test_preventiva_sem_maquina_com_dois_responsaveis_e_centro_de_custo_gera_os_com_todos(): void
    {
        $admin = $this->usuario(['admin_producao'], 'adm-prev-varios@empresa.com');
        $ana = Mantenedor::create(['nome' => 'Ana Eletricista']);
        $ana->areas()->attach($this->mecanica->id);
        $bruno = Mantenedor::create(['nome' => 'Bruno Mecânico']);
        $bruno->areas()->attach($this->mecanica->id);
        $carla = Mantenedor::create(['nome' => 'Carla Suporte', 'unidade' => 'tecnologia']);
        $carla->areas()->attach($this->ti->id);
        $inativo = Mantenedor::create(['nome' => 'Dario Inativo', 'ativo' => false]);
        $inativo->areas()->attach($this->mecanica->id);
        $campos = ['unidade' => 'manutencao', 'codigo' => 'prev-geral', 'descricao' => 'Inspeção do telhado', 'maquina_id' => '',
            'area_executante_id' => $this->mecanica->id, 'prioridade' => 'baixa', 'periodicidade' => 'meses', 'meses' => [1],
            'dia_mes' => 10, 'antecedencia_dias' => 7, 'ativo' => '1', 'itens' => [['descricao' => 'Verificar calhas']]];

        // A tela leva cada mantenedor com as áreas que atende (o JS mostra só os da área escolhida) e o centro de custo.
        $this->actingAs($admin)->get('/oee/ordens-de-servico/preventivas/nova')->assertOk()
            ->assertSee('name="responsaveis[]"', false)->assertSee('data-areas="'.$this->mecanica->id.'"', false)
            ->assertSee('name="centro_custo"', false)->assertDontSee('Dario Inativo');
        // Sem máquina: centro de custo obrigatório.
        $this->post('/oee/ordens-de-servico/preventivas', $campos + ['responsaveis' => [$ana->id, $bruno->id]])->assertSessionHasErrors('centro_custo');
        // Mantenedor de outra área ou inativo: recusado.
        $this->post('/oee/ordens-de-servico/preventivas', $campos + ['responsaveis' => [$ana->id, $carla->id], 'centro_custo' => '2002'])->assertSessionHasErrors('responsaveis');
        $this->post('/oee/ordens-de-servico/preventivas', $campos + ['responsaveis' => [$inativo->id], 'centro_custo' => '2002'])->assertSessionHasErrors('responsaveis');
        $this->post('/oee/ordens-de-servico/preventivas', $campos + ['responsaveis' => [$ana->id, $bruno->id], 'centro_custo' => '9999'])->assertSessionHasErrors('centro_custo');
        // Segurança (11/12/2026): área executante de outra unidade (Tecnologia) recusada para o administrador da Manutenção.
        $this->post('/oee/ordens-de-servico/preventivas', ['area_executante_id' => $this->ti->id] + $campos + ['responsaveis' => [$ana->id], 'centro_custo' => '2002'])
            ->assertSessionHasErrors('area_executante_id');

        $this->post('/oee/ordens-de-servico/preventivas', $campos + ['responsaveis' => [$ana->id, $bruno->id], 'centro_custo' => '2002'])->assertSessionHasNoErrors();
        $plano = PlanoPreventiva::where('codigo', 'PREV-GERAL')->firstOrFail();
        $this->assertSame([$ana->id, $bruno->id], $plano->idsResponsaveis());
        $this->assertSame($ana->id, (int) $plano->responsavel_id); // o principal
        $this->assertSame('2002', $plano->centro_custo);
        $this->get('/oee/ordens-de-servico/preventivas')->assertOk()->assertSee('Ana Eletricista, Bruno Mecânico');

        // A OS gerada leva os dois responsáveis e o centro de custo da preventiva.
        $plano->forceFill(['proxima_em' => '2026-11-10'])->save();
        $os = app(GeradorPreventivas::class)->gerar(CarbonImmutable::parse('2026-11-05', config('oee.fuso_exibicao')))[0];
        $this->assertSame('2002', $os->centro_custo);
        $this->assertNull($os->maquina_id);
        $this->assertSame($ana->id, (int) $os->responsavel_id);
        $this->assertEqualsCanonicalizing([$ana->id, $bruno->id], $os->mantenedores()->pluck('os_mantenedores.id')->map(fn ($i) => (int) $i)->all());

        // Com máquina: o centro de custo é SEMPRE o dela (o enviado é ignorado).
        $this->put("/oee/ordens-de-servico/preventivas/{$plano->id}", array_merge($campos, ['maquina_id' => $this->injetora->id,
            'responsaveis' => [$bruno->id], 'centro_custo' => '2002']))->assertSessionHasNoErrors();
        $plano->refresh();
        $this->assertSame('1001', $plano->centro_custo);
        $this->assertSame([$bruno->id], $plano->idsResponsaveis());
        $this->assertSame($bruno->id, (int) $plano->responsavel_id);
        // Lista com 3 ou mais: "Nome +N" e todos no title.
        $plano->definirResponsaveis([$ana->id, $bruno->id, $inativo->id]);
        $this->get('/oee/ordens-de-servico/preventivas')->assertOk()->assertSee('Ana Eletricista +2')
            ->assertSee('title="Ana Eletricista, Bruno Mecânico, Dario Inativo"', false);
    }

    public function test_lista_de_preventivas_filtra_mes_conta_e_lista_as_os_por_situacao(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-10 15:00', config('oee.fuso_exibicao')));
        $admin = $this->usuario(['admin_producao'], 'adm-prev-lista@empresa.com');
        $ana = Mantenedor::create(['nome' => 'Ana Lista']);
        $bruno = Mantenedor::create(['nome' => 'Bruno Lista']);
        $plano = fn (string $codigo, string $meses) => PlanoPreventiva::create(['unidade' => 'manutencao', 'codigo' => $codigo, 'descricao' => "Plano {$codigo}",
            'maquina_id' => $this->injetora->id, 'area_executante_id' => $this->mecanica->id, 'responsavel_id' => $ana->id, 'periodicidade' => 'meses', 'meses' => $meses]);
        $soMarco = $plano('PREV-MAR', '001000000000');
        $soJunho = $plano('PREV-JUN', '000001000000');
        $os = fn (PlanoPreventiva $p, string $data, string $status, ?Mantenedor $m = null) => tap(OrdemServico::create(['unidade' => 'manutencao', 'plano_preventiva_id' => $p->id,
            'prevista_para' => $data, 'tipo' => 'preventiva', 'maquina_id' => $this->injetora->id, 'area_executante_id' => $this->mecanica->id,
            'prioridade' => 'baixa', 'descricao' => 'x', 'status' => $status, 'responsavel_id' => ($m ?? $ana)->id]), fn ($o) => $o->incluirMantenedor(($m ?? $ana)->id));
        $feita = $os($soMarco, '2026-11-02', 'encerrada');
        $atrasada = $os($soMarco, '2026-12-01', 'aberta');
        $emAberto = $os($soMarco, '2026-12-10', 'aberta');
        $emExecucao = $os($soMarco, '2026-12-20', 'em_execucao', $bruno);
        $programada = $os($soJunho, '2026-12-28', 'aberta');
        $os($soJunho, '2026-12-29', 'cancelada');

        $resposta = $this->actingAs($admin)->get('/oee/ordens-de-servico/preventivas?ano=2026');
        $resposta->assertOk()->assertSee('Mês')->assertSee('OS de preventiva')->assertSee('Painel das preventivas')->assertSee('Evolução das preventivas');
        // Painel (15/12/2026): em aberto = hoje + em execução + programada; 1 atrasada; nenhuma concluída no mês; vencem em
        // 7 dias = a de hoje (a cancelada fica de fora).
        $painel = $resposta->viewData('painel');
        $this->assertSame([3, 1, 0, 1], [$painel['em_aberto'], $painel['atrasada'], $painel['feita_mes'], $painel['vencendo']]);
        $this->assertSame('2026-12-01', $painel['atrasada_desde']->format('Y-m-d'));
        $resposta->assertSee('1 preventiva atrasada')->assertDontSee('Tudo em dia!');
        // Evolução: 6 meses (jul a dez); novembro = 1 feita; dezembro = 3 em aberto + 1 atrasada.
        $evolucao = collect($painel['evolucao'])->mapWithKeys(fn ($m) => [$m['mes']->format('Y-m') => [$m['feita'], $m['em_aberto'], $m['atrasada']]]);
        $this->assertSame(['2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12'], $evolucao->keys()->all());
        $this->assertSame([[1, 0, 0], [0, 3, 1]], [$evolucao['2026-11'], $evolucao['2026-12']]);
        // Situação padrão do painel: em aberto + atrasadas (sem as feitas), na ordem atrasadas, em aberto, programadas.
        $this->assertSame('abertas_atrasadas', $resposta->viewData('situacao'));
        $this->assertSame([$atrasada->id, $emAberto->id, $emExecucao->id, $programada->id],
            collect($resposta->viewData('ordensPreventiva')->items())->pluck('id')->map(fn ($i) => (int) $i)->all());
        // "Todas": atrasadas, em aberto, programadas e feitas; cada grupo pela data.
        $this->assertSame([$atrasada->id, $emAberto->id, $emExecucao->id, $programada->id, $feita->id],
            collect($this->get('/oee/ordens-de-servico/preventivas?sit=todas')->viewData('ordensPreventiva')->items())->pluck('id')->map(fn ($i) => (int) $i)->all());

        // Filtros da lista: situação, período e responsável juntos.
        $ids = fn (string $q) => collect($this->get('/oee/ordens-de-servico/preventivas?'.$q)->assertOk()->viewData('ordensPreventiva')->items())->pluck('id')->map(fn ($i) => (int) $i)->all();
        $this->assertSame([$atrasada->id], $ids('sit=atrasada'));
        $this->assertSame([$programada->id], $ids('sit=programada&de=2026-12-01&ate=2026-12-31'));
        $this->assertSame([$emExecucao->id], $ids('resp='.$bruno->id));
        $this->assertSame([$feita->id], $ids('sit=feita'));
        $this->assertSame([$emAberto->id, $emExecucao->id, $programada->id], $ids('sit=em_aberto'));
        $this->assertSame([$emAberto->id], $ids('sit=aberta&ate=2026-12-15'));
        // Centro de custo (14/12/2026): lista com busca dos CC das OS de preventiva.
        $programada->forceFill(['centro_custo' => '2002'])->saveQuietly();
        $this->assertSame([$programada->id], $ids('cc=2002'));
        $this->get('/oee/ordens-de-servico/preventivas')->assertSee('2002 — ADMINISTRATIVO')->assertSee('name="cc"', false);

        // Filtro de mês da tabela PAMP: preventivas com programação OU OS naquele mês; a coluna fica destacada.
        $planosDe = fn (int $mes) => $this->get("/oee/ordens-de-servico/preventivas?ano=2026&mes={$mes}")->viewData('planos')->pluck('codigo')->all();
        $this->assertSame(['PREV-MAR'], $planosDe(3));
        $this->assertSame(['PREV-JUN'], $planosDe(6));
        $this->assertSame(['PREV-JUN', 'PREV-MAR'], $planosDe(12)); // as duas têm OS em dezembro
        $this->assertSame([], $planosDe(8));
        $this->get('/oee/ordens-de-servico/preventivas?ano=2026&mes=3')->assertSee('mes-destaque', false);
        // Situação vale para a tabela PAMP: "Concluídas" = só a que tem OS feita no ano; "Atrasadas" idem.
        $planosSit = fn (string $sit) => $this->get("/oee/ordens-de-servico/preventivas?ano=2026&sit={$sit}")->viewData('planos')->pluck('codigo')->all();
        $this->assertSame(['PREV-MAR'], $planosSit('feita'));
        $this->assertSame(['PREV-MAR'], $planosSit('atrasada'));
        $this->assertSame(['PREV-JUN', 'PREV-MAR'], $planosSit('em_aberto'));

        // Concluída no mês (pela data de conclusão) conta no card; sem atrasada = "Tudo em dia!".
        $feita->forceFill(['concluida_em' => now()])->saveQuietly();
        $atrasada->forceFill(['status' => 'concluida', 'concluida_em' => now()])->saveQuietly();
        $resposta = $this->get('/oee/ordens-de-servico/preventivas');
        $this->assertSame([2, 0], [$resposta->viewData('painel')['feita_mes'], $resposta->viewData('painel')['atrasada']]);
        $resposta->assertSee('Tudo em dia!');
    }

    public function test_preventivas_unidade_com_padrao_salvo_por_usuario(): void
    {
        $admin = $this->usuario(['admin_producao', 'admin_tecnologia'], 'adm-prev-unidade@empresa.com');
        $plano = fn (string $unidade, string $codigo) => PlanoPreventiva::create(['unidade' => $unidade, 'codigo' => $codigo, 'descricao' => "Plano {$codigo}",
            'area_executante_id' => $this->mecanica->id, 'periodicidade' => 'meses', 'meses' => '111111111111', 'centro_custo' => '1001']);
        $plano('manutencao', 'PREV-MAN');
        $plano('tecnologia', 'PREV-TI');
        $codigos = fn (string $q = '') => $this->get('/oee/ordens-de-servico/preventivas?sit=todas'.$q)->assertOk()->viewData('planos')->pluck('codigo')->all();

        $this->actingAs($admin);
        $this->assertSame(['PREV-MAN', 'PREV-TI'], $codigos());
        $this->assertSame(['PREV-TI'], $codigos('&unidade=tecnologia'));
        $this->get('/oee/ordens-de-servico/preventivas?unidade=tecnologia')->assertSee('Usar Tecnologia como padrão');
        // "Usar como padrão": a tela passa a abrir na unidade escolhida (sem unidade no endereço).
        $this->post('/oee/ordens-de-servico/preventivas/unidade-padrao', ['unidade' => 'tecnologia'])
            ->assertRedirect(route('os.preventivas.index', ['unidade' => 'tecnologia']));
        $this->assertSame(['PREV-TI'], $codigos());
        $this->assertSame(['PREV-MAN', 'PREV-TI'], $codigos('&unidade=todas'));
        // Unidade que não é do usuário: recusada.
        $this->post('/oee/ordens-de-servico/preventivas/unidade-padrao', ['unidade' => 'ferramentaria'])->assertSessionHasErrors('unidade');
    }

    public function test_sugestoes_do_titulo_por_unidade_maquina_e_local(): void
    {
        $admin = $this->usuario(['admin_producao', 'admin_tecnologia'], 'adm-sug@empresa.com');
        $sala = LocalManutencao::create(['unidade' => 'manutencao', 'codigo' => 'SALA-1', 'nome' => 'Sala de reunião']);
        $servidor = Maquina::forceCreate(['codigo' => 'SRV-1', 'nome' => 'Servidor', 'ativo' => true, 'unidade' => 'tecnologia']);
        $this->actingAs($admin)->get('/oee/ordens-de-servico/cadastros/sugestoes')->assertOk()->assertSee('name="maquina_id"', false)->assertSee('name="local_id"', false);
        $nova = fn (array $c) => $this->post('/oee/ordens-de-servico/cadastros/sugestoes', $c + ['ativo' => '1']);
        $nova(['unidade' => 'manutencao', 'texto' => 'Vazamento de óleo'])->assertSessionHasNoErrors();
        $nova(['unidade' => 'tecnologia', 'texto' => 'Computador inoperante'])->assertSessionHasNoErrors();
        $nova(['unidade' => 'ambos', 'texto' => 'Limpeza geral'])->assertSessionHasNoErrors();
        $nova(['unidade' => 'manutencao', 'texto' => 'Abastecer óleo', 'maquina_id' => $this->injetora->id])->assertSessionHasNoErrors();
        $nova(['unidade' => 'manutencao', 'texto' => 'Piso quebrado', 'local_id' => $sala->id])->assertSessionHasNoErrors();
        $nova(['unidade' => 'manutencao', 'texto' => 'vazamento de ÓLEO', 'maquina_id' => $this->injetora->id])->assertSessionHasNoErrors();
        // Máquina de outra unidade: recusada.
        $nova(['unidade' => 'manutencao', 'texto' => 'Errada', 'maquina_id' => $servidor->id])->assertSessionHasErrors('maquina_id');

        $todas = SugestaoDescricao::paraTela();
        $escolher = fn (...$a) => SugestaoDescricao::escolher($todas, ...$a);
        $this->assertSame([], $escolher(null));
        // Manutenção: só as gerais dela e as de "Todas" (nada de TI).
        $this->assertSame(['Limpeza geral', 'Vazamento de óleo'], $escolher('manutencao'));
        $this->assertSame(['Computador inoperante', 'Limpeza geral'], $escolher('tecnologia'));
        // Máquina escolhida: as dela primeiro, sem repetir texto (maiúsculas não contam); local: as dele.
        $this->assertSame(['Abastecer óleo', 'vazamento de ÓLEO', 'Limpeza geral'], $escolher('manutencao', $this->injetora->id));
        $this->assertSame(['Piso quebrado', 'Limpeza geral', 'Vazamento de óleo'], $escolher('manutencao', null, $sala->id));

        // A Nova SS leva os dados para o filtro no navegador (os botões só aparecem depois da unidade).
        $this->get('/oee/ordens-de-servico/solicitacoes/nova')->assertOk()->assertSee('id="ss-sugestoes-dados"', false)
            ->assertSee('"maquina_id":'.$this->injetora->id, false)->assertDontSee('data-sugestao="Computador', false);
    }

    public function test_lista_de_ss_filtra_por_periodo_prioridade_area_e_solicitante(): void
    {
        $adm = $this->usuario(['admin_producao'], 'adm-lista-ss@empresa.com');
        $ana = $this->usuario(['solicitante_manutencao'], 'ana-lista@empresa.com');
        $beto = $this->usuario(['solicitante_manutencao'], 'beto-lista@empresa.com');
        $eletrica = AreaExecutante::create(['codigo' => 'ELE', 'nome' => 'Elétrica', 'unidade' => 'manutencao']);
        $ss = function (Usuario $quem, AreaExecutante $area, string $prioridade, string $status, string $aberta) {
            $s = SolicitacaoServico::create(['unidade' => 'manutencao', 'solicitante_id' => $quem->id, 'titulo' => "SS {$prioridade} {$aberta}",
                'tipo' => 'corretiva', 'area_executante_id' => $area->id, 'prioridade' => $prioridade, 'descricao' => 'x', 'status' => $status]);
            $s->forceFill(['criado_em' => CarbonImmutable::parse($aberta.' 12:00', config('oee.fuso_exibicao'))->utc()])->save();

            return $s;
        };
        $a1 = $ss($ana, $this->mecanica, 'alta', 'pendente', '2026-12-01');
        $a2 = $ss($ana, $eletrica, 'urgente', 'aprovada', '2026-12-05'); // prioridade antiga: conta como Alta
        $b1 = $ss($beto, $this->mecanica, 'baixa', 'pendente', '2026-12-05');
        $b2 = $ss($beto, $eletrica, 'media', 'pendente', '2026-11-20'); // antiga: conta como Baixa

        $ids = fn (string $q) => collect($this->actingAs($adm)->get('/oee/ordens-de-servico/solicitacoes?status=&'.$q)->assertOk()->viewData('solicitacoes')->items())
            ->pluck('id')->map(fn ($i) => (int) $i)->sort()->values()->all();
        $this->assertSame([$a1->id, $a2->id], $ids('prioridade=alta'));
        $this->assertSame([$b1->id, $b2->id], $ids('prioridade=baixa'));
        $this->assertSame([$a1->id, $a2->id, $b1->id], $ids('de=2026-12-01&ate=2026-12-05'));
        $this->assertSame([$a2->id, $b2->id], $ids('area='.$eletrica->id));
        $this->assertSame([$b1->id, $b2->id], $ids('solicitante='.$beto->id));
        // Juntos, e os contadores dos chips acompanham os filtros.
        $resposta = $this->get('/oee/ordens-de-servico/solicitacoes?status=pendente&prioridade=baixa&de=2026-12-01');
        $this->assertSame([$b1->id], collect($resposta->viewData('solicitacoes')->items())->pluck('id')->map(fn ($i) => (int) $i)->all());
        $this->assertSame(['pendente' => 1], $resposta->viewData('totais')->map(fn ($n) => (int) $n)->filter()->all());
        // Os filtros ficam nos links dos chips e das abas.
        $resposta->assertSee('prioridade=baixa', false)->assertSee('de=2026-12-01', false)->assertSee('name="solicitante"', false);
    }

    public function test_lista_de_ss_chip_concluida_os_filtro_de_centro_de_custo_e_numero_da_os(): void
    {
        $adm = $this->usuario(['admin_producao', 'solicitante_manutencao'], 'adm-chip@empresa.com');
        $nova = fn (string $cc) => SolicitacaoServico::create(['unidade' => 'manutencao', 'solicitante_id' => $adm->id, 'titulo' => "SS {$cc}",
            'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id, 'prioridade' => 'baixa', 'descricao' => 'x',
            'status' => 'pendente', 'centro_custo' => $cc]);
        $fluxo = app(FluxoOrdemServico::class);
        $emAndamento = $fluxo->aprovar($nova('1001'), $adm);
        $terminada = $fluxo->aprovar($nova('2002'), $adm);
        $terminada->forceFill(['status' => 'encerrada'])->saveQuietly();
        $pendente = $nova('1001');

        $r = $this->actingAs($adm)->get('/oee/ordens-de-servico/solicitacoes?status=');
        $totais = $r->viewData('totais')->map(fn ($n) => (int) $n);
        $this->assertSame([1, 1, 1], [$totais['pendente'], $totais['aprovada'], $totais['concluida_os']]);
        $r->assertSee('Concluída (OS)')->assertSee($emAndamento->numeroFormatado())->assertSee(route('os.ordens.show', $terminada), false)
            ->assertSee('1001 — INJECAO');
        $ids = fn (string $q) => collect($this->get('/oee/ordens-de-servico/solicitacoes?'.$q)->viewData('solicitacoes')->items())
            ->pluck('id')->map(fn ($i) => (int) $i)->sort()->values()->all();
        $this->assertSame([(int) $terminada->solicitacao_id], $ids('status=concluida_os'));
        $this->assertSame([(int) $emAndamento->solicitacao_id], $ids('status=aprovada'));
        $this->assertSame([(int) $emAndamento->solicitacao_id, (int) $pendente->id], $ids('status=&cc=1001'));
        // OS: chip "SS → OS" no topo; aba "Todas" com várias unidades = fundo por unidade e legenda.
        $this->get("/oee/ordens-de-servico/ordens/{$terminada->id}")->assertOk()->assertSee('class="chip-ss-os"', false);
        $tudo = $this->actingAs($this->usuario(['admin_producao', 'admin_tecnologia'], 'adm-duas@empresa.com'));
        $tudo->get('/oee/ordens-de-servico/solicitacoes?unidade=todas&status=')->assertOk()
            ->assertSee('linha-unidade-manutencao', false)->assertSee('Cores das linhas');
        $tudo->get('/oee/ordens-de-servico/ordens?unidade=todas&status=')->assertOk()->assertSee('linha-unidade-manutencao', false);
    }

    public function test_preventiva_antiga_so_com_responsavel_id_continua_gerando_com_ele(): void
    {
        $antigo = Mantenedor::create(['nome' => 'Responsável antigo']);
        $plano = PlanoPreventiva::create(['unidade' => 'manutencao', 'codigo' => 'PREV-OLD', 'descricao' => 'Antiga', 'maquina_id' => $this->injetora->id,
            'area_executante_id' => $this->mecanica->id, 'responsavel_id' => $antigo->id, 'periodicidade' => 'meses', 'meses' => '100000000000', 'proxima_em' => '2026-11-10']);
        $this->assertSame([$antigo->id], $plano->idsResponsaveis());
        $os = app(GeradorPreventivas::class)->gerar(CarbonImmutable::parse('2026-11-05', config('oee.fuso_exibicao')))[0];
        $this->assertSame([$antigo->id], $os->mantenedores()->pluck('os_mantenedores.id')->map(fn ($i) => (int) $i)->all());
        $this->assertSame('1001', $os->centro_custo);
    }

    public function test_preventiva_gera_os_com_checklist_uma_vez_por_data(): void
    {
        $admin = $this->usuario(['admin_producao'], 'adm@empresa.com');
        $usuarioResponsavel = $this->usuario(['mantenedor_producao'], 'lubrificador@empresa.com');
        $responsavel = Mantenedor::create(['nome' => 'Lubrificador', 'usuario_id' => $usuarioResponsavel->id]);
        $campos = [
            'unidade' => 'manutencao', 'codigo' => 'prev-inj', 'descricao' => 'Lubrificação da injetora', 'maquina_id' => $this->injetora->id,
            'area_executante_id' => $this->mecanica->id, 'prioridade' => 'baixa', 'periodicidade' => 'meses', 'meses' => range(1, 12),
            'dia_mes' => 10, 'antecedencia_dias' => 7, 'ativo' => '1',
            'itens' => [['descricao' => 'Verificar nível de óleo'], ['descricao' => 'Lubrificar guias'], ['descricao' => '']],
        ];
        // Responsável é obrigatório na abertura da preventiva.
        $this->actingAs($admin)->post('/oee/ordens-de-servico/preventivas', $campos)->assertSessionHasErrors('responsaveis');
        // A tela recebe o erro por campo (o componentes.js mostra o aviso embaixo do "Responsável").
        $this->post('/oee/ordens-de-servico/preventivas', $campos + ['responsaveis' => [$responsavel->id]])->assertRedirect('/oee/ordens-de-servico/preventivas');
        $plano = PlanoPreventiva::where('codigo', 'PREV-INJ')->firstOrFail();
        $this->assertSame(2, $plano->itens()->count());
        $this->assertSame($responsavel->id, (int) $plano->responsavel_id);

        $plano->forceFill(['proxima_em' => '2026-11-10'])->save();
        $gerador = app(GeradorPreventivas::class);
        $criadas = $gerador->gerar(CarbonImmutable::parse('2026-11-05', config('oee.fuso_exibicao')));
        $this->assertCount(1, $criadas);
        $this->assertSame(2, $criadas[0]->checklist()->count());
        // Checklist sem o limite antigo de 5 campos: tela com lista dinâmica e a OS leva TODOS os itens.
        $this->get('/oee/ordens-de-servico/preventivas/nova')->assertOk()->assertSee('+ Adicionar item')->assertSee('data-checklist-remover', false);
        $this->get("/oee/ordens-de-servico/preventivas/{$plano->id}/editar")->assertOk()->assertSee('Lubrificar guias')
            ->assertSee('name="itens[0][id]"', false)->assertDontSee('name="itens[2][descricao]"', false);
        $muitos = array_map(fn ($n) => ['descricao' => "Item $n"], range(1, 12));
        $this->post('/oee/ordens-de-servico/preventivas', array_merge($campos, ['codigo' => 'prev-12', 'descricao' => 'Checklist longo', 'responsaveis' => [$responsavel->id],
            'itens' => [...$muitos, ['descricao' => '   ']]]))->assertSessionHasNoErrors();
        $plano12 = PlanoPreventiva::where('codigo', 'PREV-12')->firstOrFail();
        $this->assertSame(12, $plano12->itens()->count());
        $this->post('/oee/ordens-de-servico/preventivas', array_merge($campos, ['codigo' => 'prev-51', 'descricao' => 'Checklist longo', 'responsaveis' => [$responsavel->id],
            'itens' => array_map(fn ($n) => ['descricao' => "Item $n"], range(1, 51))]))->assertSessionHasErrors('itens');
        $plano12->forceFill(['proxima_em' => '2026-11-10'])->save();
        $os12 = collect($gerador->gerar(CarbonImmutable::parse('2026-11-05', config('oee.fuso_exibicao'))))
            ->first(fn ($o) => (int) $o->plano_preventiva_id === (int) $plano12->id);
        $this->assertSame(12, $os12->checklist()->count());
        $this->assertSame('Item 12', $os12->checklist()->orderByDesc('ordem')->value('descricao'));
        // Editar: o X de um item gravado manda o id com a descrição vazia = desativa (o histórico fica).
        $primeiro = $plano12->itens()->orderBy('ordem')->first();
        $this->put("/oee/ordens-de-servico/preventivas/{$plano12->id}", array_merge($campos, ['codigo' => 'prev-12', 'descricao' => 'Checklist longo', 'responsaveis' => [$responsavel->id],
            'itens' => [['id' => $primeiro->id, 'descricao' => '']]]))->assertSessionHasNoErrors();
        $this->assertFalse((bool) $primeiro->fresh()->ativo);
        $plano12->update(['ativo' => false]);
        // Solicitante = usuário do responsável do plano (é quem avalia a OS ao concluir).
        $this->assertSame($usuarioResponsavel->id, (int) $criadas[0]->fresh()->solicitante_id);
        // OS antiga (gerada antes da regra) sem solicitante: o comando só lista sem --confirmar e preenche com ele.
        $criadas[0]->forceFill(['solicitante_id' => null])->save();
        $this->artisan('os:preencher-solicitante-preventivas')->assertSuccessful();
        $this->assertNull($criadas[0]->fresh()->solicitante_id);
        $this->artisan('os:preencher-solicitante-preventivas --confirmar')->expectsOutputToContain('1 OS preventiva(s)')->assertSuccessful();
        $this->assertSame($usuarioResponsavel->id, (int) $criadas[0]->fresh()->solicitante_id);
        $this->assertSame(1, $criadas[0]->historico()->where('acao', 'solicitante_preenchido')->count());
        $this->artisan('os:preencher-solicitante-preventivas --confirmar')->expectsOutputToContain('0 OS preventiva(s)');
        $this->assertSame('2026-12-10', $plano->fresh()->proxima_em->format('Y-m-d'));
        // Rodar de novo no mesmo dia não duplica.
        $this->assertCount(0, $gerador->gerar(CarbonImmutable::parse('2026-11-05', config('oee.fuso_exibicao'))));
        // Agendador rodando ao mesmo tempo que o botão: a segunda geração espera a trava e não duplica.
        $trava = Cache::lock('os-gerar-preventivas', 600);
        $this->assertTrue($trava->get());
        $this->assertFalse(Cache::lock('os-gerar-preventivas', 600)->get()); // ocupada
        $trava->release();
        $this->post('/oee/ordens-de-servico/preventivas/gerar')->assertRedirect();
        $this->assertSame(1, OrdemServico::where('plano_preventiva_id', $plano->id)->whereDate('prevista_para', '2026-11-10')->count());

        $this->get('/oee/ordens-de-servico/preventivas')->assertOk()->assertSee('PREV-INJ')->assertSee('Excluir');

        // Excluir: some da lista, não gera mais OS nem se edita; nada é apagado e a OS já gerada continua.
        // (o "Gerar OS agora" acima usa a data de HOJE: quantas OS já existem depende do dia em que o teste roda)
        $osAntes = OrdemServico::where('plano_preventiva_id', $plano->id)->count();
        $this->delete("/oee/ordens-de-servico/preventivas/{$plano->id}")->assertRedirect('/oee/ordens-de-servico/preventivas');
        $plano->refresh();
        $this->assertTrue($plano->excluida());
        $this->assertFalse($plano->ativo);
        $this->assertSame($admin->id, (int) $plano->excluido_por_id);
        $this->get('/oee/ordens-de-servico/preventivas')->assertOk()->assertSee('Preventiva PREV-INJ excluída');
        // Some da tabela PAMP; as OS já geradas por ela continuam na lista "OS de preventiva".
        $this->assertNotContains('PREV-INJ', $this->get('/oee/ordens-de-servico/preventivas')->viewData('planos')->pluck('codigo')->all());
        $this->get("/oee/ordens-de-servico/preventivas/{$plano->id}/editar")->assertNotFound();
        $this->delete("/oee/ordens-de-servico/preventivas/{$plano->id}")->assertNotFound();
        $plano->forceFill(['ativo' => true])->save(); // mesmo reativada por engano, a excluída não gera
        $this->assertCount(0, $gerador->gerar(CarbonImmutable::parse('2026-12-05', config('oee.fuso_exibicao'))));
        $this->assertCount(0, $gerador->gerar());
        $this->assertSame($osAntes, OrdemServico::where('plano_preventiva_id', $plano->id)->count()); // as já geradas ficam
    }

    public function test_telas_de_relatorio_e_cadastros(): void
    {
        $admin = $this->usuario(['admin_producao', 'solicitante_manutencao'], 'adm@empresa.com');
        $this->actingAs($admin);
        foreach (['/oee/ordens-de-servico/ordens', '/oee/ordens-de-servico/materiais', '/oee/ordens-de-servico/relatorios/horas', '/oee/ordens-de-servico/relatorios/setores',
            '/oee/ordens-de-servico/cadastros/areas', '/oee/ordens-de-servico/cadastros/mantenedores', '/oee/ordens-de-servico/cadastros/mantenedores/novo',
            '/oee/ordens-de-servico/cadastros/sugestoes', '/oee/ordens-de-servico/cadastros/equipamentos', '/oee/ordens-de-servico/cadastros/equipamentos/novo', '/oee/ordens-de-servico/solicitacoes/nova', '/oee/ordens-de-servico/preventivas/nova'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/oee/ordens-de-servico/relatorios/horas?formato=csv')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        // Exportar PDF (17/12/2026): página para imprimir com o cabeçalho, a data de geração, os filtros e os cards.
        $this->get('/oee/ordens-de-servico/relatorios/horas')->assertSee('Exportar PDF');
        $this->get('/oee/ordens-de-servico/relatorios/horas?formato=pdf&tipo=corretiva')->assertOk()
            ->assertSee('Apontamentos de horas da manutenção')->assertSee('Gerado em')->assertSee('Tipo: Corretiva')->assertSee('Hora extra')->assertSee('rel-pdf-tabela', false);
        // Nova SS (17/12/2026): o Tipo acompanha o "O chamado é para" (Serviço geral → Serviço geral; máquina/TI → Corretiva).
        $this->get('/oee/ordens-de-servico/solicitacoes/nova')->assertOk()
            ->assertSee('data-tipo-automatico=\'{"geral":"servico_geral","maquina":"corretiva","item_ti":"corretiva"}\'', false);
        // Mantenedor vem do cadastro de usuários (nome, foto, e-mail) e atende várias áreas.
        $maria = $this->usuario(['mantenedor_producao'], 'maria@empresa.com');
        $this->actingAs($admin)->post('/oee/ordens-de-servico/cadastros/mantenedores', ['unidade' => 'manutencao', 'jornada_inicio' => '06:00',
            'jornada_fim' => '14:00', 'intervalo_min' => 60, 'dias' => [1, 2, 3, 4, 5], 'ativo' => '1'])->assertSessionHasErrors(['usuario_id', 'areas']);
        $this->post('/oee/ordens-de-servico/cadastros/mantenedores', ['unidade' => 'manutencao', 'usuario_id' => $maria->id, 'jornada_inicio' => '06:00',
            'jornada_fim' => '14:00', 'intervalo_min' => 60, 'dias' => [1, 2, 3, 4, 5], 'areas' => [$this->mecanica->id, $this->ti->id], 'ativo' => '1', 'calendario_id' => $this->jornada()['calendario_id']])->assertRedirect();
        $m = Mantenedor::where('usuario_id', $maria->id)->firstOrFail();
        $this->assertSame('Maria', $m->nome);
        $this->assertSame('12345', $m->dias_semana);
        $this->assertSame(2, $m->areas()->count());
        $this->assertSame($this->mecanica->id, $m->area_executante_id);
        $this->get('/oee/ordens-de-servico/cadastros/mantenedores')->assertOk()->assertSee('maria@empresa.com')->assertSee('Suporte de TI');

        // Operador sem o perfil Solicitante não vê o menu de SS; com ele, vê e abre, mas não relatórios nem cadastros.
        $this->actingAs($this->usuario(['operador'], 'op@empresa.com'));
        $this->get('/oee/integra')->assertDontSee('Solicitações (SS)');
        $this->get('/oee/ordens-de-servico/solicitacoes/nova')->assertForbidden();
        $this->actingAs($this->usuario(['operador', 'solicitante_manutencao'], 'op2@empresa.com'));
        $this->get('/oee/integra')->assertSee('Solicitações (SS)');
        $this->get('/oee/ordens-de-servico/solicitacoes/nova')->assertOk()->assertSee('Título resumido');
        $this->get('/oee/ordens-de-servico/relatorios/horas')->assertForbidden();
        $this->get('/oee/ordens-de-servico/cadastros/areas')->assertForbidden();
    }

    public function test_lista_de_os_so_das_unidades_do_login_com_filtro_de_unidade_e_data(): void
    {
        $base = ['tipo' => 'corretiva', 'prioridade' => 'media', 'status' => 'aberta'];
        $manut = OrdemServico::create($base + ['unidade' => 'manutencao', 'area_executante_id' => $this->mecanica->id, 'descricao' => 'OS da manutencao', 'titulo' => 'Prensa travada']);
        $ti = OrdemServico::create($base + ['unidade' => 'tecnologia', 'area_executante_id' => $this->ti->id, 'descricao' => 'OS de TI', 'titulo' => 'Servidor lento']);
        $ti->forceFill(['criado_em' => now()->subDays(10)])->saveQuietly();

        // Só Tecnologia (até administradora): não vê a OS da Manutenção, nem pela URL, e não tem o filtro de unidade.
        $rafa = $this->usuario(['solicitante_tecnologia', 'mantenedor_tecnologia', 'admin_tecnologia'], 'rafaela@empresa.com');
        $this->actingAs($rafa)->get('/oee/ordens-de-servico/ordens')->assertOk()->assertSee('Servidor lento')->assertDontSee('Prensa travada')
            ->assertDontSee('aria-label="Unidade"', false);
        $this->get("/oee/ordens-de-servico/ordens/{$manut->id}")->assertNotFound();
        $this->get('/oee/ordens-de-servico/solicitacoes/nova')->assertOk()->assertDontSee($this->mecanica->nome);

        // Duas unidades: filtra por unidade e pela data de emissão.
        $adm = $this->usuario(['admin_producao', 'admin_tecnologia'], 'adm@empresa.com');
        $this->actingAs($adm)->get('/oee/ordens-de-servico/ordens')->assertSee('Servidor lento')->assertSee('Prensa travada')->assertSee('aria-label="Unidade"', false);
        $this->get('/oee/ordens-de-servico/ordens?unidade=manutencao')->assertSee('Prensa travada')->assertDontSee('Servidor lento');
        $this->get('/oee/ordens-de-servico/ordens?unidade=ferramentaria')->assertSee('Prensa travada')->assertSee('Servidor lento'); // fora do login = ignorado
        $hoje = now(config('oee.fuso_exibicao'))->format('Y-m-d');
        $this->get('/oee/ordens-de-servico/ordens?de='.$hoje)->assertSee('Prensa travada')->assertDontSee('Servidor lento');
        $this->get('/oee/ordens-de-servico/ordens?ate='.now(config('oee.fuso_exibicao'))->subDays(5)->format('Y-m-d'))->assertSee('Servidor lento')->assertDontSee('Prensa travada');
    }

    public function test_prioridades_so_alta_e_baixa_e_antigas_ainda_aparecem(): void
    {
        $sol = $this->usuario(['solicitante_manutencao'], 'sol@empresa.com');
        $this->actingAs($sol)->get('/oee/ordens-de-servico/solicitacoes/nova')->assertOk()
            ->assertSee('<option value="alta"', false)->assertSee('<option value="baixa"', false)
            ->assertDontSee('<option value="media"', false)->assertDontSee('<option value="urgente"', false);
        $this->post('/oee/ordens-de-servico/solicitacoes', ['unidade' => 'manutencao', 'titulo' => 'x', 'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id,
            'prioridade' => 'urgente', 'descricao' => 'x', 'centro_custo' => '1001'])->assertSessionHasErrors('prioridade');

        // Gravada antes com a prioridade antiga: continua aparecendo.
        $antiga = OrdemServico::create(['unidade' => 'manutencao', 'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id,
            'prioridade' => 'urgente', 'descricao' => 'Antiga', 'solicitante_id' => $sol->id, 'status' => 'aberta']);
        $this->assertSame('Urgente (antiga)', $antiga->rotuloPrioridade());
        $this->assertSame('alta', SolicitacaoServico::prioridadeAtual('urgente'));
        $this->assertSame('baixa', SolicitacaoServico::prioridadeAtual('media'));
    }

    public function test_horas_por_setor_separadas_por_unidade(): void
    {
        $base = ['tipo' => 'corretiva', 'prioridade' => 'media', 'status' => 'aberta'];
        $manut = OrdemServico::create($base + ['unidade' => 'manutencao', 'area_executante_id' => $this->mecanica->id, 'descricao' => 'x', 'titulo' => 'Prensa', 'centro_custo' => '110101']);
        $ti = OrdemServico::create($base + ['unidade' => 'tecnologia', 'area_executante_id' => $this->ti->id, 'descricao' => 'y', 'titulo' => 'Servidor', 'centro_custo' => '220202']);
        $inicio = now()->startOfMonth()->addDays(2)->setTime(12, 0);
        $mant = ['manutencao' => Mantenedor::create(['nome' => 'Joao', 'unidade' => 'manutencao']),
            'tecnologia' => Mantenedor::create(['nome' => 'Rafa', 'unidade' => 'tecnologia'])];
        foreach ([[$manut, 90], [$ti, 45]] as [$os, $min]) {
            ApontamentoHoras::create(['ordem_servico_id' => $os->id, 'mantenedor_id' => $mant[$os->unidade]->id, 'inicio' => $inicio, 'fim' => $inicio->copy()->addMinutes($min),
                'minutos_normais' => $min, 'minutos_extras' => 0]);
        }

        $adm = $this->usuario(['admin_producao', 'admin_tecnologia'], 'adm@empresa.com');
        $this->actingAs($adm)->get('/oee/ordens-de-servico/relatorios/setores?mes='.now()->format('Y-m'))->assertOk()
            ->assertSee('Resumo por unidade')->assertSee('id="unidade-manutencao"', false)->assertSee('id="unidade-tecnologia"', false)
            ->assertSeeInOrder(['Subtotal Manutenção', '1:30', 'Subtotal Tecnologia', '0:45']);
        // Filtro de unidade (14/12/2026): tela e planilha só com a escolhida.
        $this->get('/oee/ordens-de-servico/relatorios/setores?unidade=tecnologia&mes='.now()->format('Y-m'))->assertOk()
            ->assertSee('id="unidade-tecnologia"', false)->assertDontSee('id="unidade-manutencao"', false)->assertSee('name="unidade"', false);
        $this->get('/oee/ordens-de-servico/relatorios/setores/planilha?unidade=tecnologia&mes='.now()->format('Y-m'))->assertOk();
        // Só Tecnologia: não vê a seção da Manutenção.
        $this->actingAs($this->usuario(['admin_tecnologia'], 'rafa@empresa.com'))->get('/oee/ordens-de-servico/relatorios/setores?mes='.now()->format('Y-m'))
            ->assertOk()->assertSee('id="unidade-tecnologia"', false)->assertDontSee('id="unidade-manutencao"', false);

        // Impressão: justificativa em linha própria abaixo do setor ("—" sem texto) e cabeçalho só do papel.
        JustificativaSetor::create(['unidade' => 'manutencao', 'centro_custo' => '110101',
            'competencia' => now()->format('Y-m-01'), 'texto' => 'Parada longa da prensa']);
        $this->actingAs($adm)->get('/oee/ordens-de-servico/relatorios/setores?mes='.now()->format('Y-m'))
            ->assertSee('Exportar planilha')->assertSee('class="impressao-cabecalho so-impressao"', false)
            ->assertSee('<strong>Justificativa:</strong> Parada longa da prensa', false)->assertSee('<strong>Justificativa:</strong> —', false);

        // Planilha: aba de resumo, uma por unidade e "Apontado x disponível"; números iguais aos da tela.
        $resposta = $this->get('/oee/ordens-de-servico/relatorios/setores/planilha?mes='.now()->format('Y-m'));
        $resposta->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $arquivo = $resposta->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($arquivo) === true);
        $livro = $zip->getFromName('xl/workbook.xml');
        foreach (['Resumo por unidade', 'Manutenção', 'Tecnologia', 'Apontado x disponível'] as $aba) {
            $this->assertStringContainsString('name="'.$aba.'"', $livro);
        }
        $manutencao = $zip->getFromName('xl/worksheets/sheet2.xml');
        $this->assertStringContainsString('110101', $manutencao);
        $this->assertStringContainsString('Parada longa da prensa', $manutencao);
        $this->assertStringContainsString('<v>'.rtrim(rtrim(sprintf('%.10F', 90 / 1440), '0'), '.').'</v>', $manutencao); // 1:30 = 90 min
        $this->assertStringContainsString('Código do setor', $manutencao);
        $this->assertStringContainsString('Total apontado', $zip->getFromName('xl/worksheets/sheet4.xml'));
        $zip->close();
        // Quem só vê Tecnologia não recebe a aba da Manutenção.
        $soTi = $this->actingAs($this->usuario(['admin_tecnologia'], 'rafa2@empresa.com'))->get('/oee/ordens-de-servico/relatorios/setores/planilha?mes='.now()->format('Y-m'));
        $zip->open($soTi->baseResponse->getFile()->getPathname());
        $this->assertStringNotContainsString('name="Manutenção"', $zip->getFromName('xl/workbook.xml'));
        $zip->close();
    }

    public function test_apenas_solicitante_ve_os_seus_e_os_do_seu_centro_de_custo_na_sua_unidade(): void
    {
        $ana = $this->usuario(['solicitante_manutencao'], 'ana-sol@empresa.com', '1001 - Injeção');
        $bia = $this->usuario(['solicitante_manutencao'], 'bia-sol@empresa.com'); // sem centro de custo
        $outro = $this->usuario(['solicitante_manutencao', 'solicitante_tecnologia'], 'outro-sol@empresa.com');
        $ss = fn (Usuario $quem, string $un, string $cc, string $titulo) => SolicitacaoServico::create(['unidade' => $un, 'solicitante_id' => $quem->id,
            'titulo' => $titulo, 'tipo' => 'corretiva', 'area_executante_id' => $un === 'tecnologia' ? $this->ti->id : $this->mecanica->id,
            'prioridade' => 'baixa', 'descricao' => 'x', 'status' => 'pendente', 'centro_custo' => $cc]);
        $daAna = $ss($ana, 'manutencao', '2002', 'Chamado da Ana');
        $doCc = $ss($outro, 'manutencao', '1001', 'Chamado do CC 1001');
        $outroCc = $ss($outro, 'manutencao', '2002', 'Chamado de outro CC');
        $outraUnidade = $ss($outro, 'tecnologia', '1001', 'Chamado do CC na Tecnologia');
        $daBia = $ss($bia, 'manutencao', '1001', 'Chamado da Bia');

        $ids = fn (Usuario $u) => AcessoOs::filtrar(SolicitacaoServico::query(), $u)->orderBy('id')->pluck('id')->all();
        // Com centro de custo: os seus + os do centro de custo dele, só na unidade em que é solicitante.
        $this->assertSame([$daAna->id, $doCc->id, $daBia->id], $ids($ana));
        // Sem centro de custo: só os seus.
        $this->assertSame([$daBia->id], $ids($bia));

        $this->actingAs($ana)->get('/oee/ordens-de-servico/solicitacoes')->assertOk()->assertSee('Chamado do CC 1001')
            ->assertDontSee('Chamado de outro CC')->assertDontSee('Chamado do CC na Tecnologia');
        $this->get("/oee/ordens-de-servico/solicitacoes/{$outroCc->id}")->assertNotFound();
        $this->get("/oee/ordens-de-servico/solicitacoes/{$outraUnidade->id}")->assertNotFound();
        $this->actingAs($bia)->get("/oee/ordens-de-servico/solicitacoes/{$doCc->id}")->assertNotFound();
    }

    public function test_relatorio_de_horas_filtra_unidade_e_area_executante_e_mostra_a_area(): void
    {
        $base = ['tipo' => 'corretiva', 'prioridade' => 'alta', 'status' => 'aberta', 'descricao' => 'x'];
        $manut = OrdemServico::create($base + ['unidade' => 'manutencao', 'area_executante_id' => $this->mecanica->id, 'centro_custo' => '110101']);
        $ti = OrdemServico::create($base + ['unidade' => 'tecnologia', 'area_executante_id' => $this->ti->id, 'centro_custo' => '220202']);
        $inicio = now(config('oee.fuso_exibicao'))->startOfDay()->setTime(8, 0)->utc(); // hoje no fuso local (o padrão do relatório)
        $mant = ['manutencao' => Mantenedor::create(['nome' => 'Joao Mecanico', 'unidade' => 'manutencao', 'area_executante_id' => $this->mecanica->id]),
            'tecnologia' => Mantenedor::create(['nome' => 'Rafa Suporte', 'unidade' => 'tecnologia', 'area_executante_id' => $this->ti->id])];
        foreach ([$manut, $ti] as $os) {
            ApontamentoHoras::create(['ordem_servico_id' => $os->id, 'mantenedor_id' => $mant[$os->unidade]->id, 'inicio' => $inicio, 'fim' => $inicio->copy()->addHour(),
                'minutos_normais' => 60, 'minutos_extras' => 0]);
        }
        $url = '/oee/ordens-de-servico/relatorios/horas';
        $this->actingAs($this->usuario(['admin_producao', 'admin_tecnologia'], 'adm-h@empresa.com'));
        $this->get($url)->assertOk()->assertSee('Área executante')->assertSee('name="unidade"', false)
            ->assertSee($manut->numeroFormatado())->assertSee($ti->numeroFormatado())->assertSee('Mecânica')->assertSee('Suporte de TI');
        $this->get($url.'?unidade=tecnologia')->assertOk()->assertSee($ti->numeroFormatado())->assertDontSee($manut->numeroFormatado());
        $this->get($url.'?area='.$this->mecanica->id)->assertOk()->assertSee($manut->numeroFormatado())->assertDontSee($ti->numeroFormatado());
        // O box apontado × disponível também segue os filtros.
        $nomes = fn ($r) => collect($r->viewData('aproveitamento'))->map(fn ($l) => $l['mantenedor']->nome)->all();
        $this->assertSame(['Joao Mecanico'], $nomes($this->get($url.'?area='.$this->mecanica->id)));
        $this->assertSame(['Rafa Suporte'], $nomes($this->get($url.'?unidade=tecnologia')));
        $this->assertSame([], $nomes($this->get($url.'?centro_custo=999999')));
        $csv = $this->get($url.'?formato=csv&area='.$this->ti->id)->assertOk()->streamedContent();
        $this->assertStringContainsString('Suporte de TI', $csv);
        $this->assertStringNotContainsString('Mecânica', $csv);
        // Unidade fora do login é ignorada (e só a Tecnologia aparece).
        $this->actingAs($this->usuario(['admin_tecnologia'], 'rafa-h@empresa.com'));
        $this->get($url.'?unidade=manutencao')->assertOk()->assertSee($ti->numeroFormatado())->assertDontSee($manut->numeroFormatado());
    }

    public function test_painel_tempos_de_atendimento_e_reparo_por_periodo_e_aba_ferramentaria(): void
    {
        $adm = $this->usuario(['admin_producao', 'admin_ferramentaria'], 'adm-pf@empresa.com');
        $m = Mantenedor::create(['nome' => 'Mecânico']);
        $hoje = now(config('oee.fuso_exibicao'))->startOfDay()->setTime(8, 0)->utc();
        $ss = SolicitacaoServico::create(['unidade' => 'manutencao', 'solicitante_id' => $adm->id, 'titulo' => 't', 'tipo' => 'corretiva',
            'area_executante_id' => $this->mecanica->id, 'prioridade' => 'alta', 'descricao' => 'x', 'status' => 'aprovada']);
        $ss->forceFill(['criado_em' => $hoje])->saveQuietly();
        $os = OrdemServico::create(['unidade' => 'manutencao', 'solicitacao_id' => $ss->id, 'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id,
            'prioridade' => 'alta', 'descricao' => 'x', 'solicitante_id' => $adm->id, 'status' => 'concluida', 'concluida_em' => $hoje->copy()->addHours(3)]);
        // Abertura 08:00 → 1º apontamento 08:30 (atendimento 30 min) → conclusão 11:00 (reparo 2 h 30 min).
        ApontamentoHoras::create(['ordem_servico_id' => $os->id, 'mantenedor_id' => $m->id,
            'inicio' => $hoje->copy()->addMinutes(30), 'fim' => $hoje->copy()->addHours(2), 'minutos_normais' => 90, 'minutos_extras' => 0]);
        ApontamentoHoras::create(['ordem_servico_id' => $os->id, 'mantenedor_id' => $m->id,
            'inicio' => $hoje->copy()->addHours(2), 'fim' => $hoje->copy()->addHours(3), 'minutos_normais' => 60, 'minutos_extras' => 0]);

        // SQL Server exige GROUP BY em consulta com agregação e coluna solta (o SQLite aceita sem): confere no texto.
        $semGrupo = [];
        DB::listen(function ($c) use (&$semGrupo) {
            if (preg_match('/\b(min|max|sum|count)\(/i', $c->sql) && preg_match('/^select\s+"?\w+"?\s*,/i', $c->sql) && ! preg_match('/group by/i', $c->sql)) {
                $semGrupo[] = $c->sql;
            }
        });
        $dados = app(PainelManutencao::class)->dados($adm, 'manutencao');
        $this->assertSame([], $semGrupo);
        $this->assertEquals(30, $dados['tempoMedioMin']);
        $this->assertEquals(150, $dados['tempoReparoMin']);
        $this->assertSame(now(config('oee.fuso_exibicao'))->startOfMonth()->format('Y-m-d'), $dados['periodoDe']->format('Y-m-d')); // padrão: mês atual

        $this->actingAs($adm)->get('/oee/ordens-de-servico/painel?unidade=manutencao')->assertOk()
            ->assertSee('Tempo médio de reparo')->assertSee('2 h 30 min')->assertSee('Ferramentaria')->assertSee('name="de"', false);
        // Período sem a OS: sem tempos.
        $this->get('/oee/ordens-de-servico/painel?unidade=manutencao&de=2020-01-01&ate=2020-01-31')->assertOk()->assertDontSee('2 h 30 min');
        $this->get('/oee/ordens-de-servico/painel?unidade=ferramentaria')->assertOk()->assertSee('Painel — Ferramentaria');
    }

    public function test_painel_por_solicitante_e_area_conta_todas_as_os_do_periodo(): void
    {
        $adm = $this->usuario(['admin_producao'], 'adm-sol@empresa.com');
        $base = ['unidade' => 'manutencao', 'tipo' => 'corretiva', 'prioridade' => 'alta', 'descricao' => 'x', 'solicitante_id' => $adm->id, 'area_executante_id' => $this->mecanica->id];
        foreach (['aberta', 'encerrada', 'cancelada'] as $st) {
            OrdemServico::create($base + ['status' => $st]);
        }
        $antiga = OrdemServico::create($base + ['status' => 'concluida']);
        $antiga->forceFill(['criado_em' => now()->subYears(2)])->saveQuietly();

        $dados = app(PainelManutencao::class)->dados($adm, 'manutencao');
        $linha = $dados['porSolicitante']->first();
        $this->assertSame(3, $linha['total']); // a de 2 anos atrás fica fora do período
        $this->assertSame([1, 1, 1], [$linha['porStatus']['aberta'], $linha['porStatus']['concluida'], $linha['porStatus']['cancelada']]);
        $this->assertSame(3, $dados['porArea']['Mecânica']);
        $this->actingAs($adm)->get('/oee/ordens-de-servico/painel?unidade=manutencao')->assertOk()->assertSee('OS por solicitante')->assertSee('concluída');
    }

    public function test_metas_da_area_tempos_por_area_e_mes_e_area_obrigatoria_na_conclusao(): void
    {
        $adm = $this->usuario(['admin_producao'], 'adm-metas@empresa.com');
        $this->actingAs($adm)->put("/oee/ordens-de-servico/cadastros/areas/{$this->mecanica->id}", ['unidade' => 'manutencao', 'codigo' => 'MEC', 'nome' => 'Mecânica',
            'ativo' => 1, 'meta_atendimento' => '0:20', 'meta_reparo' => '17:01'])->assertSessionHasNoErrors();
        $this->assertSame([20, 1021], [$this->mecanica->fresh()->meta_atendimento_min, $this->mecanica->fresh()->meta_reparo_min]);
        $this->put("/oee/ordens-de-servico/cadastros/areas/{$this->mecanica->id}", ['unidade' => 'manutencao', 'codigo' => 'MEC', 'nome' => 'Mecânica',
            'ativo' => 1, 'meta_atendimento' => '1h30'])->assertSessionHasErrors('meta_atendimento');
        $this->get('/oee/ordens-de-servico/cadastros/areas')->assertSee('<td data-rotulo="Meta reparo">17:01</td>', false);

        // OS concluída: atendimento 30 min (acima da meta de 20) e reparo 2 h 30 (dentro).
        $m = Mantenedor::create(['nome' => 'Mecânico']);
        $mesPassado = now(config('oee.fuso_exibicao'))->subMonthNoOverflow()->startOfMonth()->setTime(8, 0)->utc();
        $os = OrdemServico::create(['unidade' => 'manutencao', 'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id,
            'prioridade' => 'alta', 'descricao' => 'x', 'solicitante_id' => $adm->id, 'status' => 'encerrada', 'concluida_em' => $mesPassado->copy()->addHours(3)]);
        $os->forceFill(['criado_em' => $mesPassado])->saveQuietly();
        ApontamentoHoras::create(['ordem_servico_id' => $os->id, 'mantenedor_id' => $m->id,
            'inicio' => $mesPassado->copy()->addMinutes(30), 'fim' => $mesPassado->copy()->addHours(3), 'minutos_normais' => 150, 'minutos_extras' => 0]);
        $de = now(config('oee.fuso_exibicao'))->subMonthNoOverflow()->startOfMonth()->format('Y-m-d');
        $pagina = $this->get("/oee/ordens-de-servico/painel?unidade=manutencao&de={$de}")->assertOk()
            ->assertSee('Tempos de atendimento e reparo')->assertSee('Por área executante acionada')->assertSee('acima da meta')
            ->assertSee('Tempos mês a mês × meta')->assertSee('class="grafico-tempos"', false)->getContent();
        $this->assertStringContainsString('Mecânica', substr($pagina, strpos($pagina, 'Por área executante acionada')));
        $this->assertStringContainsString('data-expandir-linhas="tempos-area-0"', $pagina);
        $this->assertStringContainsString('Mecânico', $pagina);

        // Clicar na área lista os mantenedores: um 2º entra 1 h depois (atendimento dele 1 h 30, reparo 1 h 30, 60 min apontados).
        $m2 = Mantenedor::create(['nome' => 'Ajudante']);
        ApontamentoHoras::create(['ordem_servico_id' => $os->id, 'mantenedor_id' => $m2->id,
            'inicio' => $mesPassado->copy()->addMinutes(90), 'fim' => $mesPassado->copy()->addMinutes(150), 'minutos_normais' => 60, 'minutos_extras' => 0]);
        $dados = app(PainelManutencao::class)->dados($adm, 'manutencao', CarbonImmutable::parse($de, config('oee.fuso_exibicao')));
        $area = $dados['temposPorArea']->first();
        $this->assertSame(30.0, (float) $area['atendimento']); // a área continua pelo 1º apontamento da OS
        $porNome = $area['mantenedores']->keyBy('nome');
        $this->assertSame(['Ajudante', 'Mecânico'], $porNome->keys()->all());
        $this->assertSame([30.0, 150.0, 150], [(float) $porNome['Mecânico']['atendimento'], (float) $porNome['Mecânico']['reparo'], $porNome['Mecânico']['minutos']]);
        $this->assertSame([90.0, 90.0, 60], [(float) $porNome['Ajudante']['atendimento'], (float) $porNome['Ajudante']['reparo'], $porNome['Ajudante']['minutos']]);
        $this->assertSame(0, $porNome['Ajudante']['dentro_atendimento']); // 90 min > meta de 20
        // Só o mês atual: sem o gráfico mês a mês.
        $this->get('/oee/ordens-de-servico/painel?unidade=manutencao')->assertOk()->assertDontSee('Tempos mês a mês × meta');

        // Concluir pela tela pede a área executante (vem a da OS; aceita só da mesma unidade).
        $aberta = OrdemServico::create(['unidade' => 'manutencao', 'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id,
            'prioridade' => 'baixa', 'descricao' => 'y', 'solicitante_id' => $adm->id, 'status' => 'em_execucao']);
        $this->get("/oee/ordens-de-servico/ordens/{$aberta->id}")->assertSee('Área executante que atendeu');
        $this->post("/oee/ordens-de-servico/ordens/{$aberta->id}/acao", ['acao' => 'concluir', 'area_executante_id' => $this->ti->id])->assertSessionHasErrors('area_executante_id');
        $this->post("/oee/ordens-de-servico/ordens/{$aberta->id}/acao", ['acao' => 'concluir', 'area_executante_id' => $this->mecanica->id])->assertSessionHasNoErrors();
        $this->assertSame('concluida', $aberta->fresh()->status);
    }

    public function test_correcoes_da_auditoria_na_manutencao(): void
    {
        $adm = $this->usuario(['admin_producao', 'mantenedor_producao', 'solicitante_manutencao'], 'adm-aud@empresa.com');
        $meu = Mantenedor::create(['nome' => 'Adm', 'usuario_id' => $adm->id, 'unidade' => 'manutencao']);
        $meu->definirAreas([$this->mecanica->id]);
        $solicitante = $this->usuario(['solicitante_manutencao'], 'sol-aud@empresa.com');
        $nova = fn () => OrdemServico::create(['unidade' => 'manutencao', 'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id,
            'prioridade' => 'alta', 'descricao' => 'x', 'titulo' => 'Prensa', 'solicitante_id' => $solicitante->id, 'status' => 'aberta']);

        // 1) Cancelar a OS com o cronômetro rodando encerra o apontamento (o mantenedor não fica preso).
        $os = $nova();
        $this->actingAs($adm)->post("/oee/ordens-de-servico/ordens/{$os->id}/apontamentos/iniciar")->assertSessionHasNoErrors();
        $this->post("/oee/ordens-de-servico/ordens/{$os->id}/acao", ['acao' => 'cancelar', 'observacao' => 'Aberta por engano'])->assertSessionHasNoErrors();
        $this->assertSame(0, ApontamentoHoras::whereNull('fim')->count());

        // 2) Minutos à mão: normais + extras têm de somar a duração (não dá para inflar as extras).
        $os2 = $nova();
        $lanca = fn ($normais, $extras) => $this->post("/oee/ordens-de-servico/ordens/{$os2->id}/apontamentos", ['mantenedor_id' => $meu->id,
            'inicio' => '2026-11-05T08:00', 'fim' => '2026-11-05T09:00', 'minutos_normais' => $normais, 'minutos_extras' => $extras]);
        $lanca(0, 5000)->assertSessionHasErrors('minutos_extras');
        $lanca(45, 15)->assertSessionHasNoErrors();
        $this->assertSame(60, (int) $os2->fresh()->total_minutos);

        // 3) Concluir exige o checklist respondido.
        ChecklistOs::create(['ordem_servico_id' => $os2->id, 'ordem' => 1, 'descricao' => 'Verificar vazamento']);
        $this->post("/oee/ordens-de-servico/ordens/{$os2->id}/acao", ['acao' => 'concluir'])->assertSessionHasErrors('checklist');

        // 4) Material: quem só enxerga a OS (o solicitante) não muda status nem custo.
        $material = MaterialOs::create(['ordem_servico_id' => $os2->id, 'descricao' => 'Rolamento', 'quantidade' => 1, 'um' => 'UN', 'status' => 'requisitado']);
        $this->actingAs($solicitante)->put("/oee/ordens-de-servico/materiais/{$material->id}", ['status' => 'entregue', 'custo_unitario' => 0])->assertForbidden();
        $this->assertSame('requisitado', $material->fresh()->status);

        // 5) SS já aprovada não se edita mais.
        $ss = SolicitacaoServico::create(['unidade' => 'manutencao', 'solicitante_id' => $solicitante->id, 'titulo' => 't', 'tipo' => 'corretiva',
            'area_executante_id' => $this->mecanica->id, 'prioridade' => 'alta', 'descricao' => 'x', 'status' => 'aprovada']);
        $this->actingAs($adm)->get("/oee/ordens-de-servico/solicitacoes/{$ss->id}/editar")->assertStatus(422);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Manutencao\AreaExecutante;
use App\Models\Manutencao\HistoricoOs;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Teams\AvisoGatilhoTeams;
use App\Models\Teams\ContaTeams;
use App\Models\Teams\GatilhoTeams;
use App\Models\Teams\MensagemTeams;
use App\Models\Usuario;
use App\Services\Manutencao\FluxoOrdemServico;
use App\Services\Teams\GatilhosTeams;
use App\Services\Teams\MensageiroTeams;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Gatilhos Teams SS: avisos para o solicitante e avaliação pelos links Ruim · Bom · Ótimo (pedido do usuário em 16/12/2026). */
class GatilhosTeamsSsTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $admin;

    private Usuario $solicitante;

    private Usuario $mantenedor;

    private AreaExecutante $area;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = Usuario::create(['entra_oid' => 'oid-admin', 'nome' => 'Admin TI', 'email' => 'ti@empresa.com']);
        $this->admin->definirPerfis(['admin_tecnologia']);
        $this->admin = $this->admin->fresh();
        $this->solicitante = Usuario::create(['entra_oid' => 'oid-sol', 'nome' => 'Sara Solicitante', 'email' => 'sara@empresa.com', 'ultimo_login_em' => now()]);
        $this->solicitante->definirPerfis(['solicitante_manutencao']);
        $this->solicitante = $this->solicitante->fresh();
        $this->mantenedor = Usuario::create(['entra_oid' => 'oid-man', 'nome' => 'Mário Mantenedor', 'email' => 'mario@empresa.com']);
        $this->area = AreaExecutante::create(['codigo' => 'MEC', 'nome' => 'Mecânica', 'unidade' => 'manutencao']);
        ContaTeams::create(['conta_oid' => 'oid-remetente', 'conta_email' => 'oee@empresa.com', 'conta_nome' => 'OEE Alumbra',
            'refresh_token' => 'rt', 'access_token' => 'at', 'token_expira_em' => now()->addHour(), 'conectado_em' => now()]);
        Http::fake([
            'graph.microsoft.com/v1.0/chats' => Http::response(['id' => '19:chat-sara'], 201),
            'graph.microsoft.com/v1.0/chats/*/messages' => Http::response(['id' => '1'], 201),
        ]);
    }

    private function ligar(string $chave): GatilhoTeams
    {
        $g = app(GatilhosTeams::class)->todos()->firstWhere('chave', $chave);
        $this->actingAs($this->admin)->put(route('admin.teams.gatilhos.salvar', $g), ['ativo' => 1])->assertSessionHas('ok');

        return $g->fresh();
    }

    private function chamado(string $status = 'em_execucao'): OrdemServico
    {
        $ss = SolicitacaoServico::create(['titulo' => 'Vazamento de óleo', 'unidade' => 'manutencao', 'solicitante_id' => $this->solicitante->id,
            'tipo' => 'corretiva', 'area_executante_id' => $this->area->id, 'centro_custo' => '1001', 'prioridade' => 'alta',
            'descricao' => 'Vazamento no cilindro', 'status' => 'aprovada']);

        return OrdemServico::create(['unidade' => 'manutencao', 'tipo' => 'corretiva', 'titulo' => 'Vazamento de óleo', 'solicitacao_id' => $ss->id,
            'solicitante_id' => $this->solicitante->id, 'area_executante_id' => $this->area->id, 'prioridade' => 'alta',
            'descricao' => 'Vazamento no cilindro', 'status' => $status, 'solucao' => 'Troca da vedação do cilindro']);
    }

    private function historico(OrdemServico $os, string $acao, ?string $obs, Usuario $quem, ?string $de = null, ?string $para = null): void
    {
        app(FluxoOrdemServico::class)->registrar($os, null, $acao, $de, $para, $obs, $quem);
    }

    public function test_links_com_nome_no_teams_e_sem_marcas_na_lista(): void
    {
        $html = MensageiroTeams::html('**Como foi?** [Bom](https://x.com/os/1?avaliacao=boa&origem=teams#avaliar) · veja https://x.com/os/1.');
        $this->assertStringContainsString('<a href="https://x.com/os/1?avaliacao=boa&amp;origem=teams#avaliar">Bom</a>', $html);
        $this->assertStringContainsString('<a href="https://x.com/os/1">https://x.com/os/1</a>.', $html);
        $this->assertStringContainsString('<strong>Como foi?</strong>', $html);
        $this->assertSame('Ver: Ótimo', MensageiroTeams::semMarcas('**Ver:** [Ótimo](https://x.com/a)'));
        $this->assertStringNotContainsString('<script', MensageiroTeams::html('[<script>](https://x.com)'));
    }

    public function test_os_concluida_avisa_o_solicitante_com_os_links_de_avaliacao(): void
    {
        $os = $this->chamado();
        $this->historico($os, 'concluir', null, $this->mantenedor);       // antes de ligar: não avisa
        $g = $this->ligar('ss_os_concluida');
        $this->assertSame(0, $g->destinos()->count());
        $this->historico($os, 'concluir', 'Troca da vedação', $this->mantenedor, 'em_execucao', 'concluida');

        $this->artisan('teams:gatilhos')->assertSuccessful();

        $aviso = AvisoGatilhoTeams::where('gatilho_id', $g->id)->sole();
        $this->assertSame(['enviado', (int) $this->solicitante->id], [$aviso->situacao, (int) $aviso->usuario_id]);
        $this->assertStringStartsWith("**Ordem de serviço concluída – avalie o atendimento**\n\n**Chamado:** SS ", $aviso->texto);
        $this->assertStringContainsString('**Concluída por:** Mário Mantenedor', $aviso->texto);
        $this->assertStringContainsString('**Serviço realizado:** Troca da vedação do cilindro', $aviso->texto);
        $link = route('os.ordens.show', ['ordem' => $os->id, 'avaliacao' => 'excelente', 'origem' => 'teams']).'#avaliar';
        $this->assertStringContainsString('[Ótimo]('.$link.')', $aviso->texto);
        $this->assertStringContainsString('**Como foi o atendimento?** [Ruim](', $aviso->texto);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://graph.microsoft.com/v1.0/chats'
            && str_contains(json_encode($r->data()), "users('oid-sol')"));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/messages') && str_contains($r['body']['content'], '>Ótimo</a>'));

        $this->artisan('teams:gatilhos')->assertSuccessful();
        $this->assertSame(1, AvisoGatilhoTeams::where('gatilho_id', $g->id)->count());   // nunca duas vezes
    }

    public function test_nao_avisa_o_que_o_proprio_solicitante_fez_e_avisa_a_rejeicao_com_o_motivo(): void
    {
        $g = $this->ligar('ss_recusada');
        $ss = SolicitacaoServico::create(['titulo' => 'Lâmpada queimada', 'unidade' => 'manutencao', 'solicitante_id' => $this->solicitante->id,
            'tipo' => 'corretiva', 'area_executante_id' => $this->area->id, 'centro_custo' => '1001', 'prioridade' => 'baixa',
            'descricao' => 'Sala 2', 'status' => 'pendente']);
        app(FluxoOrdemServico::class)->registrar(null, $ss, 'cancelada', 'pendente', 'cancelada', 'Abri por engano', $this->solicitante);
        app(FluxoOrdemServico::class)->registrar(null, $ss, 'rejeitada', 'pendente', 'rejeitada', 'Serviço da Facilities', $this->admin);

        $this->artisan('teams:gatilhos')->assertSuccessful();

        $aviso = AvisoGatilhoTeams::where('gatilho_id', $g->id)->sole();
        $this->assertStringContainsString('**Solicitação de serviço rejeitada**', $aviso->texto);
        $this->assertStringContainsString('**Motivo:** Serviço da Facilities', $aviso->texto);
        $this->assertStringContainsString('**Rejeitada por:** Admin TI', $aviso->texto);
        $this->assertStringContainsString(route('os.solicitacoes.show', $ss), $aviso->texto);
    }

    public function test_solicitante_que_nunca_entrou_pelo_office_365_fica_como_nao_enviado(): void
    {
        $this->solicitante->forceFill(['ultimo_login_em' => null])->save();
        $g = $this->ligar('ss_aguardando_solicitante');
        $os = $this->chamado();
        $this->historico($os, 'aguardar_solicitante', 'A impressora voltou a funcionar?', $this->mantenedor, 'em_execucao', 'aguard_solicitante');

        $this->artisan('teams:gatilhos')->assertSuccessful();

        $aviso = AvisoGatilhoTeams::where('gatilho_id', $g->id)->sole();
        $this->assertSame('ignorado', $aviso->situacao);
        $this->assertStringContainsString('nunca entrou pelo Office 365', $aviso->erro);
        $this->assertStringContainsString('**Mensagem da manutenção:** A impressora voltou a funcionar?', $aviso->texto);
        Http::assertNothingSent();
        $this->actingAs($this->admin)->get(route('admin.teams'))->assertOk()
            ->assertSee('Não enviado')->assertSee('para Sara Solicitante')->assertSee('Solicitante do chamado')
            ->assertSee('Gatilho Teams SS – aguardando o solicitante');
    }

    public function test_lembrete_uma_vez_so_e_so_da_os_ainda_sem_avaliacao(): void
    {
        $g = $this->ligar('ss_lembrete_avaliacao');
        $g->forceFill(['ativado_em' => now()->subDays(10)])->save();
        $pendente = $this->chamado('concluida');
        $avaliada = $this->chamado('encerrada');
        $recente = $this->chamado('concluida');
        foreach ([$pendente, $avaliada] as $os) {
            $this->historico($os, 'concluir', null, $this->mantenedor, 'em_execucao', 'concluida');
            HistoricoOs::where('ordem_servico_id', $os->id)->update(['criado_em' => now()->subDays(3)]);
        }
        $this->historico($recente, 'concluir', null, $this->mantenedor, 'em_execucao', 'concluida');   // hoje: ainda não

        $this->artisan('teams:gatilhos')->assertSuccessful();
        $this->artisan('teams:gatilhos')->assertSuccessful();

        $aviso = AvisoGatilhoTeams::where('gatilho_id', $g->id)->sole();
        $this->assertSame((int) $pendente->id, (int) $aviso->registro_id);
        $this->assertStringStartsWith('**Lembrete: avalie o atendimento da ordem de serviço**', $aviso->texto);
    }

    public function test_tela_lista_avisos_e_mensagens_em_uma_linha_10_por_pagina_e_em_grupos_recolhidos(): void
    {
        $g = $this->ligar('ss_os_concluida');
        foreach (range(1, 12) as $i) {
            AvisoGatilhoTeams::create(['gatilho_id' => $g->id, 'chave' => 'teste-'.$i, 'registro_id' => $i, 'situacao' => 'enviado',
                'tentativas' => 1, 'texto' => "**Aviso número {$i}**\n\n**Chamado:** OS {$i}"]);
            MensagemTeams::create(['destino_tipo' => 'usuario', 'usuario_id' => $this->solicitante->id,
                'destino_nome' => 'Sara Solicitante', 'texto' => "Mensagem número {$i}", 'status' => 'enviada']);
        }

        $pagina1 = $this->get(route('admin.teams'))->assertOk()
            ->assertSee('id="ultimos-avisos" data-teams-grupo>', false)->assertSee('id="enviar" data-teams-grupo >', false)
            ->assertSee('id="mensagens-enviadas" data-teams-grupo>', false)
            ->assertSee('12 avisos')->assertSee('12 mensagens')
            ->assertSee('Aviso número 12 · Chamado: OS 12')                 // uma linha, sem as marcas
            ->assertDontSee('Aviso número 2 · Chamado')->assertDontSee('Mensagem número 2<', false);
        $this->assertSame(20, substr_count($pagina1->getContent(), 'class="teams-msg"'));   // 10 avisos + 10 mensagens

        $this->get(route('admin.teams', ['avisos' => 2]))->assertOk()
            ->assertSee('Aviso número 2 · Chamado: OS 2')->assertDontSee('Aviso número 12 · Chamado')
            ->assertSee('Mensagem número 12');                             // a outra lista continua na página 1
    }

    public function test_link_do_teams_so_marca_a_nota_e_a_avaliacao_registra_pelo_teams(): void
    {
        $os = $this->chamado('concluida');
        $this->actingAs($this->solicitante)
            ->get(route('os.ordens.show', ['ordem' => $os->id, 'avaliacao' => 'excelente', 'origem' => 'teams']))
            ->assertOk()->assertSee('value="excelente" required checked', false)->assertSee('name="origem" value="teams"', false);
        $this->assertSame('concluida', $os->fresh()->status);                 // abrir o link não avalia

        $this->post(route('os.ordens.avaliar', $os), ['avaliacao' => 'excelente', 'origem' => 'teams'])->assertRedirect();

        $this->assertSame(['encerrada', 'excelente'], [$os->fresh()->status, $os->fresh()->avaliacao]);
        $this->assertSame('Avaliação: Excelente (pelo Teams).', HistoricoOs::where('ordem_servico_id', $os->id)->where('acao', 'avaliada')->value('observacao'));
    }
}

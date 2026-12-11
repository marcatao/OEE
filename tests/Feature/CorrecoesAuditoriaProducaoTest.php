<?php

namespace Tests\Feature;

use App\Models\ApontamentoEstado;
use App\Models\Legenda;
use App\Models\Linha;
use App\Models\Manutencao\AreaExecutante;
use App\Models\Manutencao\HistoricoOs;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Maquina;
use App\Models\OrdemProducao;
use App\Models\Planta;
use App\Models\Usuario;
use App\Services\Manutencao\FluxoOrdemServico;
use App\Services\TrocaOpMaquina;
use App\Support\AcessoOs;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\IotDeTeste;
use Tests\TestCase;

/** Falhas da auditoria antes da produção (apontamento real × SS automática): não podem voltar. */
class CorrecoesAuditoriaProducaoTest extends TestCase
{
    use IotDeTeste;
    use RefreshDatabase;

    private Maquina $maquina;

    private Legenda $quebra;

    protected function setUp(): void
    {
        parent::setUp();
        AcessoOs::limparCache();
        $linha = Linha::create(['planta_id' => Planta::create(['codigo' => 'P', 'nome' => 'Planta'])->id, 'codigo' => 'L', 'nome' => 'Linha']);
        $this->maquina = Maquina::create(['codigo' => 'INJ-12', 'nome' => 'Injetora 12', 'linha_id' => $linha->id, 'ativo' => false, 'unidade' => 'manutencao'] + $this->iotGravado());
        $mec = AreaExecutante::create(['codigo' => 'MEC', 'nome' => 'Mecânica', 'unidade' => 'manutencao', 'ativo' => true]);
        $this->quebra = Legenda::create(['codigo' => 'XQB', 'descricao' => 'Quebra', 'tipo' => 'parada', 'cor' => '#d97706', 'unidade' => 'manutencao']);
        $this->quebra->forceFill(['abre_ss_unidade' => 'manutencao', 'abre_ss_area_executante_id' => $mec->id])->save();
        $u = Usuario::create(['entra_oid' => 'oid-adm', 'nome' => 'Adm', 'email' => 'adm@empresa.com']);
        $u->definirPerfis(['admin_producao']);
        $this->actingAs($u->fresh());
    }

    private function op(string $num): OrdemProducao
    {
        return OrdemProducao::create(['c2_filial' => '01', 'c2_num' => $num, 'c2_item' => '01', 'c2_sequen' => '001', 'numero' => "{$num}01001", 'status' => 'aberta']);
    }

    public function test_excluir_apontamento_que_abriu_ss_avisa_antes_e_cancela_a_ss_junto(): void
    {
        $ap = ApontamentoEstado::create(['maquina_id' => $this->maquina->id, 'legenda_id' => $this->quebra->id, 'inicio' => now()->subHour()]);
        $ss = SolicitacaoServico::withoutGlobalScopes()->sole();
        $numero = $ss->numeroFormatado();

        // A tela avisa antes (no texto e na confirmação) que a SS será cancelada.
        $this->get("/oee/producao/apontamentos/{$ap->id}/editar")->assertOk()
            ->assertSee("Este apontamento abriu {$numero} (aguardando análise)")->assertSee('serão CANCELADAS');

        $this->delete("/oee/producao/apontamentos/{$ap->id}")->assertRedirect()
            ->assertSessionHas('ok', fn ($m) => str_contains($m, "{$numero} cancelada"));
        $this->assertNull($ap->fresh());
        $ss->refresh();
        $this->assertSame(['cancelada', null], [$ss->status, $ss->apontamento_estado_id]);
        $this->assertTrue(HistoricoOs::where('solicitacao_id', $ss->id)->where('acao', 'cancelada')
            ->where('observacao', 'like', 'Apontamento real de origem excluído por%')->exists());
    }

    public function test_excluir_apontamento_com_os_em_atendimento_mantem_a_os_e_so_desvincula(): void
    {
        $ap = ApontamentoEstado::create(['maquina_id' => $this->maquina->id, 'legenda_id' => $this->quebra->id, 'inicio' => now()->subHour()]);
        $ss = SolicitacaoServico::withoutGlobalScopes()->sole();
        $os = app(FluxoOrdemServico::class)->aprovar($ss, auth()->user());
        $os->forceFill(['status' => 'em_execucao', 'total_minutos' => 30, 'apontamento_estado_id' => $ap->id])->save();

        $this->delete("/oee/producao/apontamentos/{$ap->id}")->assertRedirect()
            ->assertSessionHas('ok', fn ($m) => str_contains($m, $os->numeroFormatado().' continua (em execução)'));
        $this->assertNull($ap->fresh());
        $this->assertSame(['em_execucao', null], [$os->fresh()->status, $os->fresh()->apontamento_estado_id]);
        $this->assertSame(['aprovada', null], [$ss->fresh()->status, $ss->fresh()->apontamento_estado_id]);
    }

    public function test_integrador_pede_para_excluir_o_trecho_corrigido_que_abriu_ss(): void
    {
        $prod = Legenda::create(['codigo' => 'XPR', 'descricao' => 'Produção', 'tipo' => 'produzindo', 'cor' => '#2e7d32', 'unidade' => 'manutencao']);
        // Como no print: produção do IoT em aberto desde 10:59 e um 97 (abriu SS) no meio que o IoT corrigiu.
        $p = DB::table('apontamentos_estado')->insertGetId(['maquina_id' => $this->maquina->id, 'legenda_id' => $prod->id,
            'inicio' => now()->subHours(4), 'observacao' => '[IoT] x', 'criado_em' => now(), 'atualizado_em' => now()]);
        $sem = ApontamentoEstado::create(['maquina_id' => $this->maquina->id, 'legenda_id' => $this->quebra->id,
            'inicio' => now()->subMinutes(10), 'fim' => now()->subMinutes(8), 'observacao' => '[IoT] x']);
        $ss = SolicitacaoServico::withoutGlobalScopes()->sole();
        $manual = ApontamentoEstado::create(['maquina_id' => $this->maquina->id, 'legenda_id' => $this->quebra->id,
            'inicio' => now()->subMinutes(5), 'fim' => now()->subMinutes(4)]);
        DB::table('apontamentos_estado')->where('id', $p)->update(['fim' => null]);

        config(['oee.iot.token' => str_repeat('t', 40)]);
        $this->postJson('/oee/api/iot/apontamentos/processar', ['excluir' => [$sem->id, $manual->id]], ['Authorization' => 'Bearer '.str_repeat('t', 40)])
            ->assertOk()->assertJsonPath('excluidos.0.id', (int) $sem->id);
        $this->assertNull($sem->fresh());
        $this->assertNotNull($manual->fresh());   // só apontamentos do IoT são excluídos pela API
        $this->assertSame('cancelada', $ss->fresh()->status);
    }

    public function test_um_so_em_aberto_que_nao_e_o_ultimo_e_encerrado(): void
    {
        $prod = Legenda::create(['codigo' => 'XPR', 'descricao' => 'Produção', 'tipo' => 'produzindo', 'cor' => '#2e7d32', 'unidade' => 'manutencao']);
        $fuso = config('oee.fuso_exibicao');
        $hora = fn (string $h) => CarbonImmutable::parse("2026-11-20 {$h}", $fuso)->utc();
        $p = DB::table('apontamentos_estado')->insertGetId(['maquina_id' => $this->maquina->id, 'legenda_id' => $prod->id,
            'inicio' => $hora('10:59:53'), 'criado_em' => now(), 'atualizado_em' => now()]);
        DB::table('apontamentos_estado')->insert(['maquina_id' => $this->maquina->id, 'legenda_id' => $prod->id,
            'inicio' => $hora('15:33:22'), 'fim' => $hora('15:34:53'), 'criado_em' => now(), 'atualizado_em' => now()]);

        $this->artisan('apontamentos:conferir-abertos')->assertSuccessful();
        $this->assertSame('15:33:21', ApontamentoEstado::find($p)->fim->copy()->setTimezone($fuso)->format('H:i:s'));
    }

    public function test_troca_de_op_com_novo_apontamento_nao_abre_outra_ss(): void
    {
        $op1 = $this->op('000001');
        $this->op('000002');
        $ap = ApontamentoEstado::create(['maquina_id' => $this->maquina->id, 'legenda_id' => $this->quebra->id, 'ordem_producao_id' => $op1->id, 'inicio' => now()->subHour()]);
        $ss = SolicitacaoServico::withoutGlobalScopes()->sole();

        app(TrocaOpMaquina::class)->trocar($this->maquina->fresh(), '00000201001', TrocaOpMaquina::NOVO);

        $this->assertSame(1, SolicitacaoServico::withoutGlobalScopes()->count());
        $novo = ApontamentoEstado::whereKeyNot($ap->id)->sole();
        $this->assertSame((int) $ss->id, (int) $novo->solicitacao_vinculada_id); // a Timeline segue mostrando o chamado
        $this->assertNotNull($novo->criado_por_id);
    }

    public function test_buraco_entre_apontamentos_vira_98_para_informar_o_motivo(): void
    {
        $sem = Legenda::create(['codigo' => '98', 'descricao' => 'Parada sem motivo', 'tipo' => 'parada', 'cor' => '#b42318', 'unidade' => 'manutencao']);
        $setup = Legenda::create(['codigo' => 'XST', 'descricao' => 'Setup', 'tipo' => 'parada', 'cor' => '#1d5fa8', 'unidade' => 'manutencao']);
        $fuso = config('oee.fuso_exibicao');
        $hora = fn (string $h) => CarbonImmutable::parse("2026-11-20 {$h}", $fuso)->utc();
        $a = ApontamentoEstado::create(['maquina_id' => $this->maquina->id, 'legenda_id' => $setup->id, 'inicio' => $hora('08:00:00'), 'fim' => $hora('09:59:59')]);
        $b = ApontamentoEstado::create(['maquina_id' => $this->maquina->id, 'legenda_id' => $setup->id, 'inicio' => $hora('10:00:00'), 'fim' => $hora('10:59:59')]);
        ApontamentoEstado::create(['maquina_id' => $this->maquina->id, 'legenda_id' => $setup->id, 'inicio' => $hora('11:00:00'), 'fim' => $hora('11:59:59')]);

        // Dividir a parada das 08:00: encurta até 09:00 → das 09:00:01 às 09:59:59 vira 98 para editar.
        $this->put("/oee/producao/apontamentos/{$a->id}", ['maquina_id' => $this->maquina->id, 'legenda_id' => $setup->id,
            'dia' => '2026-11-20', 'hora_inicio' => '08:00:00', 'hora_fim' => '09:00:00'])->assertSessionHasNoErrors();
        $buraco = ApontamentoEstado::where('legenda_id', $sem->id)->sole();
        $local = fn ($c) => $c->copy()->setTimezone($fuso)->format('H:i:s');
        $this->assertSame(['09:00:01', '09:59:59'], [$local($buraco->inicio), $local($buraco->fim)]);

        // Excluir o do meio (10:00–10:59:59): também vira 98.
        $this->delete("/oee/producao/apontamentos/{$b->id}")->assertRedirect();
        $this->assertSame(2, ApontamentoEstado::where('legenda_id', $sem->id)->count());
        // Sem buracos: cada um começa 1 s depois do fim do anterior.
        $lista = ApontamentoEstado::where('maquina_id', $this->maquina->id)->orderBy('inicio')->get();
        foreach ($lista->slice(1)->values() as $i => $atual) {
            $this->assertSame($lista[$i]->fim->getTimestamp() + 1, $atual->inicio->getTimestamp());
        }
    }

    public function test_so_o_mais_recente_fica_em_aberto(): void
    {
        Legenda::create(['codigo' => '98', 'descricao' => 'Parada sem motivo', 'tipo' => 'parada', 'cor' => '#b42318', 'unidade' => 'manutencao']);
        $prod = Legenda::create(['codigo' => 'XPR', 'descricao' => 'Produção', 'tipo' => 'produzindo', 'cor' => '#2e7d32', 'unidade' => 'manutencao']);
        $fuso = config('oee.fuso_exibicao');
        $hora = fn (string $h) => CarbonImmutable::parse("2026-11-20 {$h}", $fuso)->utc();
        // Como no print: produção em aberto desde 12:00:47 e parada (IoT) em aberto desde 13:37:22.
        $p = DB::table('apontamentos_estado')->insertGetId(['maquina_id' => $this->maquina->id,
            'legenda_id' => $prod->id, 'inicio' => $hora('12:00:47'), 'criado_em' => now(), 'atualizado_em' => now()]);
        $q = DB::table('apontamentos_estado')->insertGetId(['maquina_id' => $this->maquina->id,
            'legenda_id' => $this->quebra->id, 'inicio' => $hora('13:37:22'), 'observacao' => '[IoT] x', 'criado_em' => now(), 'atualizado_em' => now()]);

        $this->artisan('apontamentos:conferir-abertos')->assertSuccessful();
        $local = fn ($c) => $c?->copy()->setTimezone($fuso)->format('H:i:s');
        $this->assertSame('13:37:21', $local(ApontamentoEstado::find($p)->fim));
        $this->assertNull(ApontamentoEstado::find($q)->fim);
        $this->assertSame(1, ApontamentoEstado::where('maquina_id', $this->maquina->id)->whereNull('fim')->count());
    }

    public function test_dois_em_aberto_sao_corrigidos_sem_esperar_o_agendador(): void
    {
        $prod = Legenda::create(['codigo' => 'XPR', 'descricao' => 'Produção', 'tipo' => 'produzindo', 'cor' => '#2e7d32', 'unidade' => 'manutencao']);
        $abrir = function () use ($prod) {
            ApontamentoEstado::query()->delete();
            DB::table('apontamentos_estado')->insert(['maquina_id' => $this->maquina->id, 'legenda_id' => $prod->id,
                'inicio' => now()->subHours(3), 'criado_em' => now(), 'atualizado_em' => now()]);
            DB::table('apontamentos_estado')->insert(['maquina_id' => $this->maquina->id, 'legenda_id' => $prod->id,
                'inicio' => now()->subMinutes(12), 'observacao' => '[IoT] x', 'criado_em' => now(), 'atualizado_em' => now()]);
        };
        $abertos = fn () => ApontamentoEstado::where('maquina_id', $this->maquina->id)->whereNull('fim')->count();

        // 1) Aviso do integrador depois de cada ciclo.
        $abrir();
        config(['oee.iot.token' => str_repeat('t', 40)]);
        $this->postJson('/oee/api/iot/apontamentos/processar', ['ops' => [1]], ['Authorization' => 'Bearer '.str_repeat('t', 40)])->assertOk();
        $this->assertSame(1, $abertos());

        // 2) Ao abrir o Dashboard da máquina.
        $abrir();
        $this->get("/oee/producao/dashboard/{$this->maquina->id}");
        $this->assertSame(1, $abertos());

        // 3) Ao abrir (ou atualizar) a Timeline.
        $abrir();
        $this->get('/oee/dashboards/timeline?parcial=1');
        $this->assertSame(1, $abertos());
    }

    public function test_em_aberto_so_o_ultimo_apontamento_da_maquina(): void
    {
        $setup = Legenda::create(['codigo' => 'XST', 'descricao' => 'Setup', 'tipo' => 'parada', 'cor' => '#1d5fa8', 'unidade' => 'manutencao']);
        $fuso = config('oee.fuso_exibicao');
        $hora = fn (string $h) => CarbonImmutable::parse("2026-11-20 {$h}", $fuso)->utc();
        $a = ApontamentoEstado::create(['maquina_id' => $this->maquina->id, 'legenda_id' => $setup->id, 'inicio' => $hora('08:00:00'), 'fim' => $hora('08:59:59')]);
        ApontamentoEstado::create(['maquina_id' => $this->maquina->id, 'legenda_id' => $setup->id, 'inicio' => $hora('09:00:00')]);

        // Portal: tirar o horário final de um apontamento que não é o último é recusado, com o motivo.
        $this->put("/oee/producao/apontamentos/{$a->id}", ['maquina_id' => $this->maquina->id, 'legenda_id' => $setup->id,
            'dia' => '2026-11-20', 'hora_inicio' => '08:00:00', 'hora_fim' => ''])
            ->assertSessionHasErrors(['hora_fim' => 'Só o último apontamento da máquina pode ficar em aberto: já existe o apontamento XST às 20/11/2026 09:00, depois deste. Informe o horário final.']);
        $this->assertNotNull($a->fresh()->fim);

        // Qualquer outro caminho (app, serviços): o modelo recusa um em aberto antes de outro.
        try {
            ApontamentoEstado::create(['maquina_id' => $this->maquina->id, 'legenda_id' => $setup->id, 'inicio' => $hora('07:00:00')]);
            $this->fail('Deveria recusar um apontamento em aberto antes de outro.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Só o último apontamento', $e->getMessage());
        }

        // O último pode ficar em aberto; trocar só a legenda de um aberto antigo (dado ruim de antes) continua possível.
        $this->assertSame(1, ApontamentoEstado::where('maquina_id', $this->maquina->id)->whereNull('fim')->count());
        $velho = DB::table('apontamentos_estado')->insertGetId(['maquina_id' => $this->maquina->id, 'legenda_id' => $setup->id,
            'inicio' => $hora('06:00:00'), 'criado_em' => now(), 'atualizado_em' => now()]);
        ApontamentoEstado::find($velho)->update(['legenda_id' => $this->quebra->id]);
        $this->assertSame((int) $this->quebra->id, (int) ApontamentoEstado::find($velho)->legenda_id);
    }
}

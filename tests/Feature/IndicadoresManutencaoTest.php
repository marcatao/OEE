<?php

namespace Tests\Feature;

use App\Models\Calendario;
use App\Models\Edificacao;
use App\Models\Linha;
use App\Models\Manutencao\ApontamentoHoras;
use App\Models\Manutencao\AreaExecutante;
use App\Models\Manutencao\Mantenedor;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Maquina;
use App\Models\Planta;
use App\Models\Usuario;
use App\Services\Manutencao\IndicadoresManutencao;
use App\Support\AcessoOs;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CalendarioDeTeste;
use Tests\TestCase;

/**
 * Ordens de serviço › Indicadores (pedido do usuário em 04/12/2026): horas por setor (período, anterior, média e
 * máquinas), tempos de atendimento e reparo por área (mês a mês, meta, maior do período) e distribuição por área.
 */
class IndicadoresManutencaoTest extends TestCase
{
    use CalendarioDeTeste;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-10-31 18:00', config('oee.fuso_exibicao'))->utc());
        AcessoOs::limparCache();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function local(string $quando): Carbon
    {
        return Carbon::parse($quando, config('oee.fuso_exibicao'))->utc();
    }

    public function test_indicadores_da_manutencao(): void
    {
        $planta = Planta::create(['codigo' => 'P', 'nome' => 'Fábrica']);
        $galpao = Edificacao::create(['planta_id' => $planta->id, 'codigo' => 'G01', 'nome' => 'Galpão 01']);
        $injecao = Linha::create(['planta_id' => $planta->id, 'edificacao_id' => $galpao->id, 'codigo' => 'INJ', 'nome' => 'Injeção']);
        $montagem = Linha::create(['planta_id' => $planta->id, 'codigo' => 'MON', 'nome' => 'Montagem']);
        $inj31 = Maquina::create(['linha_id' => $injecao->id, 'codigo' => 'INJ-031', 'nome' => 'Injetora 31', 'ativo' => true]);
        $inj21 = Maquina::create(['linha_id' => $injecao->id, 'codigo' => 'INJ-021', 'nome' => 'Injetora 21', 'ativo' => true]);
        $mmi = Maquina::create(['linha_id' => $montagem->id, 'codigo' => 'MMI-001', 'nome' => 'Montadora', 'ativo' => true]);
        $eletrica = AreaExecutante::create(['codigo' => 'ELE', 'nome' => 'Elétrica', 'unidade' => 'manutencao', 'meta_atendimento_min' => 60, 'meta_reparo_min' => 180]);
        $sol = Usuario::create(['entra_oid' => 's', 'nome' => 'Solicitante', 'email' => 's@empresa.com']);
        $joao = Mantenedor::create(['nome' => 'João', 'unidade' => 'manutencao'] + $this->jornadaGravada());
        // O calendário do João tem o feriado de 12/10 (os dias úteis da distribuição vêm dos calendários).
        Calendario::withoutGlobalScopes()->find($joao->calendario_id)->dias()->create(['data' => '2026-10-12', 'tipo' => 'feriado', 'descricao' => 'Aparecida']);
        $joao->definirAreas([$eletrica->id]);
        $torno = Mantenedor::create(['nome' => 'Torno', 'unidade' => 'manutencao', 'tipo_hora' => 'maquina'] + $this->jornadaGravada());

        // OS: SS aberta às 08:00, 1º apontamento 09:30 (atendimento 1:30, acima da meta), concluída 11:30 (reparo 2:00).
        $os = function (Maquina $m, string $titulo, string $abertura, ?string $conclusao) use ($eletrica, $sol) {
            $ss = SolicitacaoServico::create(['unidade' => 'manutencao', 'tipo' => 'corretiva', 'prioridade' => 'alta', 'status' => 'aprovada',
                'solicitante_id' => $sol->id, 'area_executante_id' => $eletrica->id, 'titulo' => $titulo, 'descricao' => 'x', 'maquina_id' => $m->id]);
            $ss->forceFill(['criado_em' => $this->local($abertura)])->saveQuietly();
            $o = OrdemServico::create(['unidade' => 'manutencao', 'solicitacao_id' => $ss->id, 'tipo' => 'corretiva', 'prioridade' => 'alta',
                'status' => $conclusao ? 'encerrada' : 'em_execucao', 'area_executante_id' => $eletrica->id, 'titulo' => $titulo, 'descricao' => 'x',
                'maquina_id' => $m->id, 'maquina_parada' => true, 'concluida_em' => $conclusao ? $this->local($conclusao) : null]);
            $o->forceFill(['criado_em' => $this->local($abertura)])->saveQuietly();

            return $o;
        };
        $ap = fn (OrdemServico $o, Mantenedor $m, string $ini, int $min) => ApontamentoHoras::create(['ordem_servico_id' => $o->id, 'mantenedor_id' => $m->id,
            'inicio' => $this->local($ini), 'fim' => $this->local($ini)->addMinutes($min), 'minutos_normais' => $min, 'minutos_extras' => 0]);

        $resistencia = $os($inj31, 'Reparo no fio da resistência', '2026-10-10 08:00', '2026-10-10 11:30');
        $ap($resistencia, $joao, '2026-10-10 09:30', 120);
        $ap($resistencia, $torno, '2026-10-10 10:00', 60);
        $canhao = $os($inj21, 'Montagem do canhão', '2026-10-15 08:00', null);
        $ap($canhao, $joao, '2026-10-15 08:30', 60);
        $robo = $os($mmi, 'Instalação do robô', '2026-10-20 08:00', null);
        $ap($robo, $joao, '2026-10-20 08:10', 30);
        // Setembro (período anterior) e agosto (média): só Injeção.
        $setembro = $os($inj31, 'Antigo', '2026-09-05 08:00', '2026-09-05 12:00');
        $ap($setembro, $joao, '2026-09-05 08:20', 90);
        $ap($os($inj21, 'Mais antigo', '2026-08-05 07:00', null), $joao, '2026-08-05 08:00', 30);

        $adm = Usuario::create(['entra_oid' => 'a', 'nome' => 'Adm', 'email' => 'a@empresa.com']);
        $adm->definirPerfis(['admin_producao']);
        $dados = app(IndicadoresManutencao::class)->dados($adm->fresh(), 'manutencao',
            CarbonImmutable::parse('2026-10-01', config('oee.fuso_exibicao')), CarbonImmutable::parse('2026-10-31', config('oee.fuso_exibicao')), 'linha');

        // Resumo.
        $this->assertSame([3, 210, 60, 3], [$dados['resumo']['emitidas'], $dados['resumo']['horas_homem'], $dados['resumo']['horas_maquina'],
            $dados['resumo']['maquinas_paradas']]);
        $this->assertEquals(90, $dados['resumo']['atendimento']);
        $this->assertEquals(120, $dados['resumo']['reparo']);

        // Setores (por linha): Injeção 240 min (INJ-031 180 = 75%), anterior = setembro 90, média = (30 + 90) / 2 meses.
        $inj = $dados['setores']->firstWhere('nome', 'Injeção');
        $this->assertSame([240, 90, 60], [$inj['minutos'], $inj['anterior'], $inj['media']]);
        $this->assertSame(['INJ-031', 'INJ-021'], $inj['maquinas']->pluck('nome')->all());
        $this->assertSame((int) $resistencia->id, (int) $inj['maquinas'][0]['ordens'][0]['os']->id);
        $this->assertSame(30, $dados['setores']->firstWhere('nome', 'Montagem')['minutos']);
        // Lista simples de TODAS as OS do setor, da que tem mais horas para a que tem menos (sem agrupar por máquina).
        $this->assertSame([(int) $resistencia->id, (int) $canhao->id], $inj['ordens']->map(fn ($o) => (int) $o['os']->id)->all());
        $this->assertSame([180, 60], $inj['ordens']->pluck('minutos')->all());
        // "Onde" (15/12/2026): máquina pela chave maquina:id.
        $this->assertSame('INJ-031 — Injetora 31', $inj['ordens'][0]['onde_rotulo']);
        $this->assertSame('maquina:'.$inj31->id, $inj['ordens'][0]['onde']);
        $this->assertSame(['maquina:'.$inj31->id, 'maquina:'.$inj21->id], $inj['maquinas']->pluck('chave')->all());

        // Tempos da Elétrica: outubro = 1:30 de atendimento e 2:00 de reparo; setembro = 0:20 e 3:40; maior do período = a OS do fio.
        $ele = $dados['tempos']->firstWhere('nome', 'Elétrica');
        $this->assertEquals([90, 120, 20, 220], [$ele['meses'][10]['atendimento'], $ele['meses'][10]['reparo'], $ele['meses'][9]['atendimento'], $ele['meses'][9]['reparo']]);
        $this->assertSame([60, 180], [$ele['meta_atendimento'], $ele['meta_reparo']]);
        $this->assertSame((int) $resistencia->id, (int) $ele['maior_atendimento']['os']->id);
        // Soma (15/12/2026): por mês e no ano (atendimento 90 + 20; reparo 120 + 220).
        $this->assertEquals([90, 120], [$ele['meses'][10]['soma_atendimento'], $ele['meses'][10]['soma_reparo']]);
        $this->assertEquals([110, 340], [$ele['soma_atendimento'], $ele['soma_reparo']]);
        // "Só máquina parada" (15/12/2026): a OS de setembro sem máquina parada sai da conta dos tempos.
        $setembro->forceFill(['maquina_parada' => false])->saveQuietly();
        $parada = app(IndicadoresManutencao::class)->dados($adm->fresh(), 'manutencao',
            CarbonImmutable::parse('2026-10-01', config('oee.fuso_exibicao')), CarbonImmutable::parse('2026-10-31', config('oee.fuso_exibicao')), 'linha', true);
        $eleParada = $parada['tempos']->firstWhere('nome', 'Elétrica');
        $this->assertNull($eleParada['meses'][9]['atendimento']);
        $this->assertEquals([90, 90], [$eleParada['meses'][10]['atendimento'], $eleParada['soma_atendimento']]);
        $setembro->forceFill(['maquina_parada' => true])->saveQuietly();

        // Distribuição: outubro/2026 = 21 dias úteis (12/10 é feriado), 1 colaborador de hora homem (o torno não conta).
        $dist = $dados['distribuicao']->first(fn ($d) => (int) $d['area']->id === (int) $eletrica->id);
        $this->assertSame([21, 1, 3], [$dist['dias'], $dist['colaboradores'], $dist['os']]);
        $this->assertEqualsWithDelta(3 / 21, $dist['os_dia'], 0.0001);
        $this->assertSame([210, 60], [$dist['horas_homem'], $dist['horas_maquina']]);
        // Dias úteis pelos CALENDÁRIOS (09/12/2026): calendário com a escala terça a sábado e colaborador sem dias no
        // cadastro = sábados úteis e segundas não (outubro/2026: 23 dias); sem colaborador = segunda a sexta sem feriados.
        $cal = Calendario::withoutGlobalScopes()->find($joao->calendario_id);
        $cal->update(['dias_semana' => '23456']);
        $semDias = (new Mantenedor(['nome' => 'Escala', 'calendario_id' => $cal->id]))->forceFill(['dias_semana' => null]);
        $out = [CarbonImmutable::parse('2026-10-01'), CarbonImmutable::parse('2026-10-31')];
        $ind = app(IndicadoresManutencao::class);
        $this->assertSame(23, $ind->diasUteisDosColaboradores(collect([$semDias]), ...$out));
        $this->assertSame(21, $ind->diasUteisDosColaboradores(collect(), ...$out));
        $this->assertSame(21, $ind->diasUteisDosColaboradores(collect([$joao->fresh()]), ...$out)); // os dias do cadastro dele mandam

        // A tela: abre no mês atual, com as abas de unidade, os setores e os gráficos.
        // Padrão: "Setor por" = centro de custo da máquina (selecionado no select).
        $this->actingAs($adm)->get('/oee/ordens-de-servico/indicadores')->assertOk()
            ->assertSee('<option value="centro_custo" selected>', false)->assertSee('Sem centro de custo')
            ->assertSee('data-ind-maquina', false)->assertDontSee('máquina(s):');
        $this->get('/oee/ordens-de-servico/indicadores?setor=linha')->assertOk()
            ->assertSee('Indicadores da manutenção')->assertSee('01/10/2026 a 31/10/2026')->assertSee('Injeção')->assertSee('INJ-031')
            ->assertSee('Tempo de atendimento por área executante')->assertSee('Meta 1:00')->assertSee('Distribuição das horas por área')
            ->assertSee('class="ind-meses"', false)
            // Legenda da rosca: a descrição da máquina (a mesma da tabela), com "código – descrição" na dica.
            ->assertSee('<span class="ind-rosca-nome">Injetora 31</span>', false)->assertSee('title="INJ-031 – Injetora 31"', false);
        $this->get('/oee/ordens-de-servico/indicadores?setor=planta')->assertOk()->assertSee('Fábrica');
        $this->get('/oee/ordens-de-servico/indicadores?setor=centro_custo')->assertOk();
        // Setor por edificação (09/12/2026): a Injeção está no Galpão 01; a Montagem ainda sem edificação.
        $this->get('/oee/ordens-de-servico/indicadores?setor=edificacao')->assertOk()->assertSee('Galpão 01')->assertSee('Sem edificação')
            ->assertSee('<option value="edificacao" selected>Edificação da máquina</option>', false);
        $this->get('/oee/ordens-de-servico/indicadores?de=2026-09-01&ate=2026-09-30')->assertOk()->assertSee('01/09/2026 a 30/09/2026');

        // 17/12/2026: % das horas do setor (período 240 de 270), mês anterior ao do "Até" (setembro: 90 de 90 = 100%) e a
        // parte no ano anterior (2025 sem horas = sem %).
        $this->assertEqualsWithDelta(240 / 270, $inj['pct'], 0.0001);
        $this->assertSame(90, $inj['mes_anterior']);
        $this->assertEqualsWithDelta(1.0, $inj['mes_anterior_pct'], 0.0001);
        $this->assertNull($inj['ano_anterior_pct']);
        $this->assertSame(['set/2026', 2025], [$dados['mes_anterior'], $dados['ano_anterior']]);

        // "Retirar aprendizes" (17/12/2026): aprendiz = mantenedor da área SENAI. Ele apontou 50 min numa OS da Elétrica
        // feita só por ele.
        $senai = AreaExecutante::create(['codigo' => 'SEN', 'nome' => 'SENAI', 'unidade' => 'manutencao']);
        $aprendiz = Mantenedor::create(['nome' => 'Aprendiz', 'unidade' => 'manutencao'] + $this->jornadaGravada());
        $aprendiz->definirAreas([$eletrica->id, $senai->id]);
        $soDele = $os($mmi, 'Feita pelo aprendiz', '2026-10-21 08:00', null);
        $ap($soDele, $aprendiz, '2026-10-21 09:00', 50);
        $periodo = [CarbonImmutable::parse('2026-10-01', config('oee.fuso_exibicao')), CarbonImmutable::parse('2026-10-31', config('oee.fuso_exibicao'))];
        $com = app(IndicadoresManutencao::class)->dados($adm->fresh(), 'manutencao', ...$periodo, setorPor: 'linha');
        $sem = app(IndicadoresManutencao::class)->dados($adm->fresh(), 'manutencao', ...$periodo, setorPor: 'linha',
            opcoes: ['setor_aprendizes' => true, 'tempo_aprendizes' => true, 'dist_aprendizes' => true]);
        $this->assertSame(80, $com['setores']->firstWhere('nome', 'Montagem')['minutos']);
        $this->assertSame(30, $sem['setores']->firstWhere('nome', 'Montagem')['minutos']);
        $eleCom = $com['distribuicao']->first(fn ($d) => (int) $d['area']->id === (int) $eletrica->id);
        $eleSem = $sem['distribuicao']->first(fn ($d) => (int) $d['area']->id === (int) $eletrica->id);
        $this->assertSame([2, 4, 260], [$eleCom['colaboradores'], $eleCom['os'], $eleCom['horas_homem']]);
        $this->assertSame([1, 3, 210], [$eleSem['colaboradores'], $eleSem['os'], $eleSem['horas_homem']]);
        // O card da área dos aprendizes fica com os próprios dados.
        $this->assertSame(1, $sem['distribuicao']->first(fn ($d) => (int) $d['area']->id === (int) $senai->id)['colaboradores']);
        // Só máquina parada nas horas por setor.
        $soDele->forceFill(['maquina_parada' => false])->saveQuietly();
        $parada = app(IndicadoresManutencao::class)->dados($adm->fresh(), 'manutencao', ...$periodo, setorPor: 'linha', opcoes: ['setor_parada' => true]);
        $this->assertSame(30, $parada['setores']->firstWhere('nome', 'Montagem')['minutos']);
        $this->get('/oee/ordens-de-servico/indicadores?setor_aprendizes=1&aprendizes=1&dist_aprendizes=0&setor_parada=1')->assertOk()
            ->assertSee('Retirar aprendizes')->assertSee('Horas (%) set/2026')->assertSee('Média 2025')->assertSee('ind-neon', false);

        // Sem a permissão: proibido.
        $sol->definirPerfis(['solicitante_manutencao']);
        $this->actingAs($sol->fresh())->get('/oee/ordens-de-servico/indicadores')->assertForbidden();
    }
}

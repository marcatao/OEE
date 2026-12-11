<?php

namespace Tests\Feature;

use App\Models\Calendario;
use App\Models\DispositivoIot;
use App\Models\Linha;
use App\Models\Manutencao\AreaExecutante;
use App\Models\Manutencao\Mantenedor;
use App\Models\Maquina;
use App\Models\Planta;
use App\Models\Usuario;
use App\Services\Calendario\DiasUteis;
use App\Services\Calendario\Feriados;
use App\Services\Manutencao\HorasManutencao;
use App\Support\JornadaSemanal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Calendários de dias úteis (Administração › Calendários), máquinas e mantenedores. */
class CalendarioTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(array $perfis, string $email): Usuario
    {
        $u = Usuario::create(['entra_oid' => "oid-{$email}", 'nome' => ucfirst(strtok($email, '@')), 'email' => $email]);
        $u->definirPerfis($perfis);

        return $u->fresh();
    }

    private function diasUteisPadrao(int $ano, array $feriados): int
    {
        $total = 0;
        for ($d = CarbonImmutable::create($ano, 1, 1); $d->year === $ano; $d = $d->addDay()) {
            $total += ($d->dayOfWeekIso <= 5 && ! isset($feriados[$d->format('Y-m-d')])) ? 1 : 0;
        }

        return $total;
    }

    public function test_feriados_nacionais_sp_e_sao_bernardo(): void
    {
        $f = app(Feriados::class)->doAno(2026);
        $this->assertSame('2026-04-05', Feriados::pascoa(2026)->format('Y-m-d'));
        $this->assertSame('2027-03-28', Feriados::pascoa(2027)->format('Y-m-d'));
        foreach (['2026-01-01', '2026-02-16', '2026-02-17', '2026-04-03', '2026-04-21', '2026-05-01', '2026-06-04', '2026-07-09',
            '2026-08-20', '2026-09-07', '2026-10-12', '2026-11-02', '2026-11-15', '2026-11-20', '2026-12-25'] as $data) {
            $this->assertArrayHasKey($data, $f, $data);
        }
        $this->assertSame('Aniversário de São Bernardo do Campo', $f['2026-08-20']);
    }

    public function test_cria_calendario_com_feriados_e_edita_os_dias(): void
    {
        $this->actingAs($this->usuario(['admin_producao'], 'adm@empresa.com'));
        $this->get('/oee/integra')->assertSee('Calendários');
        $this->get('/oee/admin/calendarios')->assertOk();
        $this->post('/oee/admin/calendarios', ['nome' => 'Padrão Manutenção', 'ano' => 2026, 'unidade' => 'manutencao'])->assertRedirect();
        $c = Calendario::sole();
        $this->assertSame(15, $c->dias()->count());
        $esperado = $this->diasUteisPadrao(2026, app(Feriados::class)->doAno(2026));

        $this->get("/oee/admin/calendarios/{$c->id}")->assertOk()->assertSee('Dezembro')->assertSee('data-dia="2026-08-20"', false)
            ->assertSee('cal-feriado', false)->assertSee($esperado.'</strong> dias úteis', false);

        // Ponte na sexta depois de Corpus Christi; compensação num sábado; voltar ao padrão.
        $this->postJson("/oee/admin/calendarios/{$c->id}/dia", ['data' => '2026-06-05', 'tipo' => 'ponte', 'descricao' => 'Ponte de Corpus Christi'])
            ->assertOk()->assertJson(['util' => false, 'tipo' => 'ponte', 'resumo' => ['total' => $esperado - 1]]);
        $this->postJson("/oee/admin/calendarios/{$c->id}/dia", ['data' => '2026-06-13', 'tipo' => 'compensacao'])
            ->assertJson(['util' => true, 'resumo' => ['total' => $esperado]]);
        $this->postJson("/oee/admin/calendarios/{$c->id}/dia", ['data' => '2026-06-05', 'tipo' => ''])->assertJson(['util' => true, 'tipo' => null]);
        $this->postJson("/oee/admin/calendarios/{$c->id}/dia", ['data' => '2027-01-04', 'tipo' => 'ponte'])->assertUnprocessable(); // outro ano
        $this->postJson("/oee/admin/calendarios/{$c->id}/dia", ['data' => '2026-01-05', 'tipo' => 'xyz'])->assertUnprocessable();

        // Escala da semana (09/12/2026): nasce segunda a sexta; "Salvar dados" com terça a sábado = sábados úteis e
        // segundas não no ano inteiro, mantendo os feriados e o ajuste (compensação em 13/06, um sábado).
        $this->assertSame('12345', $c->fresh()->diasSemana());
        $this->get("/oee/admin/calendarios/{$c->id}")->assertSee('name="dias_semana[]" value="6"', false)->assertSee('Padrão (segunda a sexta úteis)');
        $this->put("/oee/admin/calendarios/{$c->id}", ['nome' => 'Padrão Manutenção', 'unidade' => 'manutencao', 'ativo' => '1',
            'escala_semana' => '1', 'dias_semana' => ['2', '3', '4', '5', '6']])->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertSame(['23456', 'terça a sábado'], [$c->diasSemana(), $c->rotuloDiasSemana()]);
        $dias = app(DiasUteis::class);
        $this->assertTrue($dias->dia($c, '2026-06-20')['util']);   // sábado
        $this->assertFalse($dias->dia($c, '2026-06-22')['util']);  // segunda
        $this->assertFalse($dias->dia($c, '2026-04-21')['util']);  // Tiradentes (terça) continua feriado
        $this->assertSame(16, $c->dias()->count());               // nada reescrito: 15 feriados + a compensação
        $this->get("/oee/admin/calendarios/{$c->id}")->assertSee('Padrão (terça a sábado úteis)');
        $this->put("/oee/admin/calendarios/{$c->id}", ['nome' => 'Padrão Manutenção', 'unidade' => 'manutencao', 'ativo' => '1', 'escala_semana' => '1'])
            ->assertSessionHasErrors('dias_semana');
        // Calendário novo já com outra escala.
        $this->post('/oee/admin/calendarios', ['nome' => 'Sábados', 'ano' => 2026, 'unidade' => 'manutencao', 'escala_semana' => '1', 'dias_semana' => [2, 3, 4, 5, 6]])
            ->assertRedirect();
        $this->assertSame('23456', Calendario::where('nome', 'Sábados')->value('dias_semana'));

        // Cada unidade vê só os seus.
        $ti = Calendario::withoutGlobalScopes()->create(['nome' => 'TI', 'ano' => 2026, 'unidade' => 'tecnologia']);
        $this->get('/oee/admin/calendarios')->assertSee('Padrão Manutenção')->assertDontSee('>TI<', false);
        $this->get("/oee/admin/calendarios/{$ti->id}")->assertNotFound();
        $this->get('/oee/admin/calendarios')->assertOk();
    }

    public function test_maquina_e_mantenedor_precisam_de_calendario_para_ativar(): void
    {
        $this->actingAs($this->usuario(['admin_producao'], 'adm@empresa.com'));
        $c = app(DiasUteis::class)->criar(['nome' => 'Padrão', 'ano' => 2026, 'unidade' => 'manutencao']);
        $planta = Planta::create(['codigo' => 'P', 'nome' => 'Planta']);
        $linha = Linha::create(['planta_id' => $planta->id, 'codigo' => 'L', 'nome' => 'Linha']);
        $iot = DispositivoIot::create(['codigo' => 'S1', 'nome' => 'Sensor', 'tipo' => 'sensor', 'protocolo' => 'mqtt', 'ativo' => true]);
        $base = ['codigo' => 'INJ-01', 'nome' => 'Injetora', 'linha_id' => $linha->id, 'ativo' => '1',
            'iot1_dispositivo_id' => $iot->id, 'iot1_canal' => 'chd1_value', 'iot1_tipo' => 'producao'];

        $this->get('/oee/admin/maquinas/nova')->assertOk()->assertSee('Calendário e jornada')->assertSee('Padrão 2026');
        $this->post('/oee/admin/maquinas', $base)->assertSessionHasErrors(['calendario_id', 'dias']);
        $this->post('/oee/admin/maquinas', $base + ['calendario_id' => $c->id, 'dias' => [1, 2, 3, 4, 5, 6], 'jornada_inicio' => '06:00', 'jornada_fim' => '22:00'])
            ->assertSessionHasNoErrors();
        $m = Maquina::sole();
        $this->assertSame([$c->id, '123456', '06:00', '22:00'], [$m->calendario_id, $m->dias_semana, $m->jornada_inicio, $m->jornada_fim]);

        // Horário por dia da semana: sábado só de manhã; dia marcado sem horário = erro.
        $this->put("/oee/admin/maquinas/{$m->id}", $base + ['calendario_id' => $c->id, 'dias' => [1, 6],
            'horario' => [1 => ['inicio' => '06:00', 'fim' => '22:00'], 6 => ['inicio' => '', 'fim' => '']]])->assertSessionHasErrors('horario.6');
        $this->put("/oee/admin/maquinas/{$m->id}", $base + ['calendario_id' => $c->id, 'dias' => [1, 2, 3, 4, 5, 6],
            'horario' => [1 => ['inicio' => '06:00', 'fim' => '22:00'], 2 => ['inicio' => '06:00', 'fim' => '22:00'], 3 => ['inicio' => '06:00', 'fim' => '22:00'],
                4 => ['inicio' => '06:00', 'fim' => '22:00'], 5 => ['inicio' => '06:00', 'fim' => '18:00'], 6 => ['inicio' => '07:00', 'fim' => '11:00'],
                7 => ['inicio' => '08:00', 'fim' => '09:00']]])->assertSessionHasNoErrors();
        $m->refresh();
        $this->assertSame([1 => ['06:00', '22:00'], 2 => ['06:00', '22:00'], 3 => ['06:00', '22:00'], 4 => ['06:00', '22:00'], 5 => ['06:00', '18:00'], 6 => ['07:00', '11:00']],
            JornadaSemanal::de($m)); // domingo desmarcado não grava
        $this->assertSame('123456', $m->dias_semana);
        $this->assertSame('Seg–Qui 06:00–22:00 · Sex 06:00–18:00 · Sáb 07:00–11:00', JornadaSemanal::texto(JornadaSemanal::de($m)));
        $this->get("/oee/admin/maquinas/{$m->id}/editar")->assertOk()->assertSee('name="turno[6][1][fim]" value="11:00"', false);

        // A máquina entende os dias úteis: trabalha no sábado (dias dela), não no feriado; compensação num domingo, sim.
        $dias = app(DiasUteis::class);
        $this->assertTrue($dias->trabalha($m, '2026-06-06'));   // sábado
        $this->assertFalse($dias->trabalha($m, '2026-06-07'));  // domingo
        $this->assertFalse($dias->trabalha($m, '2026-06-04'));  // Corpus Christi
        $c->dias()->create(['data' => '2026-06-07', 'tipo' => 'compensacao']);
        $this->assertTrue($dias->trabalha($m, '2026-06-07'));

        // Mantenedor: calendário obrigatório para ativar.
        $area = AreaExecutante::create(['codigo' => 'MEC', 'nome' => 'Mecânica', 'unidade' => 'manutencao', 'ativo' => true]);
        $maria = $this->usuario(['mantenedor_producao'], 'maria@empresa.com');
        $dadosM = ['unidade' => 'manutencao', 'usuario_id' => $maria->id, 'jornada_inicio' => '07:00', 'jornada_fim' => '17:00',
            'intervalo_min' => 60, 'dias' => [1, 2, 3, 4, 5], 'areas' => [$area->id], 'ativo' => '1'];
        $this->get('/oee/ordens-de-servico/cadastros/mantenedores/novo')->assertOk()->assertSee('Padrão 2026');
        $this->post('/oee/ordens-de-servico/cadastros/mantenedores', $dadosM + ['calendario_id' => ''])->assertSessionHasErrors('calendario_id');
        $this->post('/oee/ordens-de-servico/cadastros/mantenedores', $dadosM + ['calendario_id' => $c->id])->assertSessionHasNoErrors();
        $this->assertSame($c->id, Mantenedor::sole()->calendario_id);
        // Mantenedor com horário diferente na sexta: a sexta conta 07:00–16:00 nas horas normais.
        $mant = Mantenedor::sole();
        $this->put("/oee/ordens-de-servico/cadastros/mantenedores/{$mant->id}", ['calendario_id' => $c->id, 'jornada_inicio' => null, 'jornada_fim' => null,
            'horario' => [1 => ['inicio' => '07:00', 'fim' => '17:00'], 5 => ['inicio' => '07:00', 'fim' => '16:00']], 'dias' => [1, 5]] + $dadosM)
            ->assertSessionHasNoErrors();
        $h = HorasManutencao::de($mant->fresh());
        $fuso = HorasManutencao::fuso();
        $this->assertSame(['normais' => 60, 'extras' => 60],
            $h->dividir(CarbonImmutable::parse('2026-06-12 15:00', $fuso), CarbonImmutable::parse('2026-06-12 17:00', $fuso))); // sexta
        $this->assertSame(['normais' => 120, 'extras' => 0],
            $h->dividir(CarbonImmutable::parse('2026-06-08 15:00', $fuso), CarbonImmutable::parse('2026-06-08 17:00', $fuso))); // segunda
        $this->assertSame(510, $h->minutosPorDia()); // (540 + 480) ÷ 2

        // Próximo ano: cria o de 2027 com os feriados e leva máquinas e mantenedores.
        $this->post("/oee/admin/calendarios/{$c->id}/proximo-ano", ['mover' => '1'])->assertRedirect();
        $novo = Calendario::where('ano', 2027)->sole();
        $this->assertSame([$novo->id, $novo->id], [$m->fresh()->calendario_id, Mantenedor::sole()->calendario_id]);
        $this->assertTrue($novo->dias()->whereDate('data', '2027-03-26')->exists()); // Sexta-feira Santa de 2027
    }
}

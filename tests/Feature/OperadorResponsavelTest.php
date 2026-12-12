<?php

namespace Tests\Feature;

use App\Models\ApontamentoEstado;
use App\Models\Calendario;
use App\Models\Legenda;
use App\Models\Linha;
use App\Models\Maquina;
use App\Models\Operador;
use App\Models\OrdemProducao;
use App\Models\PeriodoOperador;
use App\Models\Planta;
use App\Models\Usuario;
use App\Services\Aplicativo\LoginAplicativo;
use App\Services\OperadorResponsavel;
use App\Services\SituacaoMaquina;
use App\Support\JornadaSemanal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CalendarioDeTeste;
use Tests\Concerns\IotDeTeste;
use Tests\TestCase;

/** Operador responsável pela produção: assume ao apontar, indicação manual, fim do turno, troca de OP, linha do tempo. */
class OperadorResponsavelTest extends TestCase
{
    use CalendarioDeTeste;
    use IotDeTeste;
    use RefreshDatabase;

    private const VERIFICADOR = 'segredo-do-app-com-pelo-menos-quarenta-e-tres-caracteres-123';

    protected Maquina $maquina;

    protected Legenda $produzindo;

    protected OrdemProducao $op1;

    protected OrdemProducao $op2;

    protected Usuario $ana;

    protected Usuario $beto;

    protected Usuario $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $planta = Planta::create(['codigo' => 'P', 'nome' => 'Planta']);
        $linha = Linha::create(['planta_id' => $planta->id, 'codigo' => 'L', 'nome' => 'Linha 1']);
        $this->maquina = Maquina::create(['codigo' => 'INJ-01', 'nome' => 'Injetora 01', 'linha_id' => $linha->id, 'ativo' => true]
            + $this->jornadaGravada() + $this->iotGravado()); // seg–sex 06:00–22:00
        $this->produzindo = Legenda::create(['codigo' => '1', 'descricao' => 'Produzindo', 'tipo' => 'produzindo', 'cor' => '#2e7d32']);
        $this->op1 = OrdemProducao::create(['numero' => '00010001001', 'c2_num' => '000100', 'c2_item' => '01', 'c2_sequen' => '001',
            'c2_produto' => 'PA1', 'c2_datrf' => '', 'status' => 'aberta', 'd_e_l_e_t_' => ' ', 'r_e_c_n_o_' => 1, 'c2_quant' => 1000]);
        $this->op2 = OrdemProducao::create(['numero' => '00020001001', 'c2_num' => '000200', 'c2_item' => '01', 'c2_sequen' => '001',
            'c2_produto' => 'PA2', 'c2_datrf' => '', 'status' => 'aberta', 'd_e_l_e_t_' => ' ', 'r_e_c_n_o_' => 2]);

        $this->ana = $this->usuario('ana', 'Ana Operadora', ['operador']);
        $this->beto = $this->usuario('beto', 'Beto Operador', ['operador']);
        $this->admin = $this->usuario('adm', 'Admin Produção', ['admin_producao']);
        // Produção › Operadores (12/12/2026): só os cadastrados são operadores; mesmo turno da máquina (seg–sex 06:00–22:00).
        $this->cadastrar($this->ana);
        $this->cadastrar($this->beto);
        $this->travar('2026-11-17 10:00'); // terça, dentro do turno
    }

    private function cadastrar(Usuario $u, string $de = '06:00', string $ate = '22:00', array $extra = []): Operador
    {
        $turnos = [];
        foreach ([1, 2, 3, 4, 5] as $d) {
            $turnos[$d] = [1 => [$de, $ate]];
        }

        return Operador::create(['usuario_id' => $u->id, 'nome' => $u->nome, 'unidade' => 'manutencao', 'ativo' => true]
            + JornadaSemanal::colunasDosTurnos($turnos) + $extra);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function usuario(string $oid, string $nome, array $perfis): Usuario
    {
        $u = Usuario::create(['entra_oid' => $oid, 'nome' => $nome, 'email' => "{$oid}@alumbra.com.br", 'perfil' => 'operador']);
        $u->definirPerfis($perfis);

        return $u->fresh();
    }

    private function travar(string $local): void
    {
        Carbon::setTestNow(Carbon::parse($local, config('oee.fuso_exibicao'))->utc());
    }

    protected function apontar(?Usuario $quem, ?OrdemProducao $op = null, ?Carbon $inicio = null): ApontamentoEstado
    {
        $quem ? Auth::login($quem) : Auth::logout();
        $ap = ApontamentoEstado::create(['maquina_id' => $this->maquina->id, 'legenda_id' => $this->produzindo->id,
            'ordem_producao_id' => ($op ?? $this->op1)->id, 'inicio' => $inicio ?? now()]);
        app(SituacaoMaquina::class)->aplicar($ap); // como os controladores: a máquina passa a ter a OP do apontamento
        Auth::logout();

        return $ap->fresh();
    }

    private function atual(): ?PeriodoOperador
    {
        return app(OperadorResponsavel::class)->atual($this->maquina->fresh());
    }

    public function test_quem_faz_o_primeiro_apontamento_assume_ate_o_fim_do_turno(): void
    {
        $ap = $this->apontar($this->ana);

        $p = $this->atual();
        $this->assertSame((int) $this->ana->id, (int) $p->usuario_id);
        $this->assertSame(PeriodoOperador::AUTOMATICO, $p->origem);
        $this->assertSame('2026-11-17 22:00', $p->fim->setTimezone(config('oee.fuso_exibicao'))->format('Y-m-d H:i'));
        $this->assertSame((int) $this->ana->id, (int) $ap->operador_responsavel_id);
        $this->assertSame((int) $this->ana->id, (int) $ap->criado_por_id);
    }

    public function test_outro_usuario_editando_ou_apontando_nao_troca_o_responsavel(): void
    {
        $ap = $this->apontar($this->ana);
        $this->travar('2026-11-17 11:00');

        Auth::login($this->beto);
        $ap->update(['observacao' => 'Beto mexeu']);
        Auth::logout();
        $novo = $this->apontar($this->beto);

        $this->assertSame((int) $this->ana->id, (int) $this->atual()->usuario_id);
        $this->assertSame((int) $this->ana->id, (int) $ap->fresh()->operador_responsavel_id);
        $this->assertSame((int) $this->beto->id, (int) $ap->fresh()->atualizado_por_id); // quem alterou continua gravado
        $this->assertSame((int) $this->ana->id, (int) $novo->operador_responsavel_id);
        $this->assertSame(1, PeriodoOperador::count());
    }

    public function test_quem_nao_e_operador_nao_assume(): void
    {
        $ap = $this->apontar($this->admin);

        $this->assertNull($this->atual());
        $this->assertNull($ap->operador_responsavel_id);
    }

    public function test_indicacao_manual_fica_e_o_apontamento_em_aberto_acompanha(): void
    {
        $aberto = $this->apontar($this->ana);
        app(OperadorResponsavel::class)->indicar($this->maquina->fresh(), $this->beto, $this->admin);

        $p = $this->atual();
        $this->assertSame([(int) $this->beto->id, PeriodoOperador::MANUAL], [(int) $p->usuario_id, $p->origem]);
        $this->assertSame('Indicado por Admin Produção', $p->rotuloOrigem());
        $this->assertSame((int) $this->beto->id, (int) $aberto->fresh()->operador_responsavel_id);

        // A Ana edita e aponta de novo: o indicado continua.
        $this->travar('2026-11-17 12:00');
        $novo = $this->apontar($this->ana);
        $this->assertSame((int) $this->beto->id, (int) $this->atual()->usuario_id);
        $this->assertSame((int) $this->beto->id, (int) $novo->operador_responsavel_id);

        // Deixar sem responsável: o próximo apontamento de um operador assume de novo.
        app(OperadorResponsavel::class)->indicar($this->maquina->fresh(), null, $this->admin);
        $this->assertNull($this->atual());
        $this->travar('2026-11-17 12:30');
        $this->apontar($this->ana);
        $this->assertSame((int) $this->ana->id, (int) $this->atual()->usuario_id);
    }

    public function test_quem_nao_tem_o_perfil_operador_nao_pode_ser_indicado(): void
    {
        $this->expectException(ValidationException::class);
        app(OperadorResponsavel::class)->indicar($this->maquina, $this->admin, $this->admin);
    }

    public function test_no_fim_do_turno_volta_a_ficar_sem_responsavel(): void
    {
        $this->apontar($this->ana);
        $this->travar('2026-11-17 21:59');
        $this->assertNotNull($this->atual());

        $this->travar('2026-11-17 22:00');
        $this->assertNull($this->atual());

        // Dia seguinte: o primeiro operador a apontar assume o turno novo.
        $this->travar('2026-11-18 06:10');
        $this->assertNull($this->atual());
        $ap = $this->apontar($this->beto);
        $this->assertSame((int) $this->beto->id, (int) $this->atual()->usuario_id);
        $this->assertSame((int) $this->beto->id, (int) $ap->operador_responsavel_id);
    }

    public function test_trocar_a_op_deixa_a_op_nova_sem_responsavel_ate_alguem_apontar(): void
    {
        $this->apontar($this->ana);
        $this->assertSame((int) $this->op1->id, (int) $this->maquina->fresh()->ordem_producao_id);

        $this->travar('2026-11-17 11:00');
        $ap = $this->apontar(null, $this->op2); // sem usuário (IoT ou troca automática)
        $this->assertSame((int) $this->op2->id, (int) $this->maquina->fresh()->ordem_producao_id);
        $this->assertNull($this->atual());
        $this->assertNull($ap->operador_responsavel_id);

        $this->travar('2026-11-17 11:30');
        $this->apontar($this->beto, $this->op2);
        $this->assertSame([(int) $this->beto->id, (int) $this->op2->id], [(int) $this->atual()->usuario_id, (int) $this->atual()->ordem_producao_id]);
    }

    public function test_apontamento_sem_usuario_recebe_o_responsavel_da_vez(): void
    {
        $this->apontar($this->ana);
        $this->travar('2026-11-17 10:30');

        $iot = $this->apontar(null); // IoT
        $this->assertSame((int) $this->ana->id, (int) $iot->operador_responsavel_id);
    }

    public function test_linha_do_tempo_da_op_reparte_os_trechos_pelos_operadores(): void
    {
        $ap = $this->apontar($this->ana, inicio: now());
        $this->travar('2026-11-17 12:00');
        app(OperadorResponsavel::class)->indicar($this->maquina->fresh(), $this->beto, $this->admin);
        DB::table('apontamentos_estado')->where('id', $ap->id)->update(['pecas' => 400]); // peças do IoT
        $this->travar('2026-11-17 14:00');

        $linha = app(OperadorResponsavel::class)->linhaDoTempo($this->op1->fresh());
        $this->assertCount(2, $linha['trechos']);
        [$t1, $t2] = $linha['trechos'];
        $this->assertSame([(int) $this->ana->id, 7200], [$t1['usuario_id'], $t1['segundos']]);
        $this->assertSame([(int) $this->beto->id, 7200, true], [$t2['usuario_id'], $t2['segundos'], $t2['em_aberto']]);
        $this->assertEqualsWithDelta(200, $t1['pecas'], 0.01);
        $this->assertCount(2, $linha['resumo']);
    }

    public function test_tela_da_op_mostra_e_indica_o_operador(): void
    {
        $this->apontar($this->ana);
        $this->travar('2026-11-17 10:30');

        $this->actingAs($this->admin)->get(route('ordens-producao.show', $this->op1))->assertOk()
            ->assertSee('Operadores')->assertSee('Ana Operadora')->assertSee('Linha do tempo');

        $this->post(route('ordens-producao.operador', $this->op1), ['maquina_id' => $this->maquina->id, 'usuario_id' => $this->beto->id])
            ->assertRedirect()->assertSessionHas('ok');
        $this->assertSame((int) $this->beto->id, (int) $this->atual()->usuario_id);

        // máquina que não está com a OP: recusado
        $this->post(route('ordens-producao.operador', $this->op2), ['maquina_id' => $this->maquina->id, 'usuario_id' => $this->ana->id])
            ->assertSessionHas('erro');
        $this->assertSame((int) $this->beto->id, (int) $this->atual()->usuario_id);
    }

    public function test_sem_a_permissao_de_apontamentos_nao_indica(): void
    {
        $this->apontar($this->ana);
        $semPermissao = $this->usuario('sp', 'Sem permissão', ['solicitante_manutencao']);

        $this->actingAs($semPermissao)->post(route('ordens-producao.operador', $this->op1),
            ['maquina_id' => $this->maquina->id, 'usuario_id' => $this->beto->id])->assertForbidden();
        $this->assertSame((int) $this->ana->id, (int) $this->atual()->usuario_id);
    }

    public function test_aplicativo_mostra_lista_e_indica_o_operador(): void
    {
        $login = app(LoginAplicativo::class);
        $token = $login->trocarCodigo($login->criarCodigo(tap($this->beto, fn ($u) => $u->forceFill(['permite_app' => true])->save()), LoginAplicativo::desafioDe(self::VERIFICADOR)), self::VERIFICADOR, null, null)['token'];
        $api = fn (string $metodo, string $url, array $dados = []) => $this->json($metodo, '/oee/api/app/'.$url, $dados, ['Authorization' => 'Bearer '.$token]);
        $this->apontar($this->ana);

        $detalhe = $api('GET', "maquinas/{$this->maquina->id}")->assertOk()->json();
        $this->assertTrue($detalhe['pode_indicar_operador']);
        $this->assertSame('Ana Operadora', $detalhe['operador_responsavel']['nome']);
        $this->assertFalse($detalhe['operador_responsavel']['eu']);
        $this->assertSame('Ana Operadora', $api('GET', 'maquinas')->assertOk()->json('maquinas.0.operador_responsavel.nome'));

        $nomes = array_column($api('GET', "maquinas/{$this->maquina->id}/operadores")->assertOk()->json('operadores'), 'nome');
        $this->assertSame('Beto Operador', $nomes[0]); // quem está logado primeiro
        $this->assertContains('Ana Operadora', $nomes);
        $this->assertNotContains('Admin Produção', $nomes);

        $r = $api('POST', "maquinas/{$this->maquina->id}/operador", ['usuario_id' => $this->beto->id])->assertOk();
        $this->assertTrue($r->json('operador_responsavel.eu'));
        $this->assertSame('manual', $r->json('operador_responsavel.origem'));

        $api('POST', "maquinas/{$this->maquina->id}/operador", ['usuario_id' => $this->admin->id])->assertUnprocessable();
        $api('POST', "maquinas/{$this->maquina->id}/operador", ['usuario_id' => null])->assertOk()
            ->assertJsonPath('operador_responsavel', null);
    }

    private function formulario(array $extra = []): array
    {
        return $extra + ['maquina_id' => $this->maquina->id, 'legenda_id' => $this->produzindo->id, 'dia' => '2026-11-17',
            'hora_inicio' => '10:00:00', 'ordem_producao' => $this->op1->numero];
    }

    public function test_formulario_tem_o_operador_opcional_e_em_branco_segue_a_regra_automatica(): void
    {
        $this->actingAs($this->admin)->get(route('apontamentos.create', ['maquina_id' => $this->maquina->id]))->assertOk()
            ->assertSee('Operador responsável')->assertSee('Automático (quem apontar primeiro no turno)')->assertSee('Ana Operadora')
            ->assertDontSee('>Admin Produção</option>', false);

        $this->post('/oee/producao/apontamentos', $this->formulario())->assertSessionHasNoErrors();
        $this->assertNull($this->atual()); // o administrador não é operador: ninguém assume
        $this->assertNull(ApontamentoEstado::sole()->operador_responsavel_id);
    }

    public function test_operador_informado_no_apontamento_em_aberto_vira_o_responsavel(): void
    {
        $this->actingAs($this->admin)->post('/oee/producao/apontamentos', $this->formulario(['operador_responsavel_id' => $this->beto->id]))
            ->assertSessionHasNoErrors();

        $ap = ApontamentoEstado::sole();
        $this->assertSame((int) $this->beto->id, (int) $ap->operador_responsavel_id);
        $p = $this->atual();
        $this->assertSame([(int) $this->beto->id, PeriodoOperador::MANUAL], [(int) $p->usuario_id, $p->origem]);
    }

    public function test_operador_informado_num_apontamento_encerrado_so_fica_nele(): void
    {
        $antigo = ApontamentoEstado::create(['maquina_id' => $this->maquina->id, 'legenda_id' => $this->produzindo->id,
            'ordem_producao_id' => $this->op1->id, 'inicio' => now()->subHours(3), 'fim' => now()->subHours(2)]); // 07:00–08:00
        $this->travar('2026-11-17 10:00');
        $this->apontar($this->ana); // Ana responsável, apontamento em aberto desde 10:00
        $this->travar('2026-11-17 12:00');

        $this->actingAs($this->admin)->put(route('apontamentos.update', $antigo), $this->formulario(['hora_inicio' => '07:00:00',
            'hora_fim' => '08:00:00', 'operador_responsavel_id' => $this->beto->id]))->assertSessionHasNoErrors();

        $this->assertSame((int) $this->beto->id, (int) $antigo->fresh()->operador_responsavel_id);
        $this->assertSame((int) $this->ana->id, (int) $this->atual()->usuario_id); // a máquina continua com a Ana
    }

    public function test_editar_sem_mexer_no_operador_nao_indica_de_novo_depois_do_turno(): void
    {
        $ap = $this->apontar($this->ana);
        $this->travar('2026-11-17 22:30'); // o turno acabou: a máquina fica sem responsável
        $this->assertNull($this->atual());

        $this->actingAs($this->admin)->put(route('apontamentos.update', $ap), $this->formulario([
            'observacao' => 'só a observação', 'operador_responsavel_id' => $this->ana->id]))->assertSessionHasNoErrors();
        $this->assertNull($this->atual());
        $this->assertSame((int) $this->ana->id, (int) $ap->fresh()->operador_responsavel_id);
    }

    public function test_operador_informado_invalido_e_recusado(): void
    {
        $this->actingAs($this->admin)->post('/oee/producao/apontamentos', $this->formulario(['operador_responsavel_id' => $this->admin->id]))
            ->assertSessionHasErrors('operador_responsavel_id');
        $this->assertSame(0, ApontamentoEstado::count());
    }

    public function test_aplicativo_informa_o_operador_junto_com_o_motivo_e_a_op(): void
    {
        $login = app(LoginAplicativo::class);
        $token = $login->trocarCodigo($login->criarCodigo(tap($this->beto, fn ($u) => $u->forceFill(['permite_app' => true])->save()), LoginAplicativo::desafioDe(self::VERIFICADOR)), self::VERIFICADOR, null, null)['token'];
        $api = fn (string $metodo, string $url, array $dados = []) => $this->json($metodo, '/oee/api/app/'.$url, $dados, ['Authorization' => 'Bearer '.$token]);
        $parada = Legenda::create(['codigo' => '10', 'descricao' => 'Quebra', 'tipo' => 'parada', 'cor' => '#d97706']);
        $semMotivo = Legenda::create(['codigo' => '98', 'descricao' => 'Parada sem motivo', 'tipo' => 'parada', 'cor' => '#b42318']);
        $this->apontar($this->ana);
        $this->travar('2026-11-17 11:00');
        Auth::logout();
        $ap = ApontamentoEstado::create(['maquina_id' => $this->maquina->id, 'legenda_id' => $semMotivo->id,
            'ordem_producao_id' => $this->op1->id, 'inicio' => now()]);

        // Operador inválido: recusado sem trocar o motivo.
        $api('POST', "apontamentos/{$ap->id}/motivo", ['legenda_id' => $parada->id, 'operador_id' => $this->admin->id])
            ->assertUnprocessable()->assertJsonValidationErrors('operador_id');
        $this->assertSame((int) $semMotivo->id, (int) $ap->fresh()->legenda_id);

        $this->assertSame((int) $this->ana->id, (int) $this->atual()->usuario_id);

        // Informado: o apontamento em aberto e a máquina passam para o Beto.
        $api('POST', "apontamentos/{$ap->id}/motivo", ['legenda_id' => $parada->id, 'operador_id' => $this->beto->id])
            ->assertOk()->assertJsonPath('operador_responsavel.nome', 'Beto Operador');
        $this->assertSame((int) $this->beto->id, (int) $ap->fresh()->operador_responsavel_id);

        // Detalhe do apontamento traz o id do operador.
        $api('GET', "apontamentos/{$ap->id}")->assertOk()->assertJsonPath('operador_responsavel_id', (int) $this->beto->id);
    }

    public function test_operador_sem_cadastro_nao_assume_nem_aparece_na_lista(): void
    {
        $carla = $this->usuario('carla', 'Carla Operadora', ['operador']);
        $this->apontar($carla);
        $this->assertNull($this->atual());

        $nomes = app(OperadorResponsavel::class)->operadoresPara($this->maquina)->pluck('nome')->all();
        $this->assertSame(['Ana Operadora', 'Beto Operador'], $nomes);

        Operador::where('usuario_id', $this->beto->id)->update(['ativo' => false]);
        $this->assertSame(['Ana Operadora'], app(OperadorResponsavel::class)->operadoresPara($this->maquina)->pluck('nome')->all());
    }

    public function test_responsabilidade_acaba_no_fim_do_turno_do_operador(): void
    {
        Operador::where('usuario_id', $this->ana->id)->delete();
        $this->cadastrar($this->ana, '06:00', '14:00');

        $this->apontar($this->ana);
        $this->assertSame('2026-11-17 14:00', $this->atual()->fim->setTimezone(config('oee.fuso_exibicao'))->format('Y-m-d H:i'));
        $this->travar('2026-11-17 14:00');
        $this->assertNull($this->atual()); // a máquina ainda trabalha até 22:00, mas o turno da Ana acabou
    }

    public function test_apontando_um_pouco_antes_do_turno_vale_o_turno_que_vai_comecar(): void
    {
        Operador::where('usuario_id', $this->beto->id)->delete();
        $this->cadastrar($this->beto, '14:00', '22:00');
        $this->travar('2026-11-17 13:00');

        $this->apontar($this->beto);
        $this->assertSame('2026-11-17 22:00', $this->atual()->fim->setTimezone(config('oee.fuso_exibicao'))->format('Y-m-d H:i'));
    }

    public function test_tela_de_operadores_cadastra_com_turnos(): void
    {
        $carla = $this->usuario('carla', 'Carla Operadora', ['operador']);
        $cal = Calendario::create(['unidade' => 'manutencao', 'nome' => 'Fábrica', 'ano' => 2026, 'ativo' => true]);

        $this->actingAs($this->admin)->get(route('operadores.index'))->assertOk()->assertSee('Ana Operadora')->assertSee('Novo operador');
        $this->actingAs($this->admin)->post(route('operadores.store'), [
            'usuario_id' => $carla->id, 'unidade' => 'manutencao', 'matricula' => '123', 'intervalo_min' => 60,
            'calendario_id' => $cal->id, 'ativo' => 1, 'dias' => [1, 2],
            'turno' => [1 => [1 => ['inicio' => '05:00', 'fim' => '13:00']], 2 => [1 => ['inicio' => '05:00', 'fim' => '13:00']]],
        ])->assertRedirect(route('operadores.index'))->assertSessionHasNoErrors();

        $o = Operador::where('usuario_id', $carla->id)->firstOrFail();
        $this->assertSame([1 => [1 => ['05:00', '13:00']], 2 => [1 => ['05:00', '13:00']]], JornadaSemanal::turnos($o));
        $this->assertTrue(app(OperadorResponsavel::class)->podeSerOperador($carla, $this->maquina));

        // sem calendário não ativa
        $this->actingAs($this->admin)->put(route('operadores.update', $o), [
            'usuario_id' => $carla->id, 'unidade' => 'manutencao', 'intervalo_min' => 60, 'ativo' => 1, 'dias' => [1],
            'turno' => [1 => [1 => ['inicio' => '05:00', 'fim' => '13:00']]],
        ])->assertSessionHasErrors('calendario_id');

        // o operador (sem administração) só consulta
        $this->actingAs($this->ana)->get(route('operadores.create'))->assertForbidden();
    }
}

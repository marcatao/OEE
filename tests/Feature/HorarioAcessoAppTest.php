<?php

namespace Tests\Feature;

use App\Models\Calendario;
use App\Models\Manutencao\Mantenedor;
use App\Models\Operador;
use App\Models\Usuario;
use App\Services\Aplicativo\HorarioAcessoApp;
use App\Services\Aplicativo\LoginAplicativo;
use App\Support\JornadaSemanal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Horário de acesso ao aplicativo (12/12/2026): só no turno com 2 h de tolerância, ou em dia de hora extra. */
class HorarioAcessoAppTest extends TestCase
{
    use RefreshDatabase;

    private const VERIFICADOR = 'segredo-do-celular-com-mais-de-quarenta-e-tres-caracteres-123';

    protected Usuario $ana;

    protected Operador $operador;

    protected Calendario $calendario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ana = Usuario::create(['entra_oid' => 'ana', 'nome' => 'Ana Operadora', 'email' => 'ana@alumbra.com.br', 'perfil' => 'operador', 'permite_app' => true]);
        $this->ana->definirPerfis(['operador']);
        $this->calendario = Calendario::create(['unidade' => 'manutencao', 'nome' => 'Fábrica', 'ano' => 2026, 'ativo' => true]);
        $turnos = [];
        foreach ([1, 2, 3, 4, 5] as $d) {
            $turnos[$d] = [1 => ['06:00', '14:00']];
        }
        $this->operador = Operador::create(['usuario_id' => $this->ana->id, 'nome' => 'Ana', 'unidade' => 'manutencao', 'ativo' => true,
            'calendario_id' => $this->calendario->id] + JornadaSemanal::colunasDosTurnos($turnos));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function travar(string $local): void
    {
        Carbon::setTestNow(Carbon::parse($local, config('oee.fuso_exibicao'))->utc());
    }

    private function permitido(Usuario $u): bool
    {
        return app(HorarioAcessoApp::class)->avaliar($u->fresh())['permitido'];
    }

    public function test_libera_no_turno_com_duas_horas_antes_e_depois(): void
    {
        $this->travar('2026-11-17 03:59'); // terça
        $this->assertFalse($this->permitido($this->ana));
        $this->travar('2026-11-17 04:00');
        $this->assertTrue($this->permitido($this->ana));
        $this->travar('2026-11-17 15:59');
        $this->assertTrue($this->permitido($this->ana));
        $this->travar('2026-11-17 16:00');
        $r = app(HorarioAcessoApp::class)->avaliar($this->ana->fresh());
        $this->assertFalse($r['permitido']);
        $this->assertStringContainsString('Libera de novo em 18/11 às 04:00', $r['mensagem']);
    }

    public function test_fim_de_semana_bloqueia_e_hora_extra_no_calendario_libera_o_dia_todo(): void
    {
        $this->travar('2026-11-21 10:00'); // sábado
        $this->assertFalse($this->permitido($this->ana));

        $this->calendario->dias()->create(['data' => '2026-11-21', 'tipo' => 'hora_extra', 'descricao' => 'Inventário']);
        $this->assertTrue($this->permitido($this->ana));
        $this->travar('2026-11-21 23:30');
        $this->assertTrue($this->permitido($this->ana));
    }

    public function test_quem_nao_tem_cadastro_ou_e_administrador_nao_tem_limite(): void
    {
        $this->travar('2026-11-21 23:00');
        $bia = Usuario::create(['entra_oid' => 'bia', 'nome' => 'Bia', 'email' => 'bia@alumbra.com.br', 'permite_app' => true]);
        $bia->definirPerfis(['operador']);
        $this->assertTrue($this->permitido($bia));

        $this->ana->definirPerfis(['operador', 'admin_producao']);
        $this->assertTrue($this->permitido($this->ana));
    }

    public function test_mantenedor_segue_o_turno_dele(): void
    {
        $joao = Usuario::create(['entra_oid' => 'joao', 'nome' => 'João', 'email' => 'joao@alumbra.com.br', 'permite_app' => true]);
        $joao->definirPerfis(['mantenedor_producao']);
        Mantenedor::create(['usuario_id' => $joao->id, 'nome' => 'João', 'unidade' => 'manutencao', 'ativo' => true,
            'calendario_id' => $this->calendario->id, 'intervalo_min' => 60] + JornadaSemanal::colunasDosTurnos([2 => [1 => ['22:00', '06:00']]]));

        $this->travar('2026-11-18 07:30'); // quarta: o turno de terça vira o dia (até 06:00 + 2 h)
        $this->assertTrue($this->permitido($joao));
        $this->travar('2026-11-18 08:00');
        $this->assertFalse($this->permitido($joao));
    }

    public function test_fora_do_horario_a_api_encerra_a_sessao_e_o_login_e_recusado(): void
    {
        $this->travar('2026-11-17 10:00');
        $login = app(LoginAplicativo::class);
        $token = $login->trocarCodigo($login->criarCodigo(tap($this->ana, fn ($u) => $u->forceFill(['permite_app' => true])->save()), LoginAplicativo::desafioDe(self::VERIFICADOR)), self::VERIFICADOR, null, null)['token'];
        $this->json('GET', '/oee/api/app/eu', [], ['Authorization' => 'Bearer '.$token])->assertOk()
            ->assertJsonPath('horario_acesso.limitado', true)->assertJsonPath('horario_acesso.permitido', true);

        $this->travar('2026-11-17 17:00');
        $this->json('GET', '/oee/api/app/eu', [], ['Authorization' => 'Bearer '.$token])->assertStatus(401)
            ->assertJsonPath('erro', 'fora_do_horario');
        // a sessão acabou: mesmo voltando ao horário, o token não vale mais
        $this->travar('2026-11-18 07:00');
        $this->json('GET', '/oee/api/app/eu', [], ['Authorization' => 'Bearer '.$token])->assertStatus(401)
            ->assertJsonPath('erro', 'sessao_expirada');

        $this->travar('2026-11-17 20:00');
        $resultado = $login->trocarCodigo($login->criarCodigo(tap($this->ana, fn ($u) => $u->forceFill(['permite_app' => true])->save()), LoginAplicativo::desafioDe(self::VERIFICADOR)), self::VERIFICADOR, null, null);
        $this->assertSame('fora_do_horario', $resultado['erro']);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Legenda;
use App\Models\Linha;
use App\Models\Maquina;
use App\Models\Planta;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\IotDeTeste;
use Tests\TestCase;

/** Gráfico "Ciclos da máquina" do Dashboard por máquina, lido da IOT001 (só leitura). */
class CiclosIotDashboardTest extends TestCase
{
    use IotDeTeste, RefreshDatabase;

    private Maquina $maquina;

    protected function setUp(): void
    {
        parent::setUp();
        $linha = Linha::create(['planta_id' => Planta::create(['codigo' => 'P', 'nome' => 'Planta'])->id, 'codigo' => 'L', 'nome' => 'Linha']);
        $this->maquina = Maquina::create(['linha_id' => $linha->id, 'codigo' => 'INJ-01', 'nome' => 'Injetora 01', 'ativo' => true,
            'micro_parada_ms' => 500, 'macro_parada_ms' => 120000] + $this->iotGravado());
        $u = Usuario::create(['entra_oid' => 'oid-a', 'nome' => 'Ana', 'email' => 'ana@empresa.com', 'perfil' => 'admin']);
        $this->actingAs($u->fresh());
    }

    private function criarIot001(): void
    {
        config(['oee.iot_leituras.tabela' => 'iot001']);
        Schema::create('iot001', function ($t) {
            $t->id();
            $t->bigInteger('pid')->default(0);
            $t->string('device_id', 100);
            $t->bigInteger('ts_unix');
            foreach (config('oee.iot_canais') as $c) {
                $t->decimal($c, 18, 4)->nullable();
            }
        });
    }

    public function test_mostra_os_ciclos_do_dia_escolhido_e_as_paradas_grandes(): void
    {
        $this->criarIot001();
        $ontem = CarbonImmutable::now(config('oee.fuso_exibicao'))->subDay()->setTime(8, 0);
        $t = $ontem->getTimestamp();
        $linhas = [];
        foreach ([0 => 100, 10 => 101, 20 => 102, 30 => 103, 630 => 104, 640 => 105] as $s => $v) {
            $linhas[] = ['device_id' => 'IOT-T1', 'ts_unix' => $t + $s, 'chd1_value' => $v];
        }
        $linhas[] = ['device_id' => 'OUTRO', 'ts_unix' => $t + 5, 'chd1_value' => 999]; // outro aparelho: fora
        DB::table('iot001')->insert($linhas);

        $r = $this->get(route('dashboard.maquina', ['maquina' => $this->maquina, 'periodo' => '7dias', 'ciclos_dia' => $ontem->format('Y-m-d')]));
        $r->assertOk()->assertSee('Ciclos da máquina — '.$ontem->format('d/m/Y'))
            ->assertSee('data-grafico-ciclos', false)
            ->assertSee('Paradas grandes do dia (1; maior: 10 min)');
        $this->assertStringContainsString('['.($t + 630).',104,1,600,600,2]', $r->getContent());
        $this->assertStringNotContainsString(',999,', $r->getContent()); // (só os dados: o "?v=" dos arquivos pode ter 999)
        // O gráfico fica acima do cartão "Dispositivos IoT".
        $this->assertLessThan(strpos($r->getContent(), '<h3>Dispositivos IoT</h3>'), strpos($r->getContent(), 'Ciclos da máquina'));

        // Dia fora do período volta para o mais recente (hoje).
        $this->get(route('dashboard.maquina', ['maquina' => $this->maquina, 'periodo' => 'hoje', 'ciclos_dia' => $ontem->format('Y-m-d')]))
            ->assertOk()->assertSee('Ciclos da máquina — '.CarbonImmutable::now(config('oee.fuso_exibicao'))->format('d/m/Y'))
            ->assertSee('Nenhuma mudança do contador');
    }

    public function test_conferencia_ciclo_a_ciclo_do_apontamento_com_a_hora_exata(): void
    {
        $this->criarIot001();
        $dia = CarbonImmutable::now(config('oee.fuso_exibicao'))->subDay()->setTime(8, 0);
        $t = $dia->getTimestamp();
        $linhas = [];
        // 100 → 101 (10 s) → 101 sem mudar → 103 (+2 pulsos, 20 s) → parada → 104 (600 s) → 105 depois do fim
        foreach ([0 => 100, 10 => 101, 15 => 101, 30 => 103, 630 => 104, 700 => 105] as $s => $v) {
            $linhas[] = ['device_id' => 'IOT-T1', 'ts_unix' => $t + $s, 'chd1_value' => $v];
        }
        DB::table('iot001')->insert($linhas);
        $leg = Legenda::create(['codigo' => '2', 'descricao' => 'Produção normal', 'tipo' => 'produzindo', 'cor' => '#2e7d32']);
        $id = DB::table('apontamentos_estado')->insertGetId(['maquina_id' => $this->maquina->id, 'legenda_id' => $leg->id,
            'inicio' => $dia->addSeconds(5)->utc()->format('Y-m-d H:i:s'), 'fim' => $dia->addSeconds(630)->utc()->format('Y-m-d H:i:s'),
            'ciclos' => 4, 'cavidades' => 2, 'observacao' => '[IoT] teste']);

        $r = $this->get(route('dashboard.apontamento.ciclos', $id))->assertOk()
            ->assertSee('Ciclos do apontamento — conferência')
            ->assertSee($dia->addSeconds(10)->format('d/m/Y H:i:s'))   // hora exata de cada mudança
            ->assertSee($dia->addSeconds(30)->format('d/m/Y H:i:s'))
            ->assertSee($dia->addSeconds(630)->format('d/m/Y H:i:s'))  // fim inclusive
            ->assertDontSee($dia->addSeconds(700)->format('d/m/Y H:i:s'))
            ->assertSee('Parada grande')->assertSee('Microparada')->assertSee('10,0 s')->assertSee('10 min 00 s')
            ->assertSee('= 4 × 2 cavidades')->assertDontSee('leitura sem mudança');
        $this->assertSame(3, substr_count($r->getContent(), '<tr class="cic-'));
        // Todas as leituras: a de 08:00:15 aparece sem mudança.
        $this->get(route('dashboard.apontamento.ciclos', ['apontamento' => $id, 'todas' => 1]))->assertOk()
            ->assertSee($dia->addSeconds(15)->format('d/m/Y H:i:s'))->assertSee('leitura sem mudança');
        $csv = $this->get(route('dashboard.apontamento.ciclos', ['apontamento' => $id, 'formato' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('"'.$dia->addSeconds(30)->format('d/m/Y H:i:s').'";'.($t + 30).';103;sim;2;20;10;Microparada', $csv);

        // A edição do apontamento abre o quadro.
        $this->get(route('apontamentos.edit', $id))->assertOk()->assertSee('Ver os ciclos um a um')
            ->assertSee(route('dashboard.apontamento.ciclos', $id), false);
        // Máquina que o usuário não enxerga: 404.
        $outro = Usuario::create(['entra_oid' => 'oid-b', 'nome' => 'Bia', 'email' => 'bia@empresa.com', 'perfil' => 'operador']);
        $this->maquina->update(['unidade' => 'ferramentaria']);
        $this->actingAs($outro->fresh())->get(route('dashboard.apontamento.ciclos', $id))->assertNotFound();
    }

    public function test_sem_acesso_a_iot001_avisa_sem_quebrar_a_tela(): void
    {
        config(['oee.iot_leituras.tabela' => 'tabela_que_nao_existe']);
        $this->get(route('dashboard.maquina', $this->maquina))->assertOk()
            ->assertSee('Não foi possível ler a tabela tabela_que_nao_existe')
            ->assertSee('Dispositivos IoT');
    }
}

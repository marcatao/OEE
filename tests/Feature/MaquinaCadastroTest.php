<?php

namespace Tests\Feature;

use App\Models\CentroCusto;
use App\Models\DispositivoIot;
use App\Models\Linha;
use App\Models\Maquina;
use App\Models\Planta;
use App\Models\Usuario;
use App\Services\ImportadorCentrosCusto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CalendarioDeTeste;
use Tests\TestCase;

class MaquinaCadastroTest extends TestCase
{
    use CalendarioDeTeste;
    use RefreshDatabase;

    private Linha $linha;

    protected function setUp(): void
    {
        parent::setUp();
        $planta = Planta::create(['codigo' => 'MATRIZ', 'nome' => 'Planta Matriz']);
        $this->linha = Linha::create(['planta_id' => $planta->id, 'codigo' => 'L1', 'nome' => 'Linha 1']);
        $this->actingAs(Usuario::create(['entra_oid' => 'oid-admin', 'nome' => 'Admin', 'email' => 'admin@empresa.com', 'perfil' => 'admin']));
    }

    private function dados(array $extra = []): array
    {
        return $extra + ['linha_id' => $this->linha->id, 'codigo' => 'INJ-01', 'nome' => 'Injetora 01', 'ativo' => '1'] + $this->jornada();
    }

    public function test_cadastra_centro_de_custo_no_formato_do_protheus(): void
    {
        $this->get('/oee/admin/centros-de-custo')->assertOk();
        $this->post('/oee/admin/centros-de-custo', ['ctt_custo' => ' 110101 ', 'ctt_desc01' => 'Injeção', 'ctt_classe' => '2',
            'ctt_bloq' => '2', 'ctt_dtexis' => '2026-01-01'])->assertRedirect('/oee/admin/centros-de-custo');

        $cc = CentroCusto::sole();
        $this->assertSame(['110101', 'Injeção', '', '20260101', ' '], [$cc->ctt_custo, $cc->ctt_desc01, $cc->ctt_filial, $cc->ctt_dtexis, $cc->d_e_l_e_t_]);
        $this->get('/oee/admin/centros-de-custo')->assertSee('110101')->assertSee('Injeção')->assertSee('01/01/2026');

        $this->post('/oee/admin/centros-de-custo', ['ctt_custo' => '110101', 'ctt_desc01' => 'Outro', 'ctt_classe' => '2', 'ctt_bloq' => '2'])
            ->assertSessionHasErrors('ctt_custo');
        $this->post('/oee/admin/centros-de-custo', ['ctt_custo' => '110101', 'ctt_filial' => '02', 'ctt_desc01' => 'Injeção filial 02',
            'ctt_classe' => '2', 'ctt_bloq' => '2'])->assertRedirect(); // mesmo código em outra filial pode
        $this->assertSame(2, CentroCusto::count());
    }

    private function dispositivo(string $codigo, string $nome, bool $ativo = true): DispositivoIot
    {
        return DispositivoIot::create(['codigo' => $codigo, 'nome' => $nome, 'tipo' => 'sensor', 'protocolo' => 'mqtt', 'ativo' => $ativo]);
    }

    public function test_maquina_grava_so_o_codigo_do_centro_de_custo_paradas_e_canais_iot(): void
    {
        CentroCusto::create(['ctt_custo' => '110101', 'ctt_desc01' => 'Injeção']);
        $sensor = $this->dispositivo('Teste_Alumbra', 'Sensor da injetora');
        $this->dispositivo('Velho', 'Sensor desativado', false);

        $this->get('/oee/admin/maquinas/nova')->assertOk()->assertSee('110101 — Injeção')->assertSee('Micro parada')
            ->assertSee('IoT 3 — Tipo do canal')
            ->assertSee('Sensor da injetora (Teste_Alumbra)')->assertDontSee('Sensor desativado'); // combo: só ativos

        $this->post('/oee/admin/maquinas', $this->dados([
            'centro_custo' => '110101', 'micro_parada_s' => '60', 'macro_parada_s' => '300',
            'iot1_dispositivo_id' => $sensor->id, 'iot1_canal' => 'chd1_value', 'iot1_tipo' => 'producao',
            'iot2_dispositivo_id' => $sensor->id, 'iot2_canal' => 'chd2_value', 'iot2_tipo' => 'refugo',
        ]))->assertRedirect('/oee/admin/maquinas');

        $m = Maquina::sole();
        $this->assertSame(['110101', 60, 300], [$m->centro_custo, $m->micro_parada_s, $m->macro_parada_s]);
        $this->assertSame([60000, 300000], [$m->micro_parada_ms, $m->macro_parada_ms]);
        $this->assertSame([$sensor->id, 'chd1_value', 'producao'], [$m->iot1_dispositivo_id, $m->iot1_canal, $m->iot1_tipo]);
        $this->assertSame('refugo', $m->iot2_tipo);
        $this->assertNull($m->iot3_dispositivo_id);
        $this->assertCount(2, $m->canaisIot());
        // A lista mostra a descrição (nome) do dispositivo.
        $this->get('/oee/admin/maquinas')->assertSee('110101 — Injeção')->assertSee('Sensor da injetora · chd1_value · Produção');

        // O formulário sempre envia todos os campos; vazio limpa o valor.
        $vazios = ['centro_custo' => '', 'micro_parada_s' => '', 'macro_parada_s' => ''];
        foreach ([1, 2, 3] as $n) {
            $vazios += ["iot{$n}_dispositivo_id" => '', "iot{$n}_canal" => '', "iot{$n}_tipo" => ''];
        }
        $this->put("/oee/admin/maquinas/{$m->id}", $this->dados(['ativo' => '0'] + $vazios))->assertSessionDoesntHaveErrors()->assertRedirect();
        $m->refresh();
        $this->assertFalse($m->ativo);
        $this->assertNull($m->centro_custo);
        $this->assertNull($m->iot1_dispositivo_id);
    }

    public function test_texto_antigo_do_id_iot_nao_e_apagado_e_a_tela_sugere_o_dispositivo(): void
    {
        $sensor = $this->dispositivo('Teste_Alumbra', 'Sensor da injetora');
        // Máquina gravada antes da mudança: só o texto antigo, sem dispositivo.
        $m = Maquina::create(['codigo' => 'M1', 'nome' => 'Máquina antiga', 'linha_id' => $this->linha->id, 'ativo' => true]);
        $m->forceFill(['iot1_id' => 'Teste_Alumbra', 'iot1_canal' => 'chd1_value', 'iot1_tipo' => 'producao'])->save();

        $this->get('/oee/admin/maquinas')->assertSee('Teste_Alumbra (antigo)');
        $this->get("/oee/admin/maquinas/{$m->id}/editar")->assertOk()
            ->assertSee('Antes era o texto')->assertSee('<option value="'.$sensor->id.'" selected>', false);

        // Ao salvar, grava o dispositivo; o texto antigo continua guardado (não é apagado).
        $this->put("/oee/admin/maquinas/{$m->id}", $this->dados(['codigo' => 'M1', 'nome' => 'Máquina antiga',
            'iot1_dispositivo_id' => $sensor->id, 'iot1_canal' => 'chd1_value', 'iot1_tipo' => 'producao']))->assertSessionDoesntHaveErrors();
        $m->refresh();
        $this->assertSame([$sensor->id, 'Teste_Alumbra'], [$m->iot1_dispositivo_id, $m->iot1_id]);
    }

    public function test_micro_e_macro_parada_em_milissegundos(): void
    {
        // 0.5 s = 500 ms; as colunas antigas (s inteiros, lidas pelas versões antigas do integrador) ficam 1 e 2.
        $this->post('/oee/admin/maquinas', $this->dados(['micro_parada_s' => '0.5', 'macro_parada_s' => '1.25', 'ativo' => '0']))
            ->assertSessionDoesntHaveErrors();
        $m = Maquina::sole();
        $this->assertSame([500, 1250, 1, 2], [$m->micro_parada_ms, $m->macro_parada_ms, $m->micro_parada_s, $m->macro_parada_s]);
        $this->assertSame([0.5, 1.25], [$m->microParadaSegundos(), $m->macroParadaSegundos()]);
        $this->get("/oee/admin/maquinas/{$m->id}/editar")->assertSee('name="micro_parada_s" type="number" step="0.001" min="0.001" value="0.5"', false);
        $this->get('/oee/admin/maquinas')->assertSee('0,5 / 1,25');

        // Máquina antiga (só segundos): segue valendo a coluna antiga.
        $m->forceFill(['micro_parada_ms' => null, 'macro_parada_ms' => null, 'micro_parada_s' => 60, 'macro_parada_s' => 300])->save();
        $this->assertSame([60.0, 300.0], [$m->fresh()->microParadaSegundos(), $m->fresh()->macroParadaSegundos()]);

        // Mais de 3 casas (abaixo de 1 ms) e zero são recusados; macro tem de ser maior que micro também com fração.
        $this->put("/oee/admin/maquinas/{$m->id}", $this->dados(['micro_parada_s' => '0.0005', 'ativo' => '0']))->assertSessionHasErrors('micro_parada_s');
        $this->put("/oee/admin/maquinas/{$m->id}", $this->dados(['micro_parada_s' => '0', 'ativo' => '0']))->assertSessionHasErrors('micro_parada_s');
        $this->put("/oee/admin/maquinas/{$m->id}", $this->dados(['micro_parada_s' => '0.6', 'macro_parada_s' => '0.5', 'ativo' => '0']))->assertSessionHasErrors('macro_parada_s');
    }

    public function test_validacoes_das_paradas_e_dos_canais_iot(): void
    {
        $this->post('/oee/admin/maquinas', $this->dados(['centro_custo' => '999']))->assertSessionHasErrors('centro_custo');
        $this->post('/oee/admin/maquinas', $this->dados(['micro_parada_s' => '300', 'macro_parada_s' => '60']))->assertSessionHasErrors('macro_parada_s');
        $this->post('/oee/admin/maquinas', $this->dados(['macro_parada_s' => '300', 'ativo' => '0']))->assertSessionDoesntHaveErrors();
        Maquina::query()->delete();

        $x = $this->dispositivo('X', 'Dispositivo X')->id;
        $inativo = $this->dispositivo('Y', 'Inativo', false)->id;
        $this->post('/oee/admin/maquinas', $this->dados(['iot1_dispositivo_id' => $x]))->assertSessionHasErrors(['iot1_canal', 'iot1_tipo']);
        $this->post('/oee/admin/maquinas', $this->dados(['iot1_canal' => 'chd1_value', 'iot1_tipo' => 'producao']))->assertSessionHasErrors('iot1_dispositivo_id');
        $this->post('/oee/admin/maquinas', $this->dados(['iot1_dispositivo_id' => $inativo, 'iot1_canal' => 'chd1_value', 'iot1_tipo' => 'producao']))
            ->assertSessionHasErrors('iot1_dispositivo_id'); // dispositivo inativo não pode ser escolhido
        $this->post('/oee/admin/maquinas', $this->dados(['iot1_dispositivo_id' => $x, 'iot1_canal' => 'chd1_value', 'iot1_tipo' => 'energia']))->assertSessionHasErrors('iot1_tipo');
        $this->post('/oee/admin/maquinas', $this->dados(['iot1_dispositivo_id' => $x, 'iot1_canal' => 'chd1_value', 'iot1_tipo' => 'producao',
            'iot2_dispositivo_id' => $x, 'iot2_canal' => 'chd1_value', 'iot2_tipo' => 'refugo']))->assertSessionHasErrors('iot2_canal');

        $this->post('/oee/admin/maquinas', $this->dados(['iot1_dispositivo_id' => $x, 'iot1_canal' => 'chd1_value', 'iot1_tipo' => 'producao']))->assertSessionDoesntHaveErrors();
        $this->post('/oee/admin/maquinas', $this->dados(['codigo' => 'INJ-02', 'iot3_dispositivo_id' => $x, 'iot3_canal' => 'chd1_value', 'iot3_tipo' => 'producao']))
            ->assertSessionHasErrors('iot3_canal'); // canal já usado na INJ-01
        $this->assertSame(1, Maquina::count());
    }

    public function test_importa_centros_de_custo_da_ctt_do_protheus(): void
    {
        $importador = app(ImportadorCentrosCusto::class);
        $resumo = $importador->importar([
            ['CTT_FILIAL' => '01', 'CTT_CUSTO' => '110101   ', 'CTT_DESC01' => 'INJECAO          ', 'CTT_CLASSE' => '2', 'CTT_BLOQ' => '2',
                'CTT_CCSUP' => '1101 ', 'CTT_DTEXIS' => '20200101', 'CTT_DTEXSF' => '        ', 'D_E_L_E_T_' => ' ', 'R_E_C_N_O_' => 15],
            (object) ['CTT_FILIAL' => '01', 'CTT_CUSTO' => '110102', 'CTT_DESC01' => 'MONTAGEM', 'CTT_CLASSE' => '2', 'CTT_BLOQ' => '1',
                'CTT_CCSUP' => '', 'CTT_DTEXIS' => '', 'CTT_DTEXSF' => '', 'D_E_L_E_T_' => '*', 'R_E_C_N_O_' => 16],
            ['CTT_FILIAL' => '01', 'CTT_CUSTO' => '   '],
        ]);
        $this->assertSame(['novos' => 2, 'atualizados' => 0, 'ignorados' => 1], $resumo);

        $cc = CentroCusto::where('ctt_custo', '110101')->sole();
        $this->assertSame(['01', 'INJECAO', '1101', 15, true], [$cc->ctt_filial, $cc->ctt_desc01, $cc->ctt_ccsup, $cc->r_e_c_n_o_, $cc->veioDoProtheus()]);
        $this->assertTrue(CentroCusto::where('ctt_custo', '110102')->sole()->excluido());
        $this->assertSame(['110101'], CentroCusto::selecionaveis()->pluck('ctt_custo')->all()); // excluído/bloqueado não aparecem

        $de_novo = $importador->importar([['CTT_FILIAL' => '01', 'CTT_CUSTO' => '110101', 'CTT_DESC01' => 'INJECAO PLASTICA', 'R_E_C_N_O_' => 15]]);
        $this->assertSame(['novos' => 0, 'atualizados' => 1, 'ignorados' => 0], $de_novo);
        $this->assertSame('INJECAO PLASTICA', $cc->refresh()->ctt_desc01);
        $this->assertSame(2, CentroCusto::count());
    }

    public function test_liberado_para_ss_so_nas_maquinas_do_protheus(): void
    {
        $m = Maquina::forceCreate(['codigo' => 'SHB-9', 'nome' => 'Do Protheus', 'ativo' => false, 'r_e_c_n_o_' => 9, 'unidade' => 'manutencao']);
        $this->get("/oee/admin/maquinas/{$m->id}/editar")->assertOk()->assertSee('Liberado para SS');
        $this->put("/oee/admin/maquinas/{$m->id}", $this->dados(['ativo' => '0', 'liberado_ss' => '0']))->assertSessionDoesntHaveErrors();
        $this->assertFalse($m->refresh()->liberado_ss);
        $this->put("/oee/admin/maquinas/{$m->id}", $this->dados(['ativo' => '0', 'liberado_ss' => '1']))->assertSessionDoesntHaveErrors();
        $this->assertTrue($m->refresh()->liberado_ss);

        $doPortal = Maquina::forceCreate(['codigo' => 'P-9', 'nome' => 'Do portal', 'ativo' => false, 'unidade' => 'manutencao']);
        $this->get("/oee/admin/maquinas/{$doPortal->id}/editar")->assertOk()->assertDontSee('Liberado para SS');
    }
}

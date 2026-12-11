<?php

namespace Tests\Feature;

use App\Models\ApontamentoEstado;
use App\Models\Grupo;
use App\Models\Legenda;
use App\Models\Linha;
use App\Models\Maquina;
use App\Models\OrdemProducao;
use App\Models\Planta;
use App\Models\ProdutoProtheus;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\IotDeTeste;
use Tests\TestCase;

class TimelineTest extends TestCase
{
    use IotDeTeste;
    use RefreshDatabase;

    private Maquina $maquina;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-05 15:00', 'UTC')); // 12:00 em São Paulo
        config(['oee.fuso_exibicao' => 'America/Sao_Paulo', 'oee.timeline_inicio_dia' => '06:00']);
        $planta = Planta::create(['codigo' => 'MATRIZ', 'nome' => 'Planta Matriz']);
        $linha = Linha::create(['planta_id' => $planta->id, 'codigo' => 'L1', 'nome' => 'Linha 1']);
        $this->maquina = Maquina::create(['linha_id' => $linha->id, 'codigo' => 'INJ-01', 'nome' => 'Injetora 01'] + $this->iotGravado());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** $perfil: perfil antigo (admin, operador) ou um perfil novo (ex.: mantenedor_producao). */
    private function usuario(string $perfil, array $permissoes = []): Usuario
    {
        $novo = array_key_exists($perfil, Usuario::perfisDisponiveis()) && $perfil !== 'operador';
        $u = Usuario::create(['entra_oid' => 'oid-'.$perfil.count($permissoes), 'nome' => 'Fulano', 'email' => "{$perfil}@empresa.com",
            'perfil' => $novo ? 'operador' : $perfil]);
        if ($novo) {
            $u->definirPerfis([$perfil]);
        }
        if ($permissoes) {
            $grupo = Grupo::create(['nome' => 'Grupo '.$perfil, 'ativo' => true]);
            $grupo->definirPermissoes($permissoes);
            $grupo->usuarios()->attach($u->id);
        }

        return $u;
    }

    private function legenda(string $codigo): Legenda
    {
        return Legenda::where('codigo', $codigo)->sole();
    }

    public function test_legendas_padrao_ja_vem_carregadas_com_cor_e_tipo(): void
    {
        $this->assertSame(10, Legenda::count());
        $this->assertSame(['produzindo', '#43a047'], [$this->legenda('PROD')->tipo, $this->legenda('PROD')->cor]);
        $this->assertSame('parada', $this->legenda('DT')->tipo);
        $this->assertSame('desligada', $this->legenda('OFF')->tipo);
        $this->assertSame('tl-texto-escuro', $this->legenda('REF')->classeTexto()); // amarelo: texto escuro
        $this->assertSame('tl-texto-claro', $this->legenda('DT')->classeTexto());
    }

    public function test_admin_cadastra_legenda_com_cor(): void
    {
        $this->actingAs($this->usuario('admin'));
        $this->get('/oee/admin/legendas')->assertOk()->assertSee('Parada não planejada')->assertSee('#e53935');
        $this->get('/oee/admin/legendas/nova')->assertOk()->assertSee('type="color"', false);

        $this->post('/oee/admin/legendas', ['codigo' => 'lim', 'descricao' => 'Limpeza', 'tipo' => 'planejada', 'cor' => '#00ACC1', 'ordem' => 5, 'ativo' => '1'])
            ->assertRedirect('/oee/admin/legendas');
        $nova = $this->legenda('LIM');
        $this->assertSame('#00acc1', $nova->cor);

        $this->post('/oee/admin/legendas', ['codigo' => 'X', 'descricao' => 'X', 'tipo' => 'parada', 'cor' => 'vermelho', 'ativo' => '1'])
            ->assertSessionHasErrors('cor');
        $this->post('/oee/admin/legendas', ['codigo' => 'dt', 'descricao' => 'Outra', 'tipo' => 'parada', 'cor' => '#000000', 'ativo' => '1'])
            ->assertSessionHasErrors('codigo');

        $this->put("/oee/admin/legendas/{$nova->id}", ['codigo' => 'LIM', 'descricao' => 'Limpeza', 'tipo' => 'planejada', 'cor' => '#123456', 'ativo' => '0'])
            ->assertRedirect();
        $this->assertSame(['#123456', false], [$nova->refresh()->cor, $nova->ativo]);
    }

    public function test_quem_nao_e_admin_nao_altera_legendas(): void
    {
        $this->actingAs($this->usuario('operador', ['timeline', 'apontamentos']));
        $this->get('/oee/admin/legendas')->assertForbidden();
        $this->post('/oee/admin/legendas', [])->assertForbidden();
    }

    public function test_apontamentos_encerram_o_estado_anterior_e_recusam_sobreposicao(): void
    {
        $this->actingAs($this->usuario('operador', ['apontamentos', 'timeline']));

        $this->post('/oee/producao/apontamentos', ['maquina_id' => $this->maquina->id, 'legenda_id' => $this->legenda('PROD')->id,
            'inicio' => '2026-11-05T08:00', 'referencia' => 'OP 509859'])->assertRedirect('/oee/producao/apontamentos');
        $producao = ApontamentoEstado::sole();
        $this->assertSame('2026-11-05 11:00:00', $producao->inicio->format('Y-m-d H:i:s')); // gravado em UTC
        $this->assertNull($producao->fim);

        $this->post('/oee/producao/apontamentos', ['maquina_id' => $this->maquina->id, 'legenda_id' => $this->legenda('DT')->id,
            'inicio' => '2026-11-05T10:00', 'voltar' => 'timeline'])->assertRedirect('/oee/dashboards/timeline?data=2026-11-05');
        // O estado em aberto é encerrado 1 segundo antes do novo.
        $this->assertSame('2026-11-05 12:59:59', $producao->refresh()->fim->format('Y-m-d H:i:s'));

        // Antes do último apontamento do dia: recusado (o novo tem de vir depois dele).
        $this->post('/oee/producao/apontamentos', ['maquina_id' => $this->maquina->id, 'legenda_id' => $this->legenda('OFF')->id,
            'inicio' => '2026-11-05T09:00', 'fim' => '2026-11-05T09:30'])->assertSessionHasErrors('hora_inicio');
        $this->post('/oee/producao/apontamentos', ['maquina_id' => $this->maquina->id, 'legenda_id' => $this->legenda('OFF')->id,
            'inicio' => '2026-11-05T07:00', 'fim' => '2026-11-05T06:00'])->assertSessionHasErrors('hora_fim');
        $this->assertSame(2, ApontamentoEstado::count());

        $this->get('/oee/producao/apontamentos')->assertOk()->assertSee('OP 509859')->assertSee('em andamento');
        $this->get("/oee/producao/apontamentos/{$producao->id}/editar")->assertOk()->assertSee('value="2026-11-05"', false)->assertSee('value="08:00:00"', false);
    }

    public function test_timeline_pinta_as_maquinas_com_a_cor_da_legenda(): void
    {
        $prod = $this->legenda('PROD');
        $dt = $this->legenda('DT');
        // 08:00–10:00 produzindo e 10:00–agora (12:00) parada: disponibilidade 50%
        ApontamentoEstado::create(['maquina_id' => $this->maquina->id, 'legenda_id' => $prod->id, 'referencia' => 'OP 509859',
            'inicio' => Carbon::parse('2026-11-05 11:00', 'UTC'), 'fim' => Carbon::parse('2026-11-05 13:00', 'UTC')]);
        ApontamentoEstado::create(['maquina_id' => $this->maquina->id, 'legenda_id' => $dt->id,
            'inicio' => Carbon::parse('2026-11-05 13:00', 'UTC')]);

        $this->actingAs($this->usuario('mantenedor_producao'));
        $this->get('/oee/dashboards/timeline')->assertOk()
            ->assertSee('Injetora 01')->assertSee('OP 509859')
            ->assertSee('background-color: #43a047', false)->assertSee('background-color: #e53935', false)
            ->assertSee('50,0%')->assertSee('06:00')->assertSee('05:00')
            ->assertDontSee('/producao/apontamentos/'); // sem permissão de apontar, a barra não vira link

        $this->get('/oee/dashboards/timeline?data=2026-11-04')->assertOk()->assertSee('Sem apontamentos neste período');
    }

    public function test_barra_mostra_o_codigo_da_legenda_e_a_maquina_mostra_op_produto_e_situacao(): void
    {
        $this->maquina->update(['ativo' => true]);
        $op = OrdemProducao::create(['c2_num' => '062678', 'c2_item' => '01', 'c2_sequen' => '001', 'numero' => '06267801001',
            'c2_produto' => 'PA001', 'status' => 'andamento']);
        ProdutoProtheus::create(['b1_cod' => 'PA001', 'b1_desc' => 'TAMPA 28MM BRANCA', 'b1_um' => 'UN']);
        ApontamentoEstado::create(['maquina_id' => $this->maquina->id, 'legenda_id' => $this->legenda('PROD')->id, 'ordem_producao_id' => $op->id,
            'referencia' => 'texto antigo', 'inicio' => Carbon::parse('2026-11-05 11:00', 'UTC'), 'fim' => Carbon::parse('2026-11-05 13:00', 'UTC')]);
        ApontamentoEstado::create(['maquina_id' => $this->maquina->id, 'legenda_id' => $this->legenda('DT')->id,
            'inicio' => Carbon::parse('2026-11-05 13:00', 'UTC')])->forceFill(['ciclo_medio' => 32])->save();

        // A Timeline lê a situação e a OP do cadastro da máquina (o apontamento mais recente atualiza; aqui direto).
        $this->maquina->update(['situacao' => 'parada', 'situacao_legenda_id' => $this->legenda('DT')->id,
            'situacao_desde' => Carbon::parse('2026-11-05 13:00', 'UTC'), 'ordem_producao_id' => $op->id]);

        $this->actingAs($this->usuario('mantenedor_producao'));
        $html = $this->get('/oee/dashboards/timeline')->assertOk()
            ->assertSee('<b>PROD</b>', false)->assertSee('<b>DT</b>', false)  // na barra, sempre o código da legenda
            ->assertDontSee('<span>OP 06267801001</span>', false)->assertDontSee('<span>texto antigo</span>', false)
            ->assertSee('OP 06267801001')->assertSee('TAMPA 28MM BRANCA')                    // OP e produto embaixo da máquina
            ->assertSee('estado-parada', false)->assertSee('às 10:00 · cl: 32,0 s');          // última legenda (DT) = parada; ciclo médio do apontamento atual

        // Máquina produzindo: o cartão aparece "Produzindo".
        $this->maquina->update(['situacao' => 'produzindo', 'situacao_legenda_id' => $this->legenda('PROD')->id]);
        $this->get('/oee/dashboards/timeline')->assertSee('estado-produzindo', false)->assertSee('Produzindo')->assertSee('OP 06267801001');
    }

    public function test_permissoes_da_timeline_e_dos_apontamentos(): void
    {
        // Operador: aponta, mas não vê a timeline (a não ser que um grupo dê).
        $this->actingAs($this->usuario('operador'));
        $this->get('/oee/dashboards/timeline')->assertForbidden();
        $this->get('/oee/producao/apontamentos')->assertOk();

        // Mantenedor de produção: vê os dashboards, mas não aponta.
        $this->actingAs($this->usuario('mantenedor_producao'));
        $this->get('/oee/dashboards/timeline')->assertOk();
        $this->get('/oee/producao/apontamentos')->assertForbidden();
        $this->post('/oee/producao/apontamentos', [])->assertForbidden();
    }
}

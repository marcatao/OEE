<?php

namespace Tests\Feature;

use App\Models\CentroCusto;
use App\Models\Linha;
use App\Models\Manutencao\AreaExecutante;
use App\Models\Manutencao\AtivoManutencao;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Maquina;
use App\Models\Planta;
use App\Models\Usuario;
use App\Support\AcessoOs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Ordens de serviço › Ativos: cadastro de equipamentos NÃO produtivos (ar-condicionado…) e SS/OS da Manutenção aberta
 * para um ativo no lugar da máquina.
 */
class AtivosManutencaoTest extends TestCase
{
    use RefreshDatabase;

    private AreaExecutante $mecanica;

    private AreaExecutante $ti;

    private Maquina $injetora;

    protected function setUp(): void
    {
        parent::setUp();
        AcessoOs::limparCache();
        CentroCusto::create(['ctt_custo' => '1001', 'ctt_desc01' => 'INJECAO']);
        CentroCusto::create(['ctt_custo' => '3003', 'ctt_desc01' => 'ADMINISTRATIVO']);
        $planta = Planta::create(['codigo' => 'P', 'nome' => 'Planta']);
        $linha = Linha::create(['planta_id' => $planta->id, 'codigo' => 'L', 'nome' => 'Linha']);
        $this->injetora = Maquina::create(['linha_id' => $linha->id, 'codigo' => 'INJ-01', 'nome' => 'Injetora 01', 'ativo' => true, 'centro_custo' => '1001']);
        $this->mecanica = AreaExecutante::create(['codigo' => 'MEC', 'nome' => 'Mecânica', 'unidade' => 'manutencao']);
        $this->ti = AreaExecutante::create(['codigo' => 'TI', 'nome' => 'Suporte de TI', 'unidade' => 'tecnologia']);
    }

    private function usuario(array $perfis, string $email, ?string $cc = null): Usuario
    {
        $u = Usuario::create(['entra_oid' => "oid-{$email}", 'nome' => ucfirst(strtok($email, '@')), 'email' => $email, 'local_escritorio' => $cc]);
        $u->definirPerfis($perfis);

        return $u->fresh();
    }

    private function ss(array $dados): array
    {
        return $dados + ['unidade' => 'manutencao', 'titulo' => 'Ar não gela', 'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id,
            'prioridade' => 'baixa', 'descricao' => 'O ar-condicionado da sala de reunião não gela.'];
    }

    public function test_cadastro_de_ativos_so_para_administradores_e_desativa_sem_excluir(): void
    {
        $adm = $this->usuario(['admin_producao'], 'adm@empresa.com');
        $this->actingAs($adm)->get('/oee/ordens-de-servico/cadastros/ativos')->assertOk()->assertSee('Nenhum ativo encontrado');
        $this->get('/oee/ordens-de-servico/cadastros/ativos/novo')->assertOk()->assertSee('Novo ativo');
        $base = ['unidade' => 'manutencao', 'codigo' => 'ac-01', 'descricao' => 'Ar-condicionado sala de reunião', 'tipo' => 'Ar-condicionado',
            'centro_custo' => '3003', 'ativo' => '1'];
        $this->post('/oee/ordens-de-servico/cadastros/ativos', ['tipo' => '', 'ativo' => '1'] + $base)->assertSessionHasErrors('tipo');
        $this->post('/oee/ordens-de-servico/cadastros/ativos', ['centro_custo' => '9999'] + $base)->assertSessionHasErrors('centro_custo');
        $this->post('/oee/ordens-de-servico/cadastros/ativos', $base)->assertRedirect('/oee/ordens-de-servico/cadastros/ativos');
        $ativo = AtivoManutencao::where('codigo', 'AC-01')->firstOrFail();
        $this->assertSame(['manutencao', '3003', true], [$ativo->unidade, $ativo->centro_custo, $ativo->ativo]);
        $this->post('/oee/ordens-de-servico/cadastros/ativos', $base)->assertSessionHasErrors('codigo'); // código único

        $this->get('/oee/ordens-de-servico/cadastros/ativos')->assertOk()->assertSee('AC-01')->assertSee('Ar-condicionado');
        $this->get('/oee/ordens-de-servico/cadastros/ativos?tipo=Compressor')->assertOk()->assertDontSee('<td><strong>AC-01</strong></td>', false);
        // Desativar não exclui: sai da lista padrão e aparece em "Inativos".
        $this->put("/oee/ordens-de-servico/cadastros/ativos/{$ativo->id}", ['ativo' => '0'] + $base)->assertRedirect();
        $this->assertDatabaseHas('os_ativos', ['id' => $ativo->id, 'ativo' => false]);
        $this->get('/oee/ordens-de-servico/cadastros/ativos')->assertDontSee('<td><strong>AC-01</strong></td>', false);
        $this->get('/oee/ordens-de-servico/cadastros/ativos?situacao=inativos')->assertSee('<td><strong>AC-01</strong></td>', false);

        // Quem não é administrador não cadastra.
        $mant = $this->usuario(['mantenedor_producao'], 'mant@empresa.com');
        $this->actingAs($mant)->get('/oee/ordens-de-servico/cadastros/ativos')->assertForbidden();
        $this->post('/oee/ordens-de-servico/cadastros/ativos', ['codigo' => 'AC-02'] + $base)->assertForbidden();
    }

    public function test_ss_da_manutencao_para_um_ativo_vira_os_com_o_ativo(): void
    {
        $ar = AtivoManutencao::create(['codigo' => 'AC-01', 'descricao' => 'Ar-condicionado sala de reunião', 'tipo' => 'Ar-condicionado',
            'local' => 'Prédio 2', 'centro_custo' => '3003']);
        $solic = $this->usuario(['solicitante_manutencao'], 'ana@empresa.com', '1001');

        // A tela da SS oferece o ativo (e abre já com ele pelo link do cadastro).
        $this->actingAs($solic)->get('/oee/ordens-de-servico/solicitacoes/nova')->assertOk()->assertSee('Ativo (não produtivo)')->assertSee('AC-01 — Ar-condicionado sala de reunião');
        $this->get("/oee/ordens-de-servico/solicitacoes/nova?ativo={$ar->id}")->assertOk()
            ->assertSee('<option value="'.$ar->id.'" data-unidade="manutencao" data-cc="3003" selected>', false);

        // Ativo e máquina juntos: recusa.
        $this->post('/oee/ordens-de-servico/solicitacoes', $this->ss(['ativo_manutencao_id' => $ar->id, 'maquina_id' => $this->injetora->id]))
            ->assertSessionHasErrors('ativo_manutencao_id');
        // Sem CC informado: vale o do ativo.
        $this->post('/oee/ordens-de-servico/solicitacoes', $this->ss(['ativo_manutencao_id' => $ar->id]))->assertRedirect();
        $ss = SolicitacaoServico::latest('id')->firstOrFail();
        $this->assertSame([(int) $ar->id, '3003', null], [(int) $ss->ativo_manutencao_id, $ss->centro_custo, $ss->maquina_id]);
        $this->get("/oee/ordens-de-servico/solicitacoes/{$ss->id}")->assertOk()->assertSee('AC-01')->assertSee('Prédio 2');

        // Aprovada: a OS leva o ativo e o mostra no lugar da máquina.
        $adm = $this->usuario(['admin_producao'], 'adm@empresa.com');
        $this->actingAs($adm)->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar", [])->assertRedirect();
        $os = $ss->fresh()->ordemServico;
        $this->assertSame((int) $ar->id, (int) $os->ativo_manutencao_id);
        $this->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertOk()->assertSee('<dt>Ativo</dt>', false)->assertSee('AC-01');
        $this->get('/oee/ordens-de-servico/ordens')->assertOk()->assertSee('AC-01');
        // O cadastro do ativo lista os chamados dele.
        $this->get("/oee/ordens-de-servico/cadastros/ativos/{$ar->id}/editar")->assertOk()->assertSee($os->numeroFormatado());

        // Ativo inativo não serve para SS nova.
        $ar->forceFill(['ativo' => false])->save();
        $this->actingAs($solic)->post('/oee/ordens-de-servico/solicitacoes', $this->ss(['ativo_manutencao_id' => $ar->id]))->assertSessionHasErrors('ativo_manutencao_id');
    }

    public function test_ativo_so_na_manutencao(): void
    {
        $ar = AtivoManutencao::create(['codigo' => 'AC-01', 'descricao' => 'Ar-condicionado', 'tipo' => 'Ar-condicionado']);
        $solic = $this->usuario(['solicitante_manutencao', 'solicitante_tecnologia'], 'bia@empresa.com', '1001');
        // SS da Tecnologia não aceita ativo da manutenção.
        $this->actingAs($solic)->post('/oee/ordens-de-servico/solicitacoes', $this->ss(['unidade' => 'tecnologia', 'area_executante_id' => $this->ti->id,
            'ativo_manutencao_id' => $ar->id, 'centro_custo' => '1001']))->assertSessionHasErrors('ativo_manutencao_id');
        // Ativo cadastrado para outra unidade não entra na lista da SS nem é aceito.
        $outro = AtivoManutencao::create(['codigo' => 'TI-AC', 'descricao' => 'Ar do CPD', 'tipo' => 'Ar-condicionado', 'unidade' => 'tecnologia']);
        $this->get('/oee/ordens-de-servico/solicitacoes/nova')->assertOk()->assertDontSee('TI-AC');
        $this->post('/oee/ordens-de-servico/solicitacoes', $this->ss(['ativo_manutencao_id' => $outro->id]))->assertSessionHasErrors('ativo_manutencao_id');
    }
}

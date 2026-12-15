<?php

namespace Tests\Feature;

use App\Models\CentroCusto;
use App\Models\Edificacao;
use App\Models\Linha;
use App\Models\Manutencao\ApontamentoHoras;
use App\Models\Manutencao\AreaExecutante;
use App\Models\Manutencao\AtivoManutencao;
use App\Models\Manutencao\LocalManutencao;
use App\Models\Manutencao\Mantenedor;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Maquina;
use App\Models\Planta;
use App\Models\Usuario;
use App\Services\Aplicativo\OrdensServicoAplicativo;
use App\Services\Manutencao\AtivosQueSaoLocais;
use App\Services\Manutencao\IndicadoresManutencao;
use App\Support\AcessoOs;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Ordens de serviço › Locais (09/12/2026): cadastro de salas, banheiros… e o campo "Local" da SS — sozinho ou junto do
 * recurso —, levado para a OS na aprovação, com o CC sugerido; Ativos apontam o local; prévia dos ativos-lugares.
 */
class LocaisManutencaoTest extends TestCase
{
    use RefreshDatabase;

    private AreaExecutante $mecanica;

    private AreaExecutante $ti;

    private Maquina $injetora;

    private Edificacao $predio;

    protected function setUp(): void
    {
        parent::setUp();
        AcessoOs::limparCache();
        CentroCusto::create(['ctt_custo' => '1001', 'ctt_desc01' => 'INJECAO']);
        CentroCusto::create(['ctt_custo' => '2002', 'ctt_desc01' => 'RH']);
        CentroCusto::create(['ctt_custo' => '3003', 'ctt_desc01' => 'ADMINISTRATIVO']);
        $planta = Planta::create(['codigo' => 'P', 'nome' => 'Matriz', 'unidade' => 'ambos']);
        $this->predio = Edificacao::create(['planta_id' => $planta->id, 'codigo' => 'ADM', 'nome' => 'Prédio administrativo', 'unidade' => 'ambos']);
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
        return $dados + ['unidade' => 'manutencao', 'titulo' => 'Descarga quebrada', 'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id,
            'prioridade' => 'baixa', 'descricao' => 'A descarga do banheiro do RH não para de correr.'];
    }

    private function banheiro(array $dados = []): LocalManutencao
    {
        return LocalManutencao::create($dados + ['codigo' => 'BAN-RH', 'nome' => 'Banheiro do RH', 'tipo' => 'Banheiro',
            'edificacao_id' => $this->predio->id, 'centro_custo' => '2002', 'unidade' => 'manutencao']);
    }

    public function test_cadastro_de_locais_so_para_administradores_e_desativa_sem_excluir(): void
    {
        $adm = $this->usuario(['admin_producao'], 'adm@empresa.com');
        $this->actingAs($adm)->get('/oee/ordens-de-servico/cadastros/locais')->assertOk()->assertSee('Nenhum local encontrado')->assertSee('Novo local');
        $this->get('/oee/ordens-de-servico/cadastros/locais/novo')->assertOk()->assertSee('Sala de reunião')->assertSee('Prédio administrativo');
        $base = ['unidade' => 'manutencao', 'codigo' => 'sr-01', 'nome' => 'Sala de reunião marketing', 'tipo' => 'Sala de reunião',
            'edificacao_id' => $this->predio->id, 'andar' => '1º andar', 'centro_custo' => '3003', 'ativo' => '1'];
        $this->post('/oee/ordens-de-servico/cadastros/locais', ['tipo' => ''] + $base)->assertSessionHasErrors('tipo');
        $this->post('/oee/ordens-de-servico/cadastros/locais', ['centro_custo' => '9999'] + $base)->assertSessionHasErrors('centro_custo');
        $this->post('/oee/ordens-de-servico/cadastros/locais', $base)->assertRedirect('/oee/ordens-de-servico/cadastros/locais');
        $local = LocalManutencao::where('codigo', 'SR-01')->firstOrFail();
        $this->assertSame(['manutencao', '3003', true, (int) $this->predio->id, 1], [$local->unidade, $local->centro_custo, $local->ativo, (int) $local->edificacao_id, (int) $local->criado_por_id > 0 ? 1 : 0]);
        $this->post('/oee/ordens-de-servico/cadastros/locais', $base)->assertSessionHasErrors('codigo'); // código único

        $this->get('/oee/ordens-de-servico/cadastros/locais')->assertOk()->assertSee('SR-01')->assertSee('Prédio administrativo')
            ->assertSee('/ordens-de-servico/solicitacoes/nova?local='.$local->id, false);
        $this->get('/oee/ordens-de-servico/cadastros/locais?tipo=Banheiro')->assertOk()->assertDontSee('<td><strong>SR-01</strong></td>', false);
        // Desativar não exclui: sai da lista padrão e aparece em "Inativos".
        $this->put("/oee/ordens-de-servico/cadastros/locais/{$local->id}", ['ativo' => '0'] + $base)->assertRedirect();
        $this->assertDatabaseHas('os_locais', ['id' => $local->id, 'ativo' => false]);
        $this->get('/oee/ordens-de-servico/cadastros/locais')->assertDontSee('<td><strong>SR-01</strong></td>', false);
        $this->get('/oee/ordens-de-servico/cadastros/locais?situacao=inativos')->assertSee('<td><strong>SR-01</strong></td>', false);

        // Quem não é administrador não cadastra.
        $mant = $this->usuario(['mantenedor_producao'], 'mant@empresa.com');
        $this->actingAs($mant)->get('/oee/ordens-de-servico/cadastros/locais')->assertForbidden();
        $this->post('/oee/ordens-de-servico/cadastros/locais', ['codigo' => 'SR-02'] + $base)->assertForbidden();
    }

    public function test_ss_sem_local_especifico_funciona_como_antes(): void
    {
        $this->banheiro();
        $solic = $this->usuario(['solicitante_manutencao'], 'ana@empresa.com', '1001');
        $this->actingAs($solic)->get('/oee/ordens-de-servico/solicitacoes/nova')->assertOk()->assertSee('Sem local específico')
            ->assertSee('BAN-RH — Banheiro do RH · Banheiro · Prédio administrativo');
        $this->post('/oee/ordens-de-servico/solicitacoes', $this->ss(['local_id' => '', 'centro_custo' => '1001']))->assertRedirect();
        $ss = SolicitacaoServico::latest('id')->firstOrFail();
        $this->assertSame([null, '1001'], [$ss->local_id, $ss->centro_custo]);
    }

    public function test_ss_so_com_local_sugere_o_cc_e_leva_o_local_para_a_os(): void
    {
        $ban = $this->banheiro();
        $solic = $this->usuario(['solicitante_manutencao'], 'ana@empresa.com');
        // Link "Abrir SS" do cadastro: local, unidade e CC já vêm.
        $this->actingAs($solic)->get("/oee/ordens-de-servico/solicitacoes/nova?local={$ban->id}")->assertOk()
            ->assertSee('<option value="'.$ban->id.'" data-unidade="manutencao" data-cc="2002" selected>', false);
        // Sem CC informado: vale o do local.
        $this->post('/oee/ordens-de-servico/solicitacoes', $this->ss(['local_id' => $ban->id]))->assertRedirect();
        $ss = SolicitacaoServico::latest('id')->firstOrFail();
        $this->assertSame([(int) $ban->id, '2002', null], [(int) $ss->local_id, $ss->centro_custo, $ss->maquina_id]);
        $this->get("/oee/ordens-de-servico/solicitacoes/{$ss->id}")->assertOk()->assertSee('<dt>Local</dt>', false)->assertSee('Banheiro do RH');
        $this->get('/oee/ordens-de-servico/solicitacoes')->assertOk()->assertSee('Banheiro do RH')->assertSee('Onde');

        $adm = $this->usuario(['admin_producao'], 'adm@empresa.com');
        $this->actingAs($adm)->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar", [])->assertRedirect();
        $os = $ss->fresh()->ordemServico;
        $this->assertSame([(int) $ban->id, '2002'], [(int) $os->local_id, $os->centro_custo]);
        $this->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertOk()->assertSee('<dt>Local</dt>', false)->assertSee('BAN-RH');
        $this->get("/oee/ordens-de-servico/ordens/{$os->id}/imprimir")->assertOk()->assertSee('Banheiro do RH');
        $this->get('/oee/ordens-de-servico/ordens')->assertOk()->assertSee('Banheiro do RH');
        $this->get("/oee/ordens-de-servico/cadastros/locais/{$ban->id}/editar")->assertOk()->assertSee($os->numeroFormatado());

        // Local inativo não serve para SS nova; local de outra unidade também não.
        $ban->forceFill(['ativo' => false])->save();
        $this->actingAs($solic)->post('/oee/ordens-de-servico/solicitacoes', $this->ss(['local_id' => $ban->id]))->assertSessionHasErrors('local_id');
        $cpd = $this->banheiro(['codigo' => 'CPD', 'nome' => 'Sala dos servidores', 'tipo' => 'Sala de servidores', 'unidade' => 'tecnologia']);
        $this->get('/oee/ordens-de-servico/solicitacoes/nova')->assertOk()->assertDontSee('Sala dos servidores');
        $this->post('/oee/ordens-de-servico/solicitacoes', $this->ss(['local_id' => $cpd->id]))->assertSessionHasErrors('local_id');
    }

    public function test_local_junto_da_maquina_ou_do_ativo_nao_exclui_o_recurso(): void
    {
        $sala = $this->banheiro(['codigo' => 'SR-01', 'nome' => 'Sala de reunião marketing', 'tipo' => 'Sala de reunião', 'centro_custo' => '3003']);
        $solic = $this->usuario(['solicitante_manutencao'], 'ana@empresa.com', '1001');
        // Máquina + local: o CC é o da máquina (travado), o local fica gravado.
        $this->actingAs($solic)->post('/oee/ordens-de-servico/solicitacoes', $this->ss(['maquina_id' => $this->injetora->id, 'local_id' => $sala->id]))->assertRedirect();
        $ss = SolicitacaoServico::latest('id')->firstOrFail();
        $this->assertSame([(int) $this->injetora->id, (int) $sala->id, '1001'], [(int) $ss->maquina_id, (int) $ss->local_id, $ss->centro_custo]);
        $this->get('/oee/ordens-de-servico/solicitacoes')->assertOk()->assertSee('Injetora 01')->assertSee('Sala de reunião marketing');

        // Ativo + local: o CC do ativo vale antes do do local.
        $projetor = AtivoManutencao::create(['codigo' => 'PRJ-01', 'descricao' => 'Projetor', 'tipo' => 'Projetor', 'centro_custo' => '1001', 'local_id' => $sala->id]);
        $this->post('/oee/ordens-de-servico/solicitacoes', $this->ss(['ativo_manutencao_id' => $projetor->id, 'local_id' => $sala->id]))->assertRedirect();
        $ss = SolicitacaoServico::latest('id')->firstOrFail();
        $this->assertSame([(int) $projetor->id, (int) $sala->id, '1001'], [(int) $ss->ativo_manutencao_id, (int) $ss->local_id, $ss->centro_custo]);
    }

    public function test_revisao_sem_o_campo_local_app_antigo_mantem_o_local_da_ss(): void
    {
        $ban = $this->banheiro();
        $solic = $this->usuario(['solicitante_manutencao'], 'ana@empresa.com');
        $this->actingAs($solic)->post('/oee/ordens-de-servico/solicitacoes', $this->ss(['local_id' => $ban->id]))->assertRedirect();
        $ss = SolicitacaoServico::latest('id')->firstOrFail();
        // O aprovador revisa sem enviar local_id (como o app anterior à 0.21.0): o local continua.
        $adm = $this->usuario(['admin_producao'], 'adm@empresa.com');
        $this->actingAs($adm)->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar", $this->ss(['titulo' => 'Descarga do RH', 'centro_custo' => '2002']))->assertRedirect();
        $ss->refresh();
        $this->assertSame(['Descarga do RH', (int) $ban->id], [$ss->titulo, (int) $ss->local_id]);
        $this->assertSame((int) $ban->id, (int) $ss->ordemServico->local_id);
    }

    public function test_api_do_app_traz_os_locais_e_o_local_da_ss(): void
    {
        $ban = $this->banheiro();
        $solic = $this->usuario(['solicitante_manutencao', 'mantenedor_producao'], 'ana@empresa.com');
        $this->actingAs($solic);
        $form = app(OrdensServicoAplicativo::class)->formulario($solic);
        $this->assertSame(['BAN-RH', 'Prédio administrativo', '2002'], [$form['locais'][0]['codigo'], $form['locais'][0]['edificacao'], $form['locais'][0]['centro_custo']]);
    }

    public function test_ativo_aponta_o_local_cadastrado_e_mantem_o_texto_antigo(): void
    {
        $sala = $this->banheiro(['codigo' => 'SR-01', 'nome' => 'Sala de reunião marketing', 'tipo' => 'Sala de reunião']);
        $ar = AtivoManutencao::create(['codigo' => 'AC-01', 'descricao' => 'Ar-condicionado', 'tipo' => 'Ar-condicionado', 'local' => 'PRÉDIO 01']);
        $adm = $this->usuario(['admin_producao'], 'adm@empresa.com');
        $this->actingAs($adm)->get('/oee/ordens-de-servico/cadastros/ativos')->assertOk()->assertSee('PRÉDIO 01')->assertSee('(antigo)');
        $this->get("/oee/ordens-de-servico/cadastros/ativos/{$ar->id}/editar")->assertOk()->assertSee('Local antigo:')->assertSee('PRÉDIO 01')->assertSee('Sem local específico');
        $this->put("/oee/ordens-de-servico/cadastros/ativos/{$ar->id}", ['unidade' => 'manutencao', 'codigo' => 'AC-01', 'descricao' => 'Ar-condicionado',
            'tipo' => 'Ar-condicionado', 'local_id' => $sala->id, 'ativo' => '1'])->assertRedirect();
        $ar->refresh();
        $this->assertSame([(int) $sala->id, 'PRÉDIO 01'], [(int) $ar->local_id, $ar->local]); // texto antigo NÃO é apagado
        $this->get('/oee/ordens-de-servico/cadastros/ativos')->assertOk()->assertSee('Sala de reunião marketing')->assertDontSee('(antigo)');
    }

    public function test_indicadores_por_centro_de_custo_usam_o_local_da_os_sem_maquina(): void
    {
        $ban = $this->banheiro();
        $adm = $this->usuario(['admin_producao'], 'adm@empresa.com');
        $os = OrdemServico::create(['unidade' => 'manutencao', 'tipo' => 'corretiva', 'titulo' => 'Descarga', 'descricao' => 'x', 'status' => 'aberta',
            'area_executante_id' => $this->mecanica->id, 'local_id' => $ban->id, 'centro_custo' => '1001', 'prioridade' => 'baixa']);
        $m = Mantenedor::create(['nome' => 'Zé', 'unidade' => 'manutencao', 'ativo' => true]);
        ApontamentoHoras::create(['ordem_servico_id' => $os->id, 'mantenedor_id' => $m->id,
            'inicio' => now()->subHours(2), 'fim' => now()->subHour(), 'minutos_normais' => 60, 'minutos_extras' => 0]);
        $this->actingAs($adm);
        $hoje = CarbonImmutable::now(config('app.timezone_local', 'America/Sao_Paulo'));
        $d = app(IndicadoresManutencao::class)->dados($adm, 'manutencao', $hoje->startOfMonth(), $hoje);
        $setor = $d['setores']->first();
        $this->assertStringStartsWith('2002', $setor['nome']);
        // Título do card só com o nome do setor (15/12/2026) e "Onde" = serviço geral pelo local.
        $this->assertSame('RH', $setor['titulo']);
        $this->assertSame('Serviço geral — BAN-RH — Banheiro do RH', $setor['ordens'][0]['onde_rotulo']);
        $this->assertSame('local:'.$ban->id, $setor['ordens'][0]['onde']);

        // Sem local = "Serviço geral"; ativo e item de TI entram no mesmo "Onde" (com o tipo).
        $geral = OrdemServico::create(['unidade' => 'manutencao', 'tipo' => 'corretiva', 'titulo' => 'Pintura', 'descricao' => 'x', 'status' => 'aberta',
            'area_executante_id' => $this->mecanica->id, 'centro_custo' => '2002', 'prioridade' => 'baixa']);
        $ar = AtivoManutencao::create(['codigo' => 'AC-01', 'descricao' => 'Ar-condicionado', 'tipo' => 'Ar-condicionado', 'centro_custo' => '2002']);
        $comAtivo = OrdemServico::create(['unidade' => 'manutencao', 'tipo' => 'corretiva', 'titulo' => 'Ar', 'descricao' => 'x', 'status' => 'aberta',
            'area_executante_id' => $this->mecanica->id, 'ativo_manutencao_id' => $ar->id, 'centro_custo' => '2002', 'prioridade' => 'baixa']);
        foreach ([[$geral, 30], [$comAtivo, 90]] as [$o, $min]) {
            ApontamentoHoras::create(['ordem_servico_id' => $o->id, 'mantenedor_id' => $m->id,
                'inicio' => now()->subHours(2), 'fim' => now()->subHour(), 'minutos_normais' => $min, 'minutos_extras' => 0]);
        }
        $onde = collect(app(IndicadoresManutencao::class)->dados($adm, 'manutencao', $hoje->startOfMonth(), $hoje, 'centro_custo')['setores']->first()['maquinas'])
            ->map(fn ($x) => [$x['chave'], $x['tipo'], $x['minutos']])->all();
        $this->assertSame([['ativo:'.$ar->id, 'Ativo', 90], ['local:'.$ban->id, 'Serviço geral', 60], ['geral', 'Serviço geral', 30]], $onde);
        $this->get('/oee/ordens-de-servico/indicadores?unidade=manutencao&setor=centro_custo')->assertOk()
            ->assertSee('<h3 title="2002 RH">RH</h3>', false)->assertSee('<th>Onde</th>', false)->assertSee('value="ativo:'.$ar->id.'"', false);
    }

    public function test_previa_dos_ativos_que_sao_lugares_nao_grava_nada(): void
    {
        AtivoManutencao::create(['codigo' => 'UTE-013', 'descricao' => 'UTENSILIOS-BANHEIROS RH', 'tipo' => 'UTE-013', 'local' => 'PRÉDIO 01', 'centro_custo' => '2002']);
        AtivoManutencao::create(['codigo' => 'UTE-010', 'descricao' => 'UTENSÍLIOS-SALA DE REUNIÃO MARKETING', 'tipo' => 'UTE-010']);
        AtivoManutencao::create(['codigo' => 'AC-01', 'descricao' => 'Ar-condicionado', 'tipo' => 'Ar-condicionado']);
        $p = app(AtivosQueSaoLocais::class)->propostas()->keyBy('codigo');
        $this->assertSame(['UTE-010', 'UTE-013'], $p->keys()->sort()->values()->all());
        $this->assertSame(['BANHEIROS RH', 'Banheiro', '2002', 'Local antigo do ativo: PRÉDIO 01'], [$p['UTE-013']['nome'], $p['UTE-013']['tipo'], $p['UTE-013']['centro_custo'], $p['UTE-013']['observacao']]);
        $this->assertSame(['SALA DE REUNIÃO MARKETING', 'Sala de reunião'], [$p['UTE-010']['nome'], $p['UTE-010']['tipo']]);
        Artisan::call('locais:propor-dos-ativos');
        $this->assertStringContainsString('NADA foi alterado', Artisan::output());
        $this->assertSame(0, LocalManutencao::count());
        $this->assertSame(3, AtivoManutencao::where('ativo', true)->count());
    }
}

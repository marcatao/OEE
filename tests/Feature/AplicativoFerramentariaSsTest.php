<?php

namespace Tests\Feature;

use App\Models\CentroCusto;
use App\Models\Ferramentaria\FerramentaMolde;
use App\Models\Manutencao\AreaExecutante;
use App\Models\Manutencao\HistoricoOs;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Usuario;
use App\Services\Aplicativo\LoginAplicativo;
use App\Support\AcessoOs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Aplicativo 0.32.0: abrir SS da Ferramentaria pelo app (pedido do usuário em 21/12/2026) — a MESMA regra do portal
 * (SolicitacaoController::abrir): "O chamado é para" travado em ferramenta/molde do portal, tipos da Ferramentaria,
 * prazo de entrega opcional e nunca no passado, sem Local. Apps antigos não recebem a unidade.
 */
class AplicativoFerramentariaSsTest extends TestCase
{
    use RefreshDatabase;

    private const VERIFICADOR = 'segredo-do-app-com-pelo-menos-quarenta-e-tres-caracteres-123';

    private AreaExecutante $area;

    private FerramentaMolde $molde;

    private Usuario $solicitante;

    protected function setUp(): void
    {
        parent::setUp();
        config(['oee.app.tolerancia_horario_min' => 0]);
        Carbon::setTestNow(Carbon::parse('2026-12-21 10:00', config('oee.fuso_exibicao'))->utc());
        AcessoOs::limparCache();
        CentroCusto::create(['ctt_custo' => '3104', 'ctt_desc01' => 'FERRAMENTARIA']);
        $this->area = AreaExecutante::create(['codigo' => 'FER', 'nome' => 'Ferramentaria', 'unidade' => 'ferramentaria']);
        $this->molde = FerramentaMolde::create(['unidade' => 'ferramentaria', 'codigo' => 'MD-0142', 'descricao' => 'Molde tampa caixa 4x2']);
        $this->solicitante = Usuario::create(['entra_oid' => 'oid-sol', 'nome' => 'Sol', 'email' => 'sol@empresa.com', 'local_escritorio' => '3104']);
        $this->solicitante->definirPerfis(['solicitante_ferramentaria']);
        $this->solicitante = $this->solicitante->fresh();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function api(string $metodo, string $url, array $dados = [])
    {
        app('auth')->forgetGuards();
        $login = app(LoginAplicativo::class);
        $this->solicitante->forceFill(['permite_app' => true])->save();
        $token = $login->trocarCodigo($login->criarCodigo($this->solicitante, LoginAplicativo::desafioDe(self::VERIFICADOR)), self::VERIFICADOR, null, null)['token'];

        return $this->json($metodo, '/oee/api/app/os/'.$url, $dados, ['Authorization' => 'Bearer '.$token]);
    }

    private function campos(array $extra = []): array
    {
        return $extra + ['unidade' => 'ferramentaria', 'area_executante_id' => $this->area->id, 'recurso' => 'ferramenta',
            'ferramenta_molde_id' => $this->molde->id, 'titulo' => 'Cavidade quebrada', 'tipo' => 'troca_formacao', 'prioridade' => 'alta',
            'descricao' => 'Quebrou a cavidade 3', 'centro_custo' => '3104', 'prazo_entrega' => '2026-12-28', 'maquina_parada' => '0', 'risco_integridade' => '0'];
    }

    public function test_formulario_traz_a_ferramentaria_so_para_o_app_novo(): void
    {
        // App antigo (sem ?ferramentaria=1): a unidade não aparece (ele não pede o prazo nem o molde do portal).
        $antigo = $this->api('GET', 'formulario')->assertOk()->json();
        $this->assertNotContains('ferramentaria', array_column($antigo['unidades'], 'valor'));

        $novo = $this->api('GET', 'formulario?ferramentaria=1')->assertOk()
            ->assertJsonPath('ferramentas_molde.0.codigo', 'MD-0142')->assertJsonPath('ferramentas_molde.0.unidade', 'ferramentaria')
            ->assertJsonPath('chamado_para.por_unidade.ferramentaria', ['ferramenta'])
            ->assertJsonPath('prazo_entrega.unidades', ['ferramentaria'])->assertJsonPath('prazo_entrega.hoje', '2026-12-21')
            ->assertJsonPath('sem_local', ['ferramentaria'])->json();
        $this->assertContains('ferramentaria', array_column($novo['unidades'], 'valor'));
        $this->assertSame(array_keys(SolicitacaoServico::TIPOS_FERRAMENTARIA), array_column($novo['tipos_por_unidade']['ferramentaria'], 'valor'));
        $this->assertSame(array_keys(SolicitacaoServico::TIPOS), array_column($novo['tipos_por_unidade']['manutencao'], 'valor'));
    }

    public function test_abre_ss_da_ferramentaria_pelo_app_com_molde_e_prazo(): void
    {
        $this->api('POST', 'solicitacoes', $this->campos())->assertOk()->assertJsonPath('ok', true)
            ->assertJsonPath('mensagem', fn ($m) => str_contains($m, 'aprovação de Projetos'));
        $ss = SolicitacaoServico::latest('id')->firstOrFail();
        $this->assertSame(['ferramentaria', 'pendente', (int) $this->molde->id, 'troca_formacao', '2026-12-28'],
            [$ss->unidade, $ss->status, (int) $ss->ferramenta_molde_id, $ss->tipo, $ss->prazo_entrega?->format('Y-m-d')]);
        $this->assertNull($ss->local_id);
        $this->assertTrue(HistoricoOs::where('solicitacao_id', $ss->id)->where('acao', 'aberta')->where('observacao', 'like', '%(aplicativo)%')->exists());

        // Sem prazo também vale (opcional).
        $this->api('POST', 'solicitacoes', $this->campos(['prazo_entrega' => '']))->assertOk();
        $this->assertNull(SolicitacaoServico::latest('id')->firstOrFail()->prazo_entrega);
    }

    public function test_recusa_prazo_no_passado_tipo_de_outra_unidade_e_sem_molde(): void
    {
        $this->api('POST', 'solicitacoes', $this->campos(['prazo_entrega' => '2026-12-20']))->assertStatus(422)->assertJsonValidationErrors('prazo_entrega');
        $this->api('POST', 'solicitacoes', $this->campos(['tipo' => 'preventiva']))->assertStatus(422)->assertJsonValidationErrors('tipo');
        $this->api('POST', 'solicitacoes', $this->campos(['ferramenta_molde_id' => '']))->assertStatus(422)->assertJsonValidationErrors('ferramenta_molde_id');
        $this->assertSame(0, SolicitacaoServico::count());
    }
}

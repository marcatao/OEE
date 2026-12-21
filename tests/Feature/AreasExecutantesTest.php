<?php

namespace Tests\Feature;

use App\Models\Manutencao\ApontamentoHoras;
use App\Models\Manutencao\AreaExecutante;
use App\Models\Manutencao\Mantenedor;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Usuario;
use App\Services\Aplicativo\LoginAplicativo;
use App\Services\Manutencao\EscalonamentoManutencao;
use App\Support\AcessoOs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CalendarioDeTeste;
use Tests\TestCase;

/**
 * Áreas executantes — layout novo (pedido do usuário em 21/12/2026, prévia aprovada): resumo mensal pela conta do
 * Painel, painel lateral e o check "Tocar no celular dos gestores somente máquina parada" (salva sozinho; o toque do
 * escalonamento no app segue o check, o portal continua com todos).
 */
class AreasExecutantesTest extends TestCase
{
    use CalendarioDeTeste;
    use RefreshDatabase;

    private const VERIFICADOR = 'segredo-do-app-com-pelo-menos-quarenta-e-tres-caracteres-123';

    private AreaExecutante $mecanica;

    protected function setUp(): void
    {
        parent::setUp();
        config(['oee.app.tolerancia_horario_min' => 0]);
        AcessoOs::limparCache();
        $this->mecanica = AreaExecutante::create(['codigo' => 'MEC', 'nome' => 'Mecânica', 'unidade' => 'manutencao',
            'meta_atendimento_min' => 1, 'meta_reparo_min' => 2, 'escalar_diretor_atendimento_min' => 1, 'escalar_diretor_reparo_min' => 3]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function usuario(array $perfis, string $email): Usuario
    {
        $u = Usuario::create(['entra_oid' => "oid-{$email}", 'nome' => ucfirst(strtok($email, '@')), 'email' => $email]);
        $u->definirPerfis($perfis);

        return $u->fresh();
    }

    private function token(Usuario $u): string
    {
        $login = app(LoginAplicativo::class);

        return $login->trocarCodigo($login->criarCodigo(tap($u, fn ($u) => $u->forceFill(['permite_app' => true])->save()), LoginAplicativo::desafioDe(self::VERIFICADOR)), self::VERIFICADOR, null, null)['token'];
    }

    private function osEmReparo(bool $parada): OrdemServico
    {
        $os = OrdemServico::create(['unidade' => 'manutencao', 'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id,
            'prioridade' => 'baixa', 'descricao' => 'Troca', 'titulo' => 'Troca', 'status' => 'em_execucao', 'maquina_parada' => $parada]);
        $m = Mantenedor::create(['nome' => 'Zé '.$os->id] + $this->jornadaGravada());
        ApontamentoHoras::create(['ordem_servico_id' => $os->id, 'mantenedor_id' => $m->id, 'inicio' => now(), 'fim' => now()->addMinute()]);

        return $os;
    }

    private function appItens(Usuario $u): array
    {
        app('auth')->forgetGuards();

        return $this->json('GET', '/oee/api/app/escalonamentos', [], ['Authorization' => 'Bearer '.$this->token($u)])->assertOk()->json('itens');
    }

    public function test_tela_nova_com_resumo_mensal_pela_conta_do_painel(): void
    {
        $adm = $this->usuario(['admin_producao'], 'adm@empresa.com');
        $sol = $this->usuario(['solicitante_manutencao'], 'ana@empresa.com');
        Carbon::setTestNow('2026-12-10 10:00:00');
        $ss = SolicitacaoServico::create(['titulo' => 'Vazamento', 'unidade' => 'manutencao', 'solicitante_id' => $sol->id, 'tipo' => 'corretiva',
            'area_executante_id' => $this->mecanica->id, 'prioridade' => 'alta', 'descricao' => 'x', 'status' => 'aprovada']);
        $os = OrdemServico::create(['unidade' => 'manutencao', 'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id, 'solicitacao_id' => $ss->id,
            'descricao' => 'x', 'titulo' => 'Vazamento', 'status' => 'concluida', 'concluida_em' => now()->addMinutes(90)]);
        $m = Mantenedor::create(['nome' => 'Zé'] + $this->jornadaGravada());
        ApontamentoHoras::create(['ordem_servico_id' => $os->id, 'mantenedor_id' => $m->id, 'inicio' => now()->addMinutes(30), 'fim' => now()->addMinutes(60)]);
        Carbon::setTestNow('2026-12-21 10:00:00');

        $this->actingAs($adm)->get('/oee/ordens-de-servico/cadastros/areas?mes=2026-12')->assertOk()
            ->assertSee('Resumo mensal por área')->assertSee('Como funcionam as metas?')->assertSee('+ Nova área executante')
            ->assertSee('Mostrar apenas ativas')->assertSee('Tocar no celular dos gestores somente máquina parada')
            ->assertSee('1 OS')->assertSee('Atend.: 00:30 · Reparo: 01:00')->assertSee('Salvar alterações');
        // Outro mês (dentro dos últimos 12): sem OS concluídas.
        $this->get('/oee/ordens-de-servico/cadastros/areas?mes=2026-11')->assertOk()->assertSee('0 OS');
    }

    public function test_check_nasce_marcado_e_salva_sozinho_so_para_quem_administra_a_area(): void
    {
        $this->assertTrue($this->mecanica->fresh()->tocar_so_maquina_parada);
        $adm = $this->usuario(['admin_producao'], 'adm@empresa.com');
        $this->actingAs($adm)->postJson('/oee/ordens-de-servico/cadastros/areas/'.$this->mecanica->id.'/tocar-so-maquina-parada', ['tocar' => false])
            ->assertOk()->assertJson(['ok' => true, 'tocar' => false]);
        $a = $this->mecanica->fresh();
        $this->assertFalse($a->tocar_so_maquina_parada);
        $this->assertSame((int) $adm->id, (int) $a->atualizado_por_id);

        // Sem perfil de administrador: recusado pelo grupo de rotas; administrador de outra unidade: não enxerga a área.
        $this->actingAs($this->usuario(['gestor_manutencao'], 'gestor@empresa.com'))
            ->postJson('/oee/ordens-de-servico/cadastros/areas/'.$this->mecanica->id.'/tocar-so-maquina-parada', ['tocar' => true])->assertForbidden();
        $this->actingAs($this->usuario(['admin_tecnologia'], 'ti@empresa.com'))
            ->postJson('/oee/ordens-de-servico/cadastros/areas/'.$this->mecanica->id.'/tocar-so-maquina-parada', ['tocar' => true])->assertNotFound();
        $this->assertFalse($this->mecanica->fresh()->tocar_so_maquina_parada);

        // Salvar a área pelo painel não mexe no check.
        $this->actingAs($adm)->put('/oee/ordens-de-servico/cadastros/areas/'.$this->mecanica->id, ['unidade' => 'manutencao', 'codigo' => 'MEC',
            'nome' => 'Mecânica', 'ativo' => 1, 'meta_atendimento' => '00:01', 'meta_reparo' => '00:02'])->assertRedirect();
        $this->assertFalse($this->mecanica->fresh()->tocar_so_maquina_parada);
    }

    public function test_com_o_check_o_app_so_toca_maquina_parada_e_o_portal_mostra_todos(): void
    {
        $gestor = $this->usuario(['gestor_manutencao'], 'gestor@empresa.com');
        $servico = app(EscalonamentoManutencao::class);
        Carbon::setTestNow('2026-12-18 08:00:00');
        $semParada = $this->osEmReparo(false);
        $comParada = $this->osEmReparo(true);
        Carbon::setTestNow('2026-12-18 08:03:00');
        $servico->conferir();

        $this->assertCount(2, $servico->alertasPara($gestor)); // portal (quadro e sino): todos
        $itens = $this->appItens($gestor);
        $this->assertCount(1, $itens);
        $this->assertSame((int) $comParada->id, $itens[0]['os_id']);
        $this->assertNotSame((int) $semParada->id, $itens[0]['os_id']);
    }

    public function test_sem_o_check_o_app_toca_todos(): void
    {
        $gestor = $this->usuario(['gestor_manutencao'], 'gestor@empresa.com');
        $this->mecanica->update(['tocar_so_maquina_parada' => false]);
        $servico = app(EscalonamentoManutencao::class);
        Carbon::setTestNow('2026-12-18 08:00:00');
        $this->osEmReparo(false);
        $this->osEmReparo(true);
        Carbon::setTestNow('2026-12-18 08:03:00');
        $servico->conferir();

        $this->assertCount(2, $servico->alertasPara($gestor));
        $this->assertCount(2, $this->appItens($gestor));
    }
}

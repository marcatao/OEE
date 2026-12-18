<?php

namespace Tests\Feature;

use App\Models\Entra\AgendaSincronizacaoEntra;
use App\Models\Entra\ExecucaoSincronizacaoEntra;
use App\Models\Entra\HistoricoAgendaEntra;
use App\Models\Entra\MudancaSituacaoEntra;
use App\Models\Usuario;
use App\Services\Entra\SincronizacaoEntra;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Segurança › Sincronização Entra ID: agenda, espelho da situação nos dois sentidos e histórico. */
class SincronizacaoEntraTest extends TestCase
{
    use RefreshDatabase;

    private const ANA = '11111111-0000-0000-0000-000000000001';

    private const BIA = '11111111-0000-0000-0000-000000000002';

    private const CAIO = '11111111-0000-0000-0000-000000000003';

    private const DANI = '11111111-0000-0000-0000-000000000004';

    private function admin(): Usuario
    {
        return Usuario::create(['entra_oid' => 'adm', 'nome' => 'TI', 'email' => 'ti@empresa.com', 'perfil' => 'admin']);
    }

    private function falsoGraph(array $contas): void
    {
        config(['services.azure.tenant' => '11111111-1111-1111-1111-111111111111', 'services.azure.client_id' => 'cli', 'services.azure.client_secret' => 'seg']);
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok-app']),
            'graph.microsoft.com/v1.0/users?*' => Http::response(['value' => $contas]),
            'graph.microsoft.com/v1.0/users/*' => Http::response(null, 204),
            'graph.microsoft.com/v1.0/groups?*' => Http::response(['value' => []]),
        ]);
    }

    private function conta(string $oid, bool $habilitada, string $nome = 'X'): array
    {
        return ['id' => $oid, 'displayName' => $nome, 'mail' => strtolower($nome).'@empresa.com', 'accountEnabled' => $habilitada, 'userType' => 'Member'];
    }

    private function dadosAgenda(array $extra = []): array
    {
        return $extra + [
            'ativo' => 1, 'dias' => [1, 2, 3, 4, 5], 'horarios' => ['06:00', '', '13:30'],
            'usuarios' => 1, 'grupos' => 0, 'espelhar_situacao' => 1, 'refletir_no_entra' => 0,
        ];
    }

    public function test_so_o_administrador_de_tecnologia_abre_e_grava_com_historico(): void
    {
        $op = Usuario::create(['entra_oid' => 'op', 'nome' => 'Op', 'email' => 'op@empresa.com']);
        $op->definirPerfis(['admin_producao']);
        $this->actingAs($op->fresh())->get('/oee/admin/entra-id')->assertForbidden();

        $adm = $this->admin();
        $this->actingAs($adm)->get('/oee/admin/entra-id')->assertOk()->assertSee('Sincronização com o Entra ID')->assertSee('ainda não rodou');

        $this->actingAs($adm)->put('/oee/admin/entra-id', $this->dadosAgenda())->assertRedirect('/oee/admin/entra-id')->assertSessionHas('ok');
        $agenda = AgendaSincronizacaoEntra::first();
        $this->assertSame(['06:00', '13:30'], $agenda->listaHorarios());
        $this->assertSame([1, 2, 3, 4, 5], $agenda->dias());
        $this->assertSame((int) $adm->id, (int) $agenda->atualizado_por_id);
        $this->assertSame(1, HistoricoAgendaEntra::count());

        // Gravar igual não cria histórico; mudar cria, com o que mudou.
        $this->actingAs($adm)->put('/oee/admin/entra-id', $this->dadosAgenda())->assertSessionHas('ok', 'Nada mudou na configuração.');
        $this->assertSame(1, HistoricoAgendaEntra::count());
        $this->actingAs($adm)->put('/oee/admin/entra-id', $this->dadosAgenda(['refletir_no_entra' => 1]));
        $this->assertSame(2, HistoricoAgendaEntra::count());
        $this->assertStringContainsString('Refletir desativação portal → Entra ID: desligado → ligado', HistoricoAgendaEntra::latest('id')->first()->resumo);
        $this->actingAs($adm)->get('/oee/admin/entra-id')->assertSee('Refletir desativação');

        // Ligada sem horário = recusa.
        $this->actingAs($adm)->put('/oee/admin/entra-id', $this->dadosAgenda(['horarios' => ['', '']]))->assertSessionHasErrors('horarios');
    }

    public function test_agenda_roda_no_horario_e_espelha_a_situacao_do_entra(): void
    {
        $adm = $this->admin();
        $this->actingAs($adm)->put('/oee/admin/entra-id', $this->dadosAgenda());
        $ana = Usuario::create(['entra_oid' => self::ANA, 'nome' => 'Ana', 'email' => 'ana@empresa.com', 'ativo' => true]);   // desabilitada no Entra
        $bia = Usuario::create(['entra_oid' => self::BIA, 'nome' => 'Bia', 'email' => 'bia@empresa.com', 'ativo' => false]);  // habilitada: ativa
        $caio = Usuario::create(['entra_oid' => self::CAIO, 'nome' => 'Caio', 'email' => 'caio@empresa.com', 'ativo' => false]);
        $caio->forceFill(['bloqueado_no_portal_em' => now()])->save(); // bloqueado só no portal: não volta
        $dani = Usuario::create(['entra_oid' => self::DANI, 'nome' => 'Dani', 'email' => 'dani@empresa.com', 'ativo' => true]); // apagada no Entra
        $this->falsoGraph([$this->conta(self::ANA, false, 'Ana'), $this->conta(self::BIA, true, 'Bia'), $this->conta(self::CAIO, true, 'Caio')]);
        $servico = app(SincronizacaoEntra::class);

        // Segunda-feira 05:59 (Brasília): nada; 06:00: roda; 06:05 de novo: já rodou.
        $segunda = Carbon::create(2026, 12, 14, 5, 59, 0, 'America/Sao_Paulo');
        $this->assertNull($servico->executarSeDevido($segunda->copy()));
        $this->assertSame('2026-12-14 09:00', $servico->proxima($segunda->copy())->format('Y-m-d H:i')); // UTC
        $execucao = $servico->executarSeDevido($segunda->copy()->addMinute());
        $this->assertSame('sucesso', $execucao->situacao, (string) $execucao->mensagem);
        $this->assertNull($servico->executarSeDevido($segunda->copy()->addMinutes(6)));
        // Sábado não está na agenda.
        $this->assertNull($servico->executarSeDevido(Carbon::create(2026, 12, 19, 6, 1, 0, 'America/Sao_Paulo')));

        $this->assertFalse($ana->fresh()->ativo);
        $this->assertFalse($ana->fresh()->entra_conta_habilitada);
        $this->assertTrue($bia->fresh()->ativo);
        $this->assertFalse($caio->fresh()->ativo);
        $this->assertFalse($dani->fresh()->ativo);
        $this->assertTrue($adm->fresh()->ativo); // id fora do padrão do Entra (usuário técnico): não mexe
        $this->assertSame(3, MudancaSituacaoEntra::where('sincronizacao_id', $execucao->id)->count());
        $this->assertStringContainsString('1 usuário(s) ativado(s) e 2 desativado(s)', $execucao->mensagem);

        // A informação aparece para o administrador: tela da sincronização e Usuários/Grupos.
        $this->actingAs($adm)->get('/oee/admin/entra-id')->assertSee('Conta desabilitada no Entra ID.')->assertSee('Concluída');
        $this->actingAs($adm)->get('/oee/cadastros/logins/usuarios')->assertSee('Última sincronização com o Entra ID');
        $this->actingAs($adm)->get('/oee/cadastros/logins/grupos')->assertSee('Última sincronização com o Entra ID');
    }

    public function test_sincronizar_agora_entra_na_fila_e_o_agendador_roda(): void
    {
        $adm = $this->admin();
        $this->actingAs($adm)->post('/oee/admin/entra-id/executar')->assertSessionHas('ok');
        $this->assertNotNull(AgendaSincronizacaoEntra::first()->executar_agora_em);
        $this->falsoGraph([$this->conta(self::BIA, true, 'Bia')]);

        $this->artisan('entra:sincronizar-agendada')->assertSuccessful();

        $execucao = ExecucaoSincronizacaoEntra::sole();
        $this->assertSame(['manual', 'sucesso', (int) $adm->id], [$execucao->origem, $execucao->situacao, (int) $execucao->solicitado_por_id]);
        $this->assertNull(AgendaSincronizacaoEntra::first()->executar_agora_em);
        // Padrão: sem espelhar, a conta nova chega bloqueada.
        $this->assertFalse(Usuario::where('entra_oid', self::BIA)->first()->ativo);
    }

    public function test_trava_nao_desativa_em_massa(): void
    {
        $adm = $this->admin();
        $this->actingAs($adm)->put('/oee/admin/entra-id', $this->dadosAgenda());
        for ($i = 1; $i <= 12; $i++) {
            Usuario::create(['entra_oid' => sprintf('22222222-0000-0000-0000-%012d', $i), 'nome' => "U{$i}", 'email' => "u{$i}@empresa.com", 'ativo' => true]);
        }
        $this->falsoGraph([$this->conta(self::BIA, true, 'Bia')]); // nenhum dos 12 veio

        $execucao = app(SincronizacaoEntra::class)->executar('manual', $adm->id);

        $this->assertSame(12, Usuario::where('entra_oid', 'like', '22222222%')->where('ativo', true)->count());
        $this->assertStringContainsString('12 desativação(ões) suspensa(s)', $execucao->mensagem);
    }

    public function test_desativar_no_portal_reflete_no_entra_quando_ligado(): void
    {
        $adm = $this->admin();
        $ana = Usuario::create(['entra_oid' => self::ANA, 'nome' => 'Ana', 'email' => 'ana@empresa.com', 'ativo' => true]);
        $this->falsoGraph([]);

        // Desligado: só o portal, marcado para a sincronização não reativar.
        $this->actingAs($adm)->put("/oee/cadastros/logins/usuarios/{$ana->id}", ['ativo' => 0])->assertSessionHas('ok');
        $this->assertNotNull($ana->fresh()->bloqueado_no_portal_em);
        Http::assertNotSent(fn (Request $r) => $r->method() === 'PATCH');

        $this->actingAs($adm)->put('/oee/admin/entra-id', $this->dadosAgenda(['refletir_no_entra' => 1]));
        $this->actingAs($adm)->put("/oee/cadastros/logins/usuarios/{$ana->id}", ['ativo' => 1]);
        $this->actingAs($adm)->put("/oee/cadastros/logins/usuarios/{$ana->id}", ['ativo' => 0])->assertSessionMissing('erro');

        Http::assertSent(fn (Request $r) => $r->method() === 'PATCH' && str_ends_with($r->url(), '/users/'.self::ANA) && $r['accountEnabled'] === false);
        Http::assertSent(fn (Request $r) => $r->method() === 'PATCH' && $r['accountEnabled'] === true);
        $this->assertNull($ana->fresh()->bloqueado_no_portal_em);
        $this->assertFalse($ana->fresh()->entra_conta_habilitada);
        $this->assertSame(['ativado_no_entra', 'desativado_no_entra'], MudancaSituacaoEntra::orderBy('id')->pluck('acao')->all());
        $this->assertSame((int) $adm->id, (int) MudancaSituacaoEntra::latest('id')->first()->feito_por_id);
    }

    public function test_entra_recusa_vira_aviso_e_bloqueio_so_no_portal(): void
    {
        $adm = $this->admin();
        $ana = Usuario::create(['entra_oid' => self::ANA, 'nome' => 'Ana', 'email' => 'ana@empresa.com', 'ativo' => true]);
        $this->actingAs($adm)->put('/oee/admin/entra-id', $this->dadosAgenda(['refletir_no_entra' => 1]));
        config(['services.azure.tenant' => 't', 'services.azure.client_id' => 'c', 'services.azure.client_secret' => 's']);
        Http::fake(['login.microsoftonline.com/*' => Http::response(['access_token' => 'x']), 'graph.microsoft.com/*' => Http::response([], 403)]);

        $this->actingAs($adm)->put("/oee/cadastros/logins/usuarios/{$ana->id}", ['ativo' => 0])
            ->assertSessionHas('erro', fn ($m) => str_contains($m, 'User.EnableDisableAccount.All'));

        $this->assertFalse($ana->fresh()->ativo);
        $this->assertNotNull($ana->fresh()->bloqueado_no_portal_em);
        $this->assertSame('erro_no_entra', MudancaSituacaoEntra::sole()->acao);
    }
}

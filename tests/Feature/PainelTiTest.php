<?php

namespace Tests\Feature;

use App\Models\DispositivoIot;
use App\Models\Linha;
use App\Models\Manutencao\ApontamentoHoras;
use App\Models\Manutencao\AreaExecutante;
use App\Models\Manutencao\Mantenedor;
use App\Models\Manutencao\OrdemServico;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Maquina;
use App\Models\Planta;
use App\Models\Usuario;
use App\Services\Manutencao\HorasManutencao;
use App\Services\Tecnologia\PainelTi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Painel de TI para a TV (pedido do usuário em 11/12/2026). */
class PainelTiTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(array $perfis, string $nome): Usuario
    {
        $u = Usuario::create(['entra_oid' => "oid-{$nome}", 'nome' => $nome, 'email' => strtolower($nome).'@empresa.com']);
        $u->definirPerfis($perfis);

        return $u->fresh();
    }

    private function ss(string $unidade, string $titulo, Usuario $solicitante, array $extra = []): SolicitacaoServico
    {
        $area = AreaExecutante::withoutGlobalScopes()->firstOrCreate(['codigo' => strtoupper(substr($unidade, 0, 3))],
            ['nome' => "Área {$unidade}", 'unidade' => $unidade, 'meta_atendimento_min' => 60]);

        return SolicitacaoServico::create($extra + ['tipo' => 'corretiva', 'prioridade' => 'baixa', 'status' => 'pendente',
            'solicitante_id' => $solicitante->id, 'descricao' => 'x', 'unidade' => $unidade, 'area_executante_id' => $area->id, 'titulo' => $titulo]);
    }

    public function test_mostra_so_os_chamados_da_tecnologia_com_os_em_andamento_e_iot(): void
    {
        $admin = $this->usuario(['admin_tecnologia', 'admin_producao'], 'Bia');
        $ana = $this->usuario(['solicitante_tecnologia'], 'Ana');
        $this->ss('tecnologia', 'Impressora do RH parada', $ana, ['prioridade' => 'alta', 'risco_integridade' => true]);
        $this->ss('manutencao', 'Vazamento na injetora', $ana);
        $ssOs = $this->ss('tecnologia', 'Notebook sem rede', $ana, ['status' => 'aprovada']);
        $os = OrdemServico::create(['tipo' => 'corretiva', 'prioridade' => 'baixa', 'status' => 'em_execucao', 'solicitante_id' => $ana->id,
            'descricao' => 'x', 'unidade' => 'tecnologia', 'area_executante_id' => $ssOs->area_executante_id, 'titulo' => 'Notebook sem rede',
            'solicitacao_id' => $ssOs->id]);
        $mant = Mantenedor::withoutGlobalScopes()->create(['nome' => 'Carlos Técnico', 'unidade' => 'tecnologia', 'ativo' => false]);
        ApontamentoHoras::create(['ordem_servico_id' => $os->id, 'mantenedor_id' => $mant->id, 'inicio' => now()->subMinutes(20)]);

        $iot = DispositivoIot::create(['codigo' => 'IOT01', 'nome' => 'Gateway Injetoras', 'tipo' => 'contador', 'protocolo' => 'mqtt',
            'endereco' => '192.168.100.50', 'ativo' => true]);
        $iot->forceFill(['ultimo_sinal_em' => now()->subMinute()])->save();
        DispositivoIot::create(['codigo' => 'IOT02', 'nome' => 'Gateway Prensa', 'tipo' => 'contador', 'protocolo' => 'mqtt', 'ativo' => true])
            ->forceFill(['ultimo_sinal_em' => now()->subHours(3)])->save();
        $planta = Planta::create(['codigo' => 'P', 'nome' => 'Planta']);
        $linha = Linha::create(['planta_id' => $planta->id, 'codigo' => 'L', 'nome' => 'Linha']);
        Maquina::create(['linha_id' => $linha->id, 'codigo' => 'INJ1', 'nome' => 'Injetora 01', 'ativo' => true,
            'iot1_dispositivo_id' => $iot->id, 'iot1_canal' => 'chd2_value', 'iot1_tipo' => 'producao']);

        $this->actingAs($admin)->get('/oee/tecnologia/painel')->assertOk()
            ->assertSee('Central de TI')
            // 16/12/2026: sem tempo médio e satisfação; música ambiente no topo.
            ->assertDontSee('Tempo médio (mês)')->assertDontSee('Satisfação (mês)')
            ->assertSee('data-tv-musica', false)->assertSee('https://ice1.somafm.com/groovesalad-128-mp3', false)
            ->assertSee('<optgroup label="Natal">', false)->assertSee('RADIO_ALPHAFM_ADP', false)->assertSee('NOVABRASIL_SPAAC', false)->assertSee('antenaone.crossradio.com.br', false)
            ->assertSee('Jovem Pan FM 100,9')->assertSee('RADIO_KISSFM_ADP', false)->assertSee('<optgroup label="Notícias">', false)
            ->assertSee('Impressora do RH parada')->assertSee('⚠ Risco', false)
            ->assertDontSee('Vazamento na injetora')
            ->assertSee('Notebook sem rede')->assertSee('Carlos Técnico')
            // IoT compacto: "1/2 online" e só o que está com problema (sem a lista de IP/máquinas).
            ->assertSee('Dispositivos IoT')->assertSee('1/2 <small>online</small>', false)->assertSee('Gateway Prensa · Sem sinal')
            ->assertDontSee('Gateway Injetoras')->assertDontSee('192.168.100.50');

        // A atualização da TV traz só a área de dados.
        $this->get('/oee/tecnologia/painel?parcial=1')->assertOk()
            ->assertSee('Impressora do RH parada')->assertDontSee('<html', false);

        $dados = app(PainelTi::class)->dados($admin);
        $this->assertSame(1, $dados['kpis']['fila']);
        $this->assertSame(1, $dados['kpis']['fila_alta']);
        $this->assertSame(1, $dados['kpis']['andamento']);
        $this->assertSame(1, $dados['kpis']['atendendo']);
        $this->assertSame(1, $dados['iot']['online']);
        $this->assertSame(1, $dados['iot']['sem_sinal']);
        $this->assertSame('sem_sinal', $dados['iot']['lista']->first()['situacao']);
    }

    public function test_mantenedores_com_os_chamados_de_cada_um(): void
    {
        $admin = $this->usuario(['admin_tecnologia'], 'Bia');
        $ana = $this->usuario(['solicitante_tecnologia'], 'Ana');
        $joao = Mantenedor::withoutGlobalScopes()->create(['nome' => 'João Suporte', 'unidade' => 'tecnologia', 'ativo' => true]);
        $lia = Mantenedor::withoutGlobalScopes()->create(['nome' => 'Lia Redes', 'unidade' => 'tecnologia', 'ativo' => true]);
        Mantenedor::withoutGlobalScopes()->create(['nome' => 'Mecânico da Produção', 'unidade' => 'manutencao', 'ativo' => true]);
        Mantenedor::withoutGlobalScopes()->create(['nome' => 'Técnico Desligado', 'unidade' => 'tecnologia', 'ativo' => false]);

        $os = [];
        foreach (['Trocar teclado', 'Configurar VPN', 'Câmera da portaria'] as $i => $titulo) {
            $ss = $this->ss('tecnologia', $titulo, $ana, ['status' => 'aprovada']);
            $os[$i] = OrdemServico::create(['tipo' => 'corretiva', 'prioridade' => $i === 1 ? 'alta' : 'baixa', 'status' => $i === 2 ? 'aguardando_material' : 'aberta',
                'solicitante_id' => $ana->id, 'descricao' => 'x', 'unidade' => 'tecnologia', 'area_executante_id' => $ss->area_executante_id,
                'titulo' => $titulo, 'solicitacao_id' => $ss->id, 'responsavel_id' => $joao->id]);
        }
        $os[1]->mantenedores()->attach($lia->id); // VPN: João (principal) e Lia na equipe
        OrdemServico::create(['tipo' => 'corretiva', 'prioridade' => 'baixa', 'status' => 'concluida', 'solicitante_id' => $ana->id,
            'descricao' => 'x', 'unidade' => 'tecnologia', 'area_executante_id' => $os[0]->area_executante_id, 'titulo' => 'Já resolvida',
            'responsavel_id' => $lia->id]);
        ApontamentoHoras::create(['ordem_servico_id' => $os[1]->id, 'mantenedor_id' => $lia->id, 'inicio' => now()->subMinutes(10)]);

        $dados = app(PainelTi::class)->dados($admin);
        $porNome = $dados['mantenedores']->keyBy(fn ($l) => $l['mantenedor']->nome);
        $this->assertSame(['Lia Redes', 'João Suporte'], $dados['mantenedores']->map(fn ($l) => $l['mantenedor']->nome)->all()); // atendendo primeiro
        $this->assertSame(3, $porNome['João Suporte']['chamados']->count());
        $this->assertSame(['Configurar VPN'], $porNome['Lia Redes']['chamados']->pluck('titulo')->all());
        $this->assertSame((int) $os[1]->id, (int) $porNome['Lia Redes']['atendendo']->ordem_servico_id);

        $this->actingAs($admin)->get('/oee/tecnologia/painel')->assertOk()
            ->assertSee('Mantenedores')->assertSee('João Suporte')->assertSee('Lia Redes')
            ->assertSee('Atendendo '.$os[1]->numeroFormatado())->assertSee($os[2]->numeroFormatado())->assertSee($os[0]->solicitacao->numeroFormatado())
            ->assertSee('Câmera da portaria')->assertDontSee('Mecânico da Produção')->assertDontSee('Técnico Desligado')->assertDontSee('Já resolvida');
    }

    public function test_agenda_do_office_365_junta_a_mesma_reuniao(): void
    {
        config(['services.azure.tenant' => '11111111-1111-1111-1111-111111111111', 'services.azure.client_id' => 'x', 'services.azure.client_secret' => 'y']);
        $admin = $this->usuario(['admin_tecnologia'], 'Bia');
        $uJoao = Usuario::create(['entra_oid' => 'oid-joao', 'nome' => 'João Suporte', 'email' => 'joao@empresa.com']);
        $uLia = Usuario::create(['entra_oid' => 'oid-lia', 'nome' => 'Lia Redes', 'email' => 'lia@empresa.com']);
        Mantenedor::withoutGlobalScopes()->create(['nome' => 'João Suporte', 'unidade' => 'tecnologia', 'ativo' => true, 'usuario_id' => $uJoao->id]);
        Mantenedor::withoutGlobalScopes()->create(['nome' => 'Lia Redes', 'unidade' => 'tecnologia', 'ativo' => true, 'usuario_id' => $uLia->id]);
        Mantenedor::withoutGlobalScopes()->create(['nome' => 'Sem Conta', 'unidade' => 'tecnologia', 'ativo' => true]);

        $hoje = now(HorasManutencao::fuso())->startOfDay();
        $ev = fn (string $uid, string $assunto, int $h, array $extra = []) => $extra + ['iCalUId' => $uid, 'subject' => $assunto,
            'start' => ['dateTime' => $hoje->copy()->addHours($h)->utc()->format('Y-m-d\TH:i:s.0000000'), 'timeZone' => 'UTC'],
            'end' => ['dateTime' => $hoje->copy()->addHours($h + 1)->utc()->format('Y-m-d\TH:i:s.0000000'), 'timeZone' => 'UTC'],
            'isAllDay' => false, 'location' => ['displayName' => 'Sala 2'], 'isOnlineMeeting' => false, 'showAs' => 'busy', 'sensitivity' => 'normal', 'isCancelled' => false];
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'tk']),
            'graph.microsoft.com/v1.0/users/oid-joao/*' => Http::response(['value' => [
                $ev('reuniao-1', 'Reunião de TI', 9, ['isOnlineMeeting' => true]),
                $ev('medico', 'Consulta médica', 14, ['sensitivity' => 'private']),
                $ev('cancelada', 'Cancelada', 16, ['isCancelled' => true]),
            ]]),
            'graph.microsoft.com/v1.0/users/oid-lia/*' => Http::response(['value' => [
                $ev('reuniao-1', 'Reunião de TI', 9),
                $ev('fornecedor', 'Visita do fornecedor de rede', 11),
            ]]),
        ]);

        $agenda = app(PainelTi::class)->dados($admin)['agenda'];
        $eventos = collect($agenda['dias'])->flatMap(fn ($d) => $d['eventos']);
        $this->assertSame(['Reunião de TI', 'Visita do fornecedor de rede', 'Compromisso particular'], $eventos->pluck('titulo')->all());
        $this->assertSame(['João Suporte', 'Lia Redes'], $eventos[0]['pessoas']->map(fn ($m) => $m->nome)->all()); // a mesma reunião uma vez só
        $this->assertNull($eventos[2]['local']); // particular sem local
        $this->assertSame(['Sem Conta'], $agenda['sem_conta']);
        $this->assertSame('Hoje', $agenda['dias'][0]['rotulo']);

        $this->actingAs($admin)->get('/oee/tecnologia/painel?parcial=1')->assertOk()
            ->assertSee('Reunião de TI')->assertSee('Visita do fornecedor de rede')->assertSee('Compromisso particular')
            ->assertDontSee('Consulta médica')->assertDontSee('Cancelada')->assertSee('Sem conta do Office 365: Sem Conta');
        // Em cache: a TV atualiza sem consultar a Microsoft de novo.
        Http::assertSentCount(3);
    }

    public function test_agenda_sem_permissao_vira_aviso(): void
    {
        config(['services.azure.tenant' => '11111111-1111-1111-1111-111111111111', 'services.azure.client_id' => 'x', 'services.azure.client_secret' => 'y']);
        $admin = $this->usuario(['admin_tecnologia'], 'Bia');
        $u = Usuario::create(['entra_oid' => 'oid-joao', 'nome' => 'João', 'email' => 'joao@empresa.com']);
        Mantenedor::withoutGlobalScopes()->create(['nome' => 'João', 'unidade' => 'tecnologia', 'ativo' => true, 'usuario_id' => $u->id]);
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'tk']),
            'graph.microsoft.com/*' => Http::response(['error' => ['code' => 'ErrorAccessDenied']], 403),
        ]);
        $this->actingAs($admin)->get('/oee/tecnologia/painel')->assertOk()->assertSee('Calendars.Read');
    }

    public function test_quem_ve_o_painel(): void
    {
        // Mantenedor de TI só com a permissão liberada (grupo ou direto): a aba Tecnologia continua só do Administrador de TI.
        $caio = $this->usuario(['mantenedor_tecnologia'], 'Caio');
        $this->actingAs($caio)->get('/oee/tecnologia/painel')->assertForbidden();
        $this->get('/oee/integra')->assertOk()->assertDontSee('Painel de TI (TV)');
        $caio->definirPermissoesDiretas(['painel_ti']);
        $this->actingAs($caio->fresh())->get('/oee/tecnologia/painel')->assertOk();
        $this->get('/oee/integra')->assertOk()->assertSee('Painel de TI (TV)')->assertDontSee('Inventário de TI');

        // Liberado para quem não tem perfil na Tecnologia = sem dados de TI para mostrar.
        $dora = $this->usuario(['admin_producao'], 'Dora');
        $this->actingAs($dora)->get('/oee/tecnologia/painel')->assertForbidden();
        $this->actingAs($this->usuario(['operador'], 'Edu'))->get('/oee/tecnologia/painel')->assertForbidden();
    }

    public function test_tempo_e_espera(): void
    {
        $this->assertSame('45 min', PainelTi::tempo(45));
        $this->assertSame('2 h 05', PainelTi::tempo(125));
        $this->assertSame('1 d 2 h', PainelTi::tempo(1560));
        $this->assertSame('estourada', PainelTi::espera(now()->subMinutes(90), 60)['nivel']);
        $this->assertSame('perto', PainelTi::espera(now()->subMinutes(50), 60)['nivel']);
        $this->assertSame('ok', PainelTi::espera(now()->subMinutes(10), 60)['nivel']);
        $this->assertSame('Canal 3', PainelTi::canal('chd3_value'));
    }
}

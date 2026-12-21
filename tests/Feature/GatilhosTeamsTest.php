<?php

namespace Tests\Feature;

use App\Models\FaltaProduto;
use App\Models\ProdutoProtheus;
use App\Models\Teams\AvisoGatilhoTeams;
use App\Models\Teams\ContaTeams;
use App\Models\Teams\GatilhoTeams;
use App\Models\Teams\MensagemTeams;
use App\Models\Usuario;
use App\Services\Teams\GatilhosTeams;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Gatilhos do Teams sobre a Falta de produtos (pedido do usuário em 09/12/2026). */
class GatilhosTeamsTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $admin;

    private Usuario $bia;

    private int $recno = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = Usuario::create(['entra_oid' => 'oid-admin', 'nome' => 'Admin TI', 'email' => 'ti@empresa.com']);
        $this->admin->definirPerfis(['admin_tecnologia']);
        $this->admin = $this->admin->fresh();
        $this->bia = Usuario::create(['entra_oid' => 'oid-bia', 'nome' => 'Bia', 'email' => 'bia@empresa.com', 'ultimo_login_em' => now()]);
        ContaTeams::create(['conta_oid' => 'oid-remetente', 'conta_email' => 'oee@empresa.com', 'conta_nome' => 'OEE Alumbra',
            'refresh_token' => 'rt', 'access_token' => 'at', 'token_expira_em' => now()->addHour(), 'conectado_em' => now()]);
        ProdutoProtheus::create(['b1_filial' => '', 'b1_cod' => 'PA100', 'b1_desc' => 'TAMPA 28MM', 'b1_um' => 'UN', 'd_e_l_e_t_' => ' ']);
    }

    private function teamsOk(): void
    {
        Http::fake([
            'graph.microsoft.com/v1.0/chats' => Http::response(['id' => '19:chat-bia'], 201),
            'graph.microsoft.com/v1.0/chats/*/messages' => Http::response(['id' => '1'], 201),
            'graph.microsoft.com/v1.0/teams/*' => Http::response(['id' => '2'], 201),
        ]);
    }

    private function falta(array $campos = []): FaltaProduto
    {
        $this->recno++;

        return FaltaProduto::create($campos + ['zb5_filial' => '01', 'zb5_doc' => sprintf('%06d', $this->recno), 'zb5_produt' => 'PA100',
            'zb5_qtdsol' => 500, 'zb5_qtdate' => 0, 'zb5_solici' => 'Carlos Vendas', 'zb5_atendi' => '', 'zb5_status' => 'P',
            'd_e_l_e_t_' => ' ', 'r_e_c_n_o_' => $this->recno, 'solicitado_em' => CarbonImmutable::parse('2026-12-09 13:05:00'),
            'sincronizado_em' => now()]);
    }

    private function ligar(string $chave, array $usuarios = [], array $grupos = [], array $nomes = []): GatilhoTeams
    {
        $g = app(GatilhosTeams::class)->todos()->firstWhere('chave', $chave);
        $this->actingAs($this->admin)->put(route('admin.teams.gatilhos.salvar', $g), ['ativo' => 1, 'usuarios' => $usuarios,
            'grupos' => $grupos, 'grupos_nomes' => $nomes])->assertSessionHas('ok');

        return $g->fresh();
    }

    public function test_falta_nova_avisa_so_o_que_entrou_depois_de_ligar_e_nunca_duas_vezes(): void
    {
        $this->teamsOk();
        $this->falta();                                                     // já existia: não avisa
        $g = $this->ligar('falta_produto_nova', [$this->bia->id]);
        $nova = $this->falta(['zb5_qtdsol' => 1200]);
        $this->falta(['zb5_status' => 'D']);                                // cancelada: não está em falta

        $this->artisan('teams:gatilhos')->assertSuccessful();

        $avisos = AvisoGatilhoTeams::where('gatilho_id', $g->id)->get();
        $this->assertCount(1, $avisos);
        $this->assertSame("**Aviso de falta de produto**\n\n"
            ."**Produto:** PA100 – TAMPA 28MM\n**Falta nº:** 000002\n**Quantidade solicitada:** 1.200\n**Solicitado por:** Carlos Vendas\n"
            ."**Data da solicitação:** 09/12/2026 às 10:05\n\n"
            .'**Mais informações:** '.route('falta-produtos.index'), $avisos[0]->texto);
        $this->assertSame('enviado', $avisos[0]->situacao);
        $this->assertSame((int) $nova->id, (int) $avisos[0]->registro_id);
        $m = MensagemTeams::first();
        $this->assertSame([(int) $g->id, 'enviada', 'usuario'], [(int) $m->gatilho_id, $m->status, $m->destino_tipo]);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/messages')
            && str_contains($r['body']['content'], '<strong>Aviso de falta de produto</strong><br>')
            && str_contains($r['body']['content'], '<strong>Produto:</strong> PA100 – TAMPA 28MM<br>')
            && str_contains($r['body']['content'], '<strong>Mais informações:</strong> <a href="'.route('falta-produtos.index').'">'));

        $this->artisan('teams:gatilhos')->assertSuccessful();               // de novo: nada novo
        $this->assertSame(1, MensagemTeams::count());
    }

    public function test_falta_atendida_parcial_e_depois_total_para_um_grupo_do_teams(): void
    {
        $this->teamsOk();
        $f = $this->falta();
        $g = $this->ligar('falta_produto_atendida', [], ['canal:eq1|19:geral'], ['canal:eq1|19:geral' => 'Expedição › Geral']);
        $this->assertSame('Expedição › Geral', $g->destinos()->first()->grupo_nome);

        $this->artisan('teams:gatilhos');
        $this->assertSame(0, AvisoGatilhoTeams::count());                   // ainda pendente

        $f->update(['zb5_status' => 'A', 'zb5_qtdate' => 200, 'zb5_atendi' => 'Rui Produção',
            'atendido_em' => CarbonImmutable::parse('2026-12-09 17:30:00'), 'sincronizado_em' => now()->addSecond()]);
        $this->artisan('teams:gatilhos');
        $f->update(['zb5_status' => 'C', 'zb5_qtdate' => 500, 'atendido_em' => CarbonImmutable::parse('2026-12-10 12:00:00'), 'sincronizado_em' => now()->addSeconds(2)]);
        $this->artisan('teams:gatilhos');
        $this->artisan('teams:gatilhos');                                   // repetição não duplica

        $textos = AvisoGatilhoTeams::orderBy('id')->pluck('texto')->all();
        $this->assertCount(2, $textos);
        $this->assertStringStartsWith('**Falta de produto atendida parcialmente**', $textos[0]);
        $this->assertStringContainsString("**Quantidade atendida:** 200 de 500 (faltam 300)\n**Atendido por:** Rui Produção\n**Data do atendimento:** 09/12/2026 às 14:30", $textos[0]);
        $this->assertStringStartsWith('**Falta de produto atendida totalmente**', $textos[1]);
        $this->assertStringContainsString("**Quantidade atendida:** 500 de 500\n**Atendido por:** Rui Produção\n**Data do atendimento:** 10/12/2026 às 09:00", $textos[1]);
        $this->assertSame(2, MensagemTeams::where('destino_tipo', 'canal')->where('status', 'enviada')->count());
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/teams/eq1/channels/19%3Ageral/messages'));
    }

    public function test_toda_alteracao_da_zb5_vira_aviso_com_o_de_para(): void
    {
        $this->teamsOk();
        DB::table('clientes')->insert(['a1_filial' => '', 'a1_cod' => 'C001', 'a1_loja' => '01',
            'a1_nome' => 'LOJAS EXEMPLO LTDA', 'a1_nreduz' => 'EXEMPLO', 'r_e_c_n_o_' => 1]);
        $f = $this->falta(['zb5_pedido' => '095319', 'c5_cliente' => 'C001', 'c5_lojacli' => '01']);
        $outra = $this->falta();
        $this->ligar('falta_produto_atendida', [], ['chat:19:grupo'], ['chat:19:grupo' => 'Falta de produtos']);
        $this->artisan('teams:gatilhos');                                   // 1ª vez: só guarda o estado
        $this->assertSame(0, AvisoGatilhoTeams::count());

        $f->update(['zb5_qtdsol' => 800, 'sincronizado_em' => now()->addSecond()]);
        $this->artisan('teams:gatilhos');
        $f->update(['zb5_status' => 'D', 'sincronizado_em' => now()->addSeconds(2)]);
        $outra->update(['d_e_l_e_t_' => '*', 'sincronizado_em' => now()->addSeconds(2)]);
        $this->artisan('teams:gatilhos');
        $f->update(['zb5_status' => 'P', 'sincronizado_em' => now()->addSeconds(3)]);
        $this->artisan('teams:gatilhos');
        $this->artisan('teams:gatilhos');                                   // nada mudou: nada novo

        $textos = AvisoGatilhoTeams::orderBy('id')->pluck('texto')->all();
        $this->assertCount(4, $textos);
        $this->assertStringStartsWith('**Falta de produto alterada**', $textos[0]);
        $this->assertStringContainsString('**Pedido:** 095319 – LOJAS EXEMPLO LTDA', $textos[0]);
        $this->assertStringContainsString('**Alterações:** Quantidade solicitada: 500 → 800', $textos[0]);
        $this->assertStringStartsWith('**Falta de produto cancelada**', $textos[1]);
        $this->assertStringContainsString('Situação: Pendente → Cancelada', $textos[1]);
        $this->assertStringStartsWith('**Falta de produto excluída no Protheus**', $textos[2]);
        $this->assertStringStartsWith('**Falta de produto reaberta**', $textos[3]);
        $this->assertSame(4, MensagemTeams::where('status', 'enviada')->count());
    }

    public function test_alteracoes_nao_ficam_presas_nas_500_mais_antigas(): void
    {
        $this->teamsOk();
        foreach (range(1, 505) as $i) {
            $this->falta();
        }
        $this->ligar('falta_produto_atendida', [], ['chat:19:grupo'], ['chat:19:grupo' => 'Falta de produtos']);
        $this->artisan('teams:gatilhos');
        FaltaProduto::query()->update(['zb5_status' => 'C', 'zb5_qtdate' => 500, 'sincronizado_em' => now()->addSecond()]);
        $this->artisan('teams:gatilhos');
        $this->artisan('teams:gatilhos');
        $this->assertSame(505, AvisoGatilhoTeams::count());
    }

    public function test_erro_tenta_de_novo_so_quem_faltou_e_desligado_nao_envia(): void
    {
        $g = $this->ligar('falta_produto_nova', [$this->bia->id], ['chat:19:grupo'], ['chat:19:grupo' => 'Chat da produção']);
        Http::fake([
            'graph.microsoft.com/v1.0/chats' => Http::response(['id' => '19:chat-bia'], 201),
            'graph.microsoft.com/v1.0/chats/19%3Achat-bia/messages' => Http::response(['id' => '1'], 201),
            'graph.microsoft.com/v1.0/chats/19%3Agrupo/messages' => Http::sequence()->push(['error' => ['message' => 'Forbidden']], 403)->push(['id' => '9'], 201),
        ]);
        $this->falta();
        $this->artisan('teams:gatilhos');
        $a = AvisoGatilhoTeams::first();
        $this->assertSame('erro', $a->situacao);
        $this->assertStringContainsString('Chat da produção', $a->erro);
        $this->artisan('teams:gatilhos');
        $a->refresh();
        $this->assertSame('enviado', $a->situacao);
        $this->assertSame(2, MensagemTeams::where('status', 'enviada')->count());   // a Bia recebeu uma vez só

        $this->actingAs($this->admin)->put(route('admin.teams.gatilhos.salvar', $g), ['ativo' => 0, 'usuarios' => [$this->bia->id]]);
        $this->falta();
        $this->artisan('teams:gatilhos');
        $this->assertSame(1, AvisoGatilhoTeams::count());
    }

    public function test_tela_lista_os_gatilhos_e_nao_liga_sem_destino(): void
    {
        $this->actingAs($this->admin)->get(route('admin.teams'))->assertOk()
            ->assertSee('Falta de produto incluída')->assertSee('Falta de produto atendida')->assertSee('Desligado');
        $g = GatilhoTeams::where('chave', 'falta_produto_nova')->first();
        $this->put(route('admin.teams.gatilhos.salvar', $g), ['ativo' => 1])->assertSessionHas('erro');
        $this->assertFalse($g->fresh()->ativo);
    }
}

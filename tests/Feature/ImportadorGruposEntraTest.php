<?php

namespace Tests\Feature;

use App\Models\Entra\MudancaSituacaoEntra;
use App\Models\Grupo;
use App\Models\Usuario;
use App\Services\ImportadorGruposEntra;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Grupos do Entra ID: só grupos de segurança; membros mantidos no Entra ("Entra manda"); o portal define as páginas e
 * os perfis de cada grupo; quem entra num grupo com perfil é desbloqueado. Pela tela, a importação roda em etapas
 * (JSON) e uma importação interrompida não apaga membros nem desativa grupos.
 */
class ImportadorGruposEntraTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $admin;

    private Usuario $porteiro;

    private Usuario $outro;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.azure.tenant' => '11111111-1111-1111-1111-111111111111', 'services.azure.client_id' => 'cli', 'services.azure.client_secret' => 'seg']);
        $this->admin = Usuario::create(['entra_oid' => 'adm-0', 'nome' => 'Admin TI', 'email' => 'ti@alumbra.com.br']);
        $this->admin->definirPerfis(['admin_tecnologia']);
        $this->porteiro = Usuario::create(['entra_oid' => 'aaa-1', 'nome' => 'Raimundo', 'email' => 'raimundo@alumbra.com.br', 'ativo' => false]);
        $this->outro = Usuario::create(['entra_oid' => 'bbb-2', 'nome' => 'Bruno', 'email' => 'bruno@alumbra.com.br', 'ativo' => false]);
    }

    /** @var array<string, list<string>>|null membros de cada grupo no "Entra" (null = gp_portaria e GP_RH sumiram) */
    private ?array $membros = [];

    /** @var list<string> grupos cuja leitura dos membros falha (400) */
    private array $falham = [];

    /** Grupos de segurança a mais no "Entra" (para ter mais de um lote do $batch). */
    private int $extras = 0;

    /** Chamadas $batch recebidas. */
    private int $lotes = 0;

    /** O Entra devolve a lista de grupos vazia. */
    private bool $listaVazia = false;

    private bool $falsoPronto = false;

    /**
     * O falso Graph lê as propriedades a cada chamada (um segundo Http::fake não troca o primeiro). Responde também ao
     * `$batch`, repassando cada requisição de dentro.
     *
     * @param  array<string, list<string>>|null  $membros  id do grupo => oids dos membros
     */
    private function falsoGraph(?array $membros): void
    {
        $this->membros = $membros;
        if ($this->falsoPronto) {
            return;
        }
        $this->falsoPronto = true;
        $responder = function (string $url): array {
            if (str_contains($url, '/users?')) {
                return [200, ['value' => []]];
            }
            if (str_contains($url, '/groups?')) {
                if ($this->listaVazia) {
                    return [200, ['value' => []]];
                }
                $grupos = $this->membros === null
                    ? [['id' => 'grp-novo', 'displayName' => 'GP_NOVO', 'groupTypes' => [], 'securityEnabled' => true]]
                    : [
                        ['id' => 'GRP-PORT', 'displayName' => 'gp_portaria', 'description' => 'Porteiros', 'groupTypes' => [], 'securityEnabled' => true],
                        ['id' => 'grp-rh', 'displayName' => 'GP_RH', 'description' => null, 'groupTypes' => [], 'securityEnabled' => true],
                        // Grupo do Microsoft 365 com segurança ligada: fica de fora.
                        ['id' => 'grp-365', 'displayName' => 'Equipe Teams', 'groupTypes' => ['Unified'], 'securityEnabled' => true],
                    ];
                for ($i = 1; $i <= $this->extras; $i++) {
                    $grupos[] = ['id' => sprintf('grp-x%03d', $i), 'displayName' => "Extra {$i}", 'groupTypes' => [], 'securityEnabled' => true];
                }

                return [200, ['value' => $grupos]];
            }
            if (preg_match('#/groups/([^/]+)/transitiveMembers#', $url, $m)) {
                if (in_array($m[1], $this->falham, true)) {
                    return [400, ['error' => ['code' => 'BadRequest']]];
                }

                return [200, ['value' => array_merge(
                    array_map(fn ($oid) => ['@odata.type' => '#microsoft.graph.user', 'id' => $oid], $this->membros[$m[1]] ?? []),
                    [['@odata.type' => '#microsoft.graph.group', 'id' => 'sub-grupo']],
                )]];
            }

            return [404, []];
        };
        Http::fake(function ($request) use ($responder) {
            $url = $request->url();
            if (str_contains($url, 'login.microsoftonline.com')) {
                return Http::response(['access_token' => 'tok-app']);
            }
            if (str_ends_with($url, '/$batch')) {
                $this->lotes++;
                $this->assertLessThanOrEqual(20, count($request->data()['requests']));

                return Http::response(['responses' => array_map(function ($r) use ($responder) {
                    [$status, $corpo] = $responder($r['url']);

                    return ['id' => $r['id'], 'status' => $status, 'body' => $corpo];
                }, $request->data()['requests'])]);
            }
            [$status, $corpo] = $responder($url);

            return Http::response($corpo, $status);
        });
    }

    /** Clica no botão da tela: chama as etapas até terminar e devolve a última resposta. */
    private function importarPelaTela(): array
    {
        $r = $this->actingAs($this->admin)->postJson(route('cadastros.grupos.importar-entra'))->assertOk()->json();
        for ($i = 0; ! $r['terminou'] && $i < 50; $i++) {
            $r = $this->postJson(route('cadastros.grupos.importar-entra'), ['id' => $r['id']])->assertOk()->json();
        }
        $this->assertTrue($r['terminou']);

        return $r;
    }

    public function test_importa_so_grupos_de_seguranca_com_os_membros_do_entra(): void
    {
        $this->falsoGraph(['grp-port' => ['AAA-1', 'zzz-sem-conta'], 'grp-rh' => ['bbb-2']]);
        $r = $this->importarPelaTela();
        $this->assertSame('sucesso', $r['situacao']);
        $this->assertSame(2, $r['total']);
        $this->assertSame(2, $r['posicao']);
        $this->assertStringContainsString('2 grupo(s) de segurança lido(s), 2 novo(s)', $r['mensagem']);
        $this->assertSame(1, $this->lotes); // os membros dos dois grupos numa chamada só

        $this->assertSame(['GP_RH', 'gp_portaria'], Grupo::orderBy('nome')->pluck('nome')->all());
        $portaria = Grupo::where('entra_id', 'grp-port')->firstOrFail();
        $this->assertTrue($portaria->doEntra());
        $this->assertSame([$this->porteiro->id], $portaria->usuarios()->pluck('usuarios.id')->map(fn ($id) => (int) $id)->all());
        // Grupo sem perfil não desbloqueia ninguém.
        $this->assertFalse($this->porteiro->fresh()->ativo);
        $this->get(route('cadastros.grupos.index'))->assertOk()->assertSee('Entra ID')->assertSee('gp_portaria');
    }

    public function test_muitos_grupos_vao_em_lotes_de_20(): void
    {
        $this->extras = 43;
        $this->falsoGraph(['grp-port' => ['aaa-1']]);
        $r = $this->importarPelaTela();
        $this->assertSame('sucesso', $r['situacao']);
        $this->assertSame(45, $r['total']);
        $this->assertSame(3, $this->lotes);
        $this->assertSame(45, Grupo::whereNotNull('entra_id')->count());
    }

    public function test_etapa_retoma_a_importacao_em_andamento(): void
    {
        $this->falsoGraph(['grp-port' => ['aaa-1']]);
        $primeira = $this->actingAs($this->admin)->postJson(route('cadastros.grupos.importar-entra'))->assertOk()->json();
        $this->assertFalse($primeira['terminou']);
        $this->assertFalse($primeira['retomada']);
        // A página fechou: clicar de novo continua a mesma importação.
        $segunda = $this->postJson(route('cadastros.grupos.importar-entra'))->assertOk()->json();
        $this->assertSame($primeira['id'], $segunda['id']);
        $this->assertTrue($segunda['retomada']);
        $this->get(route('cadastros.grupos.index'))->assertOk()->assertSee('Continuar a importação do Entra ID');

        $this->postJson(route('cadastros.grupos.importar-entra'), ['id' => 'outra'])->assertStatus(422);
    }

    public function test_importacao_interrompida_nao_apaga_membros_nem_desativa_grupos(): void
    {
        $this->falsoGraph(['grp-port' => ['aaa-1'], 'grp-rh' => ['bbb-2']]);
        app(ImportadorGruposEntra::class)->importar();

        // Agora o RH falha na leitura dos membros e o gp_portaria sumiu do Entra: a importação para com erro antes do fim.
        $this->membros = null;
        $this->falham = ['grp-novo'];
        $r = $this->importarPelaTela();
        $this->assertSame('erro', $r['situacao']);
        $this->assertStringContainsString('Não foi possível importar do Entra ID', $r['mensagem']);

        foreach (['grp-port' => $this->porteiro, 'grp-rh' => $this->outro] as $entraId => $membro) {
            $grupo = Grupo::where('entra_id', $entraId)->firstOrFail();
            $this->assertTrue($grupo->ativo, "{$entraId} não pode ser desativado por uma importação que não terminou");
            $this->assertSame([(int) $membro->id], $grupo->usuarios()->pluck('usuarios.id')->map(fn ($id) => (int) $id)->all());
        }

        // Depois de um erro, o botão começa uma importação nova.
        $this->falham = [];
        $this->assertSame('sucesso', $this->importarPelaTela()['situacao']);
        $this->assertFalse((bool) Grupo::where('entra_id', 'grp-port')->value('ativo'));
    }

    public function test_lista_vazia_do_entra_nao_desativa_os_grupos(): void
    {
        $this->falsoGraph(['grp-port' => ['aaa-1']]);
        app(ImportadorGruposEntra::class)->importar();

        $this->listaVazia = true; // o Entra devolve a lista vazia (falha de permissão ou de leitura)
        $r = $this->importarPelaTela();
        $this->assertSame('erro', $r['situacao']);
        $this->assertStringContainsString('não devolveu nenhum grupo de segurança', $r['mensagem']);
        $this->assertTrue((bool) Grupo::where('entra_id', 'grp-port')->value('ativo'));
        $this->assertSame(1, DB::table('grupo_usuario')->count());
    }

    public function test_grupo_com_perfil_da_acesso_e_entra_manda_nos_membros(): void
    {
        $this->falsoGraph(['grp-port' => ['aaa-1']]);
        app(ImportadorGruposEntra::class)->importar();
        $portaria = Grupo::where('entra_id', 'grp-port')->firstOrFail();

        // O administrador marca no portal o perfil e uma página a mais; membros e nome não mudam pelo portal.
        $this->actingAs($this->admin)->put(route('cadastros.grupos.update', $portaria), [
            'nome' => 'Outro nome', 'ativo' => 1, 'perfis' => ['portaria'], 'permissoes' => ['portaria_visitas_relatorio'],
            'usuarios' => [$this->outro->id],
        ])->assertRedirect();
        $portaria->refresh();
        $this->assertSame('gp_portaria', $portaria->nome);
        $this->assertSame(['portaria'], $portaria->perfisDoGrupo());
        $this->assertSame([$this->porteiro->id], $portaria->usuarios()->pluck('usuarios.id')->map(fn ($id) => (int) $id)->all());

        // Raimundo já era membro: o perfil vem do grupo (não é gravado nele).
        $r = $this->porteiro->fresh();
        $this->assertSame(['portaria'], $r->perfisAcesso());
        $this->assertSame([], $r->perfisProprios());
        $this->assertTrue($r->pode('portaria_visitas_relatorio'));

        // Bruno entra no grupo no Entra: é desbloqueado e ganha o perfil; Raimundo sai: perde.
        $this->falsoGraph(['grp-port' => ['bbb-2']]);
        $resumo = app(ImportadorGruposEntra::class)->importar();
        $this->assertSame(1, $resumo['ativados']);
        $bruno = $this->outro->fresh();
        $this->assertTrue($bruno->ativo);
        $this->assertTrue($bruno->temAcesso());
        $this->assertTrue($bruno->pode('portaria_visitas'));
        $this->assertSame([], $this->porteiro->fresh()->perfisAcesso());

        // Grupo inativo no portal não dá nada; grupo que sumiu do Entra fica inativo e sem membros.
        $portaria->update(['ativo' => false]);
        $this->assertFalse($this->outro->fresh()->temAcesso());
        $this->falsoGraph(null); // o Entra não devolve mais os dois grupos
        $portaria->update(['ativo' => true]);
        $this->assertSame(2, app(ImportadorGruposEntra::class)->importar()['desativados']); // gp_portaria e GP_RH
        $this->assertFalse($portaria->fresh()->ativo);
        $this->assertSame(0, $portaria->usuarios()->count());
    }

    public function test_grupo_que_some_e_volta_ao_entra_fica_ativo_de_novo_e_desativado_a_mao_nao(): void
    {
        $this->falsoGraph(['grp-port' => ['aaa-1'], 'grp-rh' => []]);
        app(ImportadorGruposEntra::class)->importar();
        $rh = Grupo::where('entra_id', 'grp-rh')->firstOrFail();
        $rh->update(['ativo' => false]); // desativado À MÃO no portal

        $this->falsoGraph(null); // os dois somem do Entra
        app(ImportadorGruposEntra::class)->importar();
        $portaria = Grupo::where('entra_id', 'grp-port')->firstOrFail();
        $this->assertFalse($portaria->ativo);
        $this->assertNotNull($portaria->desativado_pelo_entra_em);
        $this->assertNull($rh->fresh()->desativado_pelo_entra_em);

        $this->falsoGraph(['grp-port' => ['aaa-1'], 'grp-rh' => []]); // voltam
        $this->assertSame(1, app(ImportadorGruposEntra::class)->importar()['reativados']);
        $this->assertTrue($portaria->fresh()->ativo);
        $this->assertNull($portaria->fresh()->desativado_pelo_entra_em);
        $this->assertFalse($rh->fresh()->ativo);
        $this->assertSame(['desativado', 'ativado'], MudancaSituacaoEntra::where('grupo_id', $portaria->id)->orderBy('id')->pluck('acao')->all());
    }

    public function test_grupo_com_perfil_nao_desbloqueia_conta_desabilitada_no_entra_nem_bloqueada_no_portal(): void
    {
        $this->porteiro->forceFill(['entra_conta_habilitada' => false])->save();
        $this->outro->forceFill(['bloqueado_no_portal_em' => now()])->save();
        $grupo = Grupo::create(['nome' => 'gp_portaria', 'entra_id' => 'grp-port', 'ativo' => true, 'perfis' => ['portaria']]);
        $this->falsoGraph(['grp-port' => ['aaa-1', 'bbb-2']]);

        $this->assertSame(0, app(ImportadorGruposEntra::class)->importar()['ativados']);
        $this->assertFalse($this->porteiro->fresh()->ativo);
        $this->assertFalse($this->outro->fresh()->ativo);
        $this->assertSame(2, $grupo->usuarios()->count());
    }

    public function test_cadastro_do_usuario_nao_mexe_nos_grupos_do_entra_e_separa_os_perfis(): void
    {
        $this->falsoGraph(['grp-port' => ['aaa-1']]);
        app(ImportadorGruposEntra::class)->importar();
        $portaria = Grupo::where('entra_id', 'grp-port')->firstOrFail();
        $portaria->update(['perfis' => ['portaria']]);
        $manual = Grupo::create(['nome' => 'Relatórios RH', 'ativo' => true]);

        $this->actingAs($this->admin)->get(route('cadastros.usuarios.edit', $this->porteiro))->assertOk()->assertSee('pelo grupo');
        // Salvar o usuário sem marcar o grupo do Entra (checkbox desabilitado não vai no formulário): ele continua no grupo.
        $this->put(route('cadastros.usuarios.update', $this->porteiro), ['ativo' => 1, 'perfis' => [], 'grupos' => [$manual->id]])->assertRedirect();
        $ids = $this->porteiro->fresh()->grupos()->pluck('grupos.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $this->assertSame([(int) $portaria->id, (int) $manual->id], $ids);
        $this->assertSame([], DB::table('usuario_perfis')->where('usuario_id', $this->porteiro->id)->pluck('perfil')->all());
        $this->assertSame(['portaria'], $this->porteiro->fresh()->perfisAcesso());
    }

    public function test_sem_permissao_de_grupos_no_entra_avisa(): void
    {
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok-app']),
            'graph.microsoft.com/v1.0/users?*' => Http::response(['value' => []]),
            'graph.microsoft.com/v1.0/groups?*' => Http::response(['error' => ['code' => 'Authorization_RequestDenied']], 403),
        ]);
        $r = $this->importarPelaTela();
        $this->assertSame('erro', $r['situacao']);
        $this->assertSame('Não foi possível importar do Entra ID: O aplicativo não tem a permissão "GroupMember.Read.All" (de aplicativo, com consentimento do administrador) no Entra ID.', $r['mensagem']);
        $this->assertSame(0, Grupo::count());

        $operador = Usuario::create(['entra_oid' => 'op', 'nome' => 'Op', 'email' => 'op@alumbra.com.br']);
        $operador->definirPerfis(['operador']);
        $this->actingAs($operador)->postJson(route('cadastros.grupos.importar-entra'))->assertForbidden();
    }

    public function test_lista_de_grupos_tem_busca_e_filtros(): void
    {
        $entra = Grupo::create(['nome' => 'GP Entra com perfil', 'descricao' => 'Porteiros do turno', 'ativo' => true, 'entra_id' => 'g-1', 'perfis' => ['portaria']]);
        $entra->usuarios()->attach($this->porteiro->id);
        $portal = Grupo::create(['nome' => 'Relatórios RH', 'ativo' => true]);
        $portal->definirPermissoes(['portaria_visitas_relatorio']);
        Grupo::create(['nome' => 'Antigo inativo', 'ativo' => false]);

        $ver = fn (array $filtros) => $this->actingAs($this->admin)->get(route('cadastros.grupos.index', $filtros))->assertOk();
        $nomes = ['GP Entra com perfil', 'Relatórios RH', 'Antigo inativo'];
        $espera = function (array $filtros, array $aparecem) use ($ver, $nomes) {
            $resposta = $ver($filtros);
            foreach ($nomes as $nome) {
                in_array($nome, $aparecem, true) ? $resposta->assertSee($nome) : $resposta->assertDontSee($nome);
            }
        };

        $espera([], $nomes);
        $espera(['busca' => 'turno'], ['GP Entra com perfil']); // pela descrição
        $espera(['busca' => 'relat'], ['Relatórios RH']);
        $espera(['origem' => 'entra'], ['GP Entra com perfil']);
        $espera(['origem' => 'portal'], ['Relatórios RH', 'Antigo inativo']);
        $espera(['situacao' => 'inativo'], ['Antigo inativo']);
        $espera(['situacao' => 'ativo'], ['GP Entra com perfil', 'Relatórios RH']);
        $espera(['perfis' => 'com'], ['GP Entra com perfil']);
        $espera(['perfis' => 'sem'], ['Relatórios RH', 'Antigo inativo']);
        $espera(['permissoes' => 'com'], ['Relatórios RH']);
        $espera(['permissoes' => 'sem'], ['GP Entra com perfil', 'Antigo inativo']);
        $espera(['usuarios' => 'com'], ['GP Entra com perfil']);
        $espera(['usuarios' => 'sem'], ['Relatórios RH', 'Antigo inativo']);
        $espera(['origem' => 'portal', 'situacao' => 'ativo', 'permissoes' => 'com'], ['Relatórios RH']);
        $espera(['origem' => 'qualquer'], $nomes); // valor inválido é ignorado
        $ver(['busca' => 'nada disso'])->assertSee('Nenhum grupo encontrado com esses filtros.');
    }
}

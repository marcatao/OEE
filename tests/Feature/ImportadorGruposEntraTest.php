<?php

namespace Tests\Feature;

use App\Models\Grupo;
use App\Models\Usuario;
use App\Services\ImportadorGruposEntra;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Grupos do Entra ID: só grupos de segurança; membros mantidos no Entra ("Entra manda"); o portal define as páginas e
 * os perfis de cada grupo; quem entra num grupo com perfil é desbloqueado.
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

    /** @var array<string, list<string>>|null membros de cada grupo no "Entra" (null = o Entra não devolve grupos) */
    private ?array $membros = [];

    private bool $falsoPronto = false;

    /**
     * O falso Graph lê $this->membros a cada chamada (um segundo Http::fake não troca o primeiro).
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
        $grupos = [
            ['id' => 'GRP-PORT', 'displayName' => 'gp_portaria', 'description' => 'Porteiros', 'groupTypes' => [], 'securityEnabled' => true],
            ['id' => 'grp-rh', 'displayName' => 'GP_RH', 'description' => null, 'groupTypes' => [], 'securityEnabled' => true],
            // Grupo do Microsoft 365 com segurança ligada: fica de fora.
            ['id' => 'grp-365', 'displayName' => 'Equipe Teams', 'groupTypes' => ['Unified'], 'securityEnabled' => true],
        ];
        Http::fake(function ($request) use ($grupos) {
            $url = $request->url();
            if (str_contains($url, 'login.microsoftonline.com')) {
                return Http::response(['access_token' => 'tok-app']);
            }
            if (str_contains($url, '/v1.0/users?')) {
                return Http::response(['value' => []]);
            }
            if (str_contains($url, '/v1.0/groups?')) {
                return Http::response(['value' => $this->membros === null ? [] : $grupos]);
            }
            if (preg_match('#/groups/([^/]+)/transitiveMembers#', $url, $m)) {
                return Http::response(['value' => array_merge(
                    array_map(fn ($oid) => ['@odata.type' => '#microsoft.graph.user', 'id' => $oid], $this->membros[$m[1]] ?? []),
                    [['@odata.type' => '#microsoft.graph.group', 'id' => 'sub-grupo']],
                )]);
            }

            return Http::response([], 404);
        });
    }

    public function test_importa_so_grupos_de_seguranca_com_os_membros_do_entra(): void
    {
        $this->falsoGraph(['grp-port' => ['AAA-1', 'zzz-sem-conta'], 'grp-rh' => ['bbb-2']]);
        $this->actingAs($this->admin)->post(route('cadastros.grupos.importar-entra'))->assertSessionHas('ok');

        $this->assertSame(['GP_RH', 'gp_portaria'], Grupo::orderBy('nome')->pluck('nome')->all());
        $portaria = Grupo::where('entra_id', 'grp-port')->firstOrFail();
        $this->assertTrue($portaria->doEntra());
        $this->assertSame([$this->porteiro->id], $portaria->usuarios()->pluck('usuarios.id')->map(fn ($id) => (int) $id)->all());
        // Grupo sem perfil não desbloqueia ninguém.
        $this->assertFalse($this->porteiro->fresh()->ativo);
        $this->get(route('cadastros.grupos.index'))->assertOk()->assertSee('Entra ID')->assertSee('gp_portaria');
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
        $this->falsoGraph(null); // o Entra não devolve mais o grupo
        $portaria->update(['ativo' => true]);
        $this->assertSame(2, app(ImportadorGruposEntra::class)->importar()['desativados']); // gp_portaria e GP_RH
        $this->assertFalse($portaria->fresh()->ativo);
        $this->assertSame(0, $portaria->usuarios()->count());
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
        $this->assertSame([], \DB::table('usuario_perfis')->where('usuario_id', $this->porteiro->id)->pluck('perfil')->all());
        $this->assertSame(['portaria'], $this->porteiro->fresh()->perfisAcesso());
    }

    public function test_sem_permissao_de_grupos_no_entra_avisa(): void
    {
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok-app']),
            'graph.microsoft.com/v1.0/users?*' => Http::response(['value' => []]),
            'graph.microsoft.com/v1.0/groups?*' => Http::response(['error' => ['code' => 'Authorization_RequestDenied']], 403),
        ]);
        $this->actingAs($this->admin)->post(route('cadastros.grupos.importar-entra'))
            ->assertSessionHas('erro', 'Não foi possível importar do Entra ID: O aplicativo não tem a permissão "GroupMember.Read.All" (de aplicativo, com consentimento do administrador) no Entra ID.');
        $this->assertSame(0, Grupo::count());

        $operador = Usuario::create(['entra_oid' => 'op', 'nome' => 'Op', 'email' => 'op@alumbra.com.br']);
        $operador->definirPerfis(['operador']);
        $this->actingAs($operador)->post(route('cadastros.grupos.importar-entra'))->assertForbidden();
    }
}

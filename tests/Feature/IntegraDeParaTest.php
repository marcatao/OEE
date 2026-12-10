<?php

namespace Tests\Feature;

use App\Models\Grupo;
use App\Models\Integra\DeParaGrupoIntegra;
use App\Models\Integra\EventoIntegra;
use App\Models\Integra\Postagem;
use App\Models\Integra\PostagemPortal;
use App\Models\Integra\PublicoPostagem;
use App\Models\Portaria\DeParaUsuarioPortaria;
use App\Models\Usuario;
use App\Services\Integra\AcessoIntegra;
use App\Services\Integra\DeParaIntegra;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Integra × Entra ID (pedido do usuário em 04/12/2026): só grupos do Entra ID contam; planilhas com os grupos e os
 * usuários da Intranet; importação do De-Para preenchido e a troca do público das postagens vindas da Intranet.
 */
class IntegraDeParaTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $admin;

    private Usuario $ana;

    private Grupo $rh;

    private Grupo $local;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.intranet' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('intranet');
        $s = Schema::connection('intranet');
        $s->create('PRT016', fn (Blueprint $t) => [$t->integer('ID_GRUPO'), $t->text('DN_GRUPO')]);
        $s->create('PRT017', fn (Blueprint $t) => [$t->integer('ID_GRUPO'), $t->integer('CD_FUNC')]);
        $s->create('PRT003', fn (Blueprint $t) => [$t->integer('CD_PAG'), $t->text('ROUTE')]);
        $s->create('PRT019', fn (Blueprint $t) => [$t->integer('ID_GRUPO'), $t->integer('ID_PAGINA')]);
        $s->create('PRT013', fn (Blueprint $t) => [$t->integer('CD_FUNC'), $t->integer('CD_PAGINA')]);
        $s->create('GER001', fn (Blueprint $t) => [$t->integer('CD_FUNC'), $t->text('DN_NM'), $t->text('EMAIL')]);
        $s->create('REP006', fn (Blueprint $t) => $t->integer('ID_FUNC'));
        foreach (config('integra.tabelas') as $tabela => $cfg) {
            $s->create($tabela, function (Blueprint $t) use ($cfg) {
                foreach ($cfg['colunas'] as $c) {
                    $t->text($c)->nullable();
                }
            });
        }
        $i = DB::connection('intranet');
        $i->table('PRT016')->insert([['ID_GRUPO' => 33, 'DN_GRUPO' => 'TODOS'], ['ID_GRUPO' => 12, 'DN_GRUPO' => 'RECURSOS HUMANOS'], ['ID_GRUPO' => 40, 'DN_GRUPO' => 'DIRETORIA']]);
        $i->table('PRT017')->insert([['ID_GRUPO' => 12, 'CD_FUNC' => 1500], ['ID_GRUPO' => 40, 'CD_FUNC' => 2812]]);
        $i->table('PRT003')->insert([['CD_PAG' => 7, 'ROUTE' => 'criar_post_integra'], ['CD_PAG' => 8, 'ROUTE' => 'outra_tela']]);
        $i->table('PRT019')->insert([['ID_GRUPO' => 12, 'ID_PAGINA' => 7], ['ID_GRUPO' => 12, 'ID_PAGINA' => 8]]);
        $i->table('PRT013')->insert([['CD_FUNC' => 2812, 'CD_PAGINA' => 7]]);
        $i->table('GER001')->insert([['CD_FUNC' => 1500, 'DN_NM' => 'ANA SOUZA', 'EMAIL' => 'ana@antigo'], ['CD_FUNC' => 2812, 'DN_NM' => 'ADMIN TI', 'EMAIL' => 'adm@antigo']]);
        $i->table('REP001_')->insert([['ID_POST' => 100, 'ID_GRUPO' => 12], ['ID_POST' => 101, 'ID_GRUPO' => 40]]);
        $i->table('REP006')->insert([['ID_FUNC' => 2812], ['ID_FUNC' => 3001]]);

        $this->admin = Usuario::create(['entra_oid' => 'oid-adm', 'nome' => 'Admin TI', 'email' => 'adm@alumbra.com.br']);
        $this->admin->definirPerfis(['admin_tecnologia']);
        $this->admin = $this->admin->fresh();
        $this->ana = Usuario::create(['entra_oid' => 'oid-ana', 'nome' => 'Ana', 'email' => 'ana@alumbra.com.br']);
        $this->rh = Grupo::create(['entra_id' => (string) Str::uuid(), 'nome' => 'GG-RH', 'ativo' => true]);
        $this->local = Grupo::create(['nome' => 'Grupo local antigo', 'ativo' => true]); // sem entra_id: não conta
        DeParaUsuarioPortaria::create(['cd_func' => 2812, 'usuario_id' => $this->admin->id, 'origem' => 'planilha']);
    }

    private function csv(string $conteudo): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('de-para.csv', "\xEF\xBB\xBF".$conteudo);
    }

    /** Postagem vinda da Intranet (grupos no texto e na REP001_). */
    private function postagemIntranet(int $id, string $grupos): Postagem
    {
        DB::table('REP001')->insert(['ID_POST' => $id, 'AUTOR' => $this->admin->id, 'MENSAGEM' => '<p>x</p>', 'ID_GRUPO' => $grupos,
            'STATUS' => 1, 'DT_POST' => now(), 'DT_DESTAQUE' => now()]);
        foreach (array_map('intval', explode(',', $grupos)) as $g) {
            DB::table('REP001_')->insert(['ID_POST' => $id, 'ID_GRUPO' => $g]);
        }
        PostagemPortal::create(['id_post' => $id, 'origem' => 'intranet']);

        return Postagem::find($id);
    }

    public function test_so_grupos_do_entra_id_dao_acesso(): void
    {
        $this->local->usuarios()->attach($this->ana->id);
        $p = $this->postagemIntranet(1, '40');
        PublicoPostagem::create(['id_post' => $p->ID_POST, 'grupo_id' => $this->local->id]);
        $this->assertFalse(app(AcessoIntegra::class)->noMural($this->ana)->whereKey(1)->exists(), 'Grupo local não dá acesso.');

        $this->rh->usuarios()->attach($this->ana->id);
        PublicoPostagem::create(['id_post' => $p->ID_POST, 'grupo_id' => $this->rh->id]);
        $this->assertTrue(app(AcessoIntegra::class)->noMural($this->ana)->whereKey(1)->exists());

        // Na tela, o De-Para e a publicação só aceitam grupos do Entra ID.
        $this->actingAs($this->admin)->post(route('admin.integra.de-para-grupos.salvar'), ['id_grupo_intranet' => 40, 'destino' => (string) $this->local->id])
            ->assertSessionHasErrors('destino');
    }

    public function test_planilhas_de_grupos_usuarios_e_entra(): void
    {
        DeParaGrupoIntegra::create(['id_grupo_intranet' => 33, 'nome_intranet' => 'TODOS', 'todos' => true]);
        [$colunas, $linhas] = app(DeParaIntegra::class)->planilhaGrupos();
        $porId = collect($linhas)->keyBy(0);
        $this->assertContains('grupo_entra', $colunas);
        $this->assertSame(['RECURSOS HUMANOS', 1, 1, 'criar_post_integra'], array_slice($porId[12], 1, 4));
        $this->assertSame('TODOS', $porId[33][6], 'O De-Para atual vem preenchido.');

        [$colunas, $linhas] = app(DeParaIntegra::class)->planilhaUsuarios();
        $porCd = collect($linhas)->keyBy(0);
        $this->assertSame('ANA SOUZA', $porCd[1500][1]);
        $this->assertSame('RECURSOS HUMANOS', $porCd[1500][3]);
        $this->assertSame('', $porCd[1500][9], 'Sem De-Para: usuario_portal em branco para preencher.');
        $this->assertSame('criar_post_integra', $porCd[2812][4]);
        $this->assertSame('adm@alumbra.com.br', $porCd[2812][9]);
        $this->assertSame('SIM', $porCd[2812][5], 'Estava na REP006 (podia publicar no Integra antigo).');
        $this->assertSame('', $porCd[1500][5]);
        $this->assertSame(['3001', ''], [(string) $porCd[3001][0], (string) $porCd[3001][3]], 'Só na REP006 também entra na planilha.');

        [, $linhas] = app(DeParaIntegra::class)->planilhaGruposEntra();
        $this->assertSame(['GG-RH'], array_column($linhas, 0), 'Só os grupos do Entra ID.');

        $this->actingAs($this->admin)->get(route('admin.integra.de-para.planilha', ['tipo' => 'usuarios']))
            ->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    }

    public function test_importa_de_para_de_grupos_e_usuarios(): void
    {
        $this->actingAs($this->admin)->post(route('admin.integra.de-para.importar'), ['planilha' => $this->csv(
            "id_grupo_intranet;nome_intranet;membros;postagens;paginas_integra;de_para_atual;grupo_entra\n"
            ."33;TODOS;0;0;;;todos\n12;RECURSOS HUMANOS;1;1;;;gg-rh\n40;DIRETORIA;1;1;;;Grupo local antigo\n"
        )])->assertRedirect()->assertSessionHas('erro');
        $this->assertTrue(DeParaGrupoIntegra::where('id_grupo_intranet', 33)->value('todos'));
        $this->assertSame($this->rh->id, (int) DeParaGrupoIntegra::where('id_grupo_intranet', 12)->value('grupo_id'));
        $this->assertNull(DeParaGrupoIntegra::where('id_grupo_intranet', 40)->first(), 'Grupo local é recusado.');

        $this->post(route('admin.integra.de-para.importar'), ['planilha' => $this->csv(
            "cd_func,nome_intranet,email_intranet,grupos_intranet,paginas_integra,usuario_portal_nome,usuario_portal_email,grupos_entra_do_usuario,usuario_portal\n"
            ."1500,ANA SOUZA,,,,,,,ANA@alumbra.com.br\n2812,ADMIN TI,,,,,,,\n9999,X,,,,,,,ninguem@alumbra.com.br\n"
        )])->assertRedirect()->assertSessionHas('erro');
        $this->assertSame($this->ana->id, (int) DeParaUsuarioPortaria::where('cd_func', 1500)->value('usuario_id'));
        $this->assertSame($this->admin->id, (int) DeParaUsuarioPortaria::where('cd_func', 2812)->value('usuario_id'), 'Em branco não muda.');
        $this->assertNull(DeParaUsuarioPortaria::where('cd_func', 9999)->first());
    }

    public function test_aplicar_troca_o_publico_das_postagens_da_intranet_nao_editadas(): void
    {
        $nova = Grupo::create(['entra_id' => (string) Str::uuid(), 'nome' => 'GG-DIRETORIA', 'ativo' => true]);
        $a = $this->postagemIntranet(1, '12, 40');
        $b = $this->postagemIntranet(2, '40');
        PostagemPortal::find(2)->update(['editado_em' => now()]);
        PublicoPostagem::create(['id_post' => 1, 'grupo_id' => null]); // público antigo (Todos)
        PublicoPostagem::create(['id_post' => 2, 'grupo_id' => $this->rh->id]); // editada no portal
        DeParaGrupoIntegra::create(['id_grupo_intranet' => 12, 'grupo_id' => $this->rh->id]);
        DeParaGrupoIntegra::create(['id_grupo_intranet' => 40, 'grupo_id' => $nova->id]);

        $this->actingAs($this->admin)->post(route('admin.integra.de-para.aplicar'))->assertRedirect()->assertSessionHas('ok');

        $this->assertEqualsCanonicalizing([$this->rh->id, $nova->id], PublicoPostagem::where('id_post', $a->ID_POST)->pluck('grupo_id')->map(fn ($g) => (int) $g)->all());
        $this->assertSame([$this->rh->id], PublicoPostagem::where('id_post', $b->ID_POST)->pluck('grupo_id')->map(fn ($g) => (int) $g)->all(), 'Editada no portal fica.');
        $this->assertSame(1, EventoIntegra::where('acao', 'publico_de_para')->count());
    }

    public function test_confere_o_que_a_pessoa_ve_na_intranet_e_no_portal(): void
    {
        // Intranet: post 1 para todos (33), post 2 para o RH (12, Ana é membro), post 3 para a diretoria (40, ela não é).
        $i = DB::connection('intranet');
        foreach ([[1, '33'], [2, '12'], [3, '40']] as [$id, $g]) {
            $i->table('REP001')->insert(['ID_POST' => $id, 'AUTOR' => 2812, 'MENSAGEM' => 'x', 'ID_GRUPO' => $g, 'STATUS' => 1]);
            $i->table('REP001_')->insert(['ID_POST' => $id, 'ID_GRUPO' => (int) $g]);
            $this->postagemIntranet($id, $g);
        }
        DeParaUsuarioPortaria::create(['cd_func' => 1500, 'usuario_id' => $this->ana->id, 'origem' => 'manual']);
        DeParaGrupoIntegra::create(['id_grupo_intranet' => 33, 'todos' => true]);
        DeParaGrupoIntegra::create(['id_grupo_intranet' => 12, 'nome_intranet' => 'RECURSOS HUMANOS', 'grupo_id' => $this->rh->id]);
        $this->rh->usuarios()->attach($this->ana->id);
        app(DeParaIntegra::class)->aplicarNasPostagens($this->admin);

        $r = app(DeParaIntegra::class)->compararVisibilidade($this->ana->fresh());
        $this->assertSame([2, 2, 2], [$r['intranet'], $r['portal'], $r['iguais']]);
        $this->assertSame([], $r['so_intranet']);

        // Ana sai do grupo do Entra ID: o post do RH aparece como diferença, com o motivo.
        $this->rh->usuarios()->detach($this->ana->id);
        $r = app(DeParaIntegra::class)->compararVisibilidade($this->ana->fresh());
        $this->assertSame(2, $r['so_intranet'][0]['id']);
        $this->assertStringContainsString('não é membro no Entra ID', $r['so_intranet'][0]['motivo']);

        $this->actingAs($this->admin)->get(route('admin.integra.visibilidade', ['usuario' => $this->ana->id]))
            ->assertOk()->assertSee('Via na Intranet e NÃO verá no portal')->assertSee('não é membro no Entra ID');
    }

    public function test_telas_do_de_para_so_do_administrador_de_tecnologia(): void
    {
        $outro = Usuario::create(['entra_oid' => 'oid-x', 'nome' => 'X', 'email' => 'x@alumbra.com.br']);
        $outro->definirPerfis(['admin_producao']);
        $outro->definirPermissoesDiretas(['integra_moderar']);
        $this->actingAs($outro->fresh())->get(route('admin.integra.de-para.planilha'))->assertForbidden();
        $this->post(route('admin.integra.de-para.aplicar'))->assertForbidden();
    }
}

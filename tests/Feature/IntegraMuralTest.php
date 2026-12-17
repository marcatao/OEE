<?php

namespace Tests\Feature;

use App\Models\Grupo;
use App\Models\Integra\Comentario;
use App\Models\Integra\ComentarioPortal;
use App\Models\Integra\Curtida;
use App\Models\Integra\ImagemIntegra;
use App\Models\Integra\Postagem;
use App\Models\Integra\PostagemPortal;
use App\Models\Integra\PublicoPostagem;
use App\Models\Integra\Tag;
use App\Models\Integra\Visualizacao;
use App\Models\Usuario;
use App\Services\Integra\HtmlPostagem;
use App\Services\Notificacoes\NotificacoesUsuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Integra (fase 3, mural): feed com filtros, postagem, curtir, comentar, excluir comentário, visualizações, imagens,
 * HTML limpo, sino, página inicial e o acesso de quem está sem perfil.
 */
class IntegraMuralTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $autor;

    private Usuario $ana;

    private Usuario $beto;

    private Grupo $producao;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-04 15:00:00', 'UTC'));
        $this->autor = $this->usuario('autor', ['operador'], ['integra_publicar']);
        $this->ana = $this->usuario('ana');           // sem perfil: só o Integra
        $this->beto = $this->usuario('beto', ['operador']);
        $this->producao = Grupo::create(['entra_id' => (string) Str::uuid(), 'nome' => 'Produção', 'ativo' => true]);
        $this->producao->usuarios()->attach($this->ana->id);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function usuario(string $nome, array $perfis = [], array $permissoes = []): Usuario
    {
        $u = Usuario::create(['entra_oid' => "oid-{$nome}", 'nome' => ucfirst($nome), 'email' => "{$nome}@alumbra.com.br"]);
        $u->definirPerfis($perfis);
        $u->definirPermissoesDiretas($permissoes);

        return $u->fresh();
    }

    /** @param  list<int|null>  $grupos */
    private function postagem(string $html, array $grupos = [null], string $quando = '2026-12-03 12:00:00', array $extra = []): Postagem
    {
        $p = Postagem::create($extra + ['AUTOR' => $this->autor->id, 'MENSAGEM' => $html, 'STATUS' => Postagem::PUBLICADA,
            'DT_POST' => $quando, 'DT_DESTAQUE' => $quando]);
        PostagemPortal::create(['id_post' => $p->ID_POST, 'origem' => 'portal']);
        foreach ($grupos as $g) {
            PublicoPostagem::create(['id_post' => $p->ID_POST, 'grupo_id' => $g]);
        }

        return $p;
    }

    public function test_usuario_sem_perfil_abre_o_mural_e_ve_so_o_publico_dele(): void
    {
        $todos = $this->postagem('<p>Festa de fim de ano</p>');
        $this->postagem('<p>Só da diretoria</p>', [Grupo::create(['entra_id' => (string) Str::uuid(), 'nome' => 'Diretoria', 'ativo' => true])->id]);
        $this->postagem('<p>Aviso da produção</p>', [$this->producao->id]);

        $this->actingAs($this->ana)->get(route('integra.index'))->assertOk()
            ->assertSee('Festa de fim de ano')->assertSee('Aviso da produção')->assertDontSee('Só da diretoria');
        $this->get(route('integra.show', $todos->ID_POST))->assertOk()->assertSee('Festa de fim de ano');
        // O resto do portal continua fechado para quem não tem perfil.
        $this->get(route('timeline'))->assertRedirect(route('aguardando'));
        // Página inicial sem perfil: aviso + as últimas do Integra.
        // A página inicial do portal é o Integra: sem perfil, ela vê o aviso, a caixa de boas-vindas e o mural.
        $this->get(route('inicio'))->assertRedirect(route('integra.index'));
        $this->get(route('integra.index'))->assertOk()->assertSee('Sem perfil cadastrado')->assertSee('Boa')->assertSee('Festa de fim de ano', false);
    }

    public function test_feed_fixadas_primeiro_filtros_e_carregar_mais(): void
    {
        $tag = Tag::create(['NOME_TAG' => 'Treinamento']);
        $antiga = $this->postagem('<p>Antiga fixada</p>', [null], '2025-05-01 12:00:00');
        PostagemPortal::find($antiga->ID_POST)->update(['fixado_ate' => '2026-12-31 00:00:00']);
        $this->postagem('<p>Recente</p>', [null], '2026-12-03 12:00:00', ['TAG' => $tag->ID_TAG]);
        $this->postagem('<p>Rascunho escondido</p>', [null], '2026-12-03 13:00:00', ['STATUS' => Postagem::RASCUNHO]);
        for ($i = 0; $i < 10; $i++) {
            $this->postagem("<p>Lote {$i}</p>", [null], '2024-01-0'.($i % 9 + 1).' 12:00:00');
        }

        $pagina = $this->actingAs($this->beto)->get(route('integra.index'))->assertOk()->getContent();
        $pagina = substr($pagina, (int) strpos($pagina, 'data-feed')); // só o feed (o sino do topo também cita as postagens)
        $this->assertLessThan(strpos($pagina, 'Recente'), strpos($pagina, 'Antiga fixada'), 'Fixada vem antes da mais recente.');
        $this->assertStringNotContainsString('Rascunho escondido', $pagina);
        $this->assertStringContainsString('Carregar mais', $pagina);

        $this->get(route('integra.index', ['pagina' => 2, 'parcial' => 1]))->assertOk()->assertDontSee('<h1>', false)->assertSee('Lote');
        $this->get(route('integra.index', ['tag' => $tag->ID_TAG]))->assertSee('Recente')->assertDontSee('Antiga fixada');
        $this->get(route('integra.index', ['ano' => 2025]))->assertSee('Antiga fixada')->assertDontSee('<p>Recente</p>', false);
        $this->get(route('integra.index', ['q' => 'fixada']))->assertSee('Antiga fixada')->assertDontSee('<p>Recente</p>', false);
    }

    public function test_curtir_liga_e_desliga(): void
    {
        $p = $this->postagem('<p>Curta aqui</p>');
        $this->actingAs($this->ana)->postJson(route('integra.curtir', $p->ID_POST))->assertOk()->assertJson(['curtiu' => true, 'total' => 1]);
        $this->postJson(route('integra.curtir', $p->ID_POST))->assertOk()->assertJson(['curtiu' => false, 'total' => 0]);

        // Postagem de outro público: 404 (nem existe para ela).
        $outra = $this->postagem('<p>Diretoria</p>', [Grupo::create(['entra_id' => (string) Str::uuid(), 'nome' => 'Diretoria', 'ativo' => true])->id]);
        $this->postJson(route('integra.curtir', $outra->ID_POST))->assertNotFound();
        $this->assertSame(0, Curtida::where('ID_POST', $outra->ID_POST)->count());
    }

    public function test_comentar_e_excluir_comentario(): void
    {
        $p = $this->postagem('<p>Comente</p>');
        $r = $this->actingAs($this->ana)->postJson(route('integra.comentar', $p->ID_POST), ['texto' => "Linha 1\nLinha 2 <b>x</b>"])->assertOk();
        $this->assertSame(1, $r->json('total'));
        $this->assertStringContainsString('Linha 1<br />', $r->json('html'));
        $this->assertStringContainsString('&lt;b&gt;x&lt;/b&gt;', $r->json('html'), 'O comentário é texto, nunca HTML.');
        $this->postJson(route('integra.comentar', $p->ID_POST), ['texto' => '   '])->assertStatus(422);

        $c = Comentario::sole();
        // Outra pessoa não exclui; quem escreveu exclui (escondido, a linha fica).
        $this->actingAs($this->beto)->deleteJson(route('integra.comentarios.excluir', $c->ID_COMENTARIO))->assertNotFound();
        $this->actingAs($this->ana)->deleteJson(route('integra.comentarios.excluir', $c->ID_COMENTARIO))->assertOk()->assertJson(['total' => 0]);
        $this->assertSame(1, Comentario::count());
        $this->assertNotNull(ComentarioPortal::find($c->ID_COMENTARIO)->excluido_em);

        // Moderador exclui o de qualquer um.
        $this->actingAs($this->beto)->postJson(route('integra.comentar', $p->ID_POST), ['texto' => 'Oi'])->assertOk();
        $moderador = $this->usuario('moderador', ['operador', 'rh_integra'], ['integra_moderar']);
        $outro = Comentario::where('ID_FUNC', $this->beto->id)->sole();
        $this->actingAs($moderador)->deleteJson(route('integra.comentarios.excluir', $outro->ID_COMENTARIO))->assertOk();
    }

    public function test_visualizacao_uma_por_pessoa_e_so_do_que_ela_ve(): void
    {
        $p = $this->postagem('<p>Vista</p>');
        $escondida = $this->postagem('<p>Escondida</p>', [Grupo::create(['entra_id' => (string) Str::uuid(), 'nome' => 'Diretoria', 'ativo' => true])->id]);
        $this->actingAs($this->ana)->postJson(route('integra.visualizacoes'), ['ids' => [$p->ID_POST, $escondida->ID_POST]])
            ->assertOk()->assertJson(['registradas' => 1]);
        $this->postJson(route('integra.visualizacoes'), ['ids' => [$p->ID_POST]])->assertJson(['registradas' => 0]);
        $this->assertSame(1, Visualizacao::count());
    }

    public function test_html_limpo_e_imagem_da_intranet_pelo_portal(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('integra/intranet/foto.jpeg', 'jpeg');
        $p = $this->postagem('<p onclick="x()">Oi <script>alert(1)</script><a href="javascript:alert(1)">mau</a> <a href="https://alumbra.com.br">bom</a></p>'
            .'<a href="https://www.alumbra.com.br/intranet4/images/foto.jpeg"><img src="https://www.alumbra.com.br/intranet4/images/foto.jpeg" class="img-responsive" style="x"></a>'
            .'<img src="images/nao-copiada.png"><iframe src="https://x"></iframe><font color="red">vermelho</font>');
        $img = ImagemIntegra::create(['id_post' => $p->ID_POST, 'arquivo' => 'integra/intranet/foto.jpeg', 'nome_original' => 'foto.jpeg',
            'tipo' => 'image/jpeg', 'origem' => 'intranet', 'enviado_em' => now()]);

        $html = app(HtmlPostagem::class)->limpar($p->MENSAGEM);
        $this->assertStringNotContainsString('script', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringNotContainsString('iframe', $html);
        $this->assertStringNotContainsString('style=', $html);
        $this->assertStringNotContainsString('nao-copiada', $html);
        $this->assertStringContainsString('vermelho', $html);
        $this->assertStringContainsString('<a href="https://alumbra.com.br" target="_blank" rel="noopener noreferrer">bom</a>', $html);
        $this->assertStringContainsString('src="'.route('integra.imagem', $img->id).'"', $html);
        $this->assertStringContainsString('mau', $html, 'Link recusado vira só o texto.');
        $this->assertStringNotContainsString('<a>', $html, 'Nenhum <a> vazio sobra (a imagem fica sem link).');
        $this->assertMatchesRegularExpression('~<img src="[^"]+/integra/imagens/'.$img->id.'"~', $html);
        $this->assertDoesNotMatchRegularExpression('~<a[^>]*>\s*<img~', $html, 'A imagem da Intranet não fica presa num link.');

        $this->actingAs($this->ana)->get(route('integra.imagem', $img->id))->assertOk();
        $this->actingAs($this->usuario('fora'))->get(route('integra.imagem', $img->id))->assertOk(); // Todos
        PublicoPostagem::where('id_post', $p->ID_POST)->update(['grupo_id' => $this->producao->id]);
        $this->actingAs(Usuario::where('email', 'fora@alumbra.com.br')->first())->get(route('integra.imagem', $img->id))->assertNotFound();

        // Segurança (11/12/2026): imagem ENVIADA no portal (nome do navegador, ex. "image.png") não abre só porque uma
        // postagem visível cita o mesmo nome — antes, citar "image.png" num post abria a de rascunhos de outras pessoas.
        PublicoPostagem::where('id_post', $p->ID_POST)->update(['grupo_id' => null]);
        $p->update(['MENSAGEM' => $p->MENSAGEM.'<p>image.png e images/image.png</p>']);
        $colada = ImagemIntegra::create(['id_post' => 999999, 'arquivo' => 'integra/portal/x.png', 'nome_original' => 'image.png',
            'tipo' => 'image/png', 'origem' => 'portal', 'enviado_em' => now()]);
        Storage::disk(config('integra.disco', 'local'))->put('integra/portal/x.png', 'png');
        $this->actingAs(Usuario::where('email', 'fora@alumbra.com.br')->first())->get(route('integra.imagem', $colada->id))->assertNotFound();
    }

    public function test_sino_avisa_postagem_nova_e_comentario_de_outra_pessoa(): void
    {
        $p = $this->postagem('<p>Comunicado importante</p>');
        $sino = fn (Usuario $u) => collect(app(NotificacoesUsuario::class)->para($u->fresh()))->where('tipo', 'integra')->values();

        $this->assertSame('integra-post-'.$p->ID_POST, $sino($this->ana)[0]['id']);
        $this->assertCount(0, $sino($this->autor), 'O autor não é avisado da própria postagem.');

        // Ana viu: o aviso some. Beto comenta: o autor (que acompanha) é avisado; ao ler os comentários, some.
        Visualizacao::create(['ID_POST' => $p->ID_POST, 'ID_FUNC' => $this->ana->id, 'DT_VISUALIZACAO' => now()]);
        $this->assertCount(0, $sino($this->ana));
        Carbon::setTestNow(now()->addMinute());
        $this->actingAs($this->beto)->postJson(route('integra.comentar', $p->ID_POST), ['texto' => 'Ótimo!'])->assertOk();
        Carbon::setTestNow(now()->addMinute());
        $aviso = $sino($this->autor)->firstWhere('titulo', 'Comentário novo no Integra');
        $this->assertNotNull($aviso);
        $this->assertStringContainsString('Beto: Ótimo!', $aviso['texto']);
        $this->assertStringContainsString('#comentarios-'.$p->ID_POST, $aviso['url']);

        $this->actingAs($this->autor)->get(route('integra.comentarios', $p->ID_POST))->assertOk()->assertSee('Ótimo!');
        $this->assertNull($sino($this->autor)->firstWhere('titulo', 'Comentário novo no Integra'));
    }

    public function test_usuario_inativo_nao_entra(): void
    {
        $this->postagem('<p>Oi</p>');
        $this->ana->forceFill(['ativo' => false])->save();
        $this->actingAs($this->ana->fresh())->get(route('integra.index'))->assertRedirect();
    }

    /** Vários grupos no "quem vê" (15/12/2026): recolhido numa linha com "…" (<details>); um grupo ou Todos = texto simples. */
    public function test_publico_com_varios_grupos_vem_recolhido_numa_linha(): void
    {
        $rh = Grupo::create(['entra_id' => (string) Str::uuid(), 'nome' => 'GP_RH', 'ativo' => true]);
        $ti = Grupo::create(['entra_id' => (string) Str::uuid(), 'nome' => 'GP_TI', 'ativo' => true]);
        $this->postagem('<p>Para vários</p>', [$this->producao->id, $rh->id, $ti->id]);
        $this->postagem('<p>Para todos</p>', [null], '2026-12-02 12:00:00');

        $html = $this->actingAs($this->autor)->get(route('integra.index'))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, '<details class="integra-publico integra-publico-grupos'));
        $this->assertStringContainsString('<span class="integra-publico-nomes">Produção, GP_RH, GP_TI</span>', $html);
        $this->assertStringContainsString('aria-label="Quem vê esta postagem: 3 grupos. Mostrar todos"', $html);
        $this->assertMatchesRegularExpression('#<span class="integra-publico suave"[^>]*>.*?Todos</span>#s', $html);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Grupo;
use App\Models\Integra\EventoIntegra;
use App\Models\Integra\ImagemIntegra;
use App\Models\Integra\Postagem;
use App\Models\Integra\PostagemPortal;
use App\Models\Integra\PublicoPostagem;
use App\Models\Integra\Tag;
use App\Models\Integra\TagDesativada;
use App\Models\Usuario;
use App\Services\Integra\AcessoIntegra;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Integra (fase 4, publicação): rascunho, salvar, publicar e agendar, editar publicada, excluir sem apagar, fixar,
 * imagens, público, assuntos e quem pode cada coisa.
 */
class IntegraPublicacaoTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $rh;

    private Usuario $colega;

    private Usuario $leitor;

    private Usuario $moderador;

    private Tag $tag;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-04 15:00:00', 'UTC')); // 12:00 em Brasília
        $this->rh = $this->usuario('rh', ['operador'], ['integra_publicar']);
        $this->colega = $this->usuario('colega', ['operador'], ['integra_publicar']);
        $this->leitor = $this->usuario('leitor');
        $this->moderador = $this->usuario('moderador', ['operador', 'rh_integra'], ['integra_moderar']);
        $this->tag = Tag::create(['NOME_TAG' => 'Comunicado']);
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

    private function novo(): Postagem
    {
        $this->actingAs($this->rh)->post(route('integra.criar'))->assertRedirect();

        return Postagem::query()->where('AUTOR', $this->rh->id)->latest('ID_POST')->firstOrFail();
    }

    public function test_rascunho_salvo_automaticamente_e_publicado(): void
    {
        $p = $this->novo();
        $this->assertSame(Postagem::RASCUNHO, $p->STATUS);
        // Nova postagem com rascunho vazio reaproveita o mesmo.
        $this->post(route('integra.criar'))->assertRedirect(route('integra.editar', $p->ID_POST));

        $this->getJson(route('integra.editar', $p->ID_POST))->assertOk();
        $r = $this->postJson(route('integra.salvar', $p->ID_POST), [
            'titulo' => 'Festa', 'mensagem' => '<p>Oi <script>x</script><b>todos</b></p>', 'publico' => 'todos',
        ])->assertOk();
        $this->assertArrayHasKey('tag', $r->json('pendencias'));
        $this->assertStringNotContainsString('script', Postagem::find($p->ID_POST)->MENSAGEM);

        // Outra pessoa e o leitor não veem nem editam o rascunho.
        $this->actingAs($this->colega)->get(route('integra.editar', $p->ID_POST))->assertNotFound();
        $this->actingAs($this->moderador)->get(route('integra.editar', $p->ID_POST))->assertNotFound();
        $this->actingAs($this->leitor)->get(route('integra.show', $p->ID_POST))->assertNotFound();

        // Publicar exige o assunto; com ele, entra no mural.
        $this->actingAs($this->rh)->post(route('integra.publicar', $p->ID_POST), ['titulo' => 'Festa', 'mensagem' => '<p>Oi</p>', 'publico' => 'todos', 'modo' => 'agora'])
            ->assertSessionHasErrors('tag');
        $this->post(route('integra.publicar', $p->ID_POST), ['titulo' => 'Festa', 'mensagem' => '<p>Oi</p>', 'publico' => 'todos', 'tag' => $this->tag->ID_TAG, 'modo' => 'agora'])
            ->assertRedirect(route('integra.show', $p->ID_POST));
        $p = $p->fresh('portal');
        $this->assertTrue($p->noAr());
        $this->assertSame($this->rh->id, (int) $p->portal->publicado_por_id);
        $this->assertTrue(app(AcessoIntegra::class)->noMural($this->leitor)->whereKey($p->ID_POST)->exists());
        $this->assertSame(['criar', 'publicar'], EventoIntegra::where('id_post', $p->ID_POST)->orderBy('id')->pluck('acao')->all());
    }

    public function test_agendar_e_voltar_para_rascunho(): void
    {
        $p = $this->novo();
        $this->post(route('integra.publicar', $p->ID_POST), ['mensagem' => '<p>Amanhã</p>', 'publico' => 'todos', 'tag' => $this->tag->ID_TAG,
            'modo' => 'agendar', 'publicar_em' => '2026-12-05T08:00'])->assertRedirect();
        $p = $p->fresh('portal');
        $this->assertTrue($p->agendada());
        $this->assertSame('2026-12-05 11:00:00', $p->portal->publicar_em->format('Y-m-d H:i:s'), '08:00 em Brasília = 11:00 UTC.');
        $this->assertFalse(app(AcessoIntegra::class)->noMural($this->leitor)->whereKey($p->ID_POST)->exists());

        Carbon::setTestNow(Carbon::parse('2026-12-05 11:00:01', 'UTC'));
        $this->assertTrue(app(AcessoIntegra::class)->noMural($this->leitor)->whereKey($p->ID_POST)->exists(), 'Entra no ar na hora marcada.');

        Carbon::setTestNow(Carbon::parse('2026-12-04 15:00:00', 'UTC'));
        $this->post(route('integra.rascunho', $p->ID_POST))->assertRedirect(route('integra.editar', $p->ID_POST));
        $this->assertTrue($p->fresh('portal')->rascunho());
    }

    public function test_editar_publicada_marca_editada_e_so_autor_ou_moderador(): void
    {
        $p = $this->novo();
        $this->post(route('integra.publicar', $p->ID_POST), ['mensagem' => '<p>Versão 1</p>', 'publico' => 'todos', 'tag' => $this->tag->ID_TAG, 'modo' => 'agora']);

        $this->actingAs($this->colega)->post(route('integra.salvar', $p->ID_POST), ['mensagem' => '<p>Hack</p>'])->assertNotFound();
        $this->actingAs($this->moderador)->post(route('integra.salvar', $p->ID_POST), ['mensagem' => '<p>Versão 2</p>', 'publico' => 'todos', 'tag' => $this->tag->ID_TAG])
            ->assertRedirect();
        $p = $p->fresh('portal');
        $this->assertSame('<p>Versão 2</p>', $p->MENSAGEM);
        $this->assertSame($this->moderador->id, (int) $p->portal->editado_por_id);
        $this->actingAs($this->leitor)->get(route('integra.show', $p->ID_POST))->assertSee('editada');
    }

    public function test_excluir_nao_apaga_e_some_do_mural(): void
    {
        $p = $this->novo();
        $this->post(route('integra.publicar', $p->ID_POST), ['mensagem' => '<p>Sai</p>', 'publico' => 'todos', 'tag' => $this->tag->ID_TAG, 'modo' => 'agora']);

        $this->actingAs($this->colega)->delete(route('integra.excluir', $p->ID_POST))->assertNotFound();
        $this->actingAs($this->leitor)->delete(route('integra.excluir', $p->ID_POST))->assertRedirect(route('aguardando'));
        $this->actingAs($this->rh)->delete(route('integra.excluir', $p->ID_POST), ['motivo' => 'Erro de digitação'])->assertRedirect(route('integra.minhas'));

        $p = Postagem::find($p->ID_POST);
        $this->assertSame(Postagem::EXCLUIDA, $p->STATUS, 'A linha continua na REP001.');
        $this->assertSame('Erro de digitação', EventoIntegra::where('acao', 'excluir')->sole()->detalhes['motivo']);
        $this->actingAs($this->leitor)->get(route('integra.show', $p->ID_POST))->assertNotFound();
    }

    public function test_fixar_so_moderador(): void
    {
        $p = $this->novo();
        $this->post(route('integra.publicar', $p->ID_POST), ['mensagem' => '<p>Topo</p>', 'publico' => 'todos', 'tag' => $this->tag->ID_TAG, 'modo' => 'agora']);

        $this->actingAs($this->rh)->post(route('integra.fixar', $p->ID_POST), ['fixado_ate' => '2026-12-20'])->assertForbidden();
        $this->actingAs($this->moderador)->post(route('integra.fixar', $p->ID_POST), ['fixado_ate' => '2026-12-20'])->assertRedirect();
        $this->assertTrue($p->fresh('portal')->fixada());
        $this->post(route('integra.fixar', $p->ID_POST), ['fixado_ate' => ''])->assertRedirect();
        $this->assertFalse($p->fresh('portal')->fixada());
    }

    public function test_publico_por_grupos_e_contagem(): void
    {
        $producao = Grupo::create(['entra_id' => (string) Str::uuid(), 'nome' => 'Produção', 'ativo' => true]);
        $producao->usuarios()->attach([$this->leitor->id, $this->colega->id]);
        $inativo = Grupo::create(['entra_id' => (string) Str::uuid(), 'nome' => 'Antigo', 'ativo' => false]);
        $p = $this->novo();

        $this->getJson(route('integra.publico', ['todos' => 0, 'grupos' => [$producao->id]]))->assertJson(['total' => 2]);
        $this->postJson(route('integra.salvar', $p->ID_POST), ['mensagem' => '<p>x</p>', 'publico' => 'grupos', 'grupos' => [$inativo->id]])->assertStatus(422);
        $this->postJson(route('integra.salvar', $p->ID_POST), ['mensagem' => '<p>x</p>', 'publico' => 'grupos', 'grupos' => [$producao->id]])
            ->assertOk()->assertJson(['publico' => 2]);
        $this->assertSame([$producao->id], PublicoPostagem::where('id_post', $p->ID_POST)->pluck('grupo_id')->map(fn ($g) => (int) $g)->all());

        // Grupos sem nenhum escolhido: publicar pede o público.
        $this->postJson(route('integra.salvar', $p->ID_POST), ['mensagem' => '<p>x</p>', 'publico' => 'grupos', 'grupos' => []])
            ->assertOk()->assertJsonPath('pendencias.publico', 'Escolha quem vê a postagem: Todos ou pelo menos um grupo.');
    }

    public function test_imagem_enviada_no_editor(): void
    {
        Storage::fake('local');
        $p = $this->novo();
        $r = $this->post(route('integra.imagens.enviar', $p->ID_POST), ['imagem' => UploadedFile::fake()->image('foto.png', 2400, 1200)],
            ['Accept' => 'application/json'])->assertOk();
        $img = ImagemIntegra::sole();
        $this->assertSame($p->ID_POST, $img->id_post);
        Storage::disk('local')->assertExists($img->arquivo);
        $this->assertSame(route('integra.imagem', $img->id), $r->json('url'));

        $this->post(route('integra.imagens.enviar', $p->ID_POST), ['imagem' => UploadedFile::fake()->create('virus.exe', 10, 'application/octet-stream')],
            ['Accept' => 'application/json'])->assertStatus(422);

        // A imagem do rascunho só abre para quem enviou.
        $this->get(route('integra.imagem', $img->id))->assertOk();
        $this->actingAs($this->leitor)->get(route('integra.imagem', $img->id))->assertNotFound();
    }

    public function test_assuntos_criar_renomear_desativar(): void
    {
        $this->actingAs($this->rh)->postJson(route('integra.tags.criar'), ['nome' => '#Segurança '])->assertOk()->assertJson(['nome' => 'Segurança']);
        $this->postJson(route('integra.tags.criar'), ['nome' => 'segurança'])->assertOk(); // já existe: devolve a mesma
        $this->assertSame(2, Tag::count());

        $this->get(route('integra.tags'))->assertForbidden();
        $seg = Tag::where('NOME_TAG', 'Segurança')->sole();
        $this->actingAs($this->moderador)->get(route('integra.tags'))->assertOk()->assertSee('Segurança');
        $this->put(route('integra.tags.renomear', $seg->ID_TAG), ['nome' => 'Comunicado'])->assertSessionHasErrors('nome');
        $this->put(route('integra.tags.renomear', $seg->ID_TAG), ['nome' => 'Segurança do trabalho'])->assertRedirect();
        $this->patch(route('integra.tags.alternar', $seg->ID_TAG))->assertRedirect();
        $this->assertTrue(TagDesativada::whereKey($seg->ID_TAG)->exists());
        $this->actingAs($this->rh)->postJson(route('integra.tags.criar'), ['nome' => 'Segurança do trabalho'])->assertStatus(422);
    }

    public function test_minhas_postagens_e_audiencia(): void
    {
        $p = $this->novo();
        $this->post(route('integra.publicar', $p->ID_POST), ['titulo' => 'Aviso geral', 'mensagem' => '<p>Oi</p>', 'publico' => 'todos', 'tag' => $this->tag->ID_TAG, 'modo' => 'agora']);
        // A linha da tabela tem o link "Editar" (o sino do topo também cita a postagem nova, por isso o link).
        $linha = route('integra.editar', $p->ID_POST);
        $this->get(route('integra.minhas'))->assertOk()->assertSee($linha, false)->assertSee('Aviso geral');
        $this->get(route('integra.minhas', ['situacao' => 'rascunho']))->assertDontSee($linha, false);
        $this->actingAs($this->colega)->get(route('integra.minhas'))->assertDontSee($linha, false);
        $this->actingAs($this->moderador)->get(route('integra.minhas', ['de' => 'todos']))->assertSee($linha, false);
        $this->actingAs($this->leitor)->get(route('integra.minhas'))->assertRedirect(route('aguardando'));

        $this->actingAs($this->leitor)->postJson(route('integra.curtir', $p->ID_POST))->assertOk();
        $this->actingAs($this->rh)->get(route('integra.audiencia', $p->ID_POST))->assertOk()->assertSee('Leitor');
        $this->actingAs($this->colega)->get(route('integra.audiencia', $p->ID_POST))->assertNotFound();
        $this->assertNotNull(PostagemPortal::find($p->ID_POST)->publicado_em);
    }
}

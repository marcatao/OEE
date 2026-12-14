<?php

namespace Tests\Feature;

use App\Models\Cardapio\Cardapio;
use App\Models\Cardapio\OpcaoLight;
use App\Models\Cardapio\PedidoLight;
use App\Models\Integra\Curtida;
use App\Models\Integra\Postagem;
use App\Models\Integra\PostagemPortal;
use App\Models\Integra\PublicoPostagem;
use App\Models\Usuario;
use App\Services\Integra\AcessoIntegra;
use App\Services\Integra\HtmlPostagem;
use App\Services\Notificacoes\NotificacoesUsuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Cardápio (12/12/2026): cardápio da semana (troca por quem publica no Integra = postagem automática para todos),
 * pedidos de prato da semana (cada dia até as 08:30 do próprio dia), lista e aviso para quem postou; curtidas no sino; galeria do cartão do Integra.
 */
class CardapioTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $autor;

    private Usuario $ana;

    private Usuario $beto;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-14 11:00:00', 'UTC')); // 08:00 em Brasília: pedidos abertos (até 08:30)
        Storage::fake(config('integra.disco', 'local'));
        $this->autor = $this->usuario('autor', ['operador'], ['integra_publicar']);
        $this->ana = $this->usuario('ana');               // sem perfil
        $this->beto = $this->usuario('beto', ['operador']);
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

    private function opcao(string $nome): OpcaoLight
    {
        return OpcaoLight::where('nome', $nome)->firstOrFail();
    }

    private function publicarCardapio(): Cardapio
    {
        $this->actingAs($this->autor)->post('/oee/cardapio', [
            'imagem' => UploadedFile::fake()->image('cardapio.jpg', 800, 600),
            'semana' => '2026-12-16',
            'observacao' => 'Sexta tem feijoada',
        ])->assertRedirect(route('cardapio.index'))->assertSessionHasNoErrors();

        return Cardapio::latest('id')->firstOrFail();
    }

    public function test_quem_publica_troca_o_cardapio_e_vira_postagem_do_integra_para_todos(): void
    {
        $c = $this->publicarCardapio();
        $this->assertSame('2026-12-14', substr((string) $c->semana_inicio, 0, 10));
        $this->assertSame('2026-12-20', substr((string) $c->semana_fim, 0, 10));
        Storage::disk(config('integra.disco', 'local'))->assertExists($c->arquivo);

        $post = Postagem::with('portal')->findOrFail($c->id_post);
        $this->assertSame(Postagem::PUBLICADA, (int) $post->STATUS);
        $this->assertSame('Cardápio', $post->portal->titulo);
        $this->assertSame('Cardápio', trim($post->tag->NOME_TAG));
        $this->assertTrue(PublicoPostagem::where('id_post', $post->ID_POST)->whereNull('grupo_id')->exists());
        $this->assertStringContainsString('<img', $post->MENSAGEM);

        // Todos veem (até quem está sem perfil): página, imagem e o aviso do sino da postagem nova.
        $this->actingAs($this->ana)->get('/oee/cardapio')->assertOk()->assertSee('Cardápio da semana')
            ->assertSee('14/12 a 20/12/2026')->assertSee('Sexta tem feijoada')->assertDontSee('Trocar o cardápio');
        $this->get('/oee/cardapio/imagens/'.$c->id)->assertOk();
        $ids = collect(app(NotificacoesUsuario::class)->para($this->ana))->pluck('id');
        $this->assertContains('integra-post-'.$post->ID_POST, $ids);
        $this->get('/oee/integra')->assertOk()->assertSee('14/12 a 20/12/2026')->assertDontSee('pratos até');
    }

    public function test_quem_nao_publica_nao_troca_o_cardapio(): void
    {
        $this->actingAs($this->beto)->post('/oee/cardapio', ['imagem' => UploadedFile::fake()->image('x.jpg'), 'semana' => '2026-12-14'])
            ->assertForbidden();
        $this->assertSame(0, Cardapio::count());
    }

    public function test_gestao_de_rh_troca_o_cardapio_cuida_dos_pratos_e_publica_e_modera_no_integra(): void
    {
        $rh = $this->usuario('rh', ['gestao_rh']);
        $this->assertTrue($rh->pode('cardapio_gerenciar'));
        $this->assertTrue($rh->pode('integra_publicar'));
        $this->assertTrue($rh->pode('integra_moderar')); // 14/12/2026: "edição e postagens no Integra"
        $this->assertFalse($rh->pode('ordens_producao'));
        $this->assertFalse($rh->pode('seguranca_painel'));

        $this->actingAs($rh)->get('/oee/cardapio')->assertOk()->assertSee('Publicar o cardápio');
        $this->post('/oee/cardapio', ['imagem' => UploadedFile::fake()->image('cardapio.jpg', 800, 600), 'semana' => '2026-12-16'])
            ->assertRedirect(route('cardapio.index'))->assertSessionHasNoErrors();
        $c = Cardapio::latest('id')->firstOrFail();
        $post = Postagem::findOrFail($c->id_post);
        $this->assertSame(Postagem::PUBLICADA, (int) $post->STATUS);
        $this->assertSame($rh->id, (int) $post->AUTOR);

        // Opções de prato e a lista de pedidos do dia.
        $this->post('/oee/cardapio/opcoes', ['nome' => 'Salada completa'])->assertRedirect();
        $this->assertTrue(OpcaoLight::where('nome', 'Salada completa')->exists());
        $this->actingAs($this->ana)->post('/oee/cardapio/light', ['opcao_id' => $this->opcao('Salada completa')->id, 'observacao' => 'sem molho']);
        $this->actingAs($rh)->get('/oee/cardapio')->assertOk()->assertSee('Pedidos de prato —')->assertSee('sem molho');

        // No Integra: cria postagens e edita as de outras pessoas (moderação).
        $outra = Postagem::create(['AUTOR' => $this->autor->id, 'MENSAGEM' => '<p>Aviso</p>', 'STATUS' => Postagem::PUBLICADA,
            'DT_POST' => now()->subHour(), 'DT_DESTAQUE' => now()->subHour()]);
        $this->assertTrue(app(AcessoIntegra::class)->podeEditar($rh->fresh(), $outra));
        $this->get('/oee/integra/minhas')->assertOk();
    }

    public function test_gestao_do_cardapio_por_liberacao_direta_e_aviso_para_quem_nao_gerencia(): void
    {
        // Liberação direta (ou grupo) de `cardapio_gerenciar`: a mesma regra única do CardapioSemanal::podeGerenciar.
        $rh = $this->usuario('rh2', ['operador'], ['cardapio_gerenciar']);
        $this->actingAs($rh)->post('/oee/cardapio', ['imagem' => UploadedFile::fake()->image('c.jpg', 600, 400), 'semana' => '2026-12-14'])
            ->assertRedirect(route('cardapio.index'))->assertSessionHasNoErrors();
        $opcao = OpcaoLight::query()->firstOrFail();
        $this->patch('/oee/cardapio/opcoes/'.$opcao->id)->assertRedirect();

        // Quem não gerencia recebe o motivo (não o "Seus grupos não dão acesso").
        $this->actingAs($this->beto)->post('/oee/cardapio/opcoes', ['nome' => 'X'])->assertForbidden()->assertSee('Gestão de RH');
        $this->patch('/oee/cardapio/opcoes/'.$opcao->id)->assertForbidden();
    }

    public function test_pedido_de_prato_de_hoje_ate_as_oito_e_meia_com_troca_e_cancelamento(): void
    {
        $this->assertSame(['Omelete', 'Omelete de frios', 'Filé de frango'], OpcaoLight::orderBy('ordem')->pluck('nome')->all());
        $this->actingAs($this->ana)->post('/oee/cardapio/light', ['opcao_id' => $this->opcao('Omelete')->id, 'observacao' => 'sem cebola'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/oee/cardapio/light', ['opcao_id' => $this->opcao('Filé de frango')->id])->assertSessionHasNoErrors();
        $pedido = PedidoLight::sole();
        $this->assertSame('2026-12-14', substr((string) $pedido->dia, 0, 10));
        $this->assertSame((int) $this->opcao('Filé de frango')->id, (int) $pedido->opcao_id);
        $this->get('/oee/cardapio')->assertSee('Opções de prato')->assertSee('Seu prato:')->assertSee('Trocar');

        $this->delete('/oee/cardapio/light')->assertSessionHasNoErrors();
        $this->assertNotNull($pedido->fresh()->cancelado_em);

        // Depois das 08:30 (horário local) não pede, não troca e não cancela.
        Carbon::setTestNow(Carbon::parse('2026-12-14 11:31:00', 'UTC'));
        $this->post('/oee/cardapio/light', ['opcao_id' => $this->opcao('Omelete')->id])->assertSessionHasErrors('opcao_id');
        $this->delete('/oee/cardapio/light')->assertSessionHasErrors('opcao_id');
        $this->assertNotNull($pedido->fresh()->cancelado_em);
    }

    public function test_pede_para_os_outros_dias_da_semana_e_cada_dia_fecha_as_oito_e_meia_dele(): void
    {
        // Segunda 14/12 depois das 08:30: hoje fechado, terça a domingo abertos.
        Carbon::setTestNow(Carbon::parse('2026-12-14 12:00:00', 'UTC'));
        $this->actingAs($this->ana)->get('/oee/cardapio')->assertOk()
            ->assertSee('id="pedido-2026-12-14"', false)->assertSee('id="pedido-2026-12-20"', false)
            ->assertSee('Domingo')->assertSee('Aberto até 08:30 do dia');
        $this->post('/oee/cardapio/light', ['opcao_id' => $this->opcao('Omelete')->id, 'dia' => '2026-12-14'])->assertSessionHasErrors('opcao_id');
        $this->post('/oee/cardapio/light', ['opcao_id' => $this->opcao('Omelete')->id, 'dia' => '2026-12-15', 'observacao' => 'amanhã'])
            ->assertRedirect(route('cardapio.index').'#pedido-2026-12-15')->assertSessionHasNoErrors()
            ->assertSessionHas('ok', 'Pedido de prato amanhã registrado: Omelete.');
        $this->post('/oee/cardapio/light', ['opcao_id' => $this->opcao('Filé de frango')->id, 'dia' => '2026-12-20'])->assertSessionHasNoErrors();
        // Fora da semana atual: recusado.
        $this->post('/oee/cardapio/light', ['opcao_id' => $this->opcao('Omelete')->id, 'dia' => '2026-12-21'])->assertSessionHasErrors('dia');
        $this->post('/oee/cardapio/light', ['opcao_id' => $this->opcao('Omelete')->id, 'dia' => 'xx'])->assertSessionHasErrors('dia');
        $this->assertSame(['2026-12-15', '2026-12-20'], PedidoLight::orderBy('dia')->pluck('dia')->map(fn ($d) => substr((string) $d, 0, 10))->all());

        // Cancela o de domingo; o de terça fica.
        $this->delete('/oee/cardapio/light', ['dia' => '2026-12-20'])->assertSessionHasNoErrors();
        $this->assertNotNull(PedidoLight::where('dia', '2026-12-20')->value('cancelado_em'));

        // Terça 08:29 (local) ainda troca; 08:31 não.
        Carbon::setTestNow(Carbon::parse('2026-12-15 11:29:00', 'UTC'));
        $this->post('/oee/cardapio/light', ['opcao_id' => $this->opcao('Filé de frango')->id, 'dia' => '2026-12-15'])->assertSessionHasNoErrors();
        Carbon::setTestNow(Carbon::parse('2026-12-15 11:31:00', 'UTC'));
        $this->post('/oee/cardapio/light', ['opcao_id' => $this->opcao('Omelete')->id, 'dia' => '2026-12-15'])->assertSessionHasErrors('opcao_id');
        $this->assertSame((int) $this->opcao('Filé de frango')->id, (int) PedidoLight::where('dia', '2026-12-15')->value('opcao_id'));
        // Segunda (dia que passou) não aceita.
        $this->post('/oee/cardapio/light', ['opcao_id' => $this->opcao('Omelete')->id, 'dia' => '2026-12-14'])->assertSessionHasErrors('opcao_id');
    }

    public function test_opcao_desativada_nao_e_aceita(): void
    {
        $omelete = $this->opcao('Omelete');
        $this->actingAs($this->autor)->patch('/oee/cardapio/opcoes/'.$omelete->id)->assertRedirect();
        $this->assertFalse($omelete->fresh()->ativo);
        $this->post('/oee/cardapio/opcoes', ['nome' => 'Peixe grelhado'])->assertSessionHasNoErrors();
        $this->assertTrue(OpcaoLight::where('nome', 'Peixe grelhado')->value('ativo'));

        $this->actingAs($this->ana)->post('/oee/cardapio/light', ['opcao_id' => $omelete->id])->assertSessionHasErrors('opcao_id');
        $this->patch('/oee/cardapio/opcoes/'.$omelete->id)->assertForbidden(); // sem perfil: abre o cardápio, mas só quem gerencia mexe nas opções
    }

    public function test_lista_e_aviso_dos_pedidos_para_quem_postou_o_cardapio(): void
    {
        $this->publicarCardapio();
        $this->actingAs($this->ana)->post('/oee/cardapio/light', ['opcao_id' => $this->opcao('Omelete')->id, 'observacao' => 'bem passado']);
        $this->actingAs($this->beto)->post('/oee/cardapio/light', ['opcao_id' => $this->opcao('Omelete')->id]);

        $aviso = collect(app(NotificacoesUsuario::class)->para($this->autor))->firstWhere('tipo', 'cardapio');
        $this->assertNotNull($aviso);
        $this->assertSame('light-20261214-2', $aviso['id']);
        $this->assertStringContainsString('2 pedidos: 2 Omelete', $aviso['texto']);
        $this->assertNull(collect(app(NotificacoesUsuario::class)->para($this->beto))->firstWhere('tipo', 'cardapio'));

        $this->actingAs($this->autor)->get('/oee/cardapio')->assertOk()->assertSee('Pedidos de prato —')
            ->assertSee('Ana')->assertSee('Beto')->assertSee('bem passado');
        $this->actingAs($this->beto)->get('/oee/cardapio')->assertDontSee('bem passado');
    }

    public function test_curtida_de_outra_pessoa_avisa_o_autor_ate_ele_abrir_a_postagem(): void
    {
        $p = Postagem::create(['AUTOR' => $this->autor->id, 'MENSAGEM' => '<p>Olá</p>', 'STATUS' => Postagem::PUBLICADA,
            'DT_POST' => now()->subHour(), 'DT_DESTAQUE' => now()->subHour()]);
        PostagemPortal::create(['id_post' => $p->ID_POST, 'origem' => 'portal', 'titulo' => 'Festa de fim de ano']);
        PublicoPostagem::create(['id_post' => $p->ID_POST, 'grupo_id' => null]);

        $this->actingAs($this->ana)->post('/oee/integra/postagens/'.$p->ID_POST.'/curtir')->assertOk();
        $this->actingAs($this->autor)->post('/oee/integra/postagens/'.$p->ID_POST.'/curtir')->assertOk(); // a própria não avisa

        $avisos = collect(app(NotificacoesUsuario::class)->para($this->autor->fresh()))->where('tipo', 'integra')
            ->filter(fn ($i) => str_starts_with($i['id'], 'integra-curt-'));
        $this->assertCount(1, $avisos);
        $this->assertStringContainsString('Ana curtiu: Festa de fim de ano', $avisos->first()['texto']);

        Carbon::setTestNow(now()->addMinute());
        $this->actingAs($this->autor)->get('/oee/integra/postagens/'.$p->ID_POST)->assertOk();
        $this->assertSame([], collect(app(NotificacoesUsuario::class)->para($this->autor->fresh()))
            ->filter(fn ($i) => str_starts_with($i['id'], 'integra-curt-'))->all());
        $this->assertSame(2, Curtida::where('ID_POST', $p->ID_POST)->count());
    }

    public function test_comentario_avisa_so_quem_acompanha_como_nas_redes_sociais(): void
    {
        $p = Postagem::create(['AUTOR' => $this->autor->id, 'MENSAGEM' => '<p>Olá</p>', 'STATUS' => Postagem::PUBLICADA,
            'DT_POST' => now()->subHour(), 'DT_DESTAQUE' => now()->subHour()]);
        PostagemPortal::create(['id_post' => $p->ID_POST, 'origem' => 'portal', 'titulo' => 'Festa de fim de ano']);
        PublicoPostagem::create(['id_post' => $p->ID_POST, 'grupo_id' => null]);
        $carlos = $this->usuario('carlos', ['operador']);
        $comentar = function (Usuario $u, string $texto) use ($p) {
            $this->actingAs($u)->postJson('/oee/integra/postagens/'.$p->ID_POST.'/comentarios', ['texto' => $texto])->assertSuccessful();
            Carbon::setTestNow(now()->addMinute());
        };
        $avisos = fn (Usuario $u) => collect(app(NotificacoesUsuario::class)->para($u->fresh()))
            ->filter(fn ($i) => str_starts_with($i['id'], 'integra-com-'))->values();

        $this->actingAs($this->ana)->post('/oee/integra/postagens/'.$p->ID_POST.'/curtir')->assertOk(); // curtir não faz acompanhar
        $comentar($this->beto, 'Que legal!');
        $this->assertCount(1, $avisos($this->autor));   // o autor é avisado de todo comentário
        $this->assertCount(0, $avisos($this->ana));     // só curtiu
        $this->assertCount(0, $avisos($carlos));        // não participa

        $comentar($this->ana, 'Eu vou!');
        $this->assertCount(0, $avisos($this->ana));     // o comentário de antes dela não conta
        $this->assertCount(1, $avisos($this->beto));    // o dela veio depois do dele: avisa o Beto
        $comentar($carlos, 'Eu também');
        $this->assertCount(1, $avisos($this->ana));     // agora acompanha: avisa do que vem depois
        $this->assertCount(1, $avisos($this->beto));
        $this->assertStringContainsString('Carlos: Eu também', $avisos($this->ana)->first()['texto']);
    }

    public function test_imagens_da_postagem_viram_galeria_e_saem_do_texto(): void
    {
        $partes = app(HtmlPostagem::class)->separarImagens('<p>Texto</p><p><img src="https://x.test/a.jpg" alt="A"></p><figure><img src="https://x.test/b.jpg"></figure><p>Fim</p>');
        $this->assertSame([['src' => 'https://x.test/a.jpg', 'alt' => 'A'], ['src' => 'https://x.test/b.jpg', 'alt' => '']], $partes['imagens']);
        $this->assertSame('<p>Texto</p><p>Fim</p>', $partes['html']);

        $p = Postagem::create(['AUTOR' => $this->autor->id, 'MENSAGEM' => '<p>Veja</p><p><img src="https://x.test/a.jpg"><img src="https://x.test/b.jpg"></p>',
            'STATUS' => Postagem::PUBLICADA, 'DT_POST' => now()->subHour(), 'DT_DESTAQUE' => now()->subHour()]);
        PostagemPortal::create(['id_post' => $p->ID_POST, 'origem' => 'portal']);
        PublicoPostagem::create(['id_post' => $p->ID_POST, 'grupo_id' => null]);
        $this->actingAs($this->ana)->get('/oee/integra')->assertOk()
            ->assertSee('data-carrossel', false)->assertSee('https://x.test/b.jpg', false)->assertSee('1/2');
    }
}

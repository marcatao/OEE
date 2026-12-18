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
use App\Services\Aplicativo\InicioAplicativo;
use App\Services\Cardapio\CardapioSemanal;
use App\Services\Integra\AcessoIntegra;
use App\Services\Integra\HtmlPostagem;
use App\Services\Notificacoes\NotificacoesUsuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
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
        $this->autor = $this->usuario('autor', ['operador', 'rh_cardapio'], ['integra_publicar']);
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

    public function test_controle_do_cardapio_e_gestao_do_integra_trocam_o_cardapio_e_moderam(): void
    {
        $rh = $this->usuario('rh', ['rh_cardapio', 'rh_integra']);
        $this->assertTrue($rh->pode('cardapio_gerenciar'));
        $this->assertTrue($rh->pode('integra_publicar'));
        $this->assertTrue($rh->pode('integra_moderar'));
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
        $this->actingAs($this->ana)->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $this->opcao('Salada completa')->id, 'observacao' => 'sem molho']);
        $this->actingAs($rh)->get('/oee/cardapio')->assertOk()->assertSee('Pedidos de prato —')->assertSee('sem molho');

        // No Integra: cria postagens e edita as de outras pessoas (moderação).
        $outra = Postagem::create(['AUTOR' => $this->autor->id, 'MENSAGEM' => '<p>Aviso</p>', 'STATUS' => Postagem::PUBLICADA,
            'DT_POST' => now()->subHour(), 'DT_DESTAQUE' => now()->subHour()]);
        $this->assertTrue(app(AcessoIntegra::class)->podeEditar($rh->fresh(), $outra));
        $this->get('/oee/integra/minhas')->assertOk();
    }

    public function test_gestao_do_cardapio_so_com_o_perfil_controle_do_cardapio(): void
    {
        $opcao = OpcaoLight::query()->firstOrFail();
        // 17/12/2026: SÓ o perfil Controle do Cardápio. Liberação direta sem o perfil, publicar no Integra, administrador
        // de área (o "*") e até o Administrador de Tecnologia sem o check não entram no controle.
        $semPerfil = [
            $this->usuario('direto', ['operador'], ['cardapio_gerenciar']),
            $this->usuario('publica', ['operador'], ['integra_publicar']),
            $this->usuario('admprod', ['admin_producao']),
            $this->usuario('ti', ['admin_tecnologia']),
            $this->usuario('antigo', ['gestao_rh']), // perfil antigo: não dá mais nada
        ];
        foreach ($semPerfil as $u) {
            $this->assertFalse($u->pode('cardapio_gerenciar'), $u->nome);
            $this->actingAs($u)->post('/oee/cardapio/opcoes', ['nome' => 'X'])->assertForbidden()->assertSee('Controle do Cardápio');
            $this->patch('/oee/cardapio/opcoes/'.$opcao->id)->assertForbidden();
            $this->get('/oee/cardapio')->assertOk()->assertDontSee('Pedidos de prato —')->assertDontSee('Publicar o cardápio');
        }

        // Com o perfil (também pelo grupo), entra.
        $comPerfil = $this->usuario('rh2', ['rh_cardapio']);
        $this->actingAs($comPerfil)->post('/oee/cardapio', ['imagem' => UploadedFile::fake()->image('c.jpg', 600, 400), 'semana' => '2026-12-14'])
            ->assertRedirect(route('cardapio.index'))->assertSessionHasNoErrors();
        $this->patch('/oee/cardapio/opcoes/'.$opcao->id)->assertRedirect();
        $this->assertFalse($comPerfil->pode('biblioteca_gerenciar'));
        $this->assertFalse($comPerfil->pode('integra_moderar'));
        $this->assertFalse($comPerfil->pode('aniversariantes_gerenciar'));
    }

    public function test_gestao_de_rh_separada_por_tela_e_comando_que_copia_o_perfil_antigo(): void
    {
        $cada = [
            'rh_integra' => ['integra_publicar', 'integra_moderar'],
            'rh_cardapio' => ['cardapio_gerenciar'],
            'rh_biblioteca' => ['biblioteca_gerenciar'],
            'rh_aniversariantes' => ['aniversariantes_gerenciar'],
        ];
        $todas = array_merge(...array_values($cada));
        foreach ($cada as $perfil => $permissoes) {
            $u = $this->usuario('p-'.$perfil, [$perfil]);
            foreach ($todas as $permissao) {
                $this->assertSame(in_array($permissao, $permissoes, true), $u->pode($permissao), "$perfil × $permissao");
            }
        }
        // O "*" dos administradores de área não publica no Integra (restrita).
        $this->assertFalse($this->usuario('admprod', ['admin_producao'])->pode('integra_publicar'));

        // O perfil antigo nunca aparece no cadastro (18/12/2026), nem para quem ainda o tem; os novos aparecem para todos.
        $ti = $this->usuario('ti', ['admin_tecnologia']);
        $antigo = $this->usuario('antigo', ['gestao_rh']);
        $this->actingAs($ti)->get(route('cadastros.usuarios.edit', $this->beto))->assertOk()
            ->assertSee('Controle do Cardápio')->assertSee('Gestão do Integra')->assertDontSee('Gestão de RH (antigo)');
        $this->get(route('cadastros.usuarios.edit', $antigo))->assertOk()->assertDontSee('Gestão de RH (antigo)');

        // Comando: sem --confirmar só lista; com ele dá os quatro perfis novos e mantém o antigo.
        $this->artisan('perfis:separar-gestao-rh')->assertSuccessful();
        $this->assertFalse($antigo->fresh()->temPerfil('rh_cardapio'));
        $this->artisan('perfis:separar-gestao-rh', ['--confirmar' => true])->assertSuccessful();
        $novo = $antigo->fresh();
        foreach (array_keys($cada) as $perfil) {
            $this->assertTrue($novo->temPerfil($perfil), $perfil);
        }
        $this->assertTrue($novo->temPerfil('gestao_rh'));
        $this->assertTrue($novo->pode('cardapio_gerenciar'));
    }

    public function test_pedido_de_prato_de_hoje_ate_as_oito_e_meia_com_troca_e_cancelamento(): void
    {
        $this->assertSame(['Omelete', 'Omelete de frios', 'Filé de frango'], OpcaoLight::orderBy('ordem')->pluck('nome')->all());
        $this->actingAs($this->ana)->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $this->opcao('Omelete')->id, 'observacao' => 'sem cebola'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $this->opcao('Filé de frango')->id])->assertSessionHasNoErrors();
        $pedido = PedidoLight::sole();
        $this->assertSame('2026-12-14', substr((string) $pedido->dia, 0, 10));
        $this->assertSame((int) $this->opcao('Filé de frango')->id, (int) $pedido->opcao_id);
        $this->get('/oee/cardapio')->assertSee('Opções de prato')->assertSee('Seu prato')->assertSee('Alterar pedido')
            ->assertSee('Você pode alterar ou cancelar este pedido')->assertSee('até as 08:30 de hoje, dia da refeição');

        $this->delete('/oee/cardapio/light')->assertSessionHasNoErrors();
        $this->assertNotNull($pedido->fresh()->cancelado_em);

        // Depois das 08:30 (horário local) não pede, não troca e não cancela.
        Carbon::setTestNow(Carbon::parse('2026-12-14 11:31:00', 'UTC'));
        $this->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $this->opcao('Omelete')->id])->assertSessionHasErrors('opcao_id');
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
        $this->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $this->opcao('Omelete')->id, 'dia' => '2026-12-14'])->assertSessionHasErrors('opcao_id');
        $this->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $this->opcao('Omelete')->id, 'dia' => '2026-12-15', 'observacao' => 'amanhã'])
            ->assertRedirect(route('cardapio.index').'#pedido-2026-12-15')->assertSessionHasNoErrors()
            ->assertSessionHas('ok', 'Pedido de prato amanhã registrado: Omelete.');
        $this->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $this->opcao('Filé de frango')->id, 'dia' => '2026-12-20'])->assertSessionHasNoErrors();
        // Fora da semana atual: recusado.
        $this->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $this->opcao('Omelete')->id, 'dia' => '2026-12-21'])->assertSessionHasErrors('dia');
        $this->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $this->opcao('Omelete')->id, 'dia' => 'xx'])->assertSessionHasErrors('dia');
        $this->assertSame(['2026-12-15', '2026-12-20'], PedidoLight::orderBy('dia')->pluck('dia')->map(fn ($d) => substr((string) $d, 0, 10))->all());

        // Cancela o de domingo; o de terça fica.
        $this->delete('/oee/cardapio/light', ['dia' => '2026-12-20'])->assertSessionHasNoErrors();
        $this->assertNotNull(PedidoLight::where('dia', '2026-12-20')->value('cancelado_em'));

        // Terça 08:29 (local) ainda troca; 08:31 não.
        Carbon::setTestNow(Carbon::parse('2026-12-15 11:29:00', 'UTC'));
        $this->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $this->opcao('Filé de frango')->id, 'dia' => '2026-12-15'])->assertSessionHasNoErrors();
        Carbon::setTestNow(Carbon::parse('2026-12-15 11:31:00', 'UTC'));
        $this->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $this->opcao('Omelete')->id, 'dia' => '2026-12-15'])->assertSessionHasErrors('opcao_id');
        $this->assertSame((int) $this->opcao('Filé de frango')->id, (int) PedidoLight::where('dia', '2026-12-15')->value('opcao_id'));
        // Segunda (dia que passou) não aceita.
        $this->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $this->opcao('Omelete')->id, 'dia' => '2026-12-14'])->assertSessionHasErrors('opcao_id');
    }

    public function test_opcao_desativada_nao_e_aceita(): void
    {
        $omelete = $this->opcao('Omelete');
        $this->actingAs($this->autor)->patch('/oee/cardapio/opcoes/'.$omelete->id)->assertRedirect();
        $this->assertFalse($omelete->fresh()->ativo);
        $this->post('/oee/cardapio/opcoes', ['nome' => 'Peixe grelhado'])->assertSessionHasNoErrors();
        $this->assertTrue(OpcaoLight::where('nome', 'Peixe grelhado')->value('ativo'));

        $this->actingAs($this->ana)->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $omelete->id])->assertSessionHasErrors('opcao_id');
        $this->patch('/oee/cardapio/opcoes/'.$omelete->id)->assertForbidden(); // sem perfil: abre o cardápio, mas só quem gerencia mexe nas opções
    }

    public function test_opcoes_existentes_valem_todos_os_dias_e_cada_opcao_so_aparece_nos_dias_marcados(): void
    {
        // Opções antigas (sem dias gravados) continuam em todos os dias.
        $this->assertSame([1, 2, 3, 4, 5, 6, 7], $this->opcao('Omelete')->dias());
        $omelete = $this->opcao('Omelete');
        $frango = $this->opcao('Filé de frango');

        // Omelete só segunda e quarta; Filé de frango só domingo; Omelete de frios desativada.
        $this->actingAs($this->autor)->patch('/oee/cardapio/opcoes/'.$omelete->id.'/dias', ['dias' => [3, 1]])
            ->assertRedirect(route('cardapio.index').'#opcao-'.$omelete->id)->assertSessionHasNoErrors();
        $this->assertSame('1,3', $omelete->fresh()->dias_semana);
        $this->patch('/oee/cardapio/opcoes/'.$frango->id.'/dias', ['dias' => ['7']])->assertSessionHasNoErrors();
        $this->patch('/oee/cardapio/opcoes/'.$this->opcao('Omelete de frios')->id)->assertSessionHasNoErrors();
        // Sem nenhum dia: recusado (para pausar, Desativar).
        $this->patch('/oee/cardapio/opcoes/'.$frango->id.'/dias', ['dias' => []])->assertSessionHasErrors('dias');
        $this->assertSame([7], $frango->fresh()->dias());

        // Segunda 14/12, 08:00: com opção = segunda (Omelete), quarta (Omelete) e domingo (Filé de frango); os outros
        // dias até sábado aparecem com "Sem opção disponível neste dia" (18/12/2026).
        $html = $this->actingAs($this->ana)->get('/oee/cardapio')->assertOk()->getContent();
        foreach (['2026-12-14', '2026-12-15', '2026-12-16', '2026-12-17', '2026-12-18', '2026-12-19', '2026-12-20'] as $dia) {
            $this->assertStringContainsString('id="pedido-'.$dia.'"', $html);
        }
        $this->assertSame(4, substr_count($html, 'Sem opção disponível neste dia.'));

        // O servidor recusa opção fora do dia (não basta esconder).
        $this->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $omelete->id, 'dia' => '2026-12-20'])
            ->assertSessionHasErrors(['opcao_id' => '"Omelete" não é servido no domingo. Escolha uma das opções de dom 20/12.']);
        $this->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $frango->id, 'dia' => '2026-12-14'])->assertSessionHasErrors('opcao_id');
        $this->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $omelete->id, 'dia' => '2026-12-16'])->assertSessionHasNoErrors();
        $this->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $frango->id, 'dia' => '2026-12-20'])->assertSessionHasNoErrors();

        // Pedido já feito continua valendo (e o dia continua aparecendo) quando o dia é desmarcado depois.
        $this->actingAs($this->autor)->patch('/oee/cardapio/opcoes/'.$omelete->id.'/dias', ['dias' => [1]])->assertSessionHasNoErrors();
        $pedido = PedidoLight::where('dia', '2026-12-16')->sole();
        $this->assertNull($pedido->cancelado_em);
        $this->actingAs($this->ana)->get('/oee/cardapio')->assertSee('id="pedido-2026-12-16"', false)->assertSee('Seu prato')
            ->assertSee('Nenhuma opção servida neste dia.');

        // App: só as opções de hoje (segunda = Omelete).
        $this->assertSame(['Omelete'], array_column(app(InicioAplicativo::class)->cardapio($this->ana)['light']['opcoes'], 'nome'));
    }

    public function test_nova_opcao_com_dias_nome_repetido_bloqueado_e_exclusao_so_pelo_gestor(): void
    {
        $this->actingAs($this->autor)->post('/oee/cardapio/opcoes', ['nome' => 'Feijoada light', 'dias_enviados' => '1', 'dias' => [5]])
            ->assertSessionHasNoErrors();
        $feijoada = $this->opcao('Feijoada light');
        $this->assertSame([5], $feijoada->dias());
        $this->post('/oee/cardapio/opcoes', ['nome' => 'Sem dia', 'dias_enviados' => '1'])->assertSessionHasErrors('dias');
        $this->assertFalse(OpcaoLight::where('nome', 'Sem dia')->exists());

        // Nome repetido (sem diferença de maiúsculas) é recusado, ativa ou desativada.
        $this->post('/oee/cardapio/opcoes', ['nome' => 'FEIJOADA LIGHT'])->assertSessionHasErrors('nome');
        $this->patch('/oee/cardapio/opcoes/'.$feijoada->id)->assertSessionHasNoErrors();
        $this->post('/oee/cardapio/opcoes', ['nome' => 'feijoada light'])->assertSessionHasErrors('nome');
        $this->assertSame(1, OpcaoLight::whereRaw('LOWER(nome) = ?', ['feijoada light'])->count());

        // Pedido de sexta com a Omelete; depois a Omelete é excluída: o pedido fica, a opção some e não aceita pedido.
        $omelete = $this->opcao('Omelete');
        $this->actingAs($this->ana)->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $omelete->id, 'dia' => '2026-12-18'])->assertSessionHasNoErrors();
        $this->delete('/oee/cardapio/opcoes/'.$omelete->id)->assertForbidden(); // quem não gerencia não exclui
        $this->patch('/oee/cardapio/opcoes/'.$omelete->id.'/dias', ['dias' => [1]])->assertForbidden();
        $this->actingAs($this->autor)->delete('/oee/cardapio/opcoes/'.$omelete->id)->assertRedirect()->assertSessionHasNoErrors();
        $omelete->refresh();
        $this->assertNotNull($omelete->excluido_em);
        $this->assertSame((int) $this->autor->id, (int) $omelete->excluido_por_id);
        $this->assertFalse($omelete->ativo);
        $this->assertNull(PedidoLight::where('dia', '2026-12-18')->value('cancelado_em'));
        $this->get('/oee/cardapio')->assertDontSee('id="opcao-'.$omelete->id.'"', false);
        $this->patch('/oee/cardapio/opcoes/'.$omelete->id)->assertNotFound();
        $this->delete('/oee/cardapio/opcoes/'.$omelete->id)->assertNotFound();
        $this->actingAs($this->ana)->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $omelete->id, 'dia' => '2026-12-17'])->assertSessionHasErrors('opcao_id');

        // Excluída não conta como repetida: pode cadastrar de novo.
        $this->actingAs($this->autor)->post('/oee/cardapio/opcoes', ['nome' => 'Omelete'])->assertSessionHasNoErrors();
        $this->assertSame(2, OpcaoLight::where('nome', 'Omelete')->count());
    }

    public function test_cardapios_anteriores_no_maximo_tres_um_por_semana(): void
    {
        foreach (['2026-11-09', '2026-11-16', '2026-11-23', '2026-11-30', '2026-12-07', '2026-12-07', '2026-12-14'] as $i => $semana) {
            Cardapio::create(['semana_inicio' => $semana, 'semana_fim' => $semana, 'arquivo' => "cardapio/{$i}.jpg", 'tipo' => 'image/jpeg',
                'observacao' => "envio-{$i}"]);
        }
        $html = $this->actingAs($this->autor)->get('/oee/cardapio')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'Cardápio da semana de 07/12'), 'só o envio mais recente da semana anterior');
        $this->assertStringContainsString('Cardápio da semana de 30/11', $html);
        $this->assertStringContainsString('Cardápio da semana de 23/11', $html);
        $this->assertStringNotContainsString('Cardápio da semana de 16/11', $html); // no máximo 3
    }

    public function test_gestao_das_opcoes_logo_abaixo_do_cardapio_com_resumo_de_cada_dia_so_para_quem_gerencia(): void
    {
        $this->actingAs($this->autor)->patch('/oee/cardapio/opcoes/'.$this->opcao('Omelete')->id.'/dias', ['dias' => [1]]);
        $this->patch('/oee/cardapio/opcoes/'.$this->opcao('Omelete de frios')->id.'/dias', ['dias' => [1, 2]]);
        $this->patch('/oee/cardapio/opcoes/'.$this->opcao('Filé de frango')->id.'/dias', ['dias' => [2]]);
        $this->patch('/oee/cardapio/opcoes/'.$this->opcao('Filé de frango')->id); // desativada: não aparece no resumo

        $html = $this->get('/oee/cardapio')->assertOk()->getContent();
        $gestao = strpos($html, 'id="opcoes-light"');
        $this->assertNotFalse($gestao);
        $this->assertLessThan(strpos($html, 'id="pratos"'), $gestao, 'gestão logo abaixo da imagem, antes dos pedidos');
        $this->assertGreaterThan(strpos($html, 'cardapio-semana'), $gestao);
        $this->assertStringContainsString('O que os solicitantes veem em cada dia', $html);
        $inicio = strpos($html, 'cardapio-resumo-dias');
        $resumo = substr($html, $inicio, strpos($html, '<h3 class="cardapio-subtitulo">Opções</h3>') - $inicio);
        $this->assertSame(1, substr_count($resumo, '<li title="Omelete">Omelete</li>'));
        $this->assertSame(2, substr_count($resumo, '<li title="Omelete de frios">Omelete de frios</li>'));
        $this->assertSame(0, substr_count($resumo, '>Filé de frango</li>'));
        // Qua–dom sem opção: só o domingo some; os outros aparecem com o aviso (18/12/2026).
        $this->assertSame(1, substr_count($html, 'Nenhuma opção: o dia não aparece.'));
        $this->assertSame(4, substr_count($html, 'Nenhuma opção: aparece &quot;Sem opção disponível neste dia&quot;.'));
        $this->assertStringContainsString('data-marcar-todos', $html);
        // Bloco recolhido por padrão e opções em acordeão (abrir uma fecha a outra).
        $this->assertStringContainsString('<details class="cardapio-gestao" data-manter-aberto="gestao-opcoes" >', $html);
        $this->assertSame(OpcaoLight::query()->naoExcluidas()->count(), substr_count($html, 'name="cardapio-opcao" data-acordeao="cardapio-opcao"'));
        $this->assertStringContainsString('2 ativas · 1 desativada', $html);
        // Com erro numa opção o bloco abre sozinho, com a opção aberta.
        $this->patch('/oee/cardapio/opcoes/'.$this->opcao('Omelete')->id.'/dias', ['dias' => [], 'opcao_dias' => $this->opcao('Omelete')->id])
            ->assertSessionHasErrors('dias');
        $cardapio = app(CardapioSemanal::class);
        $erros = (new ViewErrorBag)->put('default', new MessageBag(['dias' => ['Marque ao menos um dia da semana.']]));
        $comErro = view('cardapio._gestao-opcoes', ['errors' => $erros, 'semanaGestao' => $cardapio->semana(),
            'todasOpcoes' => $cardapio->opcoesParaGerenciar()])->render();
        $this->assertMatchesRegularExpression('/<details class="cardapio-gestao" data-manter-aberto="gestao-opcoes"\s+open\s*>/', $comErro);
        $this->assertStringContainsString('data-manter-posicao', $html);

        // Quem só pede não vê a gestão.
        $this->actingAs($this->ana)->get('/oee/cardapio')->assertOk()->assertDontSee('id="opcoes-light"', false)
            ->assertDontSee('O que os solicitantes veem em cada dia')->assertDontSee('Cardápios anteriores');
    }

    public function test_lista_e_aviso_dos_pedidos_para_quem_postou_o_cardapio(): void
    {
        $this->publicarCardapio();
        $this->actingAs($this->ana)->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $this->opcao('Omelete')->id, 'observacao' => 'bem passado']);
        $this->actingAs($this->beto)->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $this->opcao('Omelete')->id]);

        $aviso = collect(app(NotificacoesUsuario::class)->para($this->autor))->firstWhere('tipo', 'cardapio');
        $this->assertNotNull($aviso);
        $this->assertSame('light-20261214-2', $aviso['id']);
        $this->assertStringContainsString('2 pedidos: 2 Omelete', $aviso['texto']);
        $this->assertNull(collect(app(NotificacoesUsuario::class)->para($this->beto))->firstWhere('tipo', 'cardapio'));

        $this->actingAs($this->autor)->get('/oee/cardapio')->assertOk()->assertSee('Pedidos de prato —')
            ->assertSee('Ana')->assertSee('Beto')->assertSee('bem passado');
        $this->actingAs($this->beto)->get('/oee/cardapio')->assertDontSee('bem passado');
        // A lista de pedidos é só de quem gerencia o cardápio.
        $this->actingAs($this->beto)->get('/oee/cardapio')->assertDontSee('Pedidos de prato —')->assertDontSee('id="pedidos-light"', false);
    }

    public function test_lista_mostra_a_data_completa_do_ultimo_salvamento_e_acompanha_troca_e_cancelamento(): void
    {
        $quinta = '2026-12-17';
        // Seg 14/12 08:00 (local): Ana pede para quinta; Beto também.
        $this->actingAs($this->ana)->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $this->opcao('Omelete')->id, 'dia' => $quinta])->assertSessionHasNoErrors();
        $this->actingAs($this->beto)->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $this->opcao('Omelete')->id, 'dia' => $quinta])->assertSessionHasNoErrors();

        $lista = fn () => $this->actingAs($this->autor)->get('/oee/cardapio?dia='.$quinta)->assertOk()->assertSee('Último salvamento')->getContent();
        $html = $lista();
        $this->assertSame(2, substr_count($html, '14/12/2026 08:00'));
        $this->assertStringNotContainsString('Alterado', $html);

        // Ter 15/12 10:15 (local): Ana troca o prato; a lista mostra a troca com a data completa e o 1º pedido.
        Carbon::setTestNow(Carbon::parse('2026-12-15 13:15:00', 'UTC'));
        $this->actingAs($this->ana)->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $this->opcao('Filé de frango')->id, 'dia' => $quinta])->assertSessionHasNoErrors();
        $html = $lista();
        $this->assertStringContainsString('15/12/2026 10:15', $html);
        $this->assertStringContainsString('Alterado · 1º pedido em 14/12/2026 08:00', $html);
        $this->assertStringContainsString('Filé de frango', $html);

        // Qua 16/12 09:00 (local): Beto cancela — sai da lista.
        Carbon::setTestNow(Carbon::parse('2026-12-16 12:00:00', 'UTC'));
        $this->actingAs($this->beto)->delete('/oee/cardapio/light', ['dia' => $quinta])->assertSessionHasNoErrors();
        $html = $lista();
        $this->assertStringNotContainsString('>Beto<', $html);
        $this->assertStringContainsString('<strong>1</strong> pedido<', $html);

        // Qui 17/12 08:29 (local): Beto pede de novo antes de fechar — volta com o novo horário.
        Carbon::setTestNow(Carbon::parse('2026-12-17 11:29:00', 'UTC'));
        $this->actingAs($this->beto)->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $this->opcao('Omelete')->id, 'dia' => $quinta])->assertSessionHasNoErrors();
        $html = $lista();
        $this->assertStringContainsString('>Beto<', $html);
        $this->assertStringContainsString('17/12/2026 08:29', $html);
        $this->assertStringContainsString('<strong>2</strong> pedidos<', $html);

        // Depois das 08:30 a lista fica como estava no último salvamento (não troca mais).
        Carbon::setTestNow(Carbon::parse('2026-12-17 11:31:00', 'UTC'));
        $this->actingAs($this->ana)->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $this->opcao('Omelete')->id, 'dia' => $quinta])->assertSessionHasErrors('opcao_id');
        $this->assertStringContainsString('15/12/2026 10:15', $lista());
    }

    public function test_prato_premium_so_na_sexta_e_pedido_ate_as_onze_de_quinta(): void
    {
        $sexta = '2026-12-18';
        // Gestor cria o premium (os dias marcados não contam: premium = só sexta; horário vazio = padrão 11:00).
        $this->actingAs($this->autor)->post('/oee/cardapio/opcoes', ['nome' => 'Prato Premium', 'premium' => '1', 'dias_enviados' => '1',
            'dias' => [1, 2], 'hora_limite' => '11:00'])->assertSessionHasNoErrors();
        $premium = $this->opcao('Prato Premium');
        $this->assertTrue($premium->premium);
        $this->assertNull($premium->hora_limite);
        $this->assertSame([5], $premium->dias());
        $this->assertSame('11:00', $premium->horaLimite());

        // Seg 14/12 08:00 (local): pede para sexta; quinta não é servido.
        $this->actingAs($this->ana)->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $premium->id, 'dia' => $sexta])->assertSessionHasNoErrors();
        $this->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $premium->id, 'dia' => '2026-12-17'])->assertSessionHasErrors('opcao_id');
        $html = $this->get('/oee/cardapio')->assertOk()->getContent();
        // Sem o quadro geral "Prazos para pedir" (18/12/2026): cada dia mostra só as opções ativas nele.
        $this->assertStringNotContainsString('Prazos para pedir', $html);
        $this->assertStringNotContainsString('Opção Light', $html);
        // Prazo do premium bem claro (18/12/2026): para quem pede, no dia do prato; para o gestor, na opção.
        $this->assertStringContainsString('<strong>Prato Premium (premium)</strong>: o pedido deve ser feito', $html);
        $this->assertStringContainsString('até as 11:00 de quinta, 17/12 (dia anterior à refeição)', $html);
        $this->assertStringContainsString('até as 11:00 da quinta-feira que antecede o prato (sexta)', $premium->textoPrazo());
        $gestor = $this->actingAs($this->autor)->get('/oee/cardapio')->getContent();
        $this->assertMatchesRegularExpression('/O pedido deve ser feito até as\s*<strong data-prazo-premium>11:00<\/strong> da quinta-feira que antecede o prato/', $gestor);
        $this->actingAs($this->ana);

        // Qui 17/12 10:59: ainda troca (para Omelete e de volta).
        Carbon::setTestNow(Carbon::parse('2026-12-17 13:59:00', 'UTC'));
        $this->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $this->opcao('Omelete')->id, 'dia' => $sexta])->assertSessionHasNoErrors();
        $this->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $premium->id, 'dia' => $sexta])->assertSessionHasNoErrors();

        // Qui 17/12 11:01: o premium fechou — não pede, não troca, não cancela; as normais de sexta continuam abertas.
        Carbon::setTestNow(Carbon::parse('2026-12-17 14:01:00', 'UTC'));
        $this->actingAs($this->beto)->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $premium->id, 'dia' => $sexta])
            ->assertSessionHasErrors(['opcao_id' => '"Prato Premium" amanhã podia ser pedido, trocado ou cancelado até as 11:00 de hoje.']);
        $this->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $this->opcao('Omelete')->id, 'dia' => $sexta])->assertSessionHasNoErrors();
        $this->actingAs($this->ana)->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $this->opcao('Omelete')->id, 'dia' => $sexta])
            ->assertSessionHasErrors('opcao_id');
        $this->delete('/oee/cardapio/light', ['dia' => $sexta])->assertSessionHasErrors('opcao_id');
        $this->assertSame((int) $premium->id, (int) PedidoLight::where('dia', $sexta)->where('usuario_id', $this->ana->id)->value('opcao_id'));
        $this->assertNull(PedidoLight::where('dia', $sexta)->where('usuario_id', $this->ana->id)->value('cancelado_em'));

        // Na tela: o premium aparece encerrado para quem não pediu; quem pediu vê que não dá mais para trocar.
        $this->actingAs($this->beto)->get('/oee/cardapio')->assertSee('encerrado (11:00 de hoje)');
        $this->actingAs($this->ana)->get('/oee/cardapio')->assertSee('Prazo encerrado: não dá mais para alterar nem cancelar')
            ->assertSee('até as 11:00 de hoje (dia anterior à refeição)');
    }

    public function test_gestor_muda_o_horario_de_cada_opcao_e_o_padrao_continua_08_30(): void
    {
        $omelete = $this->opcao('Omelete');
        $this->actingAs($this->autor)->patch('/oee/cardapio/opcoes/'.$omelete->id.'/dias', ['prazo_enviado' => '1', 'dias' => [1, 2, 3, 4, 5, 6, 7],
            'hora_limite' => '10:00'])->assertSessionHasNoErrors();
        $this->assertSame('10:00', $omelete->fresh()->hora_limite);
        $this->patch('/oee/cardapio/opcoes/'.$omelete->id.'/dias', ['prazo_enviado' => '1', 'dias' => [1], 'hora_limite' => '25:00'])
            ->assertSessionHasErrors('hora_limite');
        $this->assertSame('10:00', $omelete->fresh()->hora_limite);

        // Seg 09:00 (local): Omelete (até 10:00) aceita; Filé de frango segue o padrão 08:30.
        Carbon::setTestNow(Carbon::parse('2026-12-14 12:00:00', 'UTC'));
        $this->actingAs($this->ana)->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $this->opcao('Filé de frango')->id])
            ->assertSessionHasErrors(['opcao_id' => 'Os pedidos de prato de hoje fecharam às 08:30.']);
        $this->post('/oee/cardapio/light', ['hora_refeicao' => '12:00', 'opcao_id' => $omelete->id])->assertSessionHasNoErrors();
        $html = $this->get('/oee/cardapio')->getContent();
        // O prazo diferente do padrão aparece na própria opção de cada dia (o quadro geral saiu em 18/12/2026).
        $this->assertStringContainsString('Omelete — pedir até as 10:00', $html);
        $this->assertStringNotContainsString('Prazos para pedir', $html);

        // Voltar ao padrão grava vazio (segue o 08:30); virar premium guarda os dias marcados.
        $this->actingAs($this->autor)->patch('/oee/cardapio/opcoes/'.$omelete->id.'/dias', ['prazo_enviado' => '1', 'dias' => [2, 4], 'hora_limite' => '08:30'])
            ->assertSessionHasNoErrors();
        $this->assertNull($omelete->fresh()->hora_limite);
        $this->assertSame([2, 4], $omelete->fresh()->dias());
        $this->patch('/oee/cardapio/opcoes/'.$omelete->id.'/dias', ['prazo_enviado' => '1', 'premium' => '1', 'hora_limite' => '15:00'])
            ->assertSessionHasNoErrors();
        $omelete->refresh();
        $this->assertTrue($omelete->premium);
        $this->assertSame([5], $omelete->dias());
        $this->assertSame([2, 4], $omelete->diasMarcados());
        $this->assertSame('15:00', $omelete->horaLimite());
        $this->assertSame('2026-12-17 15:00', app(CardapioSemanal::class)->prazoDaOpcao($omelete, '2026-12-18')->format('Y-m-d H:i'));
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

    public function test_horario_da_refeicao_obrigatorio_no_portal_e_coluna_na_lista(): void
    {
        $this->publicarCardapio();
        $omelete = $this->opcao('Omelete');
        $this->actingAs($this->ana)->post('/oee/cardapio/light', ['opcao_id' => $omelete->id])->assertSessionHasErrors('hora_refeicao');
        $this->post('/oee/cardapio/light', ['opcao_id' => $omelete->id, 'hora_refeicao' => '25:00'])->assertSessionHasErrors('hora_refeicao');
        $this->assertSame(0, PedidoLight::count());

        $this->post('/oee/cardapio/light', ['opcao_id' => $omelete->id, 'hora_refeicao' => '11:45', 'observacao' => 'sem sal'])
            ->assertSessionHasNoErrors();
        $this->assertSame('11:45', PedidoLight::sole()->hora_refeicao);
        $this->get('/oee/cardapio')->assertSee('name="hora_refeicao"', false)->assertSee('value="11:45"', false);

        // O app ainda não envia o horário: a troca pelo app mantém o que o pedido já tinha.
        app(CardapioSemanal::class)->pedir($this->ana, (int) $this->opcao('Filé de frango')->id);
        $this->assertSame('11:45', PedidoLight::sole()->hora_refeicao);

        $this->actingAs($this->autor)->get('/oee/cardapio')->assertOk()
            ->assertSeeInOrder(['Observação', 'Horário da refeição', 'Último salvamento'])->assertSee('<td class="cardapio-hora-col">11:45</td>', false);
    }

    public function test_horario_limite_da_opcao_fica_recolhido_e_premium_a_mostra(): void
    {
        $html = $this->actingAs($this->autor)->get('/oee/cardapio')->assertOk()->getContent();
        $this->assertStringContainsString('class="cardapio-prazo-detalhe"', $html);
        $this->assertStringNotContainsString('class="cardapio-prazo-detalhe" open', $html);
        $this->assertMatchesRegularExpression('/data-premium[^>]*>\s*<span><strong>Prato premium/', $html);
        $this->assertStringContainsString('Alterar horário', $html);
    }

    public function test_so_hoje_e_os_proximos_dias_e_dia_sem_opcao_em_vermelho(): void
    {
        // Pedido do usuário em 18/12/2026: só aparecem hoje e os próximos dias; seg–sáb sem opção = aviso vermelho;
        // domingo só com opção.
        OpcaoLight::query()->update(['ativo' => false]);
        $this->opcao('Omelete')->forceFill(['ativo' => true, 'dias_semana' => '4,5'])->save(); // qui e sex

        // Sexta 18/12 08:00 (local): sexta e sábado; quinta (passou) e domingo (sem opção) não aparecem.
        Carbon::setTestNow(Carbon::parse('2026-12-18 11:00:00', 'UTC'));
        $html = $this->actingAs($this->ana)->get('/oee/cardapio')->assertOk()->getContent();
        $this->assertStringNotContainsString('id="pedido-2026-12-17"', $html);
        $this->assertStringContainsString('id="pedido-2026-12-18"', $html);
        $this->assertStringContainsString('id="pedido-2026-12-19"', $html);
        $this->assertStringNotContainsString('id="pedido-2026-12-20"', $html);
        $this->assertSame(1, substr_count($html, 'Sem opção disponível neste dia.')); // sábado
        $this->assertMatchesRegularExpression('/id="pedido-2026-12-19"[^>]*class="[^"]*sem-opcao/s', $html);

        // Segunda 14/12: segunda a sábado (4 sem opção); domingo só quando tem opção.
        Carbon::setTestNow(Carbon::parse('2026-12-14 11:00:00', 'UTC'));
        $html = $this->get('/oee/cardapio')->getContent();
        foreach (['14', '15', '16', '17', '18', '19'] as $dia) {
            $this->assertStringContainsString('id="pedido-2026-12-'.$dia.'"', $html);
        }
        $this->assertStringNotContainsString('id="pedido-2026-12-20"', $html);
        $this->assertSame(4, substr_count($html, 'Sem opção disponível neste dia.'));

        $this->opcao('Omelete')->forceFill(['dias_semana' => '4,5,7'])->save();
        $this->assertStringContainsString('id="pedido-2026-12-20"', $this->get('/oee/cardapio')->getContent());
    }
}

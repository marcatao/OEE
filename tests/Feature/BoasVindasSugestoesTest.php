<?php

namespace Tests\Feature;

use App\Models\Sugestoes\Sugestao;
use App\Models\Usuario;
use App\Services\BoasVindas\TourBoasVindas;
use App\Services\Notificacoes\NotificacoesUsuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Tour de boas-vindas (uma vez por pessoa; de novo por ?tour=1) e Sugestões e melhorias (todo usuário ativo envia; quem
 * gerencia responde; sino para os dois lados). Pedido do usuário em 12/12/2026.
 */
class BoasVindasSugestoesTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $nome, array $perfis = [], array $permissoes = []): Usuario
    {
        $u = Usuario::create(['entra_oid' => "oid-{$nome}", 'nome' => ucfirst($nome).' Silva', 'email' => "{$nome}@alumbra.com.br"]);
        $u->definirPerfis($perfis);
        $u->definirPermissoesDiretas($permissoes);

        return $u->fresh();
    }

    /** @return list<string> ids das notificações do sino */
    private function sino(Usuario $u): array
    {
        return array_column(app(NotificacoesUsuario::class)->para($u->fresh()), 'id');
    }

    public function test_tour_aparece_uma_vez_e_volta_pelo_endereco(): void
    {
        $ana = $this->usuario('ana', ['operador']);
        $this->actingAs($ana)->get('/oee/integra')->assertOk()->assertSee('data-boas-vindas', false)
            ->assertSee('boas-vindas.js', false)->assertSee('Boas-vindas, Ana!');

        $this->postJson('/oee/boas-vindas')->assertOk();
        $this->assertNotNull($ana->fresh()->boas_vindas_em);

        $this->actingAs($ana->fresh())->get('/oee/integra')->assertOk()->assertDontSee('data-boas-vindas', false);
        $this->get('/oee/integra?tour=1')->assertOk()->assertSee('data-boas-vindas', false);
        $this->get('/oee/perfil')->assertOk()->assertSee('Ver o tour de novo');
    }

    public function test_passos_do_tour_seguem_o_acesso_da_pessoa(): void
    {
        $tour = app(TourBoasVindas::class);
        $semPerfil = collect($tour->passos($this->usuario('bia')))->keyBy('chave');
        $this->assertSame(['.menu-lateral nav'], $semPerfil['menu']['alvo']); // menu só com os públicos (16/12/2026)
        $this->assertSame([], $semPerfil['chamado']['alvo']);   // não abre SS: explica como pedir
        $this->assertStringContainsString('Solicitante', implode(' ', $semPerfil['chamado']['texto']));

        $admin = collect($tour->passos($this->usuario('caio', ['admin_producao'])))->keyBy('chave');
        $this->assertSame(['.menu-lateral nav'], $admin['menu']['alvo']);
        $this->assertStringContainsString(route('os.solicitacoes.index'), $admin['chamado']['alvo'][0]);
        foreach (['sino', 'tema', 'foto', 'sugestoes', 'sair', 'fim'] as $chave) {
            $this->assertArrayHasKey($chave, $admin->all());
        }

        // Os alvos existem na página (topo do portal).
        $this->actingAs($this->usuario('duda', ['admin_producao']))->get('/oee/integra')->assertOk()
            ->assertSee('data-tour="sugestoes"', false)->assertSee('data-tour="sair"', false)
            ->assertSee('data-notificacoes', false)->assertSee('topo-usuario', false);
    }

    public function test_quem_nao_tem_perfil_envia_sugestao_e_acompanha(): void
    {
        Storage::fake('local');
        $ana = $this->usuario('ana'); // sem perfil
        $this->actingAs($ana)->get('/oee/sugestoes?modulo=recursos-humanos&pagina=/oee/cardapio')->assertOk()
            ->assertSee('Sugestões e melhorias')->assertSee('value="recursos-humanos" selected', false);

        $this->post('/oee/sugestoes', [
            'tipo' => 'melhoria', 'modulo' => 'recursos-humanos', 'titulo' => 'Mostrar o cardápio do dia em destaque',
            'descricao' => "Seria ótimo ver só o dia de hoje.\nNo celular fica pequeno.", 'pagina' => 'https://fora.com/oee/x',
            'imagem' => UploadedFile::fake()->image('print.png', 1200, 800),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $s = Sugestao::firstOrFail();
        $this->assertSame('nova', $s->situacao);
        $this->assertSame('/oee/x', $s->pagina); // só o caminho do portal
        Storage::disk('local')->assertExists($s->arquivo);

        $this->get(route('sugestoes.show', $s))->assertOk()->assertSee('Mostrar o cardápio do dia em destaque')->assertSee('Ainda sem resposta');
        $this->get(route('sugestoes.imagem', $s))->assertOk();
        $this->get('/oee/sugestoes')->assertOk()->assertSee('Mostrar o cardápio do dia em destaque');

        // Outra pessoa não vê nem responde.
        $beto = $this->usuario('beto', ['operador']);
        $this->actingAs($beto)->get(route('sugestoes.show', $s))->assertNotFound();
        $this->get(route('sugestoes.imagem', $s))->assertNotFound();
        $this->patch(route('sugestoes.responder', $s), ['situacao' => 'feita'])->assertForbidden();
        $this->assertSame('nova', $s->fresh()->situacao);

        // Validação: sem título e sem descrição.
        $this->actingAs($ana)->post('/oee/sugestoes', ['tipo' => 'sugestao'])->assertSessionHasErrors(['titulo', 'descricao']);
        $this->assertSame(1, Sugestao::count());
    }

    public function test_quem_gerencia_ve_todas_responde_e_o_sino_avisa_os_dois_lados(): void
    {
        $ana = $this->usuario('ana', ['operador']);
        $ti = $this->usuario('tiago', ['admin_tecnologia']);
        $outro = $this->usuario('olga', ['admin_producao']); // o "*" do administrador de área não cobre a restrita
        $this->actingAs($ana)->post('/oee/sugestoes', ['tipo' => 'problema', 'titulo' => 'Erro ao imprimir', 'descricao' => 'A OS sai cortada.'])
            ->assertSessionHasNoErrors();
        $s = Sugestao::firstOrFail();

        $this->assertContains('sugestao-'.$s->id, $this->sino($ti));
        $this->assertNotContains('sugestao-'.$s->id, $this->sino($outro));
        $this->assertNotContains('sugestao-'.$s->id, $this->sino($ana));

        $this->actingAs($ti)->get('/oee/sugestoes?ver=todas')->assertOk()->assertSee('Erro ao imprimir')->assertSee('Ana Silva');
        $this->actingAs($outro)->get(route('sugestoes.show', $s))->assertNotFound();

        $this->actingAs($ti)->patch(route('sugestoes.responder', $s), ['situacao' => 'planejada', 'resposta' => 'Vamos corrigir na próxima versão.'])
            ->assertRedirect(route('sugestoes.show', $s));
        $s->refresh();
        $this->assertSame('planejada', $s->situacao);
        $this->assertSame((int) $ti->id, (int) $s->respondido_por_id);
        $this->assertNotContains('sugestao-'.$s->id, $this->sino($ti)); // não é mais nova

        $aviso = 'sugestao-resp-'.$s->id.'-'.$s->respondido_em->timestamp;
        $this->assertContains($aviso, $this->sino($ana));
        $this->actingAs($ana->fresh())->get(route('sugestoes.show', $s))->assertOk()->assertSee('Vamos corrigir na próxima versão.');
        $this->assertNotContains($aviso, $this->sino($ana));

        // Gravar sem mudar nada não avisa de novo.
        $this->actingAs($ti)->patch(route('sugestoes.responder', $s), ['situacao' => 'planejada', 'resposta' => 'Vamos corrigir na próxima versão.']);
        $this->assertSame([], array_values(array_filter($this->sino($ana), fn ($id) => str_starts_with($id, 'sugestao-resp-'))));
    }
}

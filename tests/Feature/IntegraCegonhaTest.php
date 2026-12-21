<?php

namespace Tests\Feature;

use App\Models\Integra\Cegonha;
use App\Models\Integra\Postagem;
use App\Models\Integra\Tag;
use App\Models\Usuario;
use App\Services\Integra\MuralIntegra;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Integra › Cegonha (21/12/2026): tipo de postagem do mesmo editor, para quem já publica; cartão animado no mural e o
 * colaborador ligado recebendo no sino as curtidas e os comentários.
 */
class IntegraCegonhaTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $rh;

    private Usuario $pai;

    private Usuario $leitor;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-21 15:00:00', 'UTC'));
        Storage::fake('local');
        $this->rh = $this->usuario('rh', ['operador'], ['integra_publicar']);
        $this->pai = $this->usuario('joao vitor de souza', ['operador']);
        $this->pai->forceFill(['setor' => 'Vendas'])->save();
        $this->leitor = $this->usuario('leitor', ['operador']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function usuario(string $nome, array $perfis = [], array $permissoes = []): Usuario
    {
        $u = Usuario::create(['entra_oid' => 'oid-'.md5($nome), 'nome' => ucwords($nome), 'email' => str_replace(' ', '.', $nome).'@alumbra.com.br']);
        $u->definirPerfis($perfis);
        $u->definirPermissoesDiretas($permissoes);

        return $u->fresh();
    }

    /** Rascunho com a foto do bebê enviada pelo botão "Imagem" do editor. @return array{0: Postagem, 1: string} */
    private function rascunhoComFoto(): array
    {
        $this->actingAs($this->rh)->post(route('integra.criar'))->assertRedirect();
        $p = Postagem::query()->where('AUTOR', $this->rh->id)->latest('ID_POST')->firstOrFail();
        $url = $this->post(route('integra.imagens.enviar', $p->ID_POST), ['imagem' => UploadedFile::fake()->image('bebe.jpg', 1200, 900)],
            ['Accept' => 'application/json'])->assertOk()->json('url');

        return [$p, $url];
    }

    private function dados(string $foto, array $extra = []): array
    {
        return ['tipo' => 'cegonha', 'mensagem' => '<p><img src="'.$foto.'" alt=""></p><p>Chegou com muita saúde!</p>', 'publico' => 'todos',
            'cegonha_nome' => 'Joaquim', 'cegonha_nascimento' => '2026-12-07', 'cegonha_sexo' => 'menino',
            'cegonha_usuario' => $this->pai->id, 'cegonha_parentesco' => 'pai', 'modo' => 'agora'] + $extra;
    }

    public function test_publica_pelo_mesmo_editor_com_assunto_titulo_e_setor_automaticos(): void
    {
        [$p, $foto] = $this->rascunhoComFoto();

        $this->get(route('integra.editar', $p->ID_POST))->assertOk()->assertSee('Cegonha')->assertSee('Nome do bebê');
        $this->post(route('integra.publicar', $p->ID_POST), $this->dados($foto))->assertRedirect(route('integra.show', $p->ID_POST));

        $p->refresh();
        $this->assertSame(Postagem::PUBLICADA, (int) $p->STATUS);
        $this->assertSame('Cegonha', trim(Tag::query()->find($p->TAG)->NOME_TAG));
        $this->assertSame('Bem-vindo, Joaquim!', $p->portal->titulo);
        $c = Cegonha::sole();
        $this->assertSame([(int) $p->ID_POST, 'Joaquim', '2026-12-07', (int) $this->pai->id, 'Vendas'],
            [$c->id_post, $c->nome_bebe, $c->nascimento->format('Y-m-d'), $c->usuario_id, $c->setor]);

        // Mural: o cartão animado com a faixa, a foto, a data e o pai (primeiro e último nome) com o setor.
        $this->actingAs($this->leitor)->get(route('integra.index'))->assertOk()
            ->assertSee('cegonha-post', false)->assertSee('Olá, eu sou o Joaquim!')
            ->assertSee('07/12/2026')->assertSee('Joao Souza')->assertSee('Vendas')
            ->assertSee('Chegou com muita saúde!');
    }

    public function test_publicar_cegonha_exige_bebe_colaborador_e_foto(): void
    {
        [$p] = $this->rascunhoComFoto();
        $this->post(route('integra.publicar', $p->ID_POST), ['tipo' => 'cegonha', 'mensagem' => '<p>Sem foto</p>', 'publico' => 'todos', 'modo' => 'agora'])
            ->assertSessionHasErrors(['cegonha_nome', 'cegonha_nascimento', 'cegonha_usuario', 'cegonha_foto']);
        $this->assertSame(Postagem::RASCUNHO, (int) $p->fresh()->STATUS);

        // Nascimento no futuro e colaborador inativo são recusados.
        $this->postJson(route('integra.salvar', $p->ID_POST), ['tipo' => 'cegonha', 'cegonha_nascimento' => '2027-01-10'])->assertStatus(422);
        $inativo = $this->usuario('inativo');
        $inativo->forceFill(['ativo' => false])->save();
        $this->postJson(route('integra.salvar', $p->ID_POST), ['tipo' => 'cegonha', 'cegonha_usuario' => $inativo->id])->assertStatus(422);
    }

    public function test_voltar_para_postagem_comum_tira_a_cegonha(): void
    {
        [$p, $foto] = $this->rascunhoComFoto();
        $this->postJson(route('integra.salvar', $p->ID_POST), $this->dados($foto))->assertOk();
        $this->assertSame(1, Cegonha::count());
        $this->postJson(route('integra.salvar', $p->ID_POST), ['tipo' => 'comum', 'mensagem' => '<p>Outra coisa</p>', 'publico' => 'todos'])->assertOk();
        $this->assertSame(0, Cegonha::count());
    }

    public function test_quem_nao_publica_no_integra_nao_faz_cegonha(): void
    {
        [$p, $foto] = $this->rascunhoComFoto();
        $this->actingAs($this->leitor)->post(route('integra.publicar', $p->ID_POST), $this->dados($foto))->assertForbidden();
        $this->actingAs($this->leitor)->post(route('integra.criar'))->assertForbidden();
        $this->assertSame(0, Cegonha::count());
    }

    public function test_colaborador_recebe_curtidas_e_comentarios_como_o_autor(): void
    {
        [$p, $foto] = $this->rascunhoComFoto();
        $this->post(route('integra.publicar', $p->ID_POST), $this->dados($foto))->assertRedirect();

        $this->actingAs($this->leitor)->postJson(route('integra.curtir', $p->ID_POST))->assertOk();
        $this->postJson(route('integra.comentar', $p->ID_POST), ['texto' => 'Parabéns, João!'])->assertSuccessful();

        $mural = app(MuralIntegra::class);
        $this->assertContains((int) $p->ID_POST, $mural->homenageadoEm($this->pai));
        $this->assertCount(1, $mural->curtidasNovas($this->pai));
        $this->assertCount(1, $mural->comentariosNovos($this->pai));
        // Quem não é o colaborador nem o autor não é avisado.
        $this->assertSame([], $mural->curtidasNovas($this->usuario('outro')));
    }
}

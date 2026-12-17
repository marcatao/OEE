<?php

namespace Tests\Feature;

use App\Models\Biblioteca\Autor;
use App\Models\Biblioteca\Categoria;
use App\Models\Biblioteca\Emprestimo;
use App\Models\Biblioteca\Livro;
use App\Models\Biblioteca\Reserva;
use App\Models\Grupo;
use App\Models\Integra\Postagem;
use App\Models\Portaria\DeParaUsuarioPortaria;
use App\Models\Teams\AvisoGatilhoTeams;
use App\Models\Teams\ContaTeams;
use App\Models\Teams\GatilhoTeams;
use App\Models\Usuario;
use App\Services\Biblioteca\BuscaAcervo;
use App\Services\Biblioteca\CapaLivroWeb;
use App\Services\Biblioteca\GestaoBiblioteca;
use App\Services\Biblioteca\ImportadorBiblioteca;
use App\Services\Biblioteca\PostagensLivro;
use App\Services\Biblioteca\RegrasBiblioteca;
use App\Services\Notificacoes\NotificacoesUsuario;
use App\Services\Teams\GatilhosTeams;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Biblioteca (14/12/2026): acervo e busca para todos, gestão só com o perfil Gestão de RH, regras de prazo/prorrogação/
 * multa da Intranet antiga, reservas com aviso no sino, livro novo no Integra e a importação da Intranet.
 */
class BibliotecaTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $rh;

    private Usuario $ana;

    private Usuario $beto;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-14 13:00:00', 'UTC')); // segunda-feira, 10:00 em Brasília
        Storage::fake('local');
        $this->rh = $this->usuario('rh', ['rh_biblioteca']);
        $this->ana = $this->usuario('ana');   // sem perfil: só o que é de todos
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

    private function livro(string $titulo, ?string $autor = null, ?string $categoria = null, int $codigo = 0): Livro
    {
        $l = Livro::create([
            'codigo' => $codigo ?: (int) Livro::max('codigo') + 1, 'titulo' => $titulo,
            'autor_id' => $autor ? Autor::firstOrCreate(['nome' => $autor])->id : null,
            'categoria_id' => $categoria ? Categoria::firstOrCreate(['nome' => $categoria])->id : null,
        ]);
        app(BuscaAcervo::class)->esquecer();

        return $l;
    }

    public function test_todo_usuario_ativo_ve_o_acervo_e_so_a_gestao_de_rh_gerencia(): void
    {
        $this->livro('O Poder do Hábito', 'Charles Duhigg');
        $this->actingAs($this->ana)->get('/oee/biblioteca')->assertOk()->assertSee('O Poder do Hábito')->assertDontSee('Balcão');
        $this->assertNotSame(200, $this->actingAs($this->ana)->get('/oee/biblioteca/gestao')->status()); // sem perfil: o portal leva para o aviso

        // Nem o Administrador de Tecnologia (que pode quase tudo) gerencia sem o perfil Gestão de RH.
        $ti = $this->usuario('ti', ['admin_tecnologia']);
        $this->assertFalse($ti->pode('biblioteca_gerenciar'));
        $this->actingAs($ti)->get('/oee/biblioteca/gestao')->assertForbidden();

        $this->assertTrue($this->rh->pode('biblioteca_gerenciar'));
        $this->actingAs($this->rh)->get('/oee/biblioteca/gestao')->assertOk()->assertSee('Emprestar');
        $this->actingAs($this->rh)->get('/oee/biblioteca')->assertOk()->assertSee('Balcão');
    }

    public function test_busca_sem_acento_por_comeco_de_palavra_com_erro_de_digitacao_e_por_numero(): void
    {
        $habito = $this->livro('O Poder do Hábito', 'Charles Duhigg', 'Desenvolvimento pessoal', 120);
        $lideranca = $this->livro('Liderança e Gestão de Pessoas', 'Idalberto Chiavenato', 'Administração', 7);
        $this->livro('Dom Casmurro', 'Machado de Assis', 'Literatura brasileira');
        $busca = app(BuscaAcervo::class);
        $ids = fn (string $termo) => collect($busca->buscar(['busca' => $termo])['livros']->items())->pluck('id')->all();

        $this->assertSame([$habito->id], $ids('habito'));                 // sem acento
        $this->assertSame([$lideranca->id], $ids('lider'));               // começo da palavra
        $this->assertSame([$lideranca->id], $ids('lidranca'));            // erro de digitação
        $this->assertSame([$lideranca->id], $ids('chiavenato gestao'));   // autor + título
        $this->assertSame([$lideranca->id], $ids('administracao'));       // categoria
        $this->assertSame([$habito->id], $ids('0120'));                   // número do livro
        $this->assertSame([], $ids('xyzw'));

        // Nenhum tem as duas palavras: mostra os que têm alguma ("talvez").
        $r = $busca->buscar(['busca' => 'casmurro chiavenato']);
        $this->assertTrue($r['talvez']);
        $this->assertSame(2, $r['total']);
    }

    public function test_cadastro_de_livro_cria_cadastros_pelo_nome_e_publica_no_integra_com_a_capa(): void
    {
        $this->actingAs($this->rh)->post('/oee/biblioteca/gestao/livros', [
            'titulo' => 'Mindset', 'autor' => 'Carol Dweck', 'categoria' => 'Psicologia', 'editora' => 'Objetiva',
            'sinopse' => 'A nova psicologia do sucesso.', 'publicar_integra' => '1',
            'capa' => UploadedFile::fake()->image('capa.jpg', 400, 600),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $livro = Livro::with(['autor', 'categoria'])->firstOrFail();
        $this->assertSame('Carol Dweck', $livro->autor->nome);
        $this->assertSame('Psicologia', $livro->categoria->nome);
        $this->assertSame(1, $livro->codigo);
        $this->assertSame('upload', $livro->capa_origem);
        Storage::disk('local')->assertExists($livro->capa);

        $post = Postagem::findOrFail($livro->id_post);
        $this->assertSame(Postagem::PUBLICADA, (int) $post->STATUS);
        $this->assertStringContainsString('Mindset', $post->portal->titulo);
        $this->assertStringContainsString('<img', $post->MENSAGEM);

        // Mesmo autor digitado de outro jeito não duplica; número repetido é recusado.
        $this->actingAs($this->rh)->post('/oee/biblioteca/gestao/livros', ['titulo' => 'Outro', 'autor' => 'carol dweck', 'codigo' => 1])
            ->assertSessionHasErrors('codigo');
        $this->actingAs($this->rh)->post('/oee/biblioteca/gestao/livros', ['titulo' => 'Outro', 'autor' => 'carol dweck'])->assertSessionHasNoErrors();
        $this->assertSame(1, Autor::count());

        // Quem não é da gestão não cadastra.
        $this->actingAs($this->beto)->post('/oee/biblioteca/gestao/livros', ['titulo' => 'X'])->assertForbidden();
        $this->assertSame(2, Livro::count());
    }

    public function test_postagem_do_livro_novo_aparece_no_integra_com_o_cartao_da_estante(): void
    {
        $this->actingAs($this->rh)->post('/oee/biblioteca/gestao/livros', [
            'titulo' => 'A GLOBALIZAÇÃO DO CAPITAL', 'autor' => 'BARRY EICHENGREEN', 'categoria' => 'ECONOMIA', 'editora' => 'EDITORA 34',
            'publicar_integra' => '1', 'capa' => UploadedFile::fake()->image('capa.jpg', 400, 600),
        ])->assertSessionHasNoErrors();
        $livro = Livro::firstOrFail();
        $this->assertNotNull($livro->id_post);

        $this->actingAs($this->beto)->get('/oee/integra')->assertOk()
            ->assertSee('bib-post', false)->assertSee('Novidade na biblioteca')->assertSee('A Globalização do Capital')
            ->assertSee('Barry Eichengreen')->assertSee('Quero ler')->assertSee(route('biblioteca.capa', $livro), false);
    }

    public function test_titulo_em_maiusculas_vira_titulo_bonito(): void
    {
        $s = app(PostagensLivro::class);
        $this->assertSame('A Globalização do Capital: Uma História do Sistema', $s->bonito('A GLOBALIZAÇÃO DO CAPITAL: UMA HISTÓRIA DO SISTEMA'));
        $this->assertSame('Já Tem minúsculas', $s->bonito('Já Tem minúsculas'));
        $this->assertNull($s->bonito('  '));
    }

    public function test_prazo_de_15_dias_em_dia_util_como_na_intranet(): void
    {
        $regras = app(RegrasBiblioteca::class);
        $this->assertSame('2026-12-29', $regras->devolucaoPrevista(Carbon::parse('2026-12-14', 'America/Sao_Paulo'))->format('Y-m-d'));
        $this->assertSame('2026-12-28', $regras->devolucaoPrevista(Carbon::parse('2026-12-12', 'America/Sao_Paulo'))->format('Y-m-d')); // domingo → segunda
        $this->assertSame('2026-12-28', $regras->devolucaoPrevista(Carbon::parse('2026-12-10', 'America/Sao_Paulo'))->format('Y-m-d')); // Natal → segunda
        $this->assertSame(0.0, $regras->multa(0));
        $this->assertSame(1.0, $regras->multa(1));
        $this->assertSame(1.8, $regras->multa(5));
    }

    /** Decisão confirmada pelo usuário em 15/12/2026: 15 dias de empréstimo + UMA renovação de 15 dias. */
    public function test_regra_confirmada_15_dias_mais_uma_renovacao_de_15(): void
    {
        $this->assertSame(15, RegrasBiblioteca::PRAZO_DIAS);
        $this->assertSame(15, RegrasBiblioteca::PRORROGACAO_DIAS);
        $this->assertSame(1, RegrasBiblioteca::MAX_PRORROGACOES);

        $regras = app(RegrasBiblioteca::class);
        // Segunda 01/03/2027 + 15 = terça 16/03; renovada + 15 = quarta 31/03 (dias úteis, sem ajuste).
        $prevista = $regras->devolucaoPrevista(Carbon::parse('2027-03-01 12:00:00', 'UTC'));
        $this->assertSame('2027-03-16', $prevista->format('Y-m-d'));
        $this->assertSame('2027-03-31', $regras->devolucaoProrrogada($prevista)->format('Y-m-d'));
        $this->assertStringContainsString('Empréstimo de 15 dias', $regras->textoRegras());
        $this->assertStringContainsString('1 prorrogação de 15 dias', $regras->textoRegras());
    }

    public function test_emprestar_prorrogar_e_devolver_com_multa_e_abono(): void
    {
        $livro = $this->livro('Mindset', 'Carol Dweck');
        $this->actingAs($this->rh)->post('/oee/biblioteca/gestao/emprestimos', ['livro_id' => $livro->id, 'usuario_id' => $this->ana->id])
            ->assertSessionHasNoErrors();
        $e = Emprestimo::firstOrFail();
        $this->assertSame('2026-12-29', $e->devolucao_prevista->format('Y-m-d'));
        $this->assertSame('emprestado', $livro->fresh('emprestimoAberto')->situacao());

        // Não empresta o que já está emprestado.
        $this->actingAs($this->rh)->post('/oee/biblioteca/gestao/emprestimos', ['livro_id' => $livro->id, 'usuario_id' => $this->beto->id])
            ->assertSessionHasErrors('livro');

        // Prorroga uma vez (+15 dias a partir da devolução prevista).
        $this->actingAs($this->rh)->post("/oee/biblioteca/gestao/emprestimos/{$e->id}/prorrogar")->assertSessionHasNoErrors();
        $this->assertSame('2027-01-13', $e->fresh()->devolucao_prevista->format('Y-m-d'));
        $this->actingAs($this->rh)->post("/oee/biblioteca/gestao/emprestimos/{$e->id}/prorrogar")->assertSessionHasErrors('prorrogar');

        // Devolve com 5 dias de atraso e 2 abonados: 3 dias cobrados = R$ 1,40.
        Carbon::setTestNow(Carbon::parse('2027-01-18 13:00:00', 'UTC'));
        $this->actingAs($this->rh)->post("/oee/biblioteca/gestao/emprestimos/{$e->id}/devolver", ['dias_abonados' => 2])->assertSessionHasNoErrors();
        $e->refresh();
        $this->assertNotNull($e->devolvido_em);
        $this->assertSame(5, $e->dias_atraso);
        $this->assertSame(2, $e->dias_abonados);
        $this->assertSame('1.40', (string) $e->multa);
        $this->assertSame('disponivel', $livro->fresh('emprestimoAberto')->situacao());
    }

    public function test_so_pede_livro_disponivel_e_o_pedido_avisa_no_sino(): void
    {
        $livro = $this->livro('Mindset');
        $gestao = app(GestaoBiblioteca::class);
        $e = $gestao->emprestar($this->rh, $livro, $this->beto);

        // Emprestado não se pede (pedido do usuário em 15/12/2026).
        $this->actingAs($this->ana)->get("/oee/biblioteca/livros/{$livro->id}")->assertOk()->assertDontSee('pedir este livro')
            ->assertSee('dá para pedir quando ele voltar');
        $this->actingAs($this->ana)->post("/oee/biblioteca/livros/{$livro->id}/reservar")->assertSessionHasErrors('reserva');
        $this->assertSame(0, Reserva::count());

        $gestao->devolver($this->rh, $e);
        $this->actingAs($this->ana)->get("/oee/biblioteca/livros/{$livro->id}")->assertSee('pedir este livro');
        $this->actingAs($this->ana)->post("/oee/biblioteca/livros/{$livro->id}/reservar")->assertSessionHasNoErrors();
        $r = Reserva::aguardando()->firstOrFail();

        // A gestão vê o pedido no sino; a leitora, que o livro está disponível para ela.
        $ids = fn (Usuario $u) => collect(app(NotificacoesUsuario::class)->para($u))->pluck('id')->all();
        $this->assertContains('bib-reserva-gestao-'.$r->id, $ids($this->rh));
        $this->assertContains('bib-reserva-'.$r->id, $ids($this->ana));

        // Emprestar para quem pediu atende o pedido.
        $gestao->emprestar($this->rh, $livro, $this->ana);
        $this->assertSame(Reserva::ATENDIDA, $r->fresh()->situacao);
    }

    private function ligarGatilho(string $chave): GatilhoTeams
    {
        ContaTeams::create(['conta_oid' => 'oid-remetente', 'conta_email' => 'oee@empresa.com', 'conta_nome' => 'OEE Alumbra',
            'refresh_token' => 'rt', 'access_token' => 'at', 'token_expira_em' => now()->addDays(30), 'conectado_em' => now()]);
        Http::preventStrayRequests();
        Http::fake([
            'graph.microsoft.com/v1.0/chats' => Http::response(['id' => '19:chat'], 201),
            'graph.microsoft.com/v1.0/chats/*/messages' => Http::response(['id' => '1'], 201),
        ]);
        $this->rh->forceFill(['ultimo_login_em' => now()])->save();
        $g = app(GatilhosTeams::class)->todos()->firstWhere('chave', $chave);
        app(GatilhosTeams::class)->salvar($g, true, [$this->rh->id], [], $this->rh);

        return $g->fresh();
    }

    /** Pedido de livro (15/12/2026): aviso pelo gatilho do Teams (não mais por e-mail), um por pedido feito depois de ligar. */
    public function test_pedido_de_livro_vira_aviso_no_gatilho_do_teams(): void
    {
        $livro = $this->livro('Mindset', 'Carol Dweck', 'Psicologia', 42);
        $antigo = $this->livro('Sapiens');
        app(GestaoBiblioteca::class)->reservar($this->beto, $antigo); // antes de ligar: não avisa
        $g = $this->ligarGatilho('biblioteca_pedido');

        $this->actingAs($this->ana)->post("/oee/biblioteca/livros/{$livro->id}/reservar")->assertSessionHasNoErrors();
        $this->artisan('teams:gatilhos')->assertSuccessful();
        $this->artisan('teams:gatilhos')->assertSuccessful(); // nunca duas vezes

        $avisos = AvisoGatilhoTeams::where('gatilho_id', $g->id)->get();
        $this->assertCount(1, $avisos);
        $this->assertSame('enviado', $avisos[0]->situacao);
        foreach (['**Pedido de livro na biblioteca**', 'Mindset (nº 0042)', '**Autor:** Carol Dweck', '**Pedido por:** Ana', '**Mais informações:**'] as $t) {
            $this->assertStringContainsString($t, $avisos[0]->texto);
        }
    }

    /** Livros atrasados (semanal): segunda a partir das 08:00, uma vez por semana; botão "Enviar agora" só da Gestão de RH. */
    public function test_resumo_semanal_dos_atrasados_pelo_teams_e_botao_da_gestao(): void
    {
        $gestao = app(GestaoBiblioteca::class);
        $gestao->emprestar($this->rh, $this->livro('Mindset'), $this->ana);
        $gestao->emprestar($this->rh, $this->livro('Sapiens'), $this->beto); // no prazo
        Emprestimo::where('usuario_id', $this->ana->id)->update(['devolucao_prevista' => '2026-12-10']);

        // Botão com o gatilho desligado: explica e não envia.
        $this->actingAs($this->rh)->post('/oee/biblioteca/gestao/atrasos/enviar')->assertSessionHas('erro');
        $g = $this->ligarGatilho('biblioteca_atrasos_semanal');

        // Segunda, 14/12/2026, 07:59 local = ainda não; 08:00 = sai; de novo na mesma semana = não.
        Carbon::setTestNow(Carbon::parse('2026-12-14 10:59:00', 'UTC'));
        $this->artisan('teams:gatilhos');
        $this->assertSame(0, AvisoGatilhoTeams::where('gatilho_id', $g->id)->count());
        Carbon::setTestNow(Carbon::parse('2026-12-14 11:00:00', 'UTC'));
        $this->artisan('teams:gatilhos');
        Carbon::setTestNow(Carbon::parse('2026-12-14 15:00:00', 'UTC'));
        $this->artisan('teams:gatilhos');
        $avisos = AvisoGatilhoTeams::where('gatilho_id', $g->id)->get();
        $this->assertCount(1, $avisos);
        $this->assertSame('atrasos-2026-W51', $avisos[0]->chave);
        $this->assertStringContainsString('**Livros com devolução atrasada (1)**', $avisos[0]->texto);
        $this->assertStringContainsString('Mindset', $avisos[0]->texto);
        $this->assertStringNotContainsString('Sapiens', $avisos[0]->texto);

        // "Enviar agora": a Gestão de RH manda já; os outros não podem.
        $resp = $this->actingAs($this->rh)->post('/oee/biblioteca/gestao/atrasos/enviar');
        $resp->assertSessionHas('ok');
        $this->assertSame(2, AvisoGatilhoTeams::where('gatilho_id', $g->id)->where('situacao', 'enviado')->count());
        $this->actingAs($this->beto)->post('/oee/biblioteca/gestao/atrasos/enviar')->assertForbidden();
    }

    public function test_livro_fora_do_acervo_some_da_busca_e_nao_e_emprestado(): void
    {
        $livro = $this->livro('Livro rasgado');
        $this->actingAs($this->rh)->post("/oee/biblioteca/gestao/livros/{$livro->id}/situacao", ['ativo' => 0, 'motivo' => 'Danificado'])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, app(BuscaAcervo::class)->buscar(['busca' => 'rasgado'])['total']);
        $this->actingAs($this->ana)->get("/oee/biblioteca/livros/{$livro->id}")->assertNotFound();
        $this->actingAs($this->rh)->post('/oee/biblioteca/gestao/emprestimos', ['livro_id' => $livro->id, 'usuario_id' => $this->ana->id])
            ->assertSessionHasErrors('livro');
    }

    /**
     * Pedido do usuário em 15/12/2026: SÓ quem tem o perfil Gestão de RH (próprio ou pelo grupo) edita a biblioteca,
     * empresta e devolve. Todos os outros perfis — inclusive os administradores de área e o Administrador de
     * Tecnologia — e a permissão liberada direto ou por grupo SEM o perfil ficam de fora de TODAS as ações da gestão.
     */
    public function test_so_a_gestao_de_rh_edita_empresta_e_devolve(): void
    {
        $livro = $this->livro('Mindset', 'Carol Dweck');
        $aberto = app(GestaoBiblioteca::class)->emprestar($this->rh, $this->livro('Sapiens'), $this->ana);
        $autor = Autor::firstOrFail();
        $acoes = fn () => [
            ['get', '/oee/biblioteca/gestao', []],
            ['get', '/oee/biblioteca/gestao/emprestimos', []],
            ['get', '/oee/biblioteca/gestao/livros/novo', []],
            ['post', '/oee/biblioteca/gestao/livros', ['titulo' => 'Invasor']],
            ['get', "/oee/biblioteca/gestao/livros/{$livro->id}/editar", []],
            ['put', "/oee/biblioteca/gestao/livros/{$livro->id}", ['titulo' => 'Trocado']],
            ['post', "/oee/biblioteca/gestao/livros/{$livro->id}/situacao", ['ativo' => 0, 'motivo' => 'x']],
            ['post', '/oee/biblioteca/gestao/emprestimos', ['livro_id' => $livro->id, 'usuario_id' => $this->beto->id]],
            ['post', "/oee/biblioteca/gestao/emprestimos/{$aberto->id}/prorrogar", []],
            ['post', "/oee/biblioteca/gestao/emprestimos/{$aberto->id}/devolver", []],
            ['get', '/oee/biblioteca/gestao/cadastros/autores', []],
            ['post', '/oee/biblioteca/gestao/cadastros/autores', ['id' => $autor->id, 'nome' => 'Trocado']],
            ['post', '/oee/biblioteca/gestao/atrasos/enviar', []],
        ];

        $semPerfil = $this->usuario('direto', ['admin_producao'], ['biblioteca_gerenciar']); // liberada direto, sem o perfil
        $outros = array_merge(array_map(fn ($p) => $this->usuario('p-'.$p, [$p]),
            array_values(array_diff(array_keys(Usuario::perfisDisponiveis()), ['rh_biblioteca']))), [$semPerfil]);
        foreach ($outros as $u) {
            $this->assertFalse($u->pode('biblioteca_gerenciar'), $u->nome);
            foreach ($acoes() as [$metodo, $url, $dados]) {
                $status = $this->actingAs($u)->{$metodo}($url, $dados)->status();
                $this->assertContains($status, [302, 403], "{$u->nome} {$metodo} {$url} = {$status}");
                if ($status === 302) {
                    $this->assertFalse($u->temAcesso() && $u->perfisAcesso() !== [], "{$u->nome} {$metodo} {$url} redirecionou");
                }
            }
        }
        // Nada mudou.
        $this->assertSame('Mindset', $livro->fresh()->titulo);
        $this->assertTrue($livro->fresh()->ativo);
        $this->assertNull($aberto->fresh()->devolvido_em);
        $this->assertSame(0, (int) $aberto->fresh()->prorrogacoes);
        $this->assertSame('Carol Dweck', $autor->fresh()->nome);
        $this->assertSame(2, Livro::count());
        $this->assertSame(1, Emprestimo::count());

        // O perfil Gestão de RH dado por um GRUPO também vale.
        $doGrupo = $this->usuario('pelo-grupo');
        $grupo = Grupo::create(['nome' => 'Gestão de RH', 'ativo' => true, 'perfis' => ['rh_biblioteca']]);
        DB::table('grupo_usuario')->insert(['grupo_id' => $grupo->id, 'usuario_id' => $doGrupo->id]);
        $doGrupo = $doGrupo->fresh();
        $this->assertTrue($doGrupo->pode('biblioteca_gerenciar'));
        $this->actingAs($doGrupo)->post("/oee/biblioteca/gestao/emprestimos/{$aberto->id}/devolver")->assertSessionHasNoErrors()->assertRedirect();
        $this->assertNotNull($aberto->fresh()->devolvido_em);
    }

    public function test_busca_na_web_so_baixa_capa_de_endereco_permitido(): void
    {
        config(['biblioteca.busca_web' => true]);
        Http::fake([
            'www.googleapis.com/*' => Http::response(['items' => [['volumeInfo' => [
                'title' => 'Mindset', 'authors' => ['Carol S. Dweck'], 'publisher' => 'Objetiva', 'publishedDate' => '2017-01-01',
                'pageCount' => 312, 'industryIdentifiers' => [['type' => 'ISBN_13', 'identifier' => '9788547000240']],
                'imageLinks' => ['thumbnail' => 'http://books.google.com/books/content?id=x&printsec=frontcover&img=1&zoom=1&edge=curl'],
            ]]]]),
            'openlibrary.org/*' => Http::response(['docs' => []]),
        ]);
        $web = app(CapaLivroWeb::class);
        $c = $web->melhor('Mindset', 'Carol Dweck');
        $this->assertNotNull($c);
        $this->assertSame('9788547000240', $c['isbn']);
        $this->assertStringStartsWith('https://books.google.com/', $c['capa_url']);
        $this->assertStringNotContainsString('edge=curl', $c['capa_url']);

        $this->assertFalse($web->hostPermitido('http://192.168.0.1/capa.jpg'));
        $this->assertFalse($web->hostPermitido('file:///etc/passwd'));
        $this->assertTrue($web->hostPermitido('https://ia800.us.archive.org/capa.jpg'));
        $this->actingAs($this->rh)->post('/oee/biblioteca/gestao/livros', ['titulo' => 'Mindset', 'capa_url' => 'http://intranet.local/x.jpg'])
            ->assertSessionHasNoErrors(); // endereço recusado: o livro entra sem capa
        $this->assertNull(Livro::firstOrFail()->capa);
    }

    public function test_importa_a_biblioteca_da_intranet_sem_duplicar(): void
    {
        config(['database.connections.intranet' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('intranet');
        $s = Schema::connection('intranet');
        foreach (['AUTOR', 'EDITORA', 'CATEGORIA', 'CAMINHO', 'DOADOR'] as $t) {
            $s->create('INF_BIBLI_'.$t, function (Blueprint $b) use ($t) {
                $b->integer('CD_'.$t)->primary();
                $b->string('DN_NOME')->nullable();
            });
        }
        $s->create('INF_BIBLI_LIVRO', function (Blueprint $b) {
            $b->integer('CD_LIVRO')->primary();
            foreach (['DN_TITULO', 'DN_STATUS', 'DN_BRIEFING', 'DT_IMPL'] as $c) {
                $b->string($c)->nullable();
            }
            foreach (['CD_EDITORA', 'CD_CATEGORIA', 'CD_CAMINHO', 'CD_DOADOR', 'CD_FUNC', 'CD_AUTOR'] as $c) {
                $b->integer($c)->nullable();
            }
        });
        $s->create('INF_BIBLI_MOVIMENTO', function (Blueprint $b) {
            $b->integer('CD_MOVIMENTO')->primary();
            $b->integer('CD_LIVRO');
            $b->integer('CD_FUNC');
            foreach (['DT_SAIDA', 'DT_DEVOLUCAO_PREVISTA', 'DT_DEVOLUCAO', 'DT_IMPL', 'BIBLIOTECARIA', 'DN_OBSERVACAO', 'CD_STS', 'VL_MULTA'] as $c) {
                $b->string($c)->nullable();
            }
            $b->integer('NR_ATRASO')->nullable();
        });
        $db = DB::connection('intranet');
        $db->table('INF_BIBLI_AUTOR')->insert([['CD_AUTOR' => 5, 'DN_NOME' => 'Augusto Cury']]);
        $db->table('INF_BIBLI_CATEGORIA')->insert([['CD_CATEGORIA' => 2, 'DN_NOME' => 'Autoajuda']]);
        $db->table('INF_BIBLI_LIVRO')->insert([
            ['CD_LIVRO' => 10, 'DN_TITULO' => 'Ansiedade', 'DN_STATUS' => 'DISPONIVEL', 'CD_AUTOR' => 5, 'CD_CATEGORIA' => 2, 'CD_FUNC' => 900, 'DT_IMPL' => '2019-03-01 10:00:00',
                'DN_BRIEFING' => 'Como enfrentar o mal do século', 'CD_EDITORA' => null, 'CD_CAMINHO' => null, 'CD_DOADOR' => null],
            ['CD_LIVRO' => 11, 'DN_TITULO' => 'Livro perdido', 'DN_STATUS' => 'EXTRAVIADO', 'CD_AUTOR' => null, 'CD_CATEGORIA' => null, 'CD_FUNC' => null, 'DT_IMPL' => null,
                'DN_BRIEFING' => null, 'CD_EDITORA' => null, 'CD_CAMINHO' => null, 'CD_DOADOR' => null],
        ]);
        $db->table('INF_BIBLI_MOVIMENTO')->insert([
            ['CD_MOVIMENTO' => 1, 'CD_LIVRO' => 10, 'CD_FUNC' => 900, 'DT_SAIDA' => '2020-01-02 09:00:00', 'DT_DEVOLUCAO_PREVISTA' => '2020-01-17 09:00:00',
                'DT_DEVOLUCAO' => '2020-01-20 10:00:00', 'NR_ATRASO' => 1, 'VL_MULTA' => '1,20', 'DT_IMPL' => null, 'BIBLIOTECARIA' => 'Amabelli', 'DN_OBSERVACAO' => '', 'CD_STS' => 'I'],
            ['CD_MOVIMENTO' => 2, 'CD_LIVRO' => 10, 'CD_FUNC' => 901, 'DT_SAIDA' => '2026-12-10 09:00:00', 'DT_DEVOLUCAO_PREVISTA' => '2026-12-28 09:00:00',
                'DT_DEVOLUCAO' => null, 'NR_ATRASO' => 0, 'VL_MULTA' => '0', 'DT_IMPL' => null, 'BIBLIOTECARIA' => 'Amabelli', 'DN_OBSERVACAO' => null, 'CD_STS' => 'A'],
        ]);
        DeParaUsuarioPortaria::create(['cd_func' => 900, 'usuario_id' => $this->ana->id, 'origem' => 'manual']);

        // Pasta antiga com a capa 10.jpg.
        $pasta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'capas-'.uniqid();
        mkdir($pasta);
        $img = imagecreatetruecolor(120, 180);
        imagejpeg($img, $pasta.DIRECTORY_SEPARATOR.'10.jpg');
        config(['biblioteca.pasta_capas_origem' => $pasta]);

        $importador = app(ImportadorBiblioteca::class);
        $this->assertTrue($importador->testarOrigem()[0]);
        $importador->iniciar(false);
        do {
            $estado = $importador->continuar(20);
        } while ($estado['etapa'] !== 'fim');

        $ansiedade = Livro::with(['autor', 'categoria', 'emprestimoAberto'])->where('codigo', 10)->firstOrFail();
        $this->assertSame('Augusto Cury', $ansiedade->autor->nome);
        $this->assertSame('Autoajuda', $ansiedade->categoria->nome);
        $this->assertSame((int) $this->ana->id, (int) $ansiedade->criado_por_id);
        $this->assertSame('intranet', $ansiedade->capa_origem);
        $this->assertFalse(Livro::where('codigo', 11)->first()->ativo); // EXTRAVIADO = fora do acervo
        $this->assertSame('emprestado', $ansiedade->situacao());
        $this->assertSame('Intranet nº 901', $ansiedade->emprestimoAberto->nomeLeitor()); // sem De-Para

        $devolvido = Emprestimo::where('intranet_id', 1)->firstOrFail();
        $this->assertSame((int) $this->ana->id, (int) $devolvido->usuario_id);
        $this->assertSame('1.20', (string) $devolvido->multa);
        $this->assertSame(1, $devolvido->dias_abonados);
        $this->assertSame(3, $devolvido->dias_atraso);
        $this->assertSame('2020-01-02 12:00:00', $devolvido->saida_em->format('Y-m-d H:i:s')); // UTC

        // De novo: nada duplica.
        $importador->limpar();
        $importador->iniciar(false);
        do {
            $estado = $importador->continuar(20);
        } while ($estado['etapa'] !== 'fim');
        $this->assertSame(2, Livro::count());
        $this->assertSame(2, Emprestimo::count());
        $this->assertSame(1, Autor::count());

        @unlink($pasta.DIRECTORY_SEPARATOR.'10.jpg');
        @rmdir($pasta);
    }
}

<?php

namespace Tests\Feature;

use App\Models\CentroCusto;
use App\Models\Grupo;
use App\Models\Linha;
use App\Models\Manutencao\AnexoInteracaoOs;
use App\Models\Manutencao\AnexoSolicitacao;
use App\Models\Manutencao\AreaExecutante;
use App\Models\Manutencao\AtivoManutencao;
use App\Models\Manutencao\HistoricoOs;
use App\Models\Manutencao\InteracaoOs;
use App\Models\Manutencao\Mantenedor;
use App\Models\Manutencao\SolicitacaoServico;
use App\Models\Manutencao\SugestaoDescricao;
use App\Models\Maquina;
use App\Models\Planta;
use App\Models\Usuario;
use App\Services\Aplicativo\LoginAplicativo;
use App\Services\Manutencao\AnexosSolicitacao;
use App\Services\Manutencao\SolicitantesUnidade;
use App\Support\AcessoOs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CalendarioDeTeste;
use Tests\TestCase;

/**
 * Abertura da SS pelo aplicativo (pedido do usuário em 03/12/2026): o mesmo formulário do portal, solicitante
 * escolhido entre os Solicitantes da unidade e fotos/vídeos que vão para as interações da OS na aprovação.
 */
class AberturaSsAplicativoTest extends TestCase
{
    use CalendarioDeTeste;
    use RefreshDatabase;

    private const VERIFICADOR = 'segredo-do-app-com-pelo-menos-quarenta-e-tres-caracteres-123';

    private Maquina $injetora;

    private AreaExecutante $mecanica;

    private AreaExecutante $ti;

    private Usuario $joao;

    private Usuario $ana;

    protected function setUp(): void
    {
        parent::setUp();
        // Estes testes rodam em qualquer hora do dia: o horário de acesso do app (HorarioAcessoAppTest) fica desligado.
        config(['oee.app.tolerancia_horario_min' => 0]);
        Storage::fake('local');
        AcessoOs::limparCache();
        CentroCusto::create(['ctt_custo' => '1001', 'ctt_desc01' => 'INJECAO']);
        CentroCusto::create(['ctt_custo' => '3003', 'ctt_desc01' => 'ADMINISTRATIVO']);
        $planta = Planta::create(['codigo' => 'P', 'nome' => 'Planta']);
        $linha = Linha::create(['planta_id' => $planta->id, 'codigo' => 'L', 'nome' => 'Linha']);
        $this->injetora = Maquina::create(['linha_id' => $linha->id, 'codigo' => 'INJ-01', 'nome' => 'Injetora 01', 'ativo' => true, 'centro_custo' => '1001']);
        $this->mecanica = AreaExecutante::create(['codigo' => 'MEC', 'nome' => 'Mecânica', 'unidade' => 'manutencao']);
        $this->ti = AreaExecutante::create(['codigo' => 'TI', 'nome' => 'Suporte de TI', 'unidade' => 'tecnologia']);
        // João: mantenedor que também solicita na Manutenção (usa o app). Ana: solicitante da Manutenção (outra pessoa).
        $this->joao = $this->usuario(['mantenedor_producao', 'solicitante_manutencao'], 'joao@alumbra.com.br', '1001');
        Mantenedor::create(['nome' => 'João', 'usuario_id' => $this->joao->id] + $this->jornadaGravada());
        $this->ana = $this->usuario(['solicitante_manutencao'], 'ana@alumbra.com.br', '3003');
    }

    private function usuario(array $perfis, string $email, ?string $cc = null): Usuario
    {
        $u = Usuario::create(['entra_oid' => "oid-{$email}", 'nome' => ucfirst(strtok($email, '@')), 'email' => $email, 'local_escritorio' => $cc]);
        $u->definirPerfis($perfis);

        return $u->fresh();
    }

    private function api(Usuario $u, string $metodo, string $url, array $dados = [])
    {
        app('auth')->forgetGuards();
        $login = app(LoginAplicativo::class);
        $token = $login->trocarCodigo($login->criarCodigo(tap($u, fn ($u) => $u->forceFill(['permite_app' => true])->save()), LoginAplicativo::desafioDe(self::VERIFICADOR)), self::VERIFICADOR, null, null)['token'];
        $cabecalhos = ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'];

        // Com arquivo: multipart (como o app envia); sem arquivo: JSON.
        return array_filter($dados, fn ($v) => $v instanceof UploadedFile || is_array($v) && $v && reset($v) instanceof UploadedFile)
            ? $this->call($metodo, '/oee/api/app/os/'.$url, $dados, [], [], $this->transformHeadersToServerVars($cabecalhos))
            : $this->json($metodo, '/oee/api/app/os/'.$url, $dados, $cabecalhos);
    }

    private function ss(array $dados = []): array
    {
        return $dados + ['unidade' => 'manutencao', 'titulo' => 'Vazamento de óleo', 'tipo' => 'corretiva', 'area_executante_id' => $this->mecanica->id,
            'maquina_id' => $this->injetora->id, 'prioridade' => 'alta', 'maquina_parada' => '1', 'risco_integridade' => '1',
            'descricao' => 'Vazamento no cilindro'];
    }

    public function test_formulario_traz_o_mesmo_que_o_portal(): void
    {
        AtivoManutencao::create(['codigo' => 'AC-01', 'descricao' => 'Ar-condicionado', 'tipo' => 'Ar-condicionado', 'local' => 'Prédio 2', 'centro_custo' => '3003']);
        SugestaoDescricao::create(['texto' => 'Vazamento', 'ativo' => true, 'unidade' => 'manutencao']);

        $r = $this->api($this->joao, 'GET', 'formulario')->assertOk()
            ->assertJsonPath('pode_solicitar', true)
            ->assertJsonPath('unidades', [['valor' => 'manutencao', 'rotulo' => config('oee.unidades')['manutencao']]])
            ->assertJsonPath('areas.0.nome', 'Mecânica')
            ->assertJsonPath('maquinas.0.codigo', 'INJ-01')->assertJsonPath('maquinas.0.unidade', 'manutencao')->assertJsonPath('maquinas.0.centro_custo', '1001')
            ->assertJsonPath('ativos.0.codigo', 'AC-01')->assertJsonPath('ativos.0.local', 'Prédio 2')
            ->assertJsonPath('recursos.ativo', ['manutencao'])->assertJsonPath('recursos.item_ti', ['tecnologia'])
            ->assertJsonPath('sugestoes', ['Vazamento'])
            ->assertJsonPath('solicitante.id', $this->joao->id)->assertJsonPath('solicitante.foto', false)->assertJsonPath('solicitante.centro_custo', '1001')
            ->assertJsonPath('centro_custo_usuario', '1001')
            ->assertJsonPath('anexos.max_arquivos', AnexosSolicitacao::MAX_ARQUIVOS)
            ->assertJsonStructure(['tipos', 'prioridades', 'centros_custo', 'ferramentas', 'itens_ti', 'anexos' => ['max_bytes_total']]);
        $this->assertContains(['codigo' => '3003', 'descricao' => 'ADMINISTRATIVO'], $r->json('centros_custo'));
    }

    public function test_busca_de_solicitantes_so_da_unidade(): void
    {
        $this->usuario(['solicitante_tecnologia'], 'tiago@alumbra.com.br');                 // só da Tecnologia
        $inativa = $this->usuario(['solicitante_manutencao'], 'bia@alumbra.com.br');
        $inativa->forceFill(['ativo' => false])->save();
        // Perfil vindo de um GRUPO ativo também conta.
        $carla = $this->usuario([], 'carla@alumbra.com.br');
        $grupo = Grupo::create(['nome' => 'Produção', 'ativo' => true, 'perfis' => ['solicitante_manutencao']]);
        DB::table('grupo_usuario')->insert(['grupo_id' => $grupo->id, 'usuario_id' => $carla->id]);

        $nomes = fn ($r) => collect($r->json('solicitantes'))->pluck('nome')->all();
        $todos = $this->api($this->joao, 'GET', 'solicitantes?unidade=manutencao')->assertOk();
        $this->assertSame(['Ana', 'Carla', 'Joao'], $nomes($todos));
        $this->assertSame(['Ana'], $nomes($this->api($this->joao, 'GET', 'solicitantes?unidade=manutencao&q=an')));
        $this->assertSame(['Carla'], $nomes($this->api($this->joao, 'GET', 'solicitantes?unidade=manutencao&q=carla@')));
        // Só nas unidades em que quem está logado é Solicitante.
        $this->api($this->joao, 'GET', 'solicitantes?unidade=tecnologia')->assertStatus(422);
        // Igual à regra exata usada na gravação.
        $this->assertTrue(SolicitantesUnidade::podeSer($carla->fresh(), 'manutencao'));
        $this->assertFalse(SolicitantesUnidade::podeSer($inativa->fresh(), 'manutencao'));

        // Sem foto: 404 (o app mostra as iniciais); com foto: a imagem.
        $this->api($this->joao, 'GET', "usuarios/{$this->ana->id}/foto")->assertNotFound();
        Storage::disk('local')->put('fotos/ana.jpg', UploadedFile::fake()->image('ana.jpg', 40, 40)->getContent());
        $this->ana->forceFill(['foto' => 'fotos/ana.jpg'])->save();
        $this->api($this->joao, 'GET', "usuarios/{$this->ana->id}/foto")->assertOk();
        $this->assertTrue(collect($this->api($this->joao, 'GET', 'solicitantes?unidade=manutencao&q=ana')->json('solicitantes'))->first()['foto']);
    }

    public function test_abrir_em_nome_de_outro_solicitante_com_fotos_e_video(): void
    {
        $foto = UploadedFile::fake()->image('vazamento.jpg', 3200, 2400);
        $video = UploadedFile::fake()->create('vazamento.mp4', 300, 'video/mp4');
        $r = $this->api($this->joao, 'POST', 'solicitacoes', $this->ss(['solicitante_id' => $this->ana->id, 'anexos' => [$foto, $video]]))
            ->assertOk()->assertJsonPath('ok', true);
        $this->assertStringContainsString('2 anexo(s)', $r->json('mensagem'));
        $ss = SolicitacaoServico::latest('id')->firstOrFail();
        $this->assertSame([(int) $this->ana->id, true, true, '1001'], [(int) $ss->solicitante_id, (bool) $ss->maquina_parada, (bool) $ss->risco_integridade, $ss->centro_custo]);

        // A foto foi reduzida e recompactada (JPEG, lado maior 1600); o vídeo foi guardado como veio.
        [$a1, $a2] = $ss->anexos()->get()->all();
        $this->assertSame('image/jpeg', $a1->mime);
        [$largura] = getimagesizefromstring(Storage::disk('local')->get($a1->caminho));
        $this->assertSame(AnexosSolicitacao::LADO_MAX, $largura);
        $this->assertSame(['video/mp4', 300 * 1024], [$a2->mime, (int) $a2->tamanho]);
        Storage::disk('local')->assertExists([$a1->caminho, $a2->caminho]);
        // Histórico: quem abriu, em nome de quem, anexos e que veio do aplicativo.
        $this->assertTrue(HistoricoOs::where('solicitacao_id', $ss->id)->where('acao', 'aberta')
            ->where('observacao', 'Aberta por Joao em nome de Ana. Anexos: 1 foto e 1 vídeo. (aplicativo)')->where('usuario_id', $this->joao->id)->exists());

        // O portal mostra os anexos na SS e entrega o arquivo só para quem vê a SS.
        $this->actingAs($this->ana)->get("/oee/ordens-de-servico/solicitacoes/{$ss->id}")->assertOk()->assertSee('Fotos e vídeos')
            ->assertSee(route('os.solicitacoes.anexo', $a1->id), false);
        $this->get(route('os.solicitacoes.anexo', $a1->id))->assertOk();
        $outra = $this->usuario(['solicitante_tecnologia'], 'outra@alumbra.com.br');
        $this->actingAs($outra)->get(route('os.solicitacoes.anexo', $a1->id))->assertNotFound();

        // "Avaliar SS" no app: a revisão traz as fotos e vídeos da SS (pedido de 10/12/2026: o app dizia "sem fotos").
        $adm = $this->usuario(['admin_producao', 'mantenedor_producao'], 'adm@alumbra.com.br');
        $rev = $this->api($adm, 'GET', "solicitacoes/{$ss->id}/revisao")->assertOk();
        $this->assertSame(['image/jpeg', 'video/mp4'], collect($rev->json('anexos'))->pluck('mime')->all());

        // Aprovada: os anexos viram uma interação da OS (mesmos arquivos) e entram no histórico.
        $this->actingAs($adm)->post("/oee/ordens-de-servico/solicitacoes/{$ss->id}/aprovar", [])->assertRedirect();
        $os = $ss->fresh()->ordemServico;
        $interacao = InteracaoOs::where('ordem_servico_id', $os->id)->firstOrFail();
        $this->assertSame((int) $this->ana->id, (int) $interacao->usuario_id);
        $this->assertSame([$a1->caminho, $a2->caminho], AnexoInteracaoOs::where('interacao_id', $interacao->id)->orderBy('id')->pluck('caminho')->all());
        $this->assertTrue(HistoricoOs::where('ordem_servico_id', $os->id)->where('acao', 'anexos')->exists());
        $this->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertOk()->assertSee('Fotos e vídeos enviados na abertura');
        $this->get(route('os.interacoes.anexo', AnexoInteracaoOs::where('interacao_id', $interacao->id)->value('id')))->assertOk();

        // App 0.25.0: "Ver imagens (2)" na OS, a galeria e o arquivo pela API (só quem vê a OS).
        $this->api($this->joao, 'GET', "ordens/{$os->id}")->assertOk()->assertJsonPath('imagens', 2);
        $galeria = $this->api($this->joao, 'GET', "ordens/{$os->id}/imagens")->assertOk()->json('anexos');
        $this->assertSame([true, false], array_column($galeria, 'imagem'));
        $this->api($this->joao, 'GET', "interacoes/anexos/{$galeria[0]['id']}")->assertOk();
        $this->api($outra, 'GET', "ordens/{$os->id}/imagens")->assertNotFound(); // solicitante de outra unidade: não vê a OS

        // "Ver chat": a mesma conversa do portal (mensagens e histórico) e enviar mensagem com foto pelo app.
        $conversa = $this->api($this->joao, 'GET', "ordens/{$os->id}/conversa")->assertOk();
        $this->assertTrue($conversa->json('pode_escrever'));
        $this->assertContains('evento', array_column($conversa->json('itens'), 'tipo'));
        $this->assertSame(2, count(collect($conversa->json('itens'))->firstWhere('tipo', 'mensagem')['anexos']));
        $foto = UploadedFile::fake()->image('peca.jpg', 40, 40);
        $depois = $this->api($this->joao, 'POST', "ordens/{$os->id}/conversa", ['texto' => 'Peça trocada, segue foto.', 'anexos' => [$foto]])->assertOk();
        $ultima = collect($depois->json('itens'))->where('tipo', 'mensagem')->last();
        $this->assertSame(['Peça trocada, segue foto.', true, 1], [$ultima['texto'], $ultima['minha'], count($ultima['anexos'])]);
        $this->api($this->joao, 'POST', "ordens/{$os->id}/conversa", [])->assertStatus(422); // nem texto nem foto
        // A mensagem do app aparece no portal.
        $this->actingAs($adm)->get("/oee/ordens-de-servico/ordens/{$os->id}")->assertSee('Peça trocada, segue foto.');
        $this->api($this->joao, 'GET', "ordens/{$os->id}")->assertJsonPath('imagens', 3);

        // Diagnóstico (só leitura) da SS no servidor.
        $this->artisan('os:anexos-ss', ['numero' => (string) $ss->id])->expectsOutputToContain('Pela relação $ss->anexos: 2 anexo(s).')
            ->expectsOutputToContain('Nada foi alterado.')->assertSuccessful();
    }

    public function test_regras_da_abertura_pelo_app(): void
    {
        $tiago = $this->usuario(['solicitante_tecnologia'], 'tiago@alumbra.com.br');
        // Solicitante que não é da unidade escolhida: recusado (e nada é gravado).
        $this->api($this->joao, 'POST', 'solicitacoes', $this->ss(['solicitante_id' => $tiago->id]))
            ->assertStatus(422)->assertJsonValidationErrors('solicitante_id');
        // Arquivo que não é foto nem vídeo: recusado.
        $this->api($this->joao, 'POST', 'solicitacoes', $this->ss(['anexos' => [UploadedFile::fake()->create('script.php', 1, 'text/x-php')]]))
            ->assertStatus(422)->assertJsonValidationErrors('anexos.0');
        // Mais arquivos que o limite: recusado.
        $muitos = array_map(fn ($i) => UploadedFile::fake()->image("f{$i}.jpg", 10, 10), range(1, AnexosSolicitacao::MAX_ARQUIVOS + 1));
        $this->api($this->joao, 'POST', 'solicitacoes', $this->ss(['anexos' => $muitos]))->assertStatus(422)->assertJsonValidationErrors('anexos');
        $this->assertSame(0, SolicitacaoServico::count());
        $this->assertSame([], Storage::disk('local')->allFiles());

        // Sem máquina, sem CC informado: vale o do SOLICITANTE escolhido (Ana = 3003), não o de quem abriu.
        $this->api($this->joao, 'POST', 'solicitacoes', $this->ss(['solicitante_id' => $this->ana->id, 'maquina_id' => null]))->assertOk();
        $this->assertSame('3003', SolicitacaoServico::latest('id')->value('centro_custo'));
        // Sem solicitante informado: é quem está logado (como antes).
        $this->api($this->joao, 'POST', 'solicitacoes', $this->ss())->assertOk();
        $this->assertSame((int) $this->joao->id, (int) SolicitacaoServico::latest('id')->value('solicitante_id'));
        $this->assertSame(0, AnexoSolicitacao::count());
    }

    public function test_portal_abre_ss_com_anexos(): void
    {
        $this->actingAs($this->ana)->get('/oee/ordens-de-servico/solicitacoes/nova')->assertOk()
            ->assertSee('enctype="multipart/form-data"', false)->assertSee('Fotos e vídeos (opcional)');
        $this->post('/oee/ordens-de-servico/solicitacoes', $this->ss(['anexos' => [UploadedFile::fake()->image('foto.png', 800, 600)]]))->assertRedirect();
        $ss = SolicitacaoServico::latest('id')->firstOrFail();
        $this->assertSame([(int) $this->ana->id, 1], [(int) $ss->solicitante_id, $ss->anexos()->count()]);
        // A edição não mostra o campo de anexos.
        $this->get("/oee/ordens-de-servico/solicitacoes/{$ss->id}/editar")->assertOk()->assertDontSee('Fotos e vídeos (opcional)');
    }

    public function test_so_quem_tem_mantenedor_ativo_na_unidade_troca_o_solicitante_no_portal_e_no_app(): void
    {
        // Paulo: perfil de mantenedor (entra no app) e solicitante da Manutenção, mas SEM cadastro de mantenedor;
        // Rita: cadastro de mantenedora só na Tecnologia (solicita nas duas).
        $paulo = $this->usuario(['mantenedor_producao', 'solicitante_manutencao'], 'paulo@alumbra.com.br', '1001');
        $rita = $this->usuario(['mantenedor_tecnologia', 'solicitante_manutencao', 'solicitante_tecnologia'], 'rita@alumbra.com.br', '1001');
        Mantenedor::create(['nome' => 'Rita', 'usuario_id' => $rita->id, 'unidade' => 'tecnologia'] + $this->jornadaGravada());

        $this->assertSame(['manutencao'], SolicitantesUnidade::unidadesQueTrocam($this->joao));
        $this->assertSame([], SolicitantesUnidade::unidadesQueTrocam($paulo));
        $this->assertSame(['tecnologia'], SolicitantesUnidade::unidadesQueTrocam($rita));

        // App: o formulário diz onde pode trocar; a busca e a gravação conferem.
        $this->api($this->joao, 'GET', 'formulario')->assertOk()->assertJsonPath('unidades_trocar_solicitante', ['manutencao']);
        $this->api($paulo, 'GET', 'formulario')->assertOk()->assertJsonPath('unidades_trocar_solicitante', []);
        $this->api($paulo, 'GET', 'solicitantes?unidade=manutencao')->assertStatus(422);
        $this->api($paulo, 'POST', 'solicitacoes', $this->ss(['solicitante_id' => $this->ana->id]))->assertStatus(422)->assertJsonValidationErrors('solicitante_id');
        $this->api($rita, 'POST', 'solicitacoes', $this->ss(['solicitante_id' => $this->ana->id]))->assertStatus(422)->assertJsonValidationErrors('solicitante_id');
        $this->api($paulo, 'POST', 'solicitacoes', $this->ss())->assertOk(); // em nome dele mesmo continua normal

        // Portal: o campo só vem para quem troca, com os Solicitantes da unidade.
        app('auth')->forgetGuards();
        $this->actingAs($this->joao)->get('/oee/ordens-de-servico/solicitacoes/nova')->assertOk()
            ->assertSee('id="ss-solicitante"', false)->assertSee('data-unidades="manutencao" data-cc="3003"', false);
        $this->post('/oee/ordens-de-servico/solicitacoes', $this->ss(['solicitante_id' => $this->ana->id]))->assertSessionHasNoErrors();
        $this->assertSame((int) $this->ana->id, (int) SolicitacaoServico::latest('id')->value('solicitante_id'));
        $this->actingAs($paulo)->get('/oee/ordens-de-servico/solicitacoes/nova')->assertOk()->assertDontSee('id="ss-solicitante"', false);
        $this->post('/oee/ordens-de-servico/solicitacoes', $this->ss(['solicitante_id' => $this->ana->id]))->assertSessionHasErrors('solicitante_id');

        // Mantenedor desativado perde a troca.
        Mantenedor::where('usuario_id', $this->joao->id)->update(['ativo' => false]);
        $this->assertSame([], SolicitantesUnidade::unidadesQueTrocam($this->joao));
    }
}

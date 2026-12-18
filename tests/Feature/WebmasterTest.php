<?php

namespace Tests\Feature;

use App\Models\Site\AssuntoContato;
use App\Models\Site\ContatoSite;
use App\Models\Site\Curriculo;
use App\Models\Site\Destinatario;
use App\Models\Site\Oportunidade;
use App\Models\SmtpConfiguracao;
use App\Models\Usuario;
use App\Services\Email\ServidorSmtp;
use App\Services\Site\AvisosSite;
use App\Services\Site\DestinatariosSite;
use App\Services\Site\ProtecaoFormulario;
use App\Services\Site\SiteDinamico;
use App\Services\Site\TrabalheConosco;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\SmtpFalso;
use Tests\TestCase;

/**
 * Módulo Webmaster (14/12/2026): assuntos do contato e destinatários refletidos no site, formulário de contato e de
 * currículo do site (token, armadilha, validação, arquivo até 10 MB conferido pelo conteúdo), oportunidades no
 * Trabalhe conosco, avisos por e-mail pelo SMTP do portal, gestão no portal e Segurança › SMTP.
 */
class WebmasterTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $webmaster;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        RateLimiter::clear('site-contato');
        $this->webmaster = $this->usuario('web', ['wm_contato', 'wm_trabalhe']);
        SiteDinamico::esquecer();
    }

    /** O cliente de teste tira a barra do fim; o site depende dela. */
    protected function prepareUrlForRequest($uri)
    {
        $url = parent::prepareUrlForRequest($uri);
        $caminho = (string) parse_url((string) $uri, PHP_URL_PATH);
        if (strlen($caminho) > 1 && str_ends_with($caminho, '/')) {
            $url = rtrim($url, '/').'/';
        }

        return $url;
    }

    private function usuario(string $nome, array $perfis = [], array $permissoes = []): Usuario
    {
        $u = Usuario::create(['entra_oid' => "oid-{$nome}", 'nome' => ucfirst($nome), 'email' => "{$nome}@alumbra.com.br"]);
        $u->definirPerfis($perfis);
        $u->definirPermissoesDiretas($permissoes);

        return $u->fresh();
    }

    private function token(): string
    {
        return app(ProtecaoFormulario::class)->token(time() - 10);
    }

    private function contato(array $extra = []): array
    {
        return array_merge(['perfil' => 'lojista', 'pagina' => '/contato/', 'nome' => 'Maria Cliente', 'email' => 'maria@exemplo.com', 'telefone' => '(11) 98888-7777',
            'cidade' => 'Santo André', 'assunto_id' => AssuntoContato::query()->where('nome', 'Qualidade')->value('id'),
            'mensagem' => 'Quero saber sobre a linha Murano.', 'lgpd' => '1', 'website' => '', 'token' => $this->token()], $extra);
    }

    private function pdf(string $nome = 'curriculo.pdf', int $kb = 50): UploadedFile
    {
        $conteudo = "%PDF-1.4\n".str_repeat('a', $kb * 1024);

        return UploadedFile::fake()->createWithContent($nome, $conteudo);
    }

    private function curriculo(array $extra = []): array
    {
        return array_merge(['nome' => 'João Candidato', 'email' => 'joao@exemplo.com', 'telefone' => '11 97777-6666',
            'cidade' => 'São Bernardo do Campo', 'oportunidade_id' => '', 'area_interesse' => 'Produção', 'linkedin' => 'linkedin.com/in/joao',
            'mensagem' => 'Tenho 5 anos de experiência.', 'lgpd' => '1', 'website' => '', 'token' => $this->token(), 'arquivo' => $this->pdf()], $extra);
    }

    private function vaga(array $extra = []): Oportunidade
    {
        $o = new Oportunidade(array_merge(['titulo' => 'Auxiliar de produção', 'area' => 'Produção', 'local' => 'São Bernardo do Campo - SP',
            'tipo_contratacao' => 'clt', 'modalidade' => 'presencial', 'descricao' => 'Operar máquinas injetoras.', 'situacao' => 'publicada'], $extra));
        $o->publicada_em = now();
        $o->save();
        SiteDinamico::esquecer();

        return $o;
    }

    // ---------------------------------------------------------------- site

    public function test_site_mostra_os_assuntos_do_portal_vagas_e_rodape(): void
    {
        $this->vaga();
        $html = $this->get('/contato/')->assertOk()->getContent();

        $this->assertStringContainsString('id="portal-site-dados"', $html);
        $this->assertStringContainsString('/js/portal-formularios.js?v=', $html);
        $this->assertStringContainsString('/css/portal-site.css?v=', $html);
        $this->assertStringContainsString('Atendimento a LGPD', $html);
        $this->assertStringContainsString('id="form-curriculo"', $html);
        $this->assertStringContainsString('Auxiliar de produção', $html);
        $this->assertStringContainsString('class="foot-trabalhe"', $html);
        $this->assertStringContainsString('1 vaga aberta agora.', $html);
        // Elementos que o js antigo do site procura continuam na página.
        $this->assertStringContainsString('id="copyMail2"', $html);
        $this->assertSame(1, substr_count($html, 'data-page="trabalhe"'));

        // Na própria página Trabalhe conosco o bloco é o visível (sem "hidden") e também é trocado.
        $this->get('/trabalhe-conosco/')->assertOk()->assertSee('id="form-curriculo"', false);
    }

    public function test_assunto_desativado_some_do_site_e_novo_aparece(): void
    {
        $qualidade = AssuntoContato::query()->where('nome', 'Qualidade')->first();
        $this->actingAs($this->webmaster)->patch(route('webmaster.contato.assuntos.alternar', $qualidade))->assertRedirect();
        $this->actingAs($this->webmaster)->post(route('webmaster.contato.assuntos.store'), [
            'nome' => 'Assistência técnica', 'ativo' => '1', 'usuarios' => [$this->webmaster->id], 'emails' => 'sac@alumbra.com.br',
        ])->assertRedirect(route('webmaster.contato.assuntos'));

        $html = $this->get('/trabalhe-conosco/')->getContent();
        preg_match('~<script type="application/json" id="portal-site-dados">(.*?)</script>~s', $html, $m);
        $nomes = array_column(json_decode($m[1], true)['assuntos'], 'label');
        $this->assertContains('Assistência técnica', $nomes);
        $this->assertNotContains('Qualidade', $nomes);

        $novo = AssuntoContato::query()->where('nome', 'Assistência técnica')->first();
        $this->assertSame(['sac@alumbra.com.br', 'web@alumbra.com.br'],
            collect(app(DestinatariosSite::class)->enderecos(Destinatario::ASSUNTO, $novo->id))->sort()->values()->all());

        // Nome repetido é recusado.
        $this->actingAs($this->webmaster)->post(route('webmaster.contato.assuntos.store'), ['nome' => 'assistência TÉCNICA'])
            ->assertSessionHasErrors('nome');
    }

    public function test_excluir_assunto_nao_apaga_e_mantem_as_mensagens(): void
    {
        $this->post('/contato/enviar', $this->contato())->assertOk();
        $qualidade = AssuntoContato::query()->where('nome', 'Qualidade')->first();
        $this->actingAs($this->webmaster)->delete(route('webmaster.contato.assuntos.excluir', $qualidade))->assertRedirect();

        $this->assertNotNull($qualidade->fresh()->excluido_em);
        $this->assertSame(1, ContatoSite::query()->where('assunto', 'Qualidade')->count());
        $this->actingAs($this->webmaster)->get(route('webmaster.contato.assuntos'))->assertOk()->assertDontSee('>Qualidade<', false);
        $this->actingAs($this->webmaster)->put(route('webmaster.contato.assuntos.update', $qualidade), ['nome' => 'X'])->assertNotFound();
    }

    public function test_contato_do_site_e_gravado(): void
    {
        $this->post('/contato/enviar', $this->contato())->assertOk()->assertJson(['ok' => true]);

        $c = ContatoSite::query()->firstOrFail();
        $this->assertSame('Qualidade', $c->assunto);
        $this->assertSame('lojista', $c->perfil);
        $this->assertSame('/contato/', $c->pagina);
        $this->assertSame('maria@exemplo.com', $c->email);
        $this->assertSame('novo', $c->situacao);
        $this->assertNull($c->aviso_enviado_em);
    }

    public function test_contato_sem_token_rapido_robo_e_invalido(): void
    {
        $this->post('/contato/enviar', $this->contato(['token' => '']))->assertStatus(422)->assertJson(['token_invalido' => 'invalido']);
        $this->post('/contato/enviar', $this->contato(['token' => app(ProtecaoFormulario::class)->token()]))
            ->assertStatus(422)->assertJson(['token_invalido' => 'rapido']);
        $this->post('/contato/enviar', $this->contato(['token' => app(ProtecaoFormulario::class)->token(time() - 13 * 3600)]))
            ->assertStatus(422)->assertJson(['token_invalido' => 'velho']);
        // Armadilha preenchida: responde OK e não grava.
        $this->post('/contato/enviar', $this->contato(['website' => 'http://spam']))->assertOk()->assertJson(['ok' => true]);
        $this->assertSame(0, ContatoSite::count());

        $r = $this->post('/contato/enviar', $this->contato(['email' => 'nao-e-email', 'mensagem' => '', 'lgpd' => '', 'assunto_id' => '999', 'perfil' => 'outro']))
            ->assertStatus(422)->json();
        $this->assertEqualsCanonicalizing(['email', 'msg', 'lgpd', 'objetivo', 'perfil'], array_keys($r['erros']));
        $this->assertSame(0, ContatoSite::count());
    }

    public function test_assunto_fora_do_site_nao_recebe_contato(): void
    {
        $qualidade = AssuntoContato::query()->where('nome', 'Qualidade')->first();
        $qualidade->update(['ativo' => false]);
        $this->post('/contato/enviar', $this->contato())->assertStatus(422)->assertJsonPath('erros.objetivo', 'Escolha o objetivo do contato.');
    }

    public function test_limite_de_envios_por_ip(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/contato/enviar', $this->contato())->assertOk();
        }
        $this->post('/contato/enviar', $this->contato())->assertStatus(429);
    }

    public function test_curriculo_para_o_banco_de_talentos_e_para_a_vaga(): void
    {
        $this->post('/site-api/curriculo', $this->curriculo())->assertOk()->assertJson(['ok' => true]);
        $banco = Curriculo::query()->firstOrFail();
        $this->assertNull($banco->oportunidade_id);
        $this->assertSame('Banco de talentos', $banco->vaga());
        $this->assertSame('https://linkedin.com/in/joao', $banco->linkedin);
        $this->assertSame('application/pdf', $banco->arquivo_tipo);
        Storage::disk('local')->assertExists($banco->arquivo);
        $this->assertStringStartsWith('curriculos/', $banco->arquivo);

        $vaga = $this->vaga();
        $this->post('/site-api/curriculo', $this->curriculo(['oportunidade_id' => (string) $vaga->id]))->assertOk();
        $this->assertSame('Auxiliar de produção', Curriculo::query()->latest('id')->first()->oportunidade_titulo);
    }

    public function test_curriculo_recusa_arquivo_falso_grande_e_vaga_encerrada(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class); // 5 envios: passa do limite por IP
        $falso = UploadedFile::fake()->createWithContent('curriculo.pdf', str_repeat('MZ', 500));
        $this->post('/site-api/curriculo', $this->curriculo(['arquivo' => $falso]))->assertStatus(422)
            ->assertJsonPath('erros.arquivo', 'O arquivo não parece ser um PDF válido.');

        $exe = UploadedFile::fake()->createWithContent('curriculo.exe', '%PDF-'.str_repeat('a', 500));
        $this->post('/site-api/curriculo', $this->curriculo(['arquivo' => $exe]))->assertStatus(422)
            ->assertJsonPath('erros.arquivo', 'Envie o currículo em PDF, DOC ou DOCX.');

        $grande = $this->pdf('grande.pdf', 10 * 1024 + 1);
        $this->post('/site-api/curriculo', $this->curriculo(['arquivo' => $grande]))->assertStatus(422)
            ->assertJsonPath('erros.arquivo', 'O arquivo passa de 10 MB.');

        $vaga = $this->vaga(['situacao' => 'encerrada']);
        $this->post('/site-api/curriculo', $this->curriculo(['oportunidade_id' => (string) $vaga->id]))->assertStatus(422)
            ->assertJsonStructure(['erros' => ['oportunidade_id']]);

        $this->post('/site-api/curriculo', $this->curriculo(['telefone' => '1234', 'arquivo' => null]))->assertStatus(422)
            ->assertJsonStructure(['erros' => ['telefone', 'arquivo']]);
        $this->assertSame(0, Curriculo::count());
    }

    public function test_vaga_vencida_rascunho_e_excluida_nao_aparecem_no_site(): void
    {
        $this->vaga(['titulo' => 'Vaga no ar']);
        $this->vaga(['titulo' => 'Vaga rascunho', 'situacao' => 'rascunho']);
        $vencida = $this->vaga(['titulo' => 'Vaga vencida']);
        DB::table('site_oportunidades')->where('id', $vencida->id)->update(['publicar_ate' => now()->subDays(2)->toDateString()]);
        $excluida = $this->vaga(['titulo' => 'Vaga excluida']);
        $this->actingAs($this->webmaster)->delete(route('webmaster.trabalhe.oportunidades.excluir', $excluida))->assertRedirect();
        SiteDinamico::esquecer();

        $html = $this->get('/trabalhe-conosco/')->getContent();
        $this->assertStringContainsString('Vaga no ar', $html);
        $this->assertStringNotContainsString('Vaga rascunho', $html);
        $this->assertStringNotContainsString('Vaga vencida', $html);
        $this->assertStringNotContainsString('Vaga excluida', $html);
        $this->assertNotNull($excluida->fresh()->excluido_em);
    }

    public function test_cadastro_de_oportunidade_pelo_portal(): void
    {
        $this->actingAs($this->webmaster)->get(route('webmaster.trabalhe.oportunidades.create'))->assertOk();
        $this->actingAs($this->webmaster)->post(route('webmaster.trabalhe.oportunidades.store'), [
            'titulo' => 'Analista de qualidade', 'area' => 'Qualidade', 'local' => 'São Bernardo do Campo - SP',
            'tipo_contratacao' => 'clt', 'modalidade' => 'hibrido', 'descricao' => "Inspeção de peças.\nRelatórios.",
            'requisitos' => 'Técnico em qualidade', 'situacao' => 'publicada', 'emails' => 'qualidade@alumbra.com.br',
        ])->assertRedirect(route('webmaster.trabalhe.oportunidades'));

        $o = Oportunidade::query()->where('titulo', 'Analista de qualidade')->firstOrFail();
        $this->assertTrue($o->noSite());
        $this->assertNotNull($o->publicada_em);
        $this->assertSame((int) $this->webmaster->id, (int) $o->criado_por_id);
        $this->assertSame(['qualidade@alumbra.com.br'], app(DestinatariosSite::class)->enderecos(Destinatario::OPORTUNIDADE, $o->id));
        $this->get('/trabalhe-conosco/')->assertSee('Analista de qualidade')->assertSee('Híbrido');

        $this->actingAs($this->webmaster)->patch(route('webmaster.trabalhe.oportunidades.situacao', $o), ['situacao' => 'encerrada'])->assertRedirect();
        $this->get('/trabalhe-conosco/')->assertDontSee('Analista de qualidade');

        $this->actingAs($this->webmaster)->get(route('webmaster.trabalhe.oportunidades'))->assertOk()->assertSee('Analista de qualidade');
    }

    // ---------------------------------------------------------------- avisos por e-mail

    public function test_aviso_do_contato_vai_para_os_destinatarios_do_assunto(): void
    {
        $smtp = SmtpFalso::instalar();
        $qualidade = AssuntoContato::query()->where('nome', 'Qualidade')->first();
        $ana = $this->usuario('ana', ['operador']);
        app(DestinatariosSite::class)->definir(Destinatario::ASSUNTO, $qualidade->id, [$ana->id], 'qualidade@alumbra.com.br');
        $this->post('/contato/enviar', $this->contato())->assertOk();

        $r = app(AvisosSite::class)->enviarPendentes();
        $this->assertSame(1, $r['enviados']);
        $m = $smtp->enviadas[0];
        $this->assertEqualsCanonicalizing(['ana@alumbra.com.br', 'qualidade@alumbra.com.br'], array_column($m->to, 'address'));
        $this->assertSame('maria@exemplo.com', $m->replyTo[0]['address']);
        $this->assertStringContainsString('Quero saber sobre a linha Murano.', $m->render());
        $this->assertNotNull(ContatoSite::first()->aviso_enviado_em);

        // Não envia duas vezes.
        $this->assertSame(0, app(AvisosSite::class)->enviarPendentes()['enviados']);
    }

    public function test_aviso_sem_destinatario_sem_smtp_e_com_erro(): void
    {
        $this->post('/contato/enviar', $this->contato())->assertOk();
        // Sem SMTP configurado: espera, sem gastar tentativa.
        SmtpFalso::instalar(configurado: false);
        $this->assertTrue(app(AvisosSite::class)->enviarPendentes()['aguardando_smtp']);
        $this->assertSame(0, ContatoSite::first()->aviso_tentativas);

        // Com SMTP e sem destinatário: fica só no portal.
        $smtp = SmtpFalso::instalar();
        $this->assertSame(1, app(AvisosSite::class)->enviarPendentes()['sem_destino']);
        $this->assertSame(AvisosSite::TENTATIVAS, ContatoSite::first()->aviso_tentativas);
        $this->assertCount(0, $smtp->enviadas);

        // Erro do servidor: conta a tentativa e guarda o erro.
        $assunto = AssuntoContato::query()->where('nome', 'Visita')->first();
        app(DestinatariosSite::class)->definir(Destinatario::ASSUNTO, $assunto->id, [], 'portaria@alumbra.com.br');
        $this->post('/contato/enviar', $this->contato(['assunto_id' => $assunto->id]))->assertOk();
        $smtp->falhar = 'Usuário ou senha recusados';
        $this->assertSame(1, app(AvisosSite::class)->enviarPendentes()['erros']);
        $c = ContatoSite::query()->latest('id')->first();
        $this->assertSame(1, $c->aviso_tentativas);
        $this->assertSame('Usuário ou senha recusados', $c->aviso_erro);
    }

    public function test_aviso_do_curriculo_anexa_o_arquivo_e_usa_o_banco_de_talentos(): void
    {
        $smtp = SmtpFalso::instalar();
        app(DestinatariosSite::class)->definir(Destinatario::CURRICULOS, null, [], 'selecao@alumbra.com.br');
        $vaga = $this->vaga();
        $this->post('/site-api/curriculo', $this->curriculo(['oportunidade_id' => (string) $vaga->id]))->assertOk();

        app(AvisosSite::class)->enviarPendentes();
        $m = $smtp->enviadas[0];
        $this->assertSame(['selecao@alumbra.com.br'], array_column($m->to, 'address'));
        $this->assertCount(1, $m->attachments());
        $this->assertNotNull(Curriculo::first()->aviso_enviado_em);
    }

    // ---------------------------------------------------------------- gestão no portal

    public function test_gestao_do_contato_situacao_nota_e_resposta(): void
    {
        $smtp = SmtpFalso::instalar();
        $this->post('/contato/enviar', $this->contato())->assertOk();
        $c = ContatoSite::first();

        $this->actingAs($this->webmaster)->get(route('webmaster.contato.mensagens'))->assertOk()->assertSee('Maria Cliente');
        $this->actingAs($this->webmaster)->get(route('webmaster.contato.mensagens.show', $c))->assertOk()->assertSee('Quero saber sobre a linha Murano.');
        $this->assertNotNull($c->fresh()->lido_em);

        $this->actingAs($this->webmaster)->patch(route('webmaster.contato.mensagens.atualizar', $c),
            ['situacao' => 'em_atendimento', 'responsavel_id' => $this->webmaster->id])->assertRedirect();
        $this->actingAs($this->webmaster)->post(route('webmaster.contato.mensagens.anotar', $c), ['texto' => 'Liguei, não atendeu.'])->assertRedirect();
        $this->actingAs($this->webmaster)->post(route('webmaster.contato.mensagens.responder', $c), ['resposta' => 'Olá! Segue o catálogo.'])
            ->assertRedirect()->assertSessionHas('ok');

        $c->refresh();
        $this->assertSame('respondido', $c->situacao);
        $this->assertSame((int) $this->webmaster->id, (int) $c->responsavel_id);
        $this->assertSame(['situacao', 'responsavel', 'nota', 'resposta', 'situacao'],
            $c->eventos()->reorder('id')->pluck('tipo')->all());
        $this->assertSame(['maria@exemplo.com'], array_column($smtp->enviadas[0]->to, 'address'));
        $this->assertSame('web@alumbra.com.br', $smtp->enviadas[0]->replyTo[0]['address']);

        // Falha do servidor: avisa e não muda nada.
        $smtp->falhar = 'Servidor fora';
        $this->actingAs($this->webmaster)->post(route('webmaster.contato.mensagens.responder', $c), ['resposta' => 'De novo'])
            ->assertSessionHas('erro');
        $this->assertSame(1, $c->eventos()->where('tipo', 'resposta')->count());
    }

    public function test_curriculo_no_portal_e_download(): void
    {
        $this->post('/site-api/curriculo', $this->curriculo())->assertOk();
        $c = Curriculo::first();

        $this->actingAs($this->webmaster)->get(route('webmaster.trabalhe.curriculos'))->assertOk()->assertSee('João Candidato');
        $this->actingAs($this->webmaster)->get(route('webmaster.trabalhe.curriculos.show', $c))->assertOk()->assertSee('Banco de talentos');
        $r = $this->actingAs($this->webmaster)->get(route('webmaster.trabalhe.curriculos.arquivo', $c))->assertOk();
        $this->assertStringContainsString('attachment', (string) $r->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $r->headers->get('X-Content-Type-Options'));

        $this->actingAs($this->webmaster)->patch(route('webmaster.trabalhe.curriculos.atualizar', $c), ['situacao' => 'selecionado'])->assertRedirect();
        $this->assertSame('selecionado', $c->fresh()->situacao);
    }

    public function test_lgpd_apaga_curriculos_com_mais_de_90_dias(): void
    {
        $this->post('/site-api/curriculo', $this->curriculo())->assertOk();
        $this->post('/site-api/curriculo', $this->curriculo(['email' => 'novo@exemplo.com', 'token' => $this->token()]))->assertOk();
        [$velho, $novo] = Curriculo::query()->orderBy('id')->get()->all();
        app(TrabalheConosco::class)->anotar($velho, $this->webmaster, 'Entrevista marcada.');
        DB::table('site_curriculos')->where('id', $velho->id)->update(['recebido_em' => now()->subDays(91)]);

        $this->actingAs($this->webmaster)->get(route('webmaster.trabalhe.curriculos'))->assertSee('Apaga na próxima madrugada');
        $this->artisan('site:limpar-curriculos')->assertSuccessful();

        $this->assertNull(Curriculo::find($velho->id));
        Storage::disk('local')->assertMissing($velho->arquivo);
        $this->assertSame(0, DB::table('site_eventos')->where('registro', 'curriculo')->where('registro_id', $velho->id)->count());
        $this->assertNotNull(Curriculo::find($novo->id));
        Storage::disk('local')->assertExists($novo->arquivo);
    }

    public function test_acesso_so_com_perfil_webmaster_ou_liberacao(): void
    {
        // Administrador de área: o "*" não cobre (dados pessoais).
        $adminProducao = $this->usuario('admprod', ['admin_producao']);
        $this->actingAs($adminProducao)->get(route('webmaster.contato.mensagens'))->assertForbidden();
        $this->actingAs($adminProducao)->get(route('webmaster.trabalhe.curriculos'))->assertForbidden();
        // Liberação direta só do Contato.
        $rh = $this->usuario('rh', ['operador'], ['webmaster_contato']);
        $this->actingAs($rh)->get(route('webmaster.contato.mensagens'))->assertOk();
        $this->actingAs($rh)->get(route('webmaster.trabalhe.curriculos'))->assertForbidden();
        // Menu do Webmaster.
        $this->actingAs($this->webmaster)->get('/oee/integra')->assertSee('Webmaster')->assertSee(route('webmaster.trabalhe.curriculos'), false);
        $this->actingAs($adminProducao)->get('/oee/integra')->assertDontSee(route('webmaster.contato.mensagens'), false);
    }

    public function test_perfis_separados_por_tela_contato_e_trabalhe_conosco(): void
    {
        $contato = $this->usuario('so-contato', ['wm_contato']);
        $this->actingAs($contato)->get(route('webmaster.contato.mensagens'))->assertOk();
        $this->actingAs($contato)->get(route('webmaster.trabalhe.curriculos'))->assertForbidden();
        $this->actingAs($contato)->get('/oee/integra')->assertSee(route('webmaster.contato.mensagens'), false)
            ->assertDontSee(route('webmaster.trabalhe.curriculos'), false);

        $trabalhe = $this->usuario('so-trabalhe', ['wm_trabalhe']);
        $this->actingAs($trabalhe)->get(route('webmaster.trabalhe.curriculos'))->assertOk();
        $this->actingAs($trabalhe)->get(route('webmaster.contato.mensagens'))->assertForbidden();

        $nenhum = $this->usuario('nenhum', ['operador']);
        $this->actingAs($nenhum)->get(route('webmaster.contato.mensagens'))->assertForbidden();
        $this->actingAs($nenhum)->get(route('webmaster.trabalhe.curriculos'))->assertForbidden();
    }

    public function test_perfil_antigo_continua_e_o_cadastro_ja_mostra_os_dois_novos_marcados(): void
    {
        $antigo = $this->usuario('antigo', ['webmaster']);
        $this->actingAs($antigo)->get(route('webmaster.contato.mensagens'))->assertOk();
        $this->actingAs($antigo)->get(route('webmaster.trabalhe.curriculos'))->assertOk();

        $ti = $this->usuario('ti', ['admin_tecnologia']);
        $this->actingAs($ti)->get(route('cadastros.usuarios.edit', $antigo))->assertOk()
            ->assertDontSee('Webmaster (antigo)')
            ->assertSee('name="perfis[]" value="wm_contato" checked', false)
            ->assertSee('name="perfis[]" value="wm_trabalhe" checked', false);
    }

    // ---------------------------------------------------------------- SMTP

    public function test_smtp_so_administrador_de_tecnologia_e_senha_criptografada(): void
    {
        $this->actingAs($this->webmaster)->get(route('admin.smtp'))->assertForbidden();
        $ti = $this->usuario('ti', ['admin_tecnologia']);
        $this->actingAs($ti)->get(route('admin.smtp'))->assertOk()->assertSee('Não configurado');

        $dados = ['host' => 'smtp.office365.com', 'porta' => 587, 'criptografia' => 'tls', 'usuario' => 'portal@alumbra.com.br',
            'senha' => 'Senha#Forte1', 'remetente_email' => 'portal@alumbra.com.br', 'remetente_nome' => 'Alumbra', 'tempo_limite' => 15,
            'ativo' => '1', 'verificar_certificado' => '1'];
        $this->actingAs($ti)->put(route('admin.smtp.salvar'), $dados)->assertRedirect(route('admin.smtp'));
        $bruto = DB::table('smtp_configuracao')->value('senha');
        $this->assertNotSame('Senha#Forte1', $bruto);
        $this->assertSame('Senha#Forte1', SmtpConfiguracao::first()->senha);

        // Senha em branco mantém; a tela nunca mostra a senha.
        $this->actingAs($ti)->put(route('admin.smtp.salvar'), array_merge($dados, ['senha' => '', 'porta' => 25, 'criptografia' => 'nenhuma']))->assertRedirect();
        $this->assertSame('Senha#Forte1', SmtpConfiguracao::first()->senha);
        $this->actingAs($ti)->get(route('admin.smtp'))->assertDontSee('Senha#Forte1');

        $t = app(ServidorSmtp::class)->transporte(SmtpConfiguracao::first());
        $this->assertFalse($t['auto_tls']);
        $this->assertSame('smtp', $t['scheme']);

        // Teste de envio pelo falso.
        $smtp = new SmtpFalso;
        app()->instance(ServidorSmtp::class, $smtp);
        $this->actingAs($ti)->post(route('admin.smtp.testar'), ['email_teste' => 'ti@alumbra.com.br'])->assertSessionHas('ok');
        $this->assertCount(1, $smtp->enviadas);
        $this->assertTrue(SmtpConfiguracao::first()->ultimo_teste_ok);

        $this->actingAs($ti)->put(route('admin.smtp.salvar'), array_merge($dados, ['host' => 'smtp://x:25']))->assertSessionHasErrors('host');
    }
}

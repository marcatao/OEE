<?php

namespace Tests\Feature;

use App\Models\Integra\Postagem;
use App\Models\RecursosHumanos\Aniversariante;
use App\Models\RecursosHumanos\ListaAniversariantes;
use App\Models\RecursosHumanos\PostagemAniversario;
use App\Models\Teams\ContaTeams;
use App\Models\Usuario;
use App\Services\Integra\PublicacaoIntegra;
use App\Services\RecursosHumanos\Aniversariantes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Recursos humanos › Aniversariantes (16/12/2026): todos veem o mês; a Gestão de RH envia a planilha (todas as abas,
 * sem repetir pessoas), cada pessoa é ligada ao login pelo registro ou pelo nome; a postagem do dia sai uma vez no Integra.
 */
class AniversariantesTest extends TestCase
{
    use RefreshDatabase;

    protected Usuario $rh;

    protected Usuario $ana;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-07 13:00:00', 'UTC')); // 10:00 em Brasília
        Storage::fake('local');
        Storage::fake(config('integra.disco', 'local'));
        $this->rh = $this->usuario('Rita Recursos', ['rh_aniversariantes']);
        $this->ana = $this->usuario('Ana Sem Perfil');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function usuario(string $nome, array $perfis = [], array $extra = []): Usuario
    {
        $u = Usuario::create(['entra_oid' => 'oid-'.md5($nome), 'nome' => $nome, 'email' => md5($nome).'@alumbra.com.br'] + $extra);
        $u->definirPerfis($perfis);

        return $u->fresh();
    }

    /** Planilha como o modelo do RH: aba 1 com REG/DATA/COLABORADOR/SETOR e aba 2 "IMPRESSÃO" com o mês e mais gente. */
    private function planilha(string $mesTexto = 'DEZEMBRO / 2026'): UploadedFile
    {
        $aba1 = [
            13 => ['A' => 'REG', 'B' => 'DATA', 'C' => 'COLABORADOR', 'D' => 'SETOR'],
            14 => ['A' => 4733, 'B' => 7, 'C' => 'JESSICA APARECIDA M. DE BRITO', 'D' => 'ADM. VENDAS'],
            15 => ['A' => 4192, 'B' => 11, 'C' => 'RAFAEL DIAS DE JESUS', 'D' => 'FERRAMENTARIA CNC'],
            16 => ['A' => 3195, 'B' => 27, 'C' => 'SIRLENE SOARES DOS SANTOS', 'D' => 'ADMINISTRACAO'],
        ];
        $aba2 = [
            7 => ['A' => '  A N I V E R S A R I A N T E S'],
            9 => ['A' => $mesTexto],
            12 => ['A' => 'DATA', 'B' => 'COLABORADOR', 'C' => 'SETOR'],
            13 => ['A' => 1, 'B' => 'DIEGO DO PRADO PEREIRA', 'C' => 'PORTARIA'],
            14 => ['A' => 7, 'B' => 'JESSICA APARECIDA M. DE BRITO', 'C' => 'ADM. VENDAS'],
            15 => ['A' => 11, 'B' => 'RAFAEL DIAS DE JESUS', 'C' => 'FERRAMENTARIA CNC'],
            16 => ['A' => 27, 'B' => 'SIRLENE SOARES DOS SANTOS', 'C' => 'ADMINISTRAÇÃO'],
        ];
        $textos = [];
        $folha = function (array $linhas) use (&$textos) {
            $xml = '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
            foreach ($linhas as $n => $celulas) {
                $xml .= '<row r="'.$n.'">';
                foreach ($celulas as $col => $valor) {
                    if (is_int($valor)) {
                        $xml .= '<c r="'.$col.$n.'"><v>'.$valor.'</v></c>';
                    } else {
                        $i = array_search($valor, $textos, true);
                        if ($i === false) {
                            $textos[] = $valor;
                            $i = count($textos) - 1;
                        }
                        $xml .= '<c r="'.$col.$n.'" t="s"><v>'.$i.'</v></c>';
                    }
                }
                $xml .= '</row>';
            }

            return $xml.'</sheetData></worksheet>';
        };
        $f1 = $folha($aba1);
        $f2 = $folha($aba2);
        $caminho = tempnam(sys_get_temp_dir(), 'aniv').'.xlsx';
        $zip = new \ZipArchive;
        $zip->open($caminho, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'
            .'<sheet name="Plan1" sheetId="1" r:id="rId1"/><sheet name="IMPRESSÃO" sheetId="2" r:id="rId2"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Target="worksheets/sheet1.xml" Type="x"/><Relationship Id="rId2" Target="worksheets/sheet2.xml" Type="x"/></Relationships>');
        $zip->addFromString('xl/worksheets/sheet1.xml', $f1);
        $zip->addFromString('xl/worksheets/sheet2.xml', $f2);
        $ss = '<?xml version="1.0" encoding="UTF-8"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        foreach ($textos as $t) {
            $ss .= '<si><t xml:space="preserve">'.htmlspecialchars($t, ENT_XML1).'</t></si>';
        }
        $zip->addFromString('xl/sharedStrings.xml', $ss.'</sst>');
        $zip->close();

        return new UploadedFile($caminho, 'LISTA DE ANIVERSARIANTES.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    protected function enviar(string $mes = '2026-12', ?UploadedFile $arquivo = null)
    {
        return $this->actingAs($this->rh)->post('/oee/aniversariantes/planilha', ['mes' => $mes, 'planilha' => $arquivo ?? $this->planilha()]);
    }

    public function test_le_todas_as_abas_sem_repetir_e_prefere_a_grafia_com_acento(): void
    {
        $lido = app(Aniversariantes::class)->lerPlanilha($this->planilha()->getRealPath());
        $this->assertSame(12, $lido['mes']);
        $this->assertSame(2026, $lido['ano']);
        $this->assertCount(4, $lido['pessoas']);
        $sirlene = collect($lido['pessoas'])->firstWhere('dia', 27);
        $this->assertSame('ADMINISTRAÇÃO', $sirlene['setor']);
        $this->assertSame('3195', $sirlene['registro']);
        $this->assertSame([1, 7, 11, 27], array_column($lido['pessoas'], 'dia'));
    }

    public function test_rh_envia_e_liga_pelo_registro_e_pelo_nome(): void
    {
        $jessica = $this->usuario('Jessica Aparecida Moreira de Brito');
        $rafael = $this->usuario('Rafael Souza', extra: ['matricula' => '004192']);
        $this->usuario('Diego Pereira'); // "DIEGO DO PRADO PEREIRA" = Diego … Pereira
        $this->usuario('Diego Prado Pereira Neto'); // último nome diferente: não conta

        $this->enviar()->assertRedirect()->assertSessionHasNoErrors();
        $lista = ListaAniversariantes::firstOrFail();
        $this->assertSame(4, $lista->total);
        $porDia = Aniversariante::all()->keyBy('dia');
        $this->assertSame((int) $jessica->id, (int) $porDia[7]->usuario_id);
        $this->assertSame((int) $rafael->id, (int) $porDia[11]->usuario_id); // pelo REG = matrícula
        $this->assertNotNull($porDia[1]->usuario_id);
        $this->assertNull($porDia[27]->usuario_id);
        $this->assertSame('auto', $porDia[7]->vinculo);

        // Ligar à mão vale também na próxima planilha do mesmo mês.
        $this->post('/oee/aniversariantes/vincular', ['aniversariante_id' => $porDia[27]->id, 'usuario_id' => $this->ana->id])->assertRedirect();
        $this->enviar()->assertSessionHasNoErrors();
        $nova = ListaAniversariantes::orderByDesc('id')->firstOrFail();
        $this->assertSame(2, ListaAniversariantes::count()); // a anterior fica no histórico
        $sirlene = Aniversariante::where('lista_id', $nova->id)->where('dia', 27)->firstOrFail();
        $this->assertSame((int) $this->ana->id, (int) $sirlene->usuario_id);
        $this->assertSame('manual', $sirlene->vinculo);
    }

    public function test_mes_da_planilha_diferente_do_escolhido_e_recusado(): void
    {
        $this->enviar('2026-11')->assertSessionHasErrors('planilha');
        $this->assertSame(0, ListaAniversariantes::count());
    }

    public function test_todos_veem_so_a_gestao_de_rh_envia(): void
    {
        $this->enviar();
        $this->actingAs($this->ana)->get('/oee/aniversariantes')->assertOk()
            ->assertSee('Dezembro')->assertSee('Jessica Aparecida M. de Brito')->assertSee('Administração')
            ->assertSee('Hoje é aniversário de')->assertDontSee('Gestão de RH');
        $this->post('/oee/aniversariantes/planilha', ['mes' => '2026-12', 'planilha' => $this->planilha()])->assertForbidden();

        // Administrador de Tecnologia sem o perfil Gestão de RH também não envia.
        $ti = $this->usuario('Tiago TI', ['admin_tecnologia']);
        $this->actingAs($ti)->post('/oee/aniversariantes/planilha', ['mes' => '2026-12', 'planilha' => $this->planilha()])->assertForbidden();

        $this->actingAs($this->rh)->get('/oee/aniversariantes')->assertOk()->assertSee('Gestão de RH')->assertSee('Recursos humanos');
    }

    public function test_postagem_do_dia_sai_uma_vez_no_integra_com_o_cartao_animado(): void
    {
        $this->enviar();
        Auth()->logout();

        Artisan::call('aniversariantes:postar');
        Artisan::call('aniversariantes:postar');
        $this->assertSame(1, PostagemAniversario::count());
        $registro = PostagemAniversario::firstOrFail();
        $this->assertSame('2026-12-07', $registro->dia);
        $post = Postagem::findOrFail($registro->id_post);
        $this->assertSame(Postagem::PUBLICADA, (int) $post->STATUS);
        $this->assertSame((int) $this->rh->id, (int) $post->AUTOR);
        $this->assertStringContainsString('Adm. Vendas', $post->MENSAGEM);

        $this->actingAs($this->ana)->get('/oee/integra')->assertOk()
            ->assertSee('aniv-post', false)->assertSee('Feliz aniversário!')->assertSee('Jessica Aparecida M. de Brito');

        // Dia sem aniversariante: nada.
        Carbon::setTestNow(Carbon::parse('2026-12-08 13:00:00', 'UTC'));
        Artisan::call('aniversariantes:postar');
        $this->assertSame(1, PostagemAniversario::count());
    }

    public function test_abrir_o_integra_publica_a_postagem_do_dia_se_o_agendador_nao_publicou(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 09:30:00', 'UTC')); // 06:30 local: envio antes da hora
        $this->enviar();
        $this->assertSame(0, PostagemAniversario::count());

        Carbon::setTestNow(Carbon::parse('2026-12-07 12:00:00', 'UTC')); // 09:00 local
        $this->actingAs($this->ana)->get('/oee/integra')->assertOk()->assertSee('Feliz aniversário!');
        $this->assertSame(1, PostagemAniversario::count());
    }

    public function test_falha_fica_registrada_e_a_gestao_de_rh_publica_pelo_botao(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 09:30:00', 'UTC'));
        $this->enviar();
        Carbon::setTestNow(Carbon::parse('2026-12-07 12:00:00', 'UTC'));

        $falha = \Mockery::mock(PublicacaoIntegra::class);
        $falha->shouldReceive('publicarAutomatica')->andThrow(new \RuntimeException('banco fora do ar'));
        $this->app->instance(PublicacaoIntegra::class, $falha);
        $this->app->forgetScopedInstances();
        $this->actingAs($this->ana)->get('/oee/integra')->assertOk(); // não quebra o mural
        $this->assertSame(0, PostagemAniversario::count());
        $this->actingAs($this->rh)->get('/oee/aniversariantes')->assertOk()
            ->assertSee('A última tentativa falhou: banco fora do ar')->assertSee('Publicar agora');

        $this->app->forgetInstance(PublicacaoIntegra::class);
        $this->app->forgetScopedInstances();
        $this->actingAs($this->rh)->post('/oee/aniversariantes/publicar-hoje')->assertRedirect()
            ->assertSessionHas('ok', 'Postagem dos aniversariantes de hoje publicada no Integra.');
        $this->assertSame(1, PostagemAniversario::count());
        $this->actingAs($this->rh)->get('/oee/aniversariantes')->assertSee('A postagem de hoje já saiu no Integra');
        $this->actingAs($this->ana)->post('/oee/aniversariantes/publicar-hoje')->assertForbidden();
    }

    public function test_postagem_assinada_pela_conta_do_teams_e_aniversariante_recebe_curtidas_e_comentarios(): void
    {
        $jessica = $this->usuario('Jessica Aparecida Moreira de Brito'); // aniversariante do dia 7, ligada ao login
        $this->enviar();
        Auth()->logout();
        // Postagem que já saiu pelo login da Rita: o RH troca para a conta da intranet pelo botão.
        Artisan::call('aniversariantes:postar');
        $post = Postagem::findOrFail(PostagemAniversario::firstOrFail()->id_post);
        $this->assertSame((int) $this->rh->id, (int) $post->AUTOR);

        ContaTeams::create(['conta_oid' => 'oid-intranet', 'conta_email' => 'Intranet@alumbra.com.br', 'conta_nome' => 'Intranet Alumbra',
            'refresh_token' => 'rt', 'access_token' => 'at', 'token_expira_em' => now()->addDays(30), 'conectado_em' => now()]);
        $this->actingAs($this->rh)->get('/oee/aniversariantes')->assertSee('assinada por Rita Recursos')->assertSee('Assinar com Intranet Alumbra');
        $this->actingAs($this->ana)->post('/oee/aniversariantes/assinar-conta-intranet')->assertForbidden();
        $this->actingAs($this->rh)->post('/oee/aniversariantes/assinar-conta-intranet')->assertRedirect()->assertSessionHas('ok');
        $conta = Usuario::where('entra_oid', 'oid-intranet')->firstOrFail();
        $this->assertFalse((bool) $conta->ativo); // criada bloqueada e sem perfil: só assina
        $this->assertSame((int) $conta->id, (int) $post->fresh()->AUTOR);

        // Dia seguinte com aniversariante (planilha nova não precisa): a postagem nova já sai pela conta.
        PostagemAniversario::query()->delete();
        $this->app->forgetScopedInstances();
        Artisan::call('aniversariantes:postar');
        $nova = Postagem::findOrFail(PostagemAniversario::firstOrFail()->id_post);
        $this->assertSame((int) $conta->id, (int) $nova->AUTOR);

        // A aniversariante recebe no sino as curtidas e os comentários de outras pessoas.
        $this->actingAs($this->ana)->postJson('/oee/integra/postagens/'.$nova->ID_POST.'/curtir')->assertOk();
        $this->actingAs($this->ana)->postJson('/oee/integra/postagens/'.$nova->ID_POST.'/comentarios', ['texto' => 'Parabéns!'])->assertOk();
        $this->app->forgetScopedInstances();
        $ids = collect($this->actingAs($jessica)->getJson('/oee/notificacoes')->assertOk()->json('itens'))->pluck('id')->implode(' ');
        $this->assertStringContainsString('integra-curt-'.$nova->ID_POST.'-', $ids);
        $this->assertStringContainsString('integra-com-'.$nova->ID_POST.'-', $ids);

        // Abrir a postagem apaga o aviso das curtidas.
        $this->app->forgetScopedInstances();
        $this->actingAs($jessica)->get('/oee/integra/postagens/'.$nova->ID_POST)->assertOk();
        $this->app->forgetScopedInstances();
        $ids = collect($this->actingAs($jessica)->getJson('/oee/notificacoes')->json('itens'))->pluck('id')->implode(' ');
        $this->assertStringNotContainsString('integra-curt-'.$nova->ID_POST.'-', $ids);
    }

    public function test_situacao_sem_aniversariante_hoje(): void
    {
        $this->enviar();
        Carbon::setTestNow(Carbon::parse('2026-12-08 13:00:00', 'UTC'));
        $this->actingAs($this->rh)->get('/oee/aniversariantes')->assertSee('não há aniversariante na lista do mês');
    }

    public function test_antes_das_7_nao_posta(): void
    {
        $this->enviar();
        Carbon::setTestNow(Carbon::parse('2026-12-07 09:30:00', 'UTC')); // 06:30 local
        $this->assertNull(app(Aniversariantes::class)->postarDoDia());
    }

    public function test_foto_so_do_login_ligado(): void
    {
        $jessica = $this->usuario('Jessica Aparecida Moreira de Brito');
        Storage::disk('local')->put('fotos/j.jpg', 'x');
        $jessica->forceFill(['foto' => 'fotos/j.jpg'])->save();
        $this->enviar();
        $a = Aniversariante::where('dia', 7)->firstOrFail();
        $b = Aniversariante::where('dia', 27)->firstOrFail();
        $this->actingAs($this->ana)->get(route('aniversariantes.foto', $a))->assertOk();
        $this->get(route('aniversariantes.foto', $b))->assertNotFound();
    }

    public function test_nomes_combinam(): void
    {
        $t = fn ($n) => Aniversariantes::tokens($n);
        $this->assertTrue(Aniversariantes::nomesCombinam($t('JESSICA APARECIDA M. DE BRITO'), $t('Jéssica Brito')));
        $this->assertTrue(Aniversariantes::nomesCombinam($t('REINALDO OTAVIO DA S. GUERRA'), $t('Reinaldo Otávio da Silva Guerra')));
        $this->assertFalse(Aniversariantes::nomesCombinam($t('BRUNO JOSE'), $t('Bruno Silva')));
        $this->assertFalse(Aniversariantes::nomesCombinam($t('ANA'), $t('Ana')));
    }
}

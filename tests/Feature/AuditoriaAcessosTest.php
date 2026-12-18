<?php

namespace Tests\Feature;

use App\Models\Grupo;
use App\Models\Usuario;
use App\Services\Seguranca\AuditoriaAcessos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Segurança › Auditoria de acessos (17/12/2026): o que cada usuário abre e de onde vem cada acesso. */
class AuditoriaAcessosTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(array $perfis, string $email, array $extra = []): Usuario
    {
        $u = Usuario::create(['entra_oid' => "oid-{$email}", 'nome' => ucfirst(strtok($email, '@')), 'email' => $email] + $extra);
        $u->definirPerfis($perfis);

        return $u->fresh();
    }

    private function grupo(string $nome, array $permissoes = [], array $perfis = [], bool $ativo = true, ?string $entra = null): Grupo
    {
        $g = Grupo::create(['nome' => $nome, 'ativo' => $ativo, 'perfis' => $perfis, 'entra_id' => $entra]);
        $g->definirPermissoes($permissoes);

        return $g;
    }

    public function test_a_auditoria_da_o_mesmo_resultado_que_o_portal_em_todas_as_paginas(): void
    {
        $gPortaria = $this->grupo('GS-Portaria', ['portaria_visitas_relatorio'], ['portaria'], entra: 'g1');
        $gComercial = $this->grupo('GS-Comercial', ['faturamento_pedidos', 'calculadora', 'seguranca_painel']);
        $gInativo = $this->grupo('Antigo', ['timeline'], ['admin_producao'], ativo: false);

        $usuarios = [
            $this->usuario(['admin_tecnologia'], 'ti@empresa.com'),
            $this->usuario(['admin_producao'], 'prod@empresa.com'),
            $this->usuario(['operador', 'solicitante_manutencao'], 'op@empresa.com'),
            $this->usuario([], 'semperfil@empresa.com'),
            $this->usuario(['portaria'], 'bloq@empresa.com', ['ativo' => false]),
            $this->usuario(['mantenedor_ferramentaria', 'gestor_ferramentaria'], 'ferr@empresa.com'),
            $porGrupo = $this->usuario([], 'porgrupo@empresa.com'),
            $antigo = Usuario::create(['entra_oid' => 'oid-antigo', 'nome' => 'Antigo', 'email' => 'antigo@empresa.com', 'perfil' => 'admin']),
        ];
        $gPortaria->usuarios()->attach([$porGrupo->id, $usuarios[2]->id]);
        $gComercial->usuarios()->attach([$usuarios[2]->id, $usuarios[3]->id, $usuarios[1]->id]);
        $gInativo->usuarios()->attach($usuarios[2]->id);
        $usuarios[2]->definirPermissoesDiretas(['empenhos_op', 'seguranca_sessoes', 'inventario_ti']);

        $auditoria = app(AuditoriaAcessos::class)->usuarios();
        foreach ($usuarios as $u) {
            $u = Usuario::find($u->id);
            foreach (array_keys(config('oee.permissoes')) as $chave) {
                $this->assertSame($u->pode($chave), $auditoria[(int) $u->id]['paginas'][$chave]['pode'], "{$u->email} × {$chave}");
            }
        }
    }

    public function test_origens_e_pontos_de_atencao(): void
    {
        $gPortaria = $this->grupo('GS-Portaria', [], ['portaria'], entra: 'g1');
        $gComercial = $this->grupo('GS-Comercial', ['faturamento_pedidos', 'calculadora']);
        $u = $this->usuario(['operador'], 'op@empresa.com', ['permite_app' => true]);
        $gPortaria->usuarios()->attach($u);
        $gComercial->usuarios()->attach($u);
        $u->definirPermissoesDiretas(['calculadora', 'empenhos_op']);

        $l = app(AuditoriaAcessos::class)->usuarios()[(int) $u->id];

        // Perfil pelo grupo
        $portaria = collect($l['perfis'])->firstWhere('chave', 'portaria');
        $this->assertSame(['GS-Portaria'], $portaria['grupos']);
        $this->assertTrue($l['paginas']['portaria_visitas']['pode']);
        $this->assertStringContainsString('pelo grupo GS-Portaria', $l['paginas']['portaria_visitas']['origens'][0]['texto']);
        // Grupo + direto na mesma página = liberação direta repetida
        $tipos = array_column($l['paginas']['calculadora']['origens'], 'tipo');
        $this->assertEqualsCanonicalizing(['grupo', 'direto'], $tipos);
        // Grupo dá Faturamento, mas sem o perfil Faturamento não abre
        $this->assertFalse($l['paginas']['faturamento_pedidos']['pode']);
        $this->assertSame('exige_perfil', $l['paginas']['faturamento_pedidos']['bloqueio']);

        $atencao = array_column($l['atencao'], 'tipo');
        foreach (['direto', 'redundante', 'sem_efeito', 'sem_uso', 'app'] as $tipo) {
            $this->assertContains($tipo, $atencao);
        }
        $this->assertNotContains('restrita', $atencao);
        // O ponto diz de onde veio a concessão sem efeito; mobile é informação, não ponto de atenção.
        $texto = collect($l['atencao'])->firstWhere('tipo', 'sem_efeito')['texto'];
        $this->assertStringContainsString('pelo grupo GS-Comercial; exige o perfil Faturamento', $texto);
        $this->assertTrue(AuditoriaAcessos::ehInformacao('app'));
        $this->assertFalse(AuditoriaAcessos::ehInformacao('sem_efeito'));
    }

    public function test_todas_as_paginas_do_administrador_nao_vira_permissao_sem_efeito(): void
    {
        // Pedido do usuário em 18/12/2026: o "*" do administrador de área não alcança os módulos que exigem perfil
        // próprio (Faturamento, Portaria, Gestão de RH...). É o esperado: vai para "fora do alcance", não para atenção.
        $admin = $this->usuario(['admin_producao'], 'prod@empresa.com');
        $auditoria = app(AuditoriaAcessos::class);
        $l = $auditoria->usuarios()[(int) $admin->id];

        $this->assertFalse($l['paginas']['faturamento_pedidos']['pode']);
        $this->assertTrue(AuditoriaAcessos::foraDoAlcance($l['paginas']['faturamento_pedidos']));
        $this->assertFalse(AuditoriaAcessos::semEfeito($l['paginas']['faturamento_pedidos']));
        $this->assertNotContains('sem_efeito', array_column($l['atencao'], 'tipo'));
        $this->assertArrayHasKey('Faturamento', $l['fora_do_alcance']);
        $this->assertContains('Portaria', array_keys($l['fora_do_alcance']));
        $this->assertSame(0, $auditoria->indicadores()['sem_efeito']);
        // Aba "Por página": quem só tem o "*" não aparece em "recebe e não abre".
        $this->assertFalse($auditoria->quemRecebe('faturamento_pedidos')->contains(fn ($x) => (int) $x['usuario']->id === (int) $admin->id));

        // Concedida de propósito (grupo) sem o perfil exigido continua sendo ponto de atenção, com a origem.
        $this->grupo('GS-Fat', ['faturamento_pedidos'])->usuarios()->attach($admin);
        $l = app(AuditoriaAcessos::class)->usuarios()[(int) $admin->id];
        $this->assertTrue(AuditoriaAcessos::semEfeito($l['paginas']['faturamento_pedidos']));
        $this->assertStringContainsString('pelo grupo GS-Fat', collect($l['atencao'])->firstWhere('tipo', 'sem_efeito')['texto']);
        $this->assertNotContains(AuditoriaAcessos::rotuloCurto('faturamento_pedidos'), $l['fora_do_alcance']['Faturamento'] ?? []);

        // A tela do detalhe separa: sem "Pontos de atenção" para o "*", com o bloco dos módulos que exigem perfil.
        $ti = $this->usuario(['admin_tecnologia'], 'ti@empresa.com');
        $outro = $this->usuario(['admin_producao'], 'outro@empresa.com', ['permite_app' => true]);
        $this->actingAs($ti)->get("/oee/cadastros/logins/auditoria/usuarios/{$outro->id}")->assertOk()
            ->assertSee('Módulos que exigem perfil próprio')->assertSee('Informações')->assertSee('Aplicativo (mobile) liberado.')
            ->assertDontSee('Recebe e não abre:');
    }

    public function test_admin_de_tecnologia_ve_a_lista_o_detalhe_e_o_csv(): void
    {
        $admin = $this->usuario(['admin_tecnologia'], 'ti@empresa.com');
        $alvo = $this->usuario(['operador'], 'joao@empresa.com');
        $this->actingAs($admin);

        $this->get('/oee/integra')->assertSee('Auditoria de acessos');
        $this->get('/oee/cadastros/logins/auditoria')->assertOk()->assertSee('Auditoria de acessos')->assertSee('Joao');
        $this->get('/oee/cadastros/logins/auditoria?aba=paginas&pagina=apontamentos')->assertOk()->assertSee('Joao');
        $this->get('/oee/cadastros/logins/auditoria?aba=matriz&atencao=sem_uso')->assertOk();
        $this->get("/oee/cadastros/logins/auditoria/usuarios/{$alvo->id}")->assertOk()
            ->assertSee('Editar usuário')->assertSee('voltar=auditoria', false)->assertSee('Apontamento real');

        $csv = $this->get('/oee/cadastros/logins/auditoria?formato=csv&busca=joao');
        $csv->assertOk();
        $conteudo = $csv->streamedContent();
        $this->assertStringContainsString('joao@empresa.com', $conteudo);
        $this->assertStringNotContainsString('ti@empresa.com', $conteudo);
    }

    public function test_e_restrita_e_liberada_por_grupo_sem_o_botao_editar(): void
    {
        $prod = $this->usuario(['admin_producao'], 'prod@empresa.com');
        $this->actingAs($prod)->get('/oee/cadastros/logins/auditoria')->assertForbidden();
        $this->get('/oee/integra')->assertDontSee('Auditoria de acessos');

        $this->grupo('Auditores', ['seguranca_auditoria'])->usuarios()->attach($prod);
        $prod = $prod->fresh();
        $this->actingAs($prod)->get('/oee/cadastros/logins/auditoria')->assertOk();
        $this->get("/oee/cadastros/logins/auditoria/usuarios/{$prod->id}")->assertOk()->assertDontSee('Editar usuário');
    }

    public function test_editar_pela_auditoria_volta_para_ela(): void
    {
        $admin = $this->usuario(['admin_tecnologia'], 'ti@empresa.com');
        $alvo = $this->usuario(['operador'], 'joao@empresa.com');
        $this->actingAs($admin);

        $this->get("/oee/cadastros/logins/usuarios/{$alvo->id}/editar?voltar=auditoria")->assertOk()
            ->assertSee('voltar para a Auditoria de acessos')->assertSee('name="voltar" value="auditoria"', false);
        $this->put("/oee/cadastros/logins/usuarios/{$alvo->id}", ['perfis' => ['operador'], 'ativo' => 1, 'voltar' => 'auditoria'])
            ->assertRedirect(route('cadastros.auditoria', ['abrir' => $alvo->id]));
        $this->get(route('cadastros.auditoria', ['abrir' => $alvo->id]))->assertOk()->assertSee('data-detalhe-abrir', false);

        // Sem o "voltar", continua indo para a lista de usuários.
        $this->put("/oee/cadastros/logins/usuarios/{$alvo->id}", ['perfis' => ['operador'], 'ativo' => 1])
            ->assertRedirect(route('cadastros.usuarios.index'));
    }

    public function test_revisao_periodica_registra_e_acompanha_mudancas(): void
    {
        $admin = $this->usuario(['admin_tecnologia'], 'ti@empresa.com');
        $alvo = $this->usuario(['operador'], 'joao@empresa.com');
        $auditoria = fn () => app()->make(AuditoriaAcessos::class);
        $this->assertSame('nunca', $auditoria()->usuario($alvo->id)['revisao']['situacao']);
        $this->assertSame(AuditoriaAcessos::DIAS_REVISAO, $auditoria()->usuario($alvo->id)['revisao']['prazo_dias']);

        $this->actingAs($admin);
        // "Precisa de ajuste" exige dizer o quê.
        $this->post(route('cadastros.auditoria.revisar', $alvo), ['resultado' => 'ajustar'])
            ->assertRedirect(route('cadastros.auditoria', ['abrir' => $alvo->id]))->assertSessionHas('erro');
        $this->assertDatabaseCount('acessos_revisoes', 0);

        $this->post(route('cadastros.auditoria.revisar', $alvo), ['resultado' => 'adequado', 'observacao' => 'Conferido com o gestor'])
            ->assertSessionHas('ok');
        $l = $auditoria()->usuario($alvo->id);
        $this->assertSame('em_dia', $l['revisao']['situacao']);
        $this->assertSame($admin->id, (int) $l['revisao']['ultima']->revisado_por_id);
        $this->get(route('cadastros.auditoria.usuario', $alvo))->assertOk()->assertSee('Conferido com o gestor')->assertSee('Revisado');

        // O acesso mudou depois da revisão: volta a pedir revisão.
        $alvo->definirPermissoesDiretas(['calculadora'], $admin);
        $this->assertSame('mudou', $auditoria()->usuario($alvo->id)['revisao']['situacao']);

        // Revisão atrasada pelo prazo (o acesso continua igual: nada expira).
        $this->post(route('cadastros.auditoria.revisar', $alvo), ['resultado' => 'adequado']);
        $this->travel(AuditoriaAcessos::DIAS_REVISAO + 1)->days();
        $this->assertSame('atrasada', $auditoria()->usuario($alvo->id)['revisao']['situacao']);
        $this->get('/oee/cadastros/logins/auditoria?revisao=pendente')->assertOk()->assertSee('joao@empresa.com');
        $this->travelBack();

        // Pedido de ajuste fica pendente até a próxima revisão.
        $this->post(route('cadastros.auditoria.revisar', $alvo), ['resultado' => 'ajustar', 'observacao' => 'Tirar a calculadora']);
        $this->assertSame('ajustar', $auditoria()->usuario($alvo->id)['revisao']['situacao']);
        $this->assertDatabaseCount('acessos_revisoes', 3); // nada é apagado: cada revisão é uma linha
    }

    public function test_ninguem_revisa_os_proprios_acessos_e_privilegiado_tem_prazo_menor(): void
    {
        $admin = $this->usuario(['admin_tecnologia'], 'ti@empresa.com');
        $this->actingAs($admin);
        $this->get(route('cadastros.auditoria.usuario', $admin))->assertOk()->assertSee('Ninguém revisa os próprios acessos');
        $this->post(route('cadastros.auditoria.revisar', $admin), ['resultado' => 'adequado'])->assertSessionHas('erro');
        $this->assertDatabaseCount('acessos_revisoes', 0);
        $this->assertSame(AuditoriaAcessos::DIAS_REVISAO_PRIVILEGIADO, app(AuditoriaAcessos::class)->usuario($admin->id)['revisao']['prazo_dias']);

        // Bloqueado não tem o que revisar.
        $bloq = $this->usuario(['operador'], 'bloq@empresa.com', ['ativo' => false]);
        $this->post(route('cadastros.auditoria.revisar', $bloq), ['resultado' => 'adequado'])->assertSessionHas('erro');
        $this->assertDatabaseCount('acessos_revisoes', 0);
    }

    public function test_mostra_quem_concedeu_e_quando(): void
    {
        $admin = $this->usuario(['admin_tecnologia'], 'ti@empresa.com');
        $alvo = Usuario::create(['entra_oid' => 'oid-x', 'nome' => 'Joao', 'email' => 'joao@empresa.com']);
        $alvo->definirPerfis(['operador'], $admin);
        $alvo->definirPermissoesDiretas(['empenhos_op'], $admin);

        $l = app(AuditoriaAcessos::class)->usuario($alvo->id);
        $this->assertSame('Ti', $l['perfis'][0]['desde']['por']);
        $this->assertSame('Ti', $l['diretas_desde']['empenhos_op']['por']);
        $this->actingAs($admin)->get(route('cadastros.auditoria.usuario', $alvo))->assertOk()
            ->assertSee('Liberações diretas')->assertSee('por Ti');
    }

    public function test_exportacao_fica_registrada_e_nada_vai_para_o_cache(): void
    {
        $admin = $this->usuario(['admin_tecnologia'], 'ti@empresa.com');
        $this->actingAs($admin);

        $tela = $this->get('/oee/cadastros/logins/auditoria');
        $this->assertStringContainsString('no-store', $tela->headers->get('Cache-Control'));
        $tela->assertSee('Gerado em')->assertSee('Nenhuma exportação ainda');

        $csv = $this->get('/oee/cadastros/logins/auditoria?formato=csv&situacao=ativo');
        $csv->streamedContent();
        $this->assertStringContainsString('no-store', $csv->headers->get('Cache-Control'));
        $this->assertDatabaseHas('acessos_auditoria_eventos', ['usuario_id' => $admin->id, 'acao' => 'exportar_csv']);
        $this->assertStringContainsString('situacao=ativo', (string) \DB::table('acessos_auditoria_eventos')->value('detalhe'));
        $this->get('/oee/cadastros/logins/auditoria')->assertSee('situacao=ativo');

        $detalhe = $this->get(route('cadastros.auditoria.usuario', $admin));
        $this->assertStringContainsString('no-store', $detalhe->headers->get('Cache-Control'));
    }

    public function test_detalhe_calcula_so_o_usuario_aberto(): void
    {
        $admin = $this->usuario(['admin_tecnologia'], 'ti@empresa.com');
        foreach (range(1, 15) as $i) {
            $this->usuario(['operador'], "op{$i}@empresa.com");
        }
        $this->actingAs($admin);
        \DB::enableQueryLog();
        $this->get(route('cadastros.auditoria.usuario', $admin))->assertOk();
        $usuariosLidos = collect(\DB::getQueryLog())->filter(fn ($q) => preg_match('/from "usuarios"/', $q['query'])
            && ! str_contains($q['query'], 'where'))->count();
        $this->assertSame(0, $usuariosLidos, 'O detalhe não deve ler a tabela de usuários inteira.');
    }

    public function test_nenhum_acesso_expira_nem_com_revisao_atrasada_ou_ajuste_pedido(): void
    {
        $ti = $this->usuario(['admin_tecnologia'], 'ti@empresa.com');
        $outroTi = $this->usuario(['admin_tecnologia'], 'ti2@empresa.com');
        $grupo = $this->grupo('GS-Comercial', ['calculadora']);
        $alvo = $this->usuario(['operador', 'portaria'], 'joao@empresa.com');
        $grupo->usuarios()->attach($alvo);
        $alvo->definirPermissoesDiretas(['empenhos_op'], $ti);

        $chaves = array_keys(config('oee.permissoes'));
        $antes = fn (Usuario $u) => collect($chaves)->mapWithKeys(fn ($c) => [$c => Usuario::find($u->id)->pode($c)])->all();
        $tiAntes = $antes($ti);
        $alvoAntes = $antes($alvo);

        // Revisão com "Precisa de ajuste" e muito tempo sem revisar: nada muda no acesso real.
        $this->actingAs($outroTi)->post(route('cadastros.auditoria.revisar', $alvo), ['resultado' => 'ajustar', 'observacao' => 'Conferir a calculadora']);
        $this->travel(5)->years();

        $this->assertSame($tiAntes, $antes($ti), 'O acesso do Administrador de TI não pode expirar.');
        $this->assertTrue(collect($tiAntes)->only(['seguranca_auditoria', 'seguranca_painel', 'seguranca_sessoes'])->every(fn ($v) => $v));
        $this->assertSame($alvoAntes, $antes($alvo), 'Acesso concedido não pode expirar sozinho.');
        $this->assertSame(['empenhos_op'], Usuario::find($alvo->id)->permissoesDiretas());
        $this->assertTrue((bool) Usuario::find($alvo->id)->ativo);
        $this->assertSame(['operador', 'portaria'], Usuario::find($alvo->id)->perfisProprios());

        // A auditoria só avisa: revisão atrasada, acesso igual.
        $this->assertSame('ajustar', app(AuditoriaAcessos::class)->usuario($alvo->id)['revisao']['situacao']);
        $this->actingAs(Usuario::find($ti->id))->get('/oee/cadastros/logins/auditoria')->assertOk()->assertSee('Nenhum acesso expira');
    }

    public function test_administrador_de_ti_ve_os_acessos_de_todos_os_usuarios(): void
    {
        $ti = $this->usuario(['admin_tecnologia'], 'ti@empresa.com');
        $emails = ['prod@empresa.com' => ['admin_producao'], 'ferr@empresa.com' => ['mantenedor_ferramentaria'],
            'port@empresa.com' => ['portaria'], 'sem@empresa.com' => [], 'bloq@empresa.com' => ['operador']];
        foreach ($emails as $email => $perfis) {
            $this->usuario($perfis, $email, $email === 'bloq@empresa.com' ? ['ativo' => false] : []);
        }
        $this->actingAs($ti);
        $tela = $this->get('/oee/cadastros/logins/auditoria')->assertOk();
        foreach (array_keys($emails) as $email) {
            $tela->assertSee($email);
            $u = Usuario::where('email', $email)->first();
            $this->get(route('cadastros.auditoria.usuario', $u))->assertOk()->assertSee($email);
        }
    }
}

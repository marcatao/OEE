<?php

namespace Tests\Feature;

use App\Models\Grupo;
use App\Models\Planta;
use App\Models\RegistroLogin;
use App\Models\Usuario;
use App\Support\AcessoOs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $perfil, string $email): Usuario
    {
        return Usuario::create(['entra_oid' => "oid-{$email}", 'nome' => ucfirst(strtok($email, '@')), 'email' => $email, 'perfil' => $perfil]);
    }

    public function test_admin_ve_todas_as_paginas_de_cadastro_e_o_menu(): void
    {
        $admin = $this->usuario('admin', 'admin@empresa.com');
        $this->usuario('sem_acesso', 'novo@empresa.com');

        $this->actingAs($admin)->get('/oee/cadastros/logins/usuarios')->assertOk()
            ->assertSee('novo@empresa.com')->assertSee('1 usuário ativo está sem perfil')
            ->assertDontSee('Administração')->assertSee('Segurança')->assertSee('Grupos')->assertSee('Histórico de logins');
        $this->get('/oee/cadastros/logins/grupos')->assertOk();
        $this->get('/oee/cadastros/logins/grupos/novo')->assertOk();
        $this->get('/oee/cadastros/logins/acessos')->assertOk();
        $this->get('/oee/admin/banco')->assertOk()->assertSee('Conexão OK')->assertSee('grupo_usuario');
    }

    public function test_quem_nao_e_admin_nao_acessa_cadastros(): void
    {
        $this->actingAs($this->usuario('operador', 'op@empresa.com'));
        foreach (['/oee/cadastros/logins/usuarios', '/oee/cadastros/logins/grupos', '/oee/cadastros/logins/acessos', '/oee/admin/banco'] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_usuario_e_id_protheus_opcionais(): void
    {
        $admin = $this->usuario('admin', 'admin@empresa.com');
        $maria = $this->usuario('operador', 'maria@empresa.com');
        $joao = $this->usuario('operador', 'joao@empresa.com');

        $this->actingAs($admin)->get("/oee/cadastros/logins/usuarios/{$maria->id}/editar")->assertOk()
            ->assertSee('Usuário Protheus')->assertSee('ID Protheus');

        // Opcionais: sem eles, salva normalmente.
        $this->put("/oee/cadastros/logins/usuarios/{$maria->id}", ['perfis' => ['operador'], 'ativo' => '1'])->assertSessionHas('ok');
        $this->assertNull($maria->fresh()->usuario_protheus);

        // Login do Protheus vai em maiúsculas; aparece na lista e entra na busca.
        $this->put("/oee/cadastros/logins/usuarios/{$maria->id}", ['perfis' => ['operador'], 'ativo' => '1',
            'usuario_protheus' => ' msilva ', 'id_protheus' => '000123'])->assertSessionHas('ok');
        $this->assertSame(['MSILVA', '000123'], [$maria->fresh()->usuario_protheus, $maria->fresh()->id_protheus]);
        $this->get('/oee/cadastros/logins/usuarios?busca=000123')->assertSee('maria@empresa.com')->assertSee('Protheus: MSILVA')
            ->assertDontSee('joao@empresa.com');

        // Cada usuário/ID do Protheus em um só usuário do portal.
        $this->put("/oee/cadastros/logins/usuarios/{$joao->id}", ['perfis' => ['operador'], 'ativo' => '1', 'id_protheus' => '000123'])
            ->assertSessionHasErrors('id_protheus');
        $this->put("/oee/cadastros/logins/usuarios/{$joao->id}", ['perfis' => ['operador'], 'ativo' => '1', 'usuario_protheus' => 'MSILVA'])
            ->assertSessionHasErrors('usuario_protheus');

        // Apagar os campos desfaz a ligação.
        $this->put("/oee/cadastros/logins/usuarios/{$maria->id}", ['perfis' => ['operador'], 'ativo' => '1', 'usuario_protheus' => '', 'id_protheus' => '']);
        $this->assertSame([null, null], [$maria->fresh()->usuario_protheus, $maria->fresh()->id_protheus]);
    }

    public function test_usuario_sem_acesso_so_ve_aguardando_liberacao(): void
    {
        $this->actingAs($this->usuario('sem_acesso', 'novo@empresa.com'));

        $this->get('/oee/integra')->assertOk()->assertSee('Sem perfil cadastrado')->assertDontSee('Calculadora');
        $this->get('/oee/calculadora')->assertRedirect('/oee/aguardando-liberacao');
        $this->get('/oee/cadastros/logins/usuarios')->assertRedirect('/oee/aguardando-liberacao');
        $this->get('/oee/aguardando-liberacao')->assertOk()->assertSee('Sem perfil cadastrado');

        // Sem perfil não vê dado nenhum: nem os cadastros de "Todas" nem as unidades da manutenção.
        $u = Usuario::where('email', 'novo@empresa.com')->sole();
        $this->assertSame([], $u->unidadesVisiveis());
        $this->assertSame([], AcessoOs::unidadesHabilitadas($u));
    }

    public function test_usuario_ativo_sem_perfil_ve_menu_so_com_os_modulos_publicos(): void
    {
        // Pedido do usuário em 16/12/2026: ativo e sem perfil = menu lateral só com os módulos de todos os ativos.
        $u = $this->usuario('sem_acesso', 'novo@empresa.com');
        $this->assertTrue($u->temMenu());
        $this->assertFalse($u->temAcesso());

        $html = $this->actingAs($u)->get('/oee/integra')->assertOk()->assertSee('menu-lateral', false)->getContent();
        foreach (['aniversariantes.index', 'cardapio.index', 'biblioteca.index', 'igualdade-salarial'] as $rota) {
            $this->assertStringContainsString('href="'.route($rota).'"', $html, $rota);
        }
        $this->assertStringContainsString(e(config('oee.grhnet_url')), $html);
        // Nenhuma seção que exige perfil.
        // Tecnologia aparece para todos (só "Meus equipamentos", 18/12/2026): conferido em MenuEscalonamentoTempoRealTest.
        foreach (['dashboards', 'producao', 'faturamento', 'portaria', 'ordens-servico', 'manutencao', 'ferramentaria', 'webmaster', 'seguranca'] as $bloco) {
            $this->assertStringNotContainsString('data-bloco="'.$bloco.'"', $html, $bloco);
        }
        $this->assertStringNotContainsString('href="'.route('calculadora').'"', $html);
        $this->assertStringContainsString('Sem perfil cadastrado', $html);

        // Bloqueado continua sem menu.
        $u->forceFill(['ativo' => false])->save();
        $this->assertFalse($u->fresh()->temMenu());
    }

    public function test_admin_libera_usuario_com_varios_perfis_e_coloca_em_grupos(): void
    {
        $admin = $this->usuario('admin', 'admin@empresa.com');
        $maria = $this->usuario('sem_acesso', 'maria@empresa.com');
        $grupo = Grupo::create(['nome' => 'Supervisores']);

        $this->actingAs($admin)->get("/oee/cadastros/logins/usuarios/{$maria->id}/editar")->assertOk()->assertSee('Supervisores')
            ->assertSee('Administrador de Produção')->assertSee('Mantenedor de Tecnologia')
            // 14/12/2026: Situação no topo (campo do formulário pelo atributo form); Grupos e Páginas recolhidos, com
            // busca e filtro, páginas agrupadas pelos menus; os campos continuam grupos[] e permissoes[].
            ->assertSeeInOrder(['Situação', 'Perfis'])->assertSee('name="ativo" value="1" form="form-usuario"', false)
            ->assertSee('data-selecao', false)->assertSee('name="grupos[]"', false)->assertSee('name="permissoes[]"', false)
            ->assertSee('data-menu="Ordens de serviço"', false)->assertSee('data-menu="Segurança"', false);
        $this->put("/oee/cadastros/logins/usuarios/{$maria->id}", ['perfis' => ['operador', 'mantenedor_tecnologia'], 'ativo' => '1', 'grupos' => [$grupo->id]])
            ->assertRedirect('/oee/cadastros/logins/usuarios')->assertSessionHas('ok');

        $maria = $maria->fresh();
        $this->assertSame(['operador', 'mantenedor_tecnologia'], $maria->perfisAcesso());
        $this->assertSame(['manutencao', 'tecnologia'], $maria->unidades());
        $this->assertSame('operador', $maria->perfil); // coluna antiga acompanha (sem_acesso / operador / admin)
        $this->assertSame(['Supervisores'], $maria->grupos->pluck('nome')->all());
        $this->get('/oee/cadastros/logins/usuarios?perfil=mantenedor_tecnologia')->assertSee('maria@empresa.com');
        $this->get('/oee/cadastros/logins/usuarios?perfil=admin_producao')->assertDontSee('maria@empresa.com');

        // e depois tira todos os perfis e os grupos: volta a "sem acesso"
        $this->put("/oee/cadastros/logins/usuarios/{$maria->id}", ['ativo' => '1']);
        $maria = $maria->fresh();
        $this->assertSame([], $maria->perfisAcesso());
        $this->assertSame('sem_acesso', $maria->perfil);
        $this->assertFalse($maria->temAcesso());
        $this->assertCount(0, $maria->grupos);
    }

    public function test_usuario_antigo_mantem_o_acesso_sem_perfis_gravados(): void
    {
        // Cadastros de antes dos perfis novos: admin = todos os perfis; operador = operador.
        $this->assertSame(array_keys(Usuario::perfisDisponiveis()), $this->usuario('admin', 'a@empresa.com')->perfisAcesso());
        $this->assertSame(['operador'], $this->usuario('operador', 'o@empresa.com')->perfisAcesso());
        $this->assertSame([], $this->usuario('sem_acesso', 's@empresa.com')->perfisAcesso());
    }

    public function test_admin_nao_tira_o_proprio_acesso(): void
    {
        $admin = $this->usuario('admin', 'admin@empresa.com');

        $this->actingAs($admin)->put("/oee/cadastros/logins/usuarios/{$admin->id}", ['perfis' => ['admin_producao'], 'ativo' => '1'])
            ->assertSessionHas('erro');
        $this->assertTrue($admin->fresh()->ehAdminTecnologia());
    }

    public function test_perfil_invalido_e_rejeitado(): void
    {
        $admin = $this->usuario('admin', 'admin@empresa.com');
        $maria = $this->usuario('operador', 'maria@empresa.com');

        $this->actingAs($admin)->put("/oee/cadastros/logins/usuarios/{$maria->id}", ['perfis' => ['dono'], 'ativo' => '1'])
            ->assertSessionHasErrors('perfis.0');
    }

    public function test_seguranca_so_para_administrador_de_tecnologia(): void
    {
        $producao = $this->usuario('operador', 'prod@empresa.com');
        $producao->definirPerfis(['admin_producao']);

        // Menu: os cadastros (Máquinas) sim; a seção Segurança não.
        $this->actingAs($producao)->get('/oee/integra')->assertSee('Máquinas')->assertDontSee('Segurança');
        $this->get('/oee/admin/maquinas')->assertOk();                 // cadastros: sim
        foreach (['/oee/cadastros/logins/usuarios', '/oee/cadastros/logins/grupos', '/oee/cadastros/logins/acessos', '/oee/admin/banco'] as $url) {
            $this->get($url)->assertForbidden();                    // segurança: não
        }
    }

    public function test_admin_cria_e_edita_grupo_com_permissoes_e_membros(): void
    {
        $admin = $this->usuario('admin', 'admin@empresa.com');
        $op = $this->usuario('operador', 'op@empresa.com');

        $this->actingAs($admin)->post('/oee/cadastros/logins/grupos', [
            'nome' => 'Operadores Linha 1', 'descricao' => 'Turno A', 'ativo' => '1',
            'permissoes' => ['calculadora', 'inexistente'], 'usuarios' => [$op->id],
        ])->assertSessionHasErrors('permissoes.1');
        $this->assertSame(0, Grupo::count());

        $this->post('/oee/cadastros/logins/grupos', [
            'nome' => 'Operadores Linha 1', 'ativo' => '1', 'permissoes' => ['calculadora'], 'usuarios' => [$op->id],
        ])->assertRedirect('/oee/cadastros/logins/grupos');

        $grupo = Grupo::sole();
        $this->assertSame(['calculadora'], $grupo->permissoes());
        $this->assertSame([$op->id], $grupo->usuarios->pluck('id')->all());
        $this->assertSame($admin->id, $grupo->criado_por_id);

        $this->put("/oee/cadastros/logins/grupos/{$grupo->id}", ['nome' => 'Operadores L1', 'ativo' => '1'])->assertRedirect();
        $grupo->refresh();
        $this->assertSame('Operadores L1', $grupo->nome);
        $this->assertSame([], $grupo->permissoes());
        $this->assertCount(0, $grupo->usuarios);
    }

    public function test_nome_de_grupo_repetido_e_rejeitado(): void
    {
        Grupo::create(['nome' => 'Qualidade']);
        $this->actingAs($this->usuario('admin', 'admin@empresa.com'))
            ->post('/oee/cadastros/logins/grupos', ['nome' => 'Qualidade', 'ativo' => '1'])
            ->assertSessionHasErrors(['nome' => 'Já existe um grupo com esse nome.']);
    }

    public function test_permissao_de_tela_vem_dos_grupos_ativos(): void
    {
        $op = $this->usuario('operador', 'op@empresa.com');
        $this->actingAs($op)->get('/oee/calculadora')->assertForbidden(); // operador sem grupo

        $grupo = Grupo::create(['nome' => 'Produção']);
        $grupo->definirPermissoes(['calculadora']);
        $grupo->usuarios()->attach($op);
        $this->actingAs($op->fresh())->get('/oee/calculadora')->assertOk();

        $grupo->update(['ativo' => false]); // grupo inativo não dá permissão
        $this->actingAs($op->fresh())->get('/oee/calculadora')->assertForbidden();

        $this->actingAs($this->usuario('admin', 'admin@empresa.com'))->get('/oee/calculadora')->assertOk(); // admin pode tudo
    }

    public function test_historico_de_acessos_filtra_recusados(): void
    {
        $admin = $this->usuario('admin', 'admin@empresa.com');
        RegistroLogin::create(['email' => 'ok@empresa.com', 'data_hora' => now(), 'sucesso' => true]);
        RegistroLogin::create(['email' => 'ruim@outra.com', 'data_hora' => now(), 'sucesso' => false, 'motivo' => 'outro locatário']);

        $this->actingAs($admin)->get('/oee/cadastros/logins/acessos?resultado=recusado')
            ->assertSee('ruim@outra.com')->assertDontSee('ok@empresa.com');
    }

    public function test_auditoria_grava_quem_criou(): void
    {
        $admin = $this->usuario('admin', 'admin@empresa.com');
        $this->actingAs($admin);

        $planta = Planta::create(['codigo' => 'P1', 'nome' => 'Planta 1']);
        $this->assertSame($admin->id, $planta->criado_por_id);
        $this->assertNotNull($planta->criado_em);
    }
}
